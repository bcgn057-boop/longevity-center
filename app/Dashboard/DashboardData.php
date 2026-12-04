<?php

namespace App\Dashboard;

use App\Compliance\ReportPeriod;
use App\Enums\AppointmentStatus;
use App\Enums\AuditCategory;
use App\Enums\AuditEvent;
use App\Enums\LabReportStatus;
use App\Enums\LabRequisitionStatus;
use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\LabReport;
use App\Models\LabRequisition;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * The home dashboard for one user. Each section and action appears only if
 * the user holds the ability behind it, so the dashboard never links to a
 * page that would refuse them.
 *
 * Counts only: no patient is named here, so the dashboard can be left on
 * screen and is not itself a disclosure. The pages it links to show (and
 * audit) the details.
 */
final class DashboardData
{
    /**
     * Days covered by the compliance summary.
     */
    public const COMPLIANCE_DAYS = 7;

    /**
     * Days covered by the trend charts, ending today.
     */
    public const TREND_DAYS = 7;

    /**
     * @var array<int, AuditEvent>
     */
    private const FAILED_SIGN_IN = [AuditEvent::LoginFailed, AuditEvent::Lockout, AuditEvent::TwoFactorFailed];

    private readonly string $today;

    private readonly string $timezone;

    private function __construct(private readonly User $user)
    {
        $this->timezone = (string) config('clinic.timezone');
        $this->today = now($this->timezone)->toDateString();
    }

    /**
     * @return array{sections: array<int, array<string, mixed>>, actions: array<int, array<string, mixed>>, overview: array<string, mixed>|null, notice: string|null}
     */
    public static function for(User $user): array
    {
        $dashboard = new self($user);

        $sections = array_values(array_filter([
            $dashboard->patientSection(),
            $dashboard->clinicianSection(),
            $dashboard->labSection(),
            $dashboard->clinicSection(),
            $dashboard->complianceSection(),
        ]));

        return [
            'sections' => $sections,
            'actions' => $dashboard->actions(),
            'overview' => $dashboard->overview(),
            'notice' => $user->role === null
                ? 'Your account has not been given a role yet. Ask a clinic administrator to set one up.'
                : null,
        ];
    }

    /**
     * A patient's account that is not linked to a record yet is told to contact the clinic.
     *
     * @return array<string, mixed>|null
     */
    private function patientSection(): ?array
    {
        if (! $this->user->can('access-patient-portal') || $this->user->can('viewAny', Patient::class)) {
            return null;
        }

        $patient = $this->user->patient;

        if (! $patient instanceof Patient) {
            return [
                'title' => 'Your care',
                'cards' => [],
                'empty' => 'Your account is not linked to a patient record yet. Please contact the clinic.',
            ];
        }

        // A linked patient's overview is their body map (see the dashboard
        // controller) and the shortcuts; there are no summary cards.
        return null;
    }

    /**
     * A doctor's or practitioner's own day.
     *
     * @return array<string, mixed>|null
     */
    private function clinicianSection(): ?array
    {
        if (! $this->user->can('access-clinical')) {
            return null;
        }

        $mine = $this->appointmentsToday()->forDoctor($this->user);

        return [
            'title' => 'Your day',
            'cards' => [
                $this->card(
                    'appointments', 'Your appointments today', (clone $mine)->where('status', AppointmentStatus::Scheduled)->count(),
                    ((clone $mine)->where('status', AppointmentStatus::Completed)->count()).' completed so far',
                    route('appointments.index', ['doctor_id' => $this->user->id, 'from' => $this->today, 'to' => $this->today]),
                ),
                $this->card(
                    'labs', 'Lab reports to review', LabReport::query()->where('status', LabReportStatus::PendingReview)->count(),
                    'Waiting for a doctor or practitioner',
                    route('labs.index'),
                ),
                $this->card(
                    'requisitions', 'Tests awaiting results', LabRequisition::query()->where('status', LabRequisitionStatus::Ordered)->count(),
                    'Ordered from partner labs',
                    route('lab-requisitions.index'),
                ),
            ],
        ];
    }

