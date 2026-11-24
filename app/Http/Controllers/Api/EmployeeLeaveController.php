<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EmployeeLeaveMaster;
use App\Models\EmployeeAttendance;
use App\Models\EmployeeLeaveLedger;
use App\Services\EmployeeLeaveLedgerService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use App\Services\FirebaseNotificationService;
use App\Models\SiteAssignEmployee;
use App\Models\EmployeeMaster;


class EmployeeLeaveController extends Controller
{
    // Safety cap for one leave request (from_date .. to_date)
    private const MAX_LEAVE_DAYS = 60;

    // GET /api/employee/leaves?employee_id=1&from=2026-03-01&to=2026-03-31
    public function index(Request $request)
    {
        $q = EmployeeLeaveMaster::query()
            ->where('isDelete', 0)
            ->where('iStatus', 1);

        if ($request->filled('employee_id')) {
            $q->where('employee_id', $request->employee_id);
        }

        if ($request->filled('from')) {
            $q->whereDate('leave_date', '>=', $request->from);
        }

        if ($request->filled('to')) {
            $q->whereDate('leave_date', '<=', $request->to);
        }

        $data = $q->orderBy('leave_date', 'desc')->get();

        return response()->json(['success' => true, 'data' => $data]);
    }

    // POST /api/employee/leaves
    // body: { employee_id, from_date, to_date, leave_type(F/H; A = full-day alias), comment, site_id }
    // old body with only leave_date still works (single day).
    // One row is created in employee_leave_master for every date from from_date to to_date.
    public function store(Request $request, FirebaseNotificationService $firebase)
    {
        try {
            $request->validate([
                'employee_id' => 'required|exists:employee_master,employee_id',
                'from_date'   => 'required_without:leave_date|nullable|date',
                'to_date'     => 'nullable|date',
                'leave_date'  => 'required_without:from_date|nullable|date',
                'leave_type'  => 'required|in:A,H,F',
                'comment'     => 'required|string',
                'site_id'     => 'required|integer|exists:construction_site_master,site_id',
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors'  => $e->errors()
            ], 422);
        }

        [$fromDate, $toDate, $rangeError] = $this->resolveDateRange($request);
        if ($rangeError) {
            return response()->json(['success' => false, 'message' => $rangeError], 422);
        }

        $dates = $this->datesBetween($fromDate, $toDate);
        $employeeId = (int) $request->employee_id;
        $siteId = (int) $request->site_id;
        $leaveType = $this->normalizeLeaveType((string) $request->leave_type);

        return DB::transaction(function () use ($employeeId, $dates, $fromDate, $toDate, $siteId, $request, $leaveType, $firebase) {
            $assigned = SiteAssignEmployee::where('site_emp_id', $employeeId)
                ->where('site_id', $siteId)
                ->where('iStatus', 1)
                ->where('isDelete', 0)
                ->exists();

            if (!$assigned) {
                return response()->json([
                    'success' => false,
                    'message' => 'Please select a site assigned to this employee.',
                ], 422);
            }

            $alreadyDates = $this->existingLeaveDates($employeeId, $fromDate, $toDate);

            if (!empty($alreadyDates)) {
                return response()->json([
                    'success' => false,
                    'message' => count($dates) === 1
                        ? 'Leave already exists for this date.'
                        : 'Leave already exists for date(s): ' . implode(', ', array_map(fn ($d) => Carbon::parse($d)->format('d-m-Y'), $alreadyDates)),
                    'existing_dates' => $alreadyDates,
                ], 409);
            }

            $managers = $this->siteManagers($siteId);

            if ($managers->isEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No active site manager found for the selected site.',
                ], 422);
            }

            // one row per day - each row works exactly like a single-day leave
            $leaves = collect();
            foreach ($dates as $date) {
                $leaves->push(EmployeeLeaveMaster::create([
                    'employee_id' => $employeeId,
                    'site_id'     => $siteId,
                    'leave_date'  => $date,
                    'leave_type'  => $leaveType,
                    'comment'     => $request->comment,
                    'status'      => 'pending',
                    'iStatus'     => 1,
                    'isDelete'    => 0,
                    'created_at'  => now(),
                    'updated_at'  => now(),
                ]));
            }

            $first = $leaves->first();
            $leaveIds = $leaves->pluck('emp_leave_id')->all();
            $employee = EmployeeMaster::find($employeeId);

            $periodText = count($dates) === 1
                ? Carbon::parse($fromDate)->format('d-m-Y')
                : Carbon::parse($fromDate)->format('d-m-Y') . ' to ' . Carbon::parse($toDate)->format('d-m-Y') . ' (' . count($dates) . ' days)';

            $title = 'New Leave Request';
            $message = ($employee->employee_name ?? 'Employee') . ' added leave request for ' . $periodText . '.';

            // one notification per manager for the whole request (not one per day)
            foreach ($managers as $manager) {
                DB::table('employee_notifications')->insert([
                    'employee_id' => $manager->employee_id,
                    'sender_employee_id' => $employeeId,
                    'type' => 'leave_request',
                    'title' => $title,
                    'message' => $message,
                    'reference_table' => 'employee_leave_master',
                    'reference_id' => $first->emp_leave_id,
                    'payload' => json_encode([
                        'emp_leave_id'  => $first->emp_leave_id,
                        'emp_leave_ids' => $leaveIds,
                        'from_date'     => $fromDate,
                        'to_date'       => $toDate,
                        'site_id'       => $siteId,
                    ]),
                    'is_read' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $tokens = $managers->pluck('device_token')->filter()->unique()->values()->all();

            DB::afterCommit(function () use ($firebase, $tokens, $title, $message, $first, $leaveIds, $fromDate, $toDate, $siteId) {
                $firebase->sendToTokens($tokens, $title, $message, [
                    'type' => 'leave_request',
                    'emp_leave_id' => $first->emp_leave_id,
                    'emp_leave_ids' => implode(',', $leaveIds),
                    'from_date' => $fromDate,
                    'to_date' => $toDate,
                    'site_id' => $siteId,
                    'screen' => 'manager_leave_approval',
                ]);
            });

            return response()->json([
                'success' => true,
                'message' => 'Leave request sent to site manager for approval.',
                'data'    => $first,               // same as before (first day row)
                'leaves'  => $leaves->values(),    // all created day rows
                'from_date'   => $fromDate,
                'to_date'     => $toDate,
                'total_days'  => count($dates),
                'total_units' => $this->unitsFor($leaveType) * count($dates),
                'notification' => [
                    'manager_count' => $managers->count(),
                    'push_token_count' => count($tokens),
                ],
            ], 201);
        });
    }

    private function siteManagers(int $siteId)
    {
        return EmployeeMaster::query()
            ->join('site_assign_employees', 'site_assign_employees.site_emp_id', '=', 'employee_master.employee_id')
            ->where('site_assign_employees.site_id', $siteId)
            ->where('site_assign_employees.is_site_manager', 1)
            ->where('site_assign_employees.iStatus', 1)
            ->where('site_assign_employees.isDelete', 0)
            ->where('employee_master.iStatus', 1)
            ->where('employee_master.isDelete', 0)
            ->get(['employee_master.employee_id', 'employee_master.employee_name', 'employee_master.device_token']);
    }


    // GET /api/employee/leaves/{id}
    public function show(Request $request)
    {
        $id = $request->emp_leave_id;
        $leave = EmployeeLeaveMaster::where('emp_leave_id', $id)
            ->where('isDelete', 0)
            ->first();

        if (!$leave) {
            return response()->json(['success' => false, 'message' => 'Leave not found'], 404);
        }

        return response()->json(['success' => true, 'data' => $leave]);
    }

    // POST /api/employee/leaves/update
    // body: { emp_leave_id, leave_date  OR  from_date + to_date, leave_type, comment, site_id(optional) }
    // - leave_date only      : same as before (moves this row to the new date)
    // - from_date + to_date  : this row moves to from_date, a new row is added for every other date
    public function update(Request $request)
    {
        try {
            $request->validate([
                'leave_date' => 'required_without:from_date|nullable|date',
                'from_date'  => 'required_without:leave_date|nullable|date',
                'to_date'    => 'nullable|date',
                'leave_type' => 'required|in:A,H,F',
                'comment'    => 'required|string',
                'site_id'    => 'nullable|integer',
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors'  => $e->errors()
            ], 422);
        }

        $id = $request->emp_leave_id;
        $leave = EmployeeLeaveMaster::where('emp_leave_id', $id)
            ->where('isDelete', 0)
            ->first();

        if (!$leave) {
            return response()->json(['success' => false, 'message' => 'Leave not found'], 404);
        }

        [$fromDate, $toDate, $rangeError] = $this->resolveDateRange($request);
        if ($rangeError) {
            return response()->json(['success' => false, 'message' => $rangeError], 422);
        }

        $dates = $this->datesBetween($fromDate, $toDate);
        $newDate = $dates[0];
        $extraDates = array_slice($dates, 1);
        $leaveType = $this->normalizeLeaveType((string) $request->leave_type);
        $siteId = $request->filled('site_id') ? (int) $request->site_id : 0;

        // dates already used by another leave of this employee (this row excluded)
        $alreadyDates = $this->existingLeaveDates((int) $leave->employee_id, $fromDate, $toDate, (int) $leave->emp_leave_id);
        if (!empty($alreadyDates)) {
            return response()->json([
                'success' => false,
                'message' => 'Leave already exists for date(s): ' . implode(', ', array_map(fn ($d) => Carbon::parse($d)->format('d-m-Y'), $alreadyDates)),
                'existing_dates' => $alreadyDates,
            ], 409);
        }

        return DB::transaction(function () use ($leave, $newDate, $extraDates, $dates, $fromDate, $toDate, $siteId, $request, $leaveType) {

            $oldDate = Carbon::parse($leave->leave_date)->toDateString();

            // if date changed, remove/soft-delete old auto-attendance
            if ($oldDate !== $newDate) {
                $oldAttendance = EmployeeAttendance::where('employee_id', $leave->employee_id)
                    ->whereDate('start_date_time', $oldDate)
                    ->where('isDelete', 0)
                    ->first();

                if ($oldAttendance && $this->isAutoLeaveAttendance($oldAttendance)) {
                    $oldAttendance->update(['isDelete' => 1, 'updated_at' => now()]);
                }
            }

            // update this leave row (first date)
            $leave->update([
                'leave_date' => $newDate,
                'leave_type' => $leaveType,
                'comment'    => $request->comment,
                'updated_at' => now(),
            ]);

            $this->syncAttendanceForDate((int) $leave->employee_id, $siteId, $newDate, $leaveType);

            $leaves = collect([$leave]);

            // remaining dates of the range -> new rows, same as add leave
            foreach ($extraDates as $date) {
                $newLeave = EmployeeLeaveMaster::create([
                    'employee_id' => $leave->employee_id,
                    'site_id'     => $leave->site_id,
                    'leave_date'  => $date,
                    'leave_type'  => $leaveType,
                    'comment'     => $request->comment,
                    'status'      => 'pending',
                    'iStatus'     => 1,
                    'isDelete'    => 0,
                    'created_at'  => now(),
                    'updated_at'  => now(),
                ]);

                $this->syncAttendanceForDate((int) $leave->employee_id, $siteId, $date, $leaveType);
                $leaves->push($newLeave);
            }

            return response()->json([
                'success' => true,
                'message' => 'Leave updated and attendance synced.',
                'data'    => $leave,             // same as before (updated row)
                'leaves'  => $leaves->values(),  // updated row + newly added rows
                'from_date'   => $fromDate,
                'to_date'     => $toDate,
                'total_days'  => count($dates),
                'total_units' => $this->unitsFor($leaveType) * count($dates),
            ]);
        });
    }

    // POST /api/employee/leaves/list
    public function leaveList(Request $request, EmployeeLeaveLedgerService $ledgerService)
    {
        $request->validate([
            'employee_id' => 'nullable|integer',
            'status'      => 'nullable|in:pending,accepted,reject',
            'from'        => 'nullable|date',
            'to'          => 'nullable|date',
        ]);

        $base = EmployeeLeaveMaster::query()
            ->where('employee_leave_master.isDelete', 0)
            ->where('employee_leave_master.iStatus', 1);

        // optional filters
        if ($request->filled('employee_id')) {
            $base->where('employee_leave_master.employee_id', (int) $request->employee_id);
        }
        if ($request->filled('status')) {
            $base->where('employee_leave_master.status', $request->status);
        }
        if ($request->filled('from')) {
            $base->whereDate('employee_leave_master.leave_date', '>=', $request->from);
        }
        if ($request->filled('to')) {
            $base->whereDate('employee_leave_master.leave_date', '<=', $request->to);
        }

        // counts (same filters, but status-wise)
        $countsQuery = clone $base;

        $counts = [
            'pending'  => (clone $countsQuery)->where('employee_leave_master.status', 'pending')->count(),
            'accepted' => (clone $countsQuery)->where('employee_leave_master.status', 'accepted')->count(),
            'reject'   => (clone $countsQuery)->where('employee_leave_master.status', 'reject')->count(),
            'total'    => (clone $countsQuery)->count(),
        ];

        $data = $base
            ->leftJoin('employee_master', 'employee_master.employee_id', '=', 'employee_leave_master.employee_id')
            ->leftJoin('construction_site_master', 'construction_site_master.site_id', '=', 'employee_leave_master.site_id')
            ->orderBy('employee_leave_master.leave_date', 'desc')
            ->orderBy('employee_leave_master.emp_leave_id', 'desc')
            ->get([
                'employee_leave_master.emp_leave_id',
                'employee_leave_master.employee_id',
                'employee_master.employee_name',
                'employee_leave_master.site_id',
                'construction_site_master.site_name',
                'employee_leave_master.leave_date',
                'employee_leave_master.leave_type',
                'employee_leave_master.comment',
                'employee_leave_master.status',
                'employee_leave_master.reason',
                'employee_leave_master.approved_by',
                'employee_leave_master.approved_at',
                'employee_leave_master.created_at',
                'employee_leave_master.updated_at',
            ]);

        // used / unused leave balance (needs employee_id, or the logged-in employee's token)
        $summaryEmployeeId = $request->filled('employee_id') ? (int) $request->employee_id : $this->loggedInEmployeeId();

        return response()->json([
            'success'       => true,
            'counts'        => $counts,
            'leave_summary' => $summaryEmployeeId ? $this->leaveSummary($summaryEmployeeId, $ledgerService) : null,
            'data'          => $data,
        ]);
    }

    // POST /api/employee/leaves/summary
    // body: { employee_id }  -> used / unused leave of one employee
    public function leaveCount(Request $request, EmployeeLeaveLedgerService $ledgerService)
    {
        try {
            $request->validate([
                'employee_id' => 'required|integer|exists:employee_master,employee_id',
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors'  => $e->errors()
            ], 422);
        }

        $employeeId = (int) $request->employee_id;
        $employee = EmployeeMaster::find($employeeId);

        return response()->json([
            'success'       => true,
            'message'       => 'Leave count fetched successfully.',
            'employee_name' => $employee->employee_name ?? null,
            'data'          => $this->leaveSummary($employeeId, $ledgerService),
        ]);
    }

    // DELETE /api/employee/leaves/{id}
    // soft-delete leave and soft-delete auto attendance for that date
    public function destroy(Request $request)
    {
        $id = $request->emp_leave_id;
        $leave = EmployeeLeaveMaster::where('emp_leave_id', $id)
            ->where('isDelete', 0)
            ->first();

        if (!$leave) {
            return response()->json(['success' => false, 'message' => 'Leave not found'], 404);
        }

        return DB::transaction(function () use ($leave) {
            $leaveDate = Carbon::parse($leave->leave_date)->toDateString();

            $leave->update([
                'isDelete'   => 1,
                'updated_at' => now(),
            ]);

            $attendance = EmployeeAttendance::where('employee_id', $leave->employee_id)
                ->whereDate('start_date_time', $leaveDate)
                ->where('isDelete', 0)
                ->first();

            if ($attendance && $this->isAutoLeaveAttendance($attendance)) {
                $attendance->update(['isDelete' => 1, 'updated_at' => now()]);
            }

            return response()->json([
                'success' => true,
                'message' => 'Leave deleted and auto leave attendance entry removed (soft).'
            ]);
        });
    }

    /* ------------------------------------------------------------------ */
    /* helpers                                                             */
    /* ------------------------------------------------------------------ */

    /**
     * from_date / to_date (new) or leave_date (old) -> [from, to, error]
     */
    private function resolveDateRange(Request $request): array
    {
        if ($request->filled('from_date')) {
            $from = Carbon::parse($request->from_date)->startOfDay();
            $to = $request->filled('to_date') ? Carbon::parse($request->to_date)->startOfDay() : $from->copy();
        } else {
            $from = Carbon::parse($request->leave_date)->startOfDay();
            $to = $from->copy();
        }

        if ($to->lt($from)) {
            return [null, null, 'To date must be same or after from date.'];
        }

        if ($from->diffInDays($to) + 1 > self::MAX_LEAVE_DAYS) {
            return [null, null, 'You can apply maximum ' . self::MAX_LEAVE_DAYS . ' days leave in one request.'];
        }

        return [$from->toDateString(), $to->toDateString(), null];
    }

    private function datesBetween(string $from, string $to): array
    {
        $dates = [];
        $cursor = Carbon::parse($from)->startOfDay();
        $end = Carbon::parse($to)->startOfDay();

        while ($cursor->lte($end)) {
            $dates[] = $cursor->toDateString();
            $cursor->addDay();
        }

        return $dates;
    }

    private function existingLeaveDates(int $employeeId, string $from, string $to, ?int $exceptLeaveId = null): array
    {
        return EmployeeLeaveMaster::where('employee_id', $employeeId)
            ->where('isDelete', 0)
            ->whereDate('leave_date', '>=', $from)
            ->whereDate('leave_date', '<=', $to)
            ->when($exceptLeaveId, fn ($q) => $q->where('emp_leave_id', '!=', $exceptLeaveId))
            ->orderBy('leave_date')
            ->pluck('leave_date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->unique()
            ->values()
            ->all();
    }

    private function syncAttendanceForDate(int $employeeId, int $siteId, string $date, string $leaveType): void
    {
        $attendanceStatus = $this->attendanceStatusForLeaveType($leaveType);

        $attendance = EmployeeAttendance::where('employee_id', $employeeId)
            ->whereDate('start_date_time', $date)
            ->where('isDelete', 0)
            ->first();

        $payload = [
            'employee_id'      => $employeeId,
            'site_id'          => $siteId,
            'status'           => $attendanceStatus,
            'start_date_time'  => Carbon::parse($date)->startOfDay(),
            'end_date_time'    => Carbon::parse($date)->startOfDay(),
            'comments'         => 'Auto leave (' . $attendanceStatus . '): ' . $this->leaveTypeLabel($leaveType),
            'iStatus'          => 1,
            'isDelete'         => 0,
            'updated_at'       => now(),
        ];

        if ($attendance) {
            $attendance->update($payload);
        } else {
            $payload['created_at'] = now();
            EmployeeAttendance::create($payload);
        }
    }

    /**
     * used   = all ledger debits (leave_debit + manual_debit)
     *          + accepted leaves that are not yet debited in the ledger
     * unused = current ledger balance - accepted leaves not yet debited
     */
    private function leaveSummary(int $employeeId, EmployeeLeaveLedgerService $ledgerService): array
    {
        $ledgerQuery = EmployeeLeaveLedger::where('employee_id', $employeeId);

        $totalCredited = (float) (clone $ledgerQuery)->sum('credit_units');
        $ledgerDebited = (float) (clone $ledgerQuery)->sum('debit_units');

        $debitedLeaveIds = (clone $ledgerQuery)
            ->where('entry_type', EmployeeLeaveLedger::TYPE_LEAVE_DEBIT)
            ->whereNotNull('emp_leave_id')
            ->pluck('emp_leave_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $leaves = EmployeeLeaveMaster::where('employee_id', $employeeId)
            ->where('iStatus', 1)
            ->where('isDelete', 0)
            ->whereIn('status', ['accepted', 'pending'])
            ->get(['emp_leave_id', 'leave_type', 'status']);

        $acceptedNotDebited = 0.0;
        $pendingUnits = 0.0;

        foreach ($leaves as $l) {
            $units = $this->unitsFor((string) $l->leave_type);

            if ($l->status === 'accepted' && !in_array((int) $l->emp_leave_id, $debitedLeaveIds, true)) {
                $acceptedNotDebited += $units;
            } elseif ($l->status === 'pending') {
                $pendingUnits += $units;
            }
        }

        $balance = $ledgerService->currentBalance($employeeId);

        return [
            'employee_id'    => $employeeId,
            'total_credited' => round($totalCredited, 2),
            'used_leaves'    => round($ledgerDebited + $acceptedNotDebited, 2),
            'unused_leaves'  => max(0, round($balance - $acceptedNotDebited, 2)), // minus -> 0
            'pending_leaves' => round($pendingUnits, 2),
        ];
    }

    private function loggedInEmployeeId(): ?int
    {
        try {
            $user = auth()->guard('api')->user();
            return $user ? (int) $user->employee_id : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function unitsFor(string $leaveType): float
    {
        return strtoupper($leaveType) === 'H' ? 0.5 : 1.0;
    }

    private function normalizeLeaveType(string $leaveType): string
    {
        $leaveType = strtoupper($leaveType);

        return $leaveType === 'A' ? 'F' : $leaveType;
    }

    private function attendanceStatusForLeaveType(string $leaveType): string
    {
        return strtoupper($leaveType) === 'H' ? 'H' : 'A';
    }

    private function leaveTypeLabel(string $leaveType): string
    {
        return $leaveType === 'H' ? 'Half Day Leave' : 'Full Day Leave';
    }

    private function isAutoLeaveAttendance(EmployeeAttendance $attendance): bool
    {
        $comments = (string) $attendance->comments;

        return in_array(strtoupper((string) $attendance->status), ['A', 'H'], true)
            && ($this->startsWith($comments, 'Auto leave (')
                || $this->startsWith($comments, 'Auto absent: Leave ('));
    }

    private function startsWith(string $value, string $prefix): bool
    {
        return substr($value, 0, strlen($prefix)) === $prefix;
    }
}