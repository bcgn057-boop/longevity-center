<?php

use App\Enums\AuditEvent;
use App\Enums\ProtocolItemType;
use App\Enums\UserRole;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\ProtocolItem;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-10-12 10:00:00', 'UTC'));
    $this->account = userWithRole(UserRole::Patient);
    $this->patient = Patient::factory()->withAccount($this->account)->create();

    // Weeks run Thu 1 Oct–Wed 7 Oct, Thu 8 Oct–Wed 14 Oct, and so on, for 13 weeks.
    $this->prescription = Prescription::factory()->for($this->patient)->create(['starts_on' => '2026-10-01', 'ends_on' => '2026-12-30']);
    ProtocolItem::factory()->for($this->prescription)->create(['type' => ProtocolItemType::Nutrition, 'name' => 'Protein target']);
    ProtocolItem::factory()->for($this->prescription)->create(['type' => ProtocolItemType::Supplement, 'name' => 'Vitamin D3']);
    ProtocolItem::factory()->for($this->prescription)->create(['type' => ProtocolItemType::SampleDietPlan, 'name' => 'Sample day']);
});

function checkin(int $week, array $ratings): Illuminate\Testing\TestResponse
{
    return test()->actingAs(test()->account)->put(route('my-protocols.checkin.update', [test()->prescription, $week]), ['ratings' => $ratings]);
}

test('the protocol is laid out in weeks, each with its own state', function () {
    $this->actingAs($this->account)->get(route('my-protocols.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('prescriptions.0.total_weeks', 13)
            ->where('prescriptions.0.current_week', 2)
            // Week 1 ended on 7 Oct, so it is waiting for its check-in.
            ->where('prescriptions.0.default_week', 1)
            ->where('prescriptions.0.weeks.0.state', 'ready')
            ->where('prescriptions.0.weeks.1.state', 'in_progress')
            ->where('prescriptions.0.weeks.2.state', 'upcoming'));
});

test('a week can be checked in once it has ended, then shows as checked in', function () {
    checkin(1, ['nutrition' => 'full', 'supplement' => 'partial'])->assertRedirect();

    $this->actingAs($this->account)->get(route('my-protocols.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('prescriptions.0.weeks.0.state', 'checked_in')
            ->where('prescriptions.0.weeks.0.ratings.supplement', 'partial')
            ->where('prescriptions.0.checked_count', 1)
            // With nothing left waiting, the current week is shown.
            ->where('prescriptions.0.default_week', 2));

    expect(App\Models\AuditLog::where('event', AuditEvent::WeeklyCheckinRecorded->value)->count())->toBe(1);
});

test('a check-in can be changed while it is open and keeps its first date', function () {
    checkin(1, ['nutrition' => 'full', 'supplement' => 'full']);
    $this->travelTo(Carbon::parse('2026-10-13 10:00:00', 'UTC'));
    checkin(1, ['nutrition' => 'none', 'supplement' => 'full'])->assertRedirect();

    $row = App\Models\ProtocolWeeklyCheckin::sole();

    expect($row->ratings['nutrition'])->toBe('none')
        ->and($row->checked_in_at->toDateString())->toBe('2026-10-12');
});

test('a week still under way, or one past its extra week, cannot be checked in', function () {
    checkin(2, ['nutrition' => 'full', 'supplement' => 'full'])->assertSessionHasErrors('week');

    // Week 1 ended 7 Oct; it stays open to 14 Oct.
    $this->travelTo(Carbon::parse('2026-10-15 10:00:00', 'UTC'));
    checkin(1, ['nutrition' => 'full', 'supplement' => 'full'])->assertSessionHasErrors('week');

    $this->actingAs($this->account)->get(route('my-protocols.index'))
        ->assertInertia(fn (Assert $page) => $page->where('prescriptions.0.weeks.0.state', 'missed'));

    expect(App\Models\ProtocolWeeklyCheckin::count())->toBe(0);
});

test('every type of item has to be rated, with a known rating, and a sample diet plan is not rated', function () {
    checkin(1, ['nutrition' => 'full'])->assertSessionHasErrors('ratings.supplement');
    checkin(1, ['nutrition' => 'full', 'supplement' => 'great'])->assertSessionHasErrors('ratings.supplement');
    checkin(1, ['nutrition' => 'full', 'supplement' => 'none'])->assertSessionHasNoErrors();
});

test('another patient\'s protocol is a plain 404', function () {
    $other = userWithRole(UserRole::Patient);
    Patient::factory()->withAccount($other)->create();

    $this->actingAs($other)->put(route('my-protocols.checkin.update', [$this->prescription, 1]), ['ratings' => ['nutrition' => 'full', 'supplement' => 'full']])->assertNotFound();
});

test('a clinician sees the patient\'s weekly check-ins on the protocol', function () {
    checkin(1, ['nutrition' => 'full', 'supplement' => 'partial']);

    $this->actingAs(userWithRole(UserRole::Doctor))->get(route('patients.prescriptions.index', $this->patient))
        ->assertInertia(fn (Assert $page) => $page
            ->where('prescriptions.0.weekly.checked_count', 1)
            ->where('prescriptions.0.weekly.weeks.0.ratings.nutrition', 'full')
            ->where('prescriptions.0.weekly.weeks.0.state', 'checked_in'));
});

test('the adherence a clinician sees follows the weekly check-ins', function () {
    checkin(1, ['nutrition' => 'full', 'supplement' => 'partial']);
    $this->travelTo(Carbon::parse('2026-10-14 10:00:00', 'UTC'));
    checkin(2, ['nutrition' => 'partial', 'supplement' => 'none']);

    $items = $this->actingAs(userWithRole(UserRole::Doctor))->get(route('patients.prescriptions.index', $this->patient))
        ->viewData('page')['props']['prescriptions'][0]['items'];
    $weekly = fn (string $name) => collect($items)->firstWhere('name', $name)['adherence']['weekly'];

    expect($weekly('Protein target'))->toBe(['score' => 75, 'checked' => 2, 'due' => 2])
        ->and($weekly('Vitamin D3'))->toBe(['score' => 25, 'checked' => 2, 'due' => 2])
        ->and($weekly('Sample day')['score'])->toBeNull();
});
