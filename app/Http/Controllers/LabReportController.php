<?php

namespace App\Http\Controllers;

use App\Enums\AuditEvent;
use App\Enums\LabReportStatus;
use App\Enums\LabRequisitionStatus;
use App\Enums\UserRole;
use App\Http\Requests\Labs\AddLabResultsRequest;
use App\Http\Requests\Labs\CorrectLabResultRequest;
use App\Http\Requests\Labs\StoreLabReportRequest;
use App\Labs\LabAttachmentStore;
use App\Labs\LabPresenter;
use App\Labs\LabReportService;
use App\Labs\LabRequisitionPresenter;
use App\Models\LabReport;
use App\Models\LabRequisition;
use App\Models\LabResult;
use App\Models\Patient;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Staff entry, review and correction of lab results. Authorized on the routes
 * (role middleware plus LabReportPolicy); reads are audited here, writes by
 * the lab observers.
 */
class LabReportController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly LabReportService $labs,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['all', ...array_column(LabReportStatus::cases(), 'value')])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        // Clinicians start on their review queue; lab staff on everything.
        $status = $filters['status'] ?? ($this->isClinician($request->user()) ? LabReportStatus::PendingReview->value : 'all');

        $user = $this->user($request);
        $oldestFirst = $status === LabReportStatus::PendingReview->value;
        $scoped = fn () => LabReport::query()
            ->visibleTo($user)
            ->when($status !== 'all', fn (Builder $query) => $query->where('status', $status));

        // Paginated by patient, so all of a patient's reports are on one page.
        $groups = $scoped()
            ->selectRaw('patient_id, MIN(collected_at) as oldest_at, MAX(collected_at) as newest_at')
            ->groupBy('patient_id')
            ->when(
                $oldestFirst,
                fn (Builder $query) => $query->orderBy('oldest_at'),
                fn (Builder $query) => $query->orderByDesc('newest_at'),
            )
            ->orderBy('patient_id')
            ->paginate(15)
            ->withQueryString();

        $reports = $scoped()
            ->with(['patient:id,first_name,last_name,medical_record_number,deleted_at', 'enteredBy:id,name', 'labPartner:id,name'])
            ->withCount(['results' => fn (Builder $query) => $query->whereDoesntHave('successor')])
            ->whereIn('patient_id', $groups->pluck('patient_id'))
            ->orderBy('collected_at', $oldestFirst ? 'asc' : 'desc')
            ->get()
            ->groupBy('patient_id');

        $totalReports = $scoped()->count();

        $this->audit->record(AuditEvent::LabReportListed, metadata: [
            'status' => $status,
            'page' => $groups->currentPage(),
            'results' => $totalReports,
        ]);

        return Inertia::render('labs/Index', [
            'patients' => $groups->through(function (LabReport $group) use ($reports) {
                $patientReports = $reports->get($group->patient_id, collect());
                $patient = $patientReports->first()?->patient;

                return [
                    'patient' => [
                        'id' => $group->patient_id,
                        'full_name' => $patient?->full_name,
                        'medical_record_number' => $patient?->medical_record_number,
                    ],
                    'reports' => $patientReports->map(fn (LabReport $report) => LabPresenter::summary($report))->values()->all(),
                ];
            }),
            'total_reports' => $totalReports,
            'filters' => ['status' => $status],
            'statuses' => array_map(
                fn (LabReportStatus $status) => ['value' => $status->value, 'label' => $status->label()],
                LabReportStatus::cases(),
            ),
        ]);
    }

    public function create(Request $request): Response
    {
        $validated = $request->validate([
            'patient_id' => ['nullable', 'integer'],
            'patient_search' => ['nullable', 'string', 'max:100'],
            'requisition' => ['nullable', 'integer'],
        ]);

        $user = $this->user($request);
        $isPartnerLab = $user->hasRole(UserRole::LabStaff);
        $requisition = isset($validated['requisition'])
            ? LabRequisition::query()->visibleTo($user)->open()->with(['patient', 'labPartner'])->find((int) $validated['requisition'])
            : null;

        // Partner labs never search the patient list: they only see the
        // patients on requisitions sent to them.
        $patient = $requisition->patient
            ?? (! $isPartnerLab && isset($validated['patient_id']) ? Patient::query()->whereKey((int) $validated['patient_id'])->first() : null);
        $timezone = (string) config('clinic.timezone');

        return Inertia::render('labs/Create', [
            'patient' => $patient ? $this->patientOption($patient) : null,
            'patientOptions' => fn () => $isPartnerLab ? [] : $this->searchPatients($validated['patient_search'] ?? null),
            'requisition' => $requisition ? LabRequisitionPresenter::row($requisition) : null,
            'requisitions' => $isPartnerLab
                ? LabRequisition::query()->visibleTo($user)->where('status', LabRequisitionStatus::Ordered)->with(['patient', 'labPartner'])->oldest()->limit(100)->get()->map(fn (LabRequisition $r) => LabRequisitionPresenter::row($r))->all()
                : [],
            'requiresRequisition' => $isPartnerLab,
            'catalog' => LabPresenter::catalog(),
            'timezone' => $timezone,
            'now' => ['date' => Carbon::now($timezone)->format('Y-m-d'), 'time' => Carbon::now($timezone)->format('H:i')],
        ]);
    }

    public function store(StoreLabReportRequest $request): RedirectResponse
    {
        $report = $this->labs->create(
            Patient::query()->whereKey($request->integer('patient_id'))->firstOrFail(),
            $request->collectedAt(),
            $request->validated('lab_name'),
            $request->validated('notes'),
            $request->results(),
            $this->user($request),
            $request->file('attachment'),
            $request->requisition(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Lab report saved and sent for review.')]);

        return to_route('labs.show', $report);
    }

    public function show(Request $request, LabReport $labReport): Response
    {
        $this->audit->record(AuditEvent::LabReportViewed, auditable: $labReport);

        $user = $this->user($request);

        return Inertia::render('labs/Show', [
            'report' => LabPresenter::report($labReport),
            'catalog' => LabPresenter::catalog(),
            'can' => [
                'addResults' => $user->can('enterLabResults', $labReport),
                'correct' => $user->can('correctLabResults', $labReport),
                'release' => $user->can('releaseLabReport', $labReport),
                'viewPatient' => $user->can('view', $labReport->patient),
            ],
        ]);
    }

    /**
     * Download the lab's original PDF. Authorized on the route; audited
     * here, by report id only.
     */
    public function attachment(LabReport $labReport, LabAttachmentStore $attachments): HttpResponse
    {
        abort_unless($labReport->hasAttachment(), 404);

        $response = $attachments->download($labReport);

        $this->audit->record(AuditEvent::LabReportAttachmentDownloaded, auditable: $labReport, metadata: [
            'patient_id' => $labReport->patient_id,
        ]);

        return $response;
    }

    public function addResults(AddLabResultsRequest $request, LabReport $labReport): RedirectResponse
    {
        $this->labs->addResults($labReport, $request->results(), $this->user($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Results added.')]);

        return to_route('labs.show', $labReport);
    }

    public function correct(CorrectLabResultRequest $request, LabResult $labResult): RedirectResponse
    {
        Gate::authorize('correctLabResults', $labResult->report);

        $this->labs->correct($labResult, $request->correction(), $request->reason(), $this->user($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Correction recorded.')]);

        return to_route('labs.show', $labResult->lab_report_id);
    }

    public function release(Request $request, LabReport $labReport): RedirectResponse
    {
        $this->labs->release($labReport, $this->user($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Report released to the patient.')]);

        return to_route('labs.show', $labReport);
    }

    /**
     * Patients matching a search while entering a report, audited like any
     * other patient search. Lab staff see names and record numbers only.
     *
     * @return array<int, array{id: int, full_name: string, medical_record_number: string|null}>
     */
    private function searchPatients(?string $term): array
    {
        $term = trim((string) $term);

        if (mb_strlen($term) < 2) {
            return [];
        }

        $patients = Patient::query()->search($term)->orderBy('last_name')->orderBy('first_name')->limit(10)->get();

        $this->audit->record(AuditEvent::PatientSearched, metadata: [
            'context' => 'lab_entry',
            'search' => $term,
            'results' => $patients->count(),
        ]);

        return $patients->map(fn (Patient $patient) => $this->patientOption($patient))->all();
    }

    /**
     * @return array{id: int, full_name: string, medical_record_number: string|null}
     */
    private function patientOption(Patient $patient): array
    {
        return [
            'id' => $patient->id,
            'full_name' => $patient->full_name,
            'medical_record_number' => $patient->medical_record_number,
        ];
    }

    private function isClinician(?User $user): bool
    {
        return (bool) $user?->hasAnyRole(UserRole::Doctor, UserRole::Practitioner);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
