<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Mail\InterviewInvitationMail;
use App\Models\User;
use App\Support\FinanceHrTenant;
use App\Support\HrEmployeeProvisioner;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AdminHrOperationsController extends Controller
{
    private function tenantDealerId(Request $request): ?int
    {
        $user = $request->user();

        return match (FinanceHrTenant::mode($user)) {
            FinanceHrTenant::MODE_ALL, FinanceHrTenant::MODE_PLATFORM => null,
            FinanceHrTenant::MODE_DEALER => FinanceHrTenant::dealerIdOrAbort($user),
        };
    }

    private function scopeByTenant(Builder $query, Request $request): void
    {
        $user = $request->user();
        match (FinanceHrTenant::mode($user)) {
            FinanceHrTenant::MODE_ALL => null,
            FinanceHrTenant::MODE_PLATFORM => $query->whereNull('dealer_id'),
            FinanceHrTenant::MODE_DEALER => $query->where('dealer_id', FinanceHrTenant::dealerIdOrAbort($user)),
        };
    }

    public function indexDesignations(Request $request): JsonResponse
    {
        $query = DB::table('designations')->orderBy('name');
        $this->scopeByTenant($query, $request);

        return response()->json(['data' => $query->paginate((int) $request->query('per_page', 50))]);
    }

    public function storeDesignation(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:3000'],
        ]);

        $dealerId = $this->tenantDealerId($request);

        $id = DB::table('designations')->insertGetId([
            'dealer_id' => $dealerId,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'message' => 'Designation created.',
            'data' => DB::table('designations')->where('id', $id)->first(),
        ], 201);
    }

    public function updateDesignation(Request $request, int $designationId): JsonResponse
    {
        $row = DB::table('designations')->where('id', $designationId);
        $this->scopeByTenant($row, $request);
        $designation = $row->first();
        abort_if($designation === null, 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:3000'],
        ]);

        DB::table('designations')->where('id', $designation->id)->update([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'updated_at' => now(),
        ]);

        return response()->json([
            'message' => 'Designation updated.',
            'data' => DB::table('designations')->where('id', $designation->id)->first(),
        ]);
    }

    public function deleteDesignation(Request $request, int $designationId): JsonResponse
    {
        $row = DB::table('designations')->where('id', $designationId);
        $this->scopeByTenant($row, $request);
        $designation = $row->first();
        abort_if($designation === null, 404);
        DB::table('designations')->where('id', $designation->id)->delete();

        return response()->json(['message' => 'Designation deleted.']);
    }

    public function indexSalaryAdvances(Request $request): JsonResponse
    {
        $query = DB::table('salary_advances')
            ->select('salary_advances.*', 'users.name as employee_name')
            ->leftJoin('employees', 'employees.id', '=', 'salary_advances.employee_id')
            ->leftJoin('users', 'users.id', '=', 'employees.user_id')
            ->orderByDesc('salary_advances.created_at');
        $this->scopeByTenant($query, $request);

        return response()->json(['data' => $query->paginate((int) $request->query('per_page', 25))]);
    }

    public function storeSalaryAdvance(Request $request): JsonResponse
    {
        $data = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'amount' => ['required', 'numeric', 'min:1'],
            'requested_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);

        FinanceHrTenant::resolveEmployee($request->user(), (int) $data['employee_id']);

        $dealerId = $this->tenantDealerId($request);
        $id = DB::table('salary_advances')->insertGetId([
            'dealer_id' => $dealerId,
            'employee_id' => (int) $data['employee_id'],
            'amount' => $data['amount'],
            'requested_on' => $data['requested_on'] ?? now()->toDateString(),
            'status' => 'pending',
            'notes' => $data['notes'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'message' => 'Salary advance request created.',
            'data' => DB::table('salary_advances')->where('id', $id)->first(),
        ], 201);
    }

    public function updateSalaryAdvance(Request $request, int $advanceId): JsonResponse
    {
        $row = DB::table('salary_advances')->where('id', $advanceId);
        $this->scopeByTenant($row, $request);
        $advance = $row->first();
        abort_if($advance === null, 404);

        $data = $request->validate([
            'status' => ['required', Rule::in(['pending', 'approved', 'rejected'])],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);

        DB::table('salary_advances')->where('id', $advance->id)->update([
            'status' => $data['status'],
            'notes' => $data['notes'] ?? $advance->notes,
            'approved_by_user_id' => $data['status'] === 'approved' ? $request->user()?->id : null,
            'updated_at' => now(),
        ]);

        return response()->json([
            'message' => 'Salary advance updated.',
            'data' => DB::table('salary_advances')->where('id', $advance->id)->first(),
        ]);
    }

    public function indexAnnouncements(Request $request): JsonResponse
    {
        $query = DB::table('hr_announcements')->orderByDesc('published_at')->orderByDesc('created_at');
        $this->scopeByTenant($query, $request);

        return response()->json(['data' => $query->paginate((int) $request->query('per_page', 20))]);
    }

    public function storeAnnouncement(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:10000'],
            'published_at' => ['nullable', 'date'],
        ]);

        $id = DB::table('hr_announcements')->insertGetId([
            'dealer_id' => $this->tenantDealerId($request),
            'title' => $data['title'],
            'body' => $data['body'],
            'published_at' => $data['published_at'] ?? now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'message' => 'Announcement published.',
            'data' => DB::table('hr_announcements')->where('id', $id)->first(),
        ], 201);
    }

    public function updateAnnouncement(Request $request, int $announcementId): JsonResponse
    {
        $row = DB::table('hr_announcements')->where('id', $announcementId);
        $this->scopeByTenant($row, $request);
        $announcement = $row->first();
        abort_if($announcement === null, 404);

        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:255'],
            'body' => ['sometimes', 'string', 'max:10000'],
            'published_at' => ['sometimes', 'nullable', 'date'],
        ]);

        DB::table('hr_announcements')->where('id', $announcement->id)->update([
            'title' => $data['title'] ?? $announcement->title,
            'body' => $data['body'] ?? $announcement->body,
            'published_at' => array_key_exists('published_at', $data) ? $data['published_at'] : $announcement->published_at,
            'updated_at' => now(),
        ]);

        return response()->json([
            'message' => 'Announcement updated.',
            'data' => DB::table('hr_announcements')->where('id', $announcement->id)->first(),
        ]);
    }

    public function deleteAnnouncement(Request $request, int $announcementId): JsonResponse
    {
        $row = DB::table('hr_announcements')->where('id', $announcementId);
        $this->scopeByTenant($row, $request);
        $announcement = $row->first();
        abort_if($announcement === null, 404);
        DB::table('hr_announcements')->where('id', $announcement->id)->delete();

        return response()->json(['message' => 'Announcement deleted.']);
    }

    public function indexRecruitmentOpenings(Request $request): JsonResponse
    {
        $query = DB::table('recruitment_openings')->orderByDesc('created_at');
        $this->scopeByTenant($query, $request);

        return response()->json(['data' => $query->paginate((int) $request->query('per_page', 25))]);
    }

    public function storeRecruitmentOpening(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'designation_id' => ['nullable', 'integer', 'exists:designations,id'],
            'description' => ['nullable', 'string', 'max:10000'],
            'deadline' => ['nullable', 'date'],
        ]);

        if (isset($data['department_id'])) {
            FinanceHrTenant::resolveDepartment($request->user(), (int) $data['department_id']);
        }

        $id = DB::table('recruitment_openings')->insertGetId([
            'dealer_id' => $this->tenantDealerId($request),
            'title' => $data['title'],
            'department_id' => $data['department_id'] ?? null,
            'designation_id' => $data['designation_id'] ?? null,
            'description' => $data['description'] ?? null,
            'deadline' => $data['deadline'] ?? null,
            'status' => 'open',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'message' => 'Recruitment opening created.',
            'data' => DB::table('recruitment_openings')->where('id', $id)->first(),
        ], 201);
    }

    public function updateRecruitmentOpening(Request $request, int $openingId): JsonResponse
    {
        $row = DB::table('recruitment_openings')->where('id', $openingId);
        $this->scopeByTenant($row, $request);
        $opening = $row->first();
        abort_if($opening === null, 404);

        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:255'],
            'department_id' => ['sometimes', 'nullable', 'integer', 'exists:departments,id'],
            'designation_id' => ['sometimes', 'nullable', 'integer', 'exists:designations,id'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'deadline' => ['sometimes', 'nullable', 'date'],
            'status' => ['sometimes', Rule::in(['open', 'paused', 'closed'])],
        ]);

        if (array_key_exists('department_id', $data) && $data['department_id'] !== null) {
            FinanceHrTenant::resolveDepartment($request->user(), (int) $data['department_id']);
        }

        DB::table('recruitment_openings')->where('id', $opening->id)->update([
            'title' => $data['title'] ?? $opening->title,
            'department_id' => array_key_exists('department_id', $data) ? $data['department_id'] : $opening->department_id,
            'designation_id' => array_key_exists('designation_id', $data) ? $data['designation_id'] : $opening->designation_id,
            'description' => array_key_exists('description', $data) ? $data['description'] : $opening->description,
            'deadline' => array_key_exists('deadline', $data) ? $data['deadline'] : $opening->deadline,
            'status' => $data['status'] ?? $opening->status,
            'updated_at' => now(),
        ]);

        return response()->json([
            'message' => 'Recruitment opening updated.',
            'data' => DB::table('recruitment_openings')->where('id', $opening->id)->first(),
        ]);
    }

    public function indexInterviewSchedules(Request $request): JsonResponse
    {
        $query = DB::table('interview_schedules')->orderByDesc('scheduled_at');
        $this->scopeByTenant($query, $request);

        return response()->json(['data' => $query->paginate((int) $request->query('per_page', 25))]);
    }

    public function storeInterviewSchedule(Request $request): JsonResponse
    {
        $data = $request->validate([
            'recruitment_opening_id' => ['nullable', 'integer', 'exists:recruitment_openings,id'],
            'candidate_name' => ['required', 'string', 'max:255'],
            'candidate_email' => ['nullable', 'email', 'max:255'],
            'scheduled_at' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $id = DB::table('interview_schedules')->insertGetId([
            'dealer_id' => $this->tenantDealerId($request),
            'recruitment_opening_id' => $data['recruitment_opening_id'] ?? null,
            'candidate_name' => $data['candidate_name'],
            'candidate_email' => $data['candidate_email'] ?? null,
            'scheduled_at' => $data['scheduled_at'],
            'status' => 'scheduled',
            'notes' => $data['notes'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'message' => 'Interview scheduled.',
            'data' => DB::table('interview_schedules')->where('id', $id)->first(),
        ], 201);
    }

    public function updateInterviewSchedule(Request $request, int $interviewId): JsonResponse
    {
        $row = DB::table('interview_schedules')->where('id', $interviewId);
        $this->scopeByTenant($row, $request);
        $item = $row->first();
        abort_if($item === null, 404);

        $data = $request->validate([
            'candidate_name' => ['sometimes', 'string', 'max:255'],
            'candidate_email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'scheduled_at' => ['sometimes', 'date'],
            'status' => ['sometimes', Rule::in(['scheduled', 'completed', 'cancelled'])],
            'outcome' => ['sometimes', 'nullable', Rule::in(['selected', 'rejected', 'maybe'])],
            'linked_user_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:3000'],
        ]);

        DB::table('interview_schedules')->where('id', $item->id)->update([
            'candidate_name' => $data['candidate_name'] ?? $item->candidate_name,
            'candidate_email' => array_key_exists('candidate_email', $data) ? $data['candidate_email'] : ($item->candidate_email ?? null),
            'scheduled_at' => $data['scheduled_at'] ?? $item->scheduled_at,
            'status' => $data['status'] ?? $item->status,
            'outcome' => array_key_exists('outcome', $data) ? $data['outcome'] : ($item->outcome ?? null),
            'linked_user_id' => array_key_exists('linked_user_id', $data) ? $data['linked_user_id'] : ($item->linked_user_id ?? null),
            'notes' => array_key_exists('notes', $data) ? $data['notes'] : $item->notes,
            'updated_at' => now(),
        ]);

        return response()->json([
            'message' => 'Interview updated.',
            'data' => DB::table('interview_schedules')->where('id', $item->id)->first(),
        ]);
    }

    public function hireFromInterview(Request $request, int $interviewId): JsonResponse
    {
        $row = DB::table('interview_schedules')->where('id', $interviewId);
        $this->scopeByTenant($row, $request);
        $interview = $row->first();
        abort_if($interview === null, 404);

        if (($interview->converted_employee_id ?? null) !== null) {
            throw ValidationException::withMessages([
                'interview_id' => ['This interview was already converted to an employee.'],
            ]);
        }

        if (($interview->status ?? '') !== 'completed') {
            throw ValidationException::withMessages([
                'interview_id' => ['Mark the interview as completed before hiring.'],
            ]);
        }

        if (($interview->outcome ?? null) !== 'selected') {
            throw ValidationException::withMessages([
                'interview_id' => ['Set interview outcome to Selected before hiring.'],
            ]);
        }

        $actor = $request->user();

        if (FinanceHrTenant::mode($actor) === FinanceHrTenant::MODE_DEALER && ! $request->filled('user_id')) {
            $data = $request->validate(array_merge([
                'password' => ['required', 'confirmed', Password::defaults()],
                'name' => ['sometimes', 'string', 'max:255'],
                'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            ], HrEmployeeProvisioner::employmentFieldRules($actor)));

            $name = trim((string) ($request->input('name') ?: ($interview->candidate_name ?? '')));
            $email = strtolower(trim((string) ($request->input('email') ?: ($interview->candidate_email ?? ''))));

            if ($name === '') {
                throw ValidationException::withMessages([
                    'name' => ['Provide the hire name or ensure candidate_name is set on the interview.'],
                ]);
            }

            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages([
                    'email' => ['Provide a valid hire email or ensure candidate_email is set on the interview.'],
                ]);
            }

            if (User::query()->where('email', $email)->exists()) {
                throw ValidationException::withMessages([
                    'email' => ['This email is already registered. Pass user_id to link an existing account instead.'],
                ]);
            }

            $employmentPayload = HrEmployeeProvisioner::employmentPayloadOnly($data);
            $employee = HrEmployeeProvisioner::createEmploymentWithNewUser(
                $actor,
                $name,
                $email,
                $data['password'],
                $employmentPayload,
            );
        } else {
            $data = $request->validate(HrEmployeeProvisioner::validationRules($actor));
            $employee = HrEmployeeProvisioner::createEmployment($actor, $data);
        }

        DB::table('interview_schedules')->where('id', $interview->id)->update([
            'linked_user_id' => (int) $employee->user_id,
            'converted_employee_id' => $employee->id,
            'outcome' => 'selected',
            'updated_at' => now(),
        ]);

        $employee->refresh();

        DB::table('employee_lifecycle_events')->insert([
            'dealer_id' => $employee->dealer_id,
            'employee_id' => $employee->id,
            'event_type' => 'onboarding',
            'event_date' => now()->toDateString(),
            'notes' => 'Auto-logged: hired from interview #'.$interview->id.' ('.$interview->candidate_name.').',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'message' => 'Employee created from interview.',
            'data' => [
                'interview' => DB::table('interview_schedules')->where('id', $interview->id)->first(),
                'employee_id' => $employee->id,
            ],
        ], 201);
    }

    public function sendInterviewInvite(Request $request, int $interviewId): JsonResponse
    {
        $row = DB::table('interview_schedules')->where('id', $interviewId);
        $this->scopeByTenant($row, $request);
        $interview = $row->first();
        abort_if($interview === null, 404);

        $email = trim((string) ($interview->candidate_email ?? ''));
        if ($email === '') {
            throw ValidationException::withMessages([
                'candidate_email' => ['Save a candidate email on this interview before sending an invite.'],
            ]);
        }

        $cooldown = (int) config('hr.interview_invite_cooldown_seconds', 300);
        $lastSentRaw = $interview->invite_last_sent_at ?? null;
        if ($cooldown > 0 && $lastSentRaw !== null && $lastSentRaw !== '') {
            $nextAllowed = Carbon::parse((string) $lastSentRaw)->addSeconds($cooldown);
            if ($nextAllowed->isFuture()) {
                throw ValidationException::withMessages([
                    'invite' => ['An invite was sent recently. You can send again '.$nextAllowed->diffForHumans().'.'],
                ]);
            }
        }

        $base = rtrim((string) config('app.frontend_url'), '/');
        $registerUrl = $base.'/register?email='.rawurlencode($email);

        try {
            Mail::to($email)->send(new InterviewInvitationMail(
                candidateName: (string) $interview->candidate_name,
                registerUrl: $registerUrl,
                scheduledAt: $interview->scheduled_at ? (string) $interview->scheduled_at : null,
            ));
        } catch (\Throwable $e) {
            report($e);
            throw ValidationException::withMessages([
                'mail' => ['Could not queue or send email. Check MAIL_*, QUEUE_CONNECTION, and logs.'],
            ]);
        }

        DB::table('interview_schedules')->where('id', $interview->id)->update([
            'invite_last_sent_at' => now(),
            'updated_at' => now(),
        ]);

        Log::info('hr.interview_invite_queued', [
            'interview_id' => $interview->id,
            'actor_id' => $request->user()?->id,
            'candidate_email_hash' => hash('sha256', strtolower($email)),
        ]);

        return response()->json([
            'message' => 'Invitation email queued for delivery.',
            'data' => DB::table('interview_schedules')->where('id', $interview->id)->first(),
        ]);
    }

    public function deleteInterviewSchedule(Request $request, int $interviewId): JsonResponse
    {
        $row = DB::table('interview_schedules')->where('id', $interviewId);
        $this->scopeByTenant($row, $request);
        $item = $row->first();
        abort_if($item === null, 404);
        DB::table('interview_schedules')->where('id', $item->id)->delete();

        return response()->json(['message' => 'Interview deleted.']);
    }

    public function indexLifecycleEvents(Request $request): JsonResponse
    {
        $query = DB::table('employee_lifecycle_events')
            ->select('employee_lifecycle_events.*', 'users.name as employee_name')
            ->leftJoin('employees', 'employees.id', '=', 'employee_lifecycle_events.employee_id')
            ->leftJoin('users', 'users.id', '=', 'employees.user_id')
            ->orderByDesc('event_date');
        $this->scopeByTenant($query, $request);

        return response()->json(['data' => $query->paginate((int) $request->query('per_page', 25))]);
    }

    public function storeLifecycleEvent(Request $request): JsonResponse
    {
        $data = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'event_type' => ['required', Rule::in(['onboarding', 'offboarding'])],
            'event_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);
        FinanceHrTenant::resolveEmployee($request->user(), (int) $data['employee_id']);

        $id = DB::table('employee_lifecycle_events')->insertGetId([
            'dealer_id' => $this->tenantDealerId($request),
            'employee_id' => $data['employee_id'],
            'event_type' => $data['event_type'],
            'event_date' => $data['event_date'],
            'notes' => $data['notes'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'message' => 'Lifecycle event saved.',
            'data' => DB::table('employee_lifecycle_events')->where('id', $id)->first(),
        ], 201);
    }

    public function deleteLifecycleEvent(Request $request, int $eventId): JsonResponse
    {
        $row = DB::table('employee_lifecycle_events')->where('id', $eventId);
        $this->scopeByTenant($row, $request);
        $item = $row->first();
        abort_if($item === null, 404);
        DB::table('employee_lifecycle_events')->where('id', $item->id)->delete();

        return response()->json(['message' => 'Lifecycle event deleted.']);
    }

    public function indexPerformanceReviews(Request $request): JsonResponse
    {
        $query = DB::table('performance_reviews')
            ->select('performance_reviews.*', 'users.name as employee_name')
            ->leftJoin('employees', 'employees.id', '=', 'performance_reviews.employee_id')
            ->leftJoin('users', 'users.id', '=', 'employees.user_id')
            ->orderByDesc('review_date');
        $this->scopeByTenant($query, $request);

        return response()->json(['data' => $query->paginate((int) $request->query('per_page', 25))]);
    }

    public function storePerformanceReview(Request $request): JsonResponse
    {
        $data = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'review_date' => ['required', 'date'],
            'rating' => ['nullable', 'numeric', 'between:0,5'],
            'summary' => ['nullable', 'string', 'max:5000'],
            'goals' => ['nullable', 'string', 'max:5000'],
        ]);
        FinanceHrTenant::resolveEmployee($request->user(), (int) $data['employee_id']);

        $id = DB::table('performance_reviews')->insertGetId([
            'dealer_id' => $this->tenantDealerId($request),
            'employee_id' => $data['employee_id'],
            'review_date' => $data['review_date'],
            'rating' => $data['rating'] ?? null,
            'summary' => $data['summary'] ?? null,
            'goals' => $data['goals'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'message' => 'Performance review recorded.',
            'data' => DB::table('performance_reviews')->where('id', $id)->first(),
        ], 201);
    }

    public function deletePerformanceReview(Request $request, int $reviewId): JsonResponse
    {
        $row = DB::table('performance_reviews')->where('id', $reviewId);
        $this->scopeByTenant($row, $request);
        $item = $row->first();
        abort_if($item === null, 404);
        DB::table('performance_reviews')->where('id', $item->id)->delete();

        return response()->json(['message' => 'Performance review deleted.']);
    }

    public function indexTrainingRecords(Request $request): JsonResponse
    {
        $query = DB::table('training_records')
            ->select('training_records.*', 'users.name as employee_name')
            ->leftJoin('employees', 'employees.id', '=', 'training_records.employee_id')
            ->leftJoin('users', 'users.id', '=', 'employees.user_id')
            ->orderByDesc('completed_on')
            ->orderByDesc('training_records.created_at');
        $this->scopeByTenant($query, $request);

        return response()->json(['data' => $query->paginate((int) $request->query('per_page', 25))]);
    }

    public function storeTrainingRecord(Request $request): JsonResponse
    {
        $data = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'title' => ['required', 'string', 'max:255'],
            'completed_on' => ['nullable', 'date'],
            'provider' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);
        FinanceHrTenant::resolveEmployee($request->user(), (int) $data['employee_id']);

        $id = DB::table('training_records')->insertGetId([
            'dealer_id' => $this->tenantDealerId($request),
            'employee_id' => $data['employee_id'],
            'title' => $data['title'],
            'completed_on' => $data['completed_on'] ?? null,
            'provider' => $data['provider'] ?? null,
            'notes' => $data['notes'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'message' => 'Training record added.',
            'data' => DB::table('training_records')->where('id', $id)->first(),
        ], 201);
    }

    public function deleteTrainingRecord(Request $request, int $trainingId): JsonResponse
    {
        $row = DB::table('training_records')->where('id', $trainingId);
        $this->scopeByTenant($row, $request);
        $item = $row->first();
        abort_if($item === null, 404);
        DB::table('training_records')->where('id', $item->id)->delete();

        return response()->json(['message' => 'Training record deleted.']);
    }

    public function indexBenefits(Request $request): JsonResponse
    {
        $query = DB::table('employee_benefits')
            ->select('employee_benefits.*', 'users.name as employee_name')
            ->leftJoin('employees', 'employees.id', '=', 'employee_benefits.employee_id')
            ->leftJoin('users', 'users.id', '=', 'employees.user_id')
            ->orderByDesc('employee_benefits.created_at');
        $this->scopeByTenant($query, $request);

        return response()->json(['data' => $query->paginate((int) $request->query('per_page', 25))]);
    }

    public function storeBenefit(Request $request): JsonResponse
    {
        $data = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'benefit_type' => ['required', 'string', 'max:64'],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'effective_from' => ['nullable', 'date'],
            'effective_to' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);
        FinanceHrTenant::resolveEmployee($request->user(), (int) $data['employee_id']);

        $id = DB::table('employee_benefits')->insertGetId([
            'dealer_id' => $this->tenantDealerId($request),
            'employee_id' => $data['employee_id'],
            'benefit_type' => $data['benefit_type'],
            'amount' => $data['amount'] ?? null,
            'effective_from' => $data['effective_from'] ?? null,
            'effective_to' => $data['effective_to'] ?? null,
            'notes' => $data['notes'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'message' => 'Benefit assigned.',
            'data' => DB::table('employee_benefits')->where('id', $id)->first(),
        ], 201);
    }

    public function deleteBenefit(Request $request, int $benefitId): JsonResponse
    {
        $row = DB::table('employee_benefits')->where('id', $benefitId);
        $this->scopeByTenant($row, $request);
        $item = $row->first();
        abort_if($item === null, 404);
        DB::table('employee_benefits')->where('id', $item->id)->delete();

        return response()->json(['message' => 'Benefit deleted.']);
    }

    public function deleteRecruitmentOpening(Request $request, int $openingId): JsonResponse
    {
        $row = DB::table('recruitment_openings')->where('id', $openingId);
        $this->scopeByTenant($row, $request);
        $item = $row->first();
        abort_if($item === null, 404);
        DB::table('recruitment_openings')->where('id', $item->id)->delete();

        return response()->json(['message' => 'Recruitment opening deleted.']);
    }
}