    /**
     * The home overview for a clinician, lab user or other staff member:
     * a banner line, yearly trends, three profile figures and, for
     * appointment-based roles, a week strip, next visit and today's list.
     * Counts and times only; no patient is named.
     *
     * @return array<string, mixed>|null
     */
    private function overview(): ?array
    {
        $user = $this->user;

        if ($user->can('access-clinical')) {
            return $this->clinicianOverview();
        }

        if ($user->can('enterLabResults', LabReport::class)) {
            return $this->labOverview();
        }

        if ($user->can('viewAny', Patient::class)) {
            return $this->staffOverview();
        }

        if ($user->can('access-patient-portal') && $user->patient instanceof Patient) {
            return $this->patientOverview($user->patient);
        }

        return null;
    }

    private function toUtc(Carbon $time): string
    {
        return $time->copy()->utc()->format('Y-m-d H:i:s');
    }

    /**
     * Twelve monthly counts for this year, January first.
     *
     * @param  callable(string, string): int  $count  given a month's UTC start and end
     * @return array<int, int>
     */
    private function monthly(callable $count): array
    {
        $year = Carbon::parse($this->today, $this->timezone)->year;
        $values = [];

        for ($month = 1; $month <= 12; $month++) {
            $from = Carbon::create($year, $month, 1, 0, 0, 0, $this->timezone);
            $values[] = $count($this->toUtc($from), $this->toUtc($from->copy()->addMonth()));
        }

        return $values;
    }

    /**
     * @param  array<int, int>  $values
     * @return array{title: string, caption: string, kind: string, values: array<int, int>}
     */
    private function trend(string $title, string $noun, string $kind, array $values): array
    {
        return ['title' => $title, 'caption' => array_sum($values).' '.$noun.' so far this year', 'kind' => $kind, 'values' => $values];
    }

    /**
     * @param  callable(): Builder<Appointment>  $appointments
     * @return array{week: array<int, array<string, mixed>>, next: array<string, mixed>|null, today: array<int, array<string, mixed>>}
     */
    private function schedule(callable $appointments): array
    {
        $day = Carbon::parse($this->today, $this->timezone);
        $active = fn () => $appointments()->where('status', '!=', AppointmentStatus::Cancelled);
        $range = fn (Builder $query, Carbon $from, Carbon $to) => $query->where('start_time', '>=', $this->toUtc($from))->where('start_time', '<', $this->toUtc($to));

        $week = [];
        $monday = $day->copy()->startOfWeek(Carbon::MONDAY);

        for ($i = 0; $i < 7; $i++) {
            $date = $monday->copy()->addDays($i);
            $week[] = [
                'date' => $date->toDateString(),
                'weekday' => $date->format('D'),
                'day' => $date->day,
                'count' => $range($active(), $date, $date->copy()->addDay())->count(),
            ];
        }

        $format = fn (Appointment $appointment) => [
            'id' => $appointment->id,
            'type' => $appointment->type->label(),
            'status' => $appointment->status->value,
            'status_label' => $appointment->status->label(),
            'date_label' => $appointment->start_time->copy()->setTimezone($this->timezone)->format('D j M'),
            'start' => $appointment->start_time->copy()->setTimezone($this->timezone)->format('H:i'),
            'end' => $appointment->end_time->copy()->setTimezone($this->timezone)->format('H:i'),
        ];

        $next = $appointments()->where('status', AppointmentStatus::Scheduled)
            ->where('start_time', '>=', now()->utc()->format('Y-m-d H:i:s'))
            ->orderBy('start_time')->first();

        return [
            'week' => $week,
            'next' => $next ? $format($next) : null,
            'today' => $range($active(), $day, $day->copy()->addDay())->orderBy('start_time')->get()->map($format)->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function clinicianOverview(): array
    {
        $year = Carbon::parse($this->today, $this->timezone)->year;
        $mine = fn () => Appointment::query()->forDoctor($this->user);
        $all = fn () => Appointment::query()->where('status', '!=', AppointmentStatus::Cancelled);
        $yearStart = Carbon::create($year, 1, 1, 0, 0, 0, $this->timezone);
        $upcoming = fn () => $mine()->where('status', AppointmentStatus::Scheduled)->where('start_time', '>=', now()->utc()->format('Y-m-d H:i:s'));

        $today = $this->appointmentsToday()->forDoctor($this->user)->where('status', AppointmentStatus::Scheduled)->count();
        $labs = LabReport::query()->where('status', LabReportStatus::PendingReview)->count();

        return [
            'kind' => 'clinician',
            'year' => $year,
            'summary' => 'You have '.$today.' appointment'.($today === 1 ? '' : 's').' left today'.($labs > 0 ? ' and '.$labs.' lab report'.($labs === 1 ? '' : 's').' waiting for review' : '').'.',
            'cta' => ['label' => 'View schedule', 'href' => route('appointments.index')],
            'spark' => $this->newPatientsSpark(),
            'stats' => [
                ['label' => 'Patients', 'value' => Patient::query()->count()],
                ['label' => 'Visits '.$year, 'value' => $mine()->where('status', '!=', AppointmentStatus::Cancelled)->where('start_time', '>=', $this->toUtc($yearStart))->where('start_time', '<', $this->toUtc($yearStart->copy()->addYear()))->count()],
                ['label' => 'Upcoming', 'value' => $upcoming()->count()],
            ],
            'charts' => $this->clinicCharts($all),
            'schedule' => ['title' => 'Your week'] + $this->schedule($mine),
            'feature' => [
                'icon' => 'calculator',
                'title' => 'Clinical calculators',
                'text' => "HOMA-IR, free testosterone, LDL, iron profile and more, filled in from a patient's latest labs.",
                'button' => 'Open calculators',
                'href' => route('calculators.index'),
            ],
        ];
    }

    /**
     * A patient's own home: their banner, three figures and their own visits.
     *
     * @return array<string, mixed>
     */
    private function patientOverview(Patient $patient): array
    {
        $mine = fn () => Appointment::query()->where('patient_id', $patient->id);
        $upcoming = $mine()->where('status', AppointmentStatus::Scheduled)->where('start_time', '>=', now()->utc()->format('Y-m-d H:i:s'))->count();

        return [
            'kind' => 'patient',
            'year' => Carbon::parse($this->today, $this->timezone)->year,
            'summary' => 'Here is your care at a glance: today\'s protocol, your next visit and your health map.',
            'cta' => ['label' => 'My protocols', 'href' => route('my-protocols.index')],
            'spark' => null,
            'stats' => [
                ['label' => 'Visits', 'value' => $mine()->where('status', AppointmentStatus::Completed)->count()],
                ['label' => 'Upcoming', 'value' => $upcoming],
                ['label' => 'Results', 'value' => LabReport::query()->where('patient_id', $patient->id)->where('status', LabReportStatus::Released)->count()],
            ],
            'charts' => [],
            'schedule' => ['title' => 'Your week'] + $this->schedule($mine),
            'feature' => [
                'icon' => 'flask',
                'title' => 'My results',
                'text' => 'Your released lab reports, with the values your doctor has reviewed.',
                'button' => 'Open results',
                'href' => route('my-results.index'),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function labOverview(): array
    {
        $year = Carbon::parse($this->today, $this->timezone)->year;
        $partner = $this->user->labPartner->name ?? 'your lab';
        $open = LabRequisition::query()->visibleTo($this->user)->where('status', LabRequisitionStatus::Ordered)->count();
        $review = LabReport::query()->visibleTo($this->user)->where('status', LabReportStatus::PendingReview)->count();
        $inYear = fn (Builder $query, string $column) => fn (string $from, string $to) => (clone $query)->where($column, '>=', $from)->where($column, '<', $to)->count();
        $entered = $this->monthly($inYear(LabReport::query()->where('entered_by', $this->user->id), 'created_at'));
        $received = $this->monthly($inYear(LabRequisition::query()->visibleTo($this->user), 'created_at'));

        return [
            'kind' => 'lab',
            'year' => $year,
            'summary' => $open.' requisition'.($open === 1 ? ' is' : 's are').' waiting for results from '.$partner.', and '.$review.' report'.($review === 1 ? ' is' : 's are').' waiting for a doctor\'s review.',
            'cta' => ['label' => 'Lab results', 'href' => route('labs.index')],
            'spark' => ['icon' => 'requisitions', 'label' => 'Open requisitions', 'value' => $open, 'caption' => 'Sent to '.$partner, 'points' => null],
            'stats' => [
                ['label' => 'Entered '.$year, 'value' => array_sum($entered)],
                ['label' => 'Open', 'value' => $open],
                ['label' => 'Released', 'value' => LabReport::query()->visibleTo($this->user)->where('status', LabReportStatus::Released)->count()],
            ],
            'charts' => [
                $this->trend('Reports entered', 'reports', 'bar', $entered),
                $this->trend('Requisitions received', 'requisitions', 'line', $received),
            ],
            'schedule' => null,
            'feature' => [
                'icon' => 'flask',
                'title' => 'Enter lab results',
                'text' => 'Record a report against a patient\'s requisition. A doctor reviews it before the patient sees it.',
                'button' => 'Enter results',
                'href' => route('labs.create'),
            ],
        ];
    }

    /**
     * Admins, compliance officers and other staff who see the whole clinic.
     *
     * @return array<string, mixed>
     */
    private function staffOverview(): array
    {
        $year = Carbon::parse($this->today, $this->timezone)->year;
        $all = fn () => Appointment::query()->where('status', '!=', AppointmentStatus::Cancelled);
        $yearStart = Carbon::create($year, 1, 1, 0, 0, 0, $this->timezone);
        $today = $this->appointmentsToday()->where('status', AppointmentStatus::Scheduled)->count();
        $patients = Patient::query()->count();

        $feature = match (true) {
            $this->user->can('access-admin') => ['icon' => 'shield', 'title' => 'Administration', 'text' => 'Clinic settings, staff accounts and the roles that decide who sees what.', 'button' => 'Open settings', 'href' => route('admin.dashboard')],
            $this->user->can('viewAuditLogs') => ['icon' => 'shield', 'title' => 'Audit log', 'text' => 'Search every recorded event, and export what you need.', 'button' => 'Open audit log', 'href' => route('compliance.audit-logs.index')],
            default => ['icon' => 'users', 'title' => 'Patients', 'text' => 'Search the clinic\'s patient records by name or record number.', 'button' => 'Find a patient', 'href' => route('patients.index')],
        };

        return [
            'kind' => 'staff',
            'year' => $year,
            'summary' => 'The clinic has '.$today.' appointment'.($today === 1 ? '' : 's').' scheduled today and '.$patients.' active patient'.($patients === 1 ? '' : 's').'.',
            'cta' => ['label' => 'Find a patient', 'href' => route('patients.index')],
            'spark' => $this->newPatientsSpark(),
            'stats' => [
                ['label' => 'Patients', 'value' => $patients],
                ['label' => 'Staff', 'value' => User::query()->whereHas('role', fn (Builder $query) => $query->where('slug', '!=', UserRole::Patient->value))->count()],
                ['label' => 'Visits '.$year, 'value' => $all()->where('start_time', '>=', $this->toUtc($yearStart))->where('start_time', '<', $this->toUtc($yearStart->copy()->addYear()))->count()],
            ],
            'charts' => $this->clinicCharts($all),
            'schedule' => ['title' => 'Clinic week'] + $this->schedule(fn () => Appointment::query()),
            'feature' => $feature,
        ];
    }

    /**
     * @return array{icon: string, label: string, value: int, caption: string, points: array<int, array{date: string, value: int}>|null}
     */
    private function newPatientsSpark(): array
    {
        $chart = $this->chart('patients', 'New patients', 'patients', fn (string $start, string $end) => Patient::withTrashed()
            ->where('created_at', '>=', $start)->where('created_at', '<', $end)->count());

        return ['icon' => 'patients', 'label' => 'New patients', 'value' => $chart['total'], 'caption' => 'Last 7 days', 'points' => $chart['points']];
    }

    /**
     * @param  callable(): Builder<Appointment>  $appointments
     * @return array<int, array{title: string, caption: string, kind: string, values: array<int, int>}>
     */
    private function clinicCharts(callable $appointments): array
    {
        return [
            $this->trend('New patients', 'patients', 'bar', $this->monthly(fn (string $from, string $to) => Patient::withTrashed()->where('created_at', '>=', $from)->where('created_at', '<', $to)->count())),
            $this->trend('Appointments', 'appointments', 'line', $this->monthly(fn (string $from, string $to) => $appointments()->where('start_time', '>=', $from)->where('start_time', '<', $to)->count())),
        ];
    }

    /**
     * Lab staff: the queue they feed.
     *
     * @return array<string, mixed>|null
     */
    private function labSection(): ?array
    {
        if (! $this->user->can('enterLabResults', LabReport::class) || $this->user->can('access-clinical')) {
            return null;
        }

        [$start, $end] = $this->todayBounds();

        // Only this lab's own work: other partners' volumes stay private.
        return [
            'title' => 'Lab work',
            'cards' => [
                $this->card(
                    'requisitions', 'Open requisitions',
                    LabRequisition::query()->visibleTo($this->user)->where('status', LabRequisitionStatus::Ordered)->count(),
                    'Sent to '.($this->user->labPartner->name ?? 'your lab'),
                    route('lab-requisitions.index'),
                ),
                $this->card(
                    'labs', 'Entered by you today',
                    LabReport::query()->where('entered_by', $this->user->id)->where('created_at', '>=', $start)->where('created_at', '<', $end)->count(),
                    'Lab reports',
                    route('labs.index'),
                ),
                $this->card(
                    'review', 'Waiting for review', LabReport::query()->visibleTo($this->user)->where('status', LabReportStatus::PendingReview)->count(),
                    'Your lab\'s reports',
                    route('labs.index', ['status' => LabReportStatus::PendingReview->value]),
                ),
            ],
        ];
    }

    /**
     * The clinic as a whole, for anyone who works with patient records.
     *
     * @return array<string, mixed>|null
     */
    private function clinicSection(): ?array
    {
        if (! $this->user->can('viewAny', Patient::class)) {
            return null;
        }

        $today = $this->appointmentsToday();
        $weekAgo = Carbon::parse($this->today, $this->timezone)->subDays(6)->utc()->format('Y-m-d H:i:s');

        return [
            'title' => 'Clinic today',
            'cards' => [
                $this->card(
                    'patients', 'Active patients', Patient::query()->count(),
                    Patient::query()->where('created_at', '>=', $weekAgo)->count().' new in the last 7 days',
                    route('patients.index'),
                ),
                $this->card(
                    'appointments', 'Appointments today', (clone $today)->where('status', AppointmentStatus::Scheduled)->count(),
                    (clone $today)->where('status', AppointmentStatus::Cancelled)->count().' cancelled',
                    $this->user->can('viewAny', Appointment::class) ? route('appointments.index', ['from' => $this->today, 'to' => $this->today]) : null,
                ),
                $this->card(
                    'protocols', 'Prescriptions in effect', Prescription::query()->inEffect()->count(),
                    Prescription::query()->inEffect()->distinct()->count('patient_id').' patients on a protocol',
                    $this->user->can('viewPracticeAnalytics') ? route('compliance.analytics') : null,
                ),
            ],
            'charts' => [
                $this->chart('appointments', 'Appointments', 'appointments', fn (string $start, string $end) => Appointment::query()
                    ->where('start_time', '>=', $start)->where('start_time', '<', $end)
                    ->where('status', '!=', AppointmentStatus::Cancelled)
                    ->count()),
                $this->chart('patients', 'New patients', 'patients', fn (string $start, string $end) => Patient::withTrashed()
                    ->where('created_at', '>=', $start)->where('created_at', '<', $end)
                    ->count()),
            ],
        ];
    }

    /**
     * Counts of recent audit events, linking to the matching entries.
     *
     * @return array<string, mixed>|null
     */
    private function complianceSection(): ?array
    {
        if (! $this->user->can('viewAuditLogs')) {
            return null;
        }

        $period = ReportPeriod::of(
            Carbon::parse($this->today)->subDays(self::COMPLIANCE_DAYS - 1)->toDateString(),
            $this->today,
        );
        $recent = fn () => AuditLog::query()->where('created_at', '>=', $period->startsAt())->where('created_at', '<', $period->endsBefore());
        $link = fn (array $filters) => route('compliance.audit-logs.index', [...$filters, 'from' => $period->from, 'to' => $period->to]);

        return [
            'title' => 'Compliance: last '.self::COMPLIANCE_DAYS.' days',
            'cards' => [
                $this->card(
                    'phi', 'PHI access events',
                    $recent()->whereIn('event', AuditEvent::inCategory(AuditCategory::PhiAccess))->count(),
                    'Views, lists and searches of patient data',
                    $link(['category' => AuditCategory::PhiAccess->value]),
                ),
                $this->card(
                    'denied', 'Access denied', $recent()->where('event', AuditEvent::AccessDenied)->count(),
                    'Requests refused by role or permission',
                    $link(['category' => AuditCategory::Security->value]),
                ),
                $this->card(
                    'sign_in', 'Failed sign-ins',
                    $recent()->whereIn('event', self::FAILED_SIGN_IN)->count(),
                    'Wrong passwords, lockouts and 2FA failures',
                    $link(['category' => AuditCategory::Authentication->value]),
                ),
                $this->card(
                    'exports', 'Audit log exports', $recent()->where('event', AuditEvent::AuditLogExported)->count(),
                    'By anyone',
                    $link(['event' => AuditEvent::AuditLogExported->value]),
                ),
            ],
            'charts' => [
                $this->auditChart('phi', 'PHI access', AuditEvent::inCategory(AuditCategory::PhiAccess)),
                $this->auditChart('sign_in', 'Failed sign-ins', self::FAILED_SIGN_IN),
                $this->auditChart('denied', 'Access denied', [AuditEvent::AccessDenied]),
            ],
        ];
    }

    /**
     * Shortcuts to the main sections the user can open.
     *
     * @return array<int, array{key: string, label: string, description: string, href: string, download: bool}>
     */
    private function actions(): array
    {
        $user = $this->user;
        $from = Carbon::parse($this->today)->subDays(self::COMPLIANCE_DAYS - 1)->toDateString();

        return array_values(array_filter([
            $user->can('viewAny', Patient::class) ? $this->action('patients', 'Find a patient', 'Search by name or record number', route('patients.index')) : null,
            $user->can('create', Appointment::class) ? $this->action('book', 'Book an appointment', 'Schedule a visit', route('appointments.create')) : null,
            $user->can('viewAny', Appointment::class) ? $this->action('appointments', 'Appointments', 'The week ahead', route('appointments.index')) : null,
            $user->can('enterLabResults', LabReport::class) ? $this->action('lab_entry', 'Enter lab results', 'Record a new report', route('labs.create')) : null,
            $user->can('viewLabReports', LabReport::class) ? $this->action('labs', 'Lab results', $user->can('access-clinical') ? 'Your review queue' : 'All reports', route('labs.index')) : null,
            $user->can('access-patient-portal') && ! $user->can('viewAny', Patient::class) ? $this->action('protocol', 'My protocols', 'Tick off today\'s items', route('my-protocols.index')) : null,
            $user->can('access-patient-portal') && ! $user->can('viewAny', Patient::class) ? $this->action('results', 'My results', 'Your released lab reports', route('my-results.index')) : null,
            $user->can('access-patient-portal') && ! $user->can('viewAny', Patient::class) ? $this->action('appointments', 'My appointments', 'Upcoming visits', route('my-appointments.index')) : null,
            $user->can('viewPracticeAnalytics') ? $this->action('analytics', 'Practice analytics', 'Clinic-wide figures', route('compliance.analytics')) : null,
            $user->can('viewStaffActivity') ? $this->action('staff', 'Staff activity', 'Who did what, by count', route('compliance.staff-activity')) : null,
            $user->can('viewAuditLogs') ? $this->action('audit', 'Audit log', 'Search every recorded event', route('compliance.audit-logs.index')) : null,
            $user->can('exportAuditLogs') ? $this->action(
                'export', 'Export last '.self::COMPLIANCE_DAYS.' days', 'Audit log as CSV (recorded in the log)',
                route('compliance.audit-logs.export', ['format' => 'csv', 'from' => $from, 'to' => $this->today]),
                download: true,
            ) : null,
            $user->can('access-admin') ? $this->action('admin', 'Administration', 'Clinic settings', route('admin.dashboard')) : null,
        ]));
    }

    /**
     * Daily counts for the last TREND_DAYS days, oldest first. Each day is a
     * calendar day in the clinic's timezone, counted between its UTC bounds.
     *
     * @param  callable(string, string): int  $count  given a day's UTC start and end
     * @return array{key: string, title: string, unit: string, total: int, points: array<int, array{date: string, value: int}>}
     */
    private function chart(string $key, string $title, string $unit, callable $count): array
    {
        $today = Carbon::parse($this->today);
        $points = [];

        for ($back = self::TREND_DAYS - 1; $back >= 0; $back--) {
            $day = ReportPeriod::of($date = $today->copy()->subDays($back)->toDateString(), $date);
            $points[] = ['date' => $date, 'value' => $count($day->startsAt(), $day->endsBefore())];
        }

        return [
            'key' => $key,
            'title' => $title,
            'unit' => $unit,
            'total' => array_sum(array_column($points, 'value')),
            'points' => $points,
        ];
    }

    /**
     * @param  array<int, AuditEvent>  $events
     * @return array{key: string, title: string, unit: string, total: int, points: array<int, array{date: string, value: int}>}
     */
    private function auditChart(string $key, string $title, array $events): array
    {
        return $this->chart($key, $title, 'events', fn (string $start, string $end) => AuditLog::query()
            ->whereIn('event', $events)
            ->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->count());
    }

    /**
     * Today's appointments across the clinic.
     *
     * @return Builder<Appointment>
     */
    private function appointmentsToday(): Builder
    {
        [$start, $end] = $this->todayBounds();

        return Appointment::query()->where('start_time', '>=', $start)->where('start_time', '<', $end);
    }

    /**
     * Today in the clinic's timezone, as stored UTC bounds.
     *
     * @return array{0: string, 1: string}
     */
    private function todayBounds(): array
    {
        $day = ReportPeriod::of($this->today, $this->today);

        return [$day->startsAt(), $day->endsBefore()];
    }

    /**
     * @return array{key: string, label: string, value: int|string, detail: string, href: string|null}
     */
    private function card(string $key, string $label, int|string $value, string $detail, ?string $href): array
    {
        return compact('key', 'label', 'value', 'detail', 'href');
    }

    /**
     * @return array{key: string, label: string, description: string, href: string, download: bool}
     */
    private function action(string $key, string $label, string $description, string $href, bool $download = false): array
    {
        return compact('key', 'label', 'description', 'href', 'download');
    }
}
