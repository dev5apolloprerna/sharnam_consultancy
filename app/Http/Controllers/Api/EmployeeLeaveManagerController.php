<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EmployeeLeaveMaster;
use App\Models\EmployeeMaster;
use Illuminate\Http\Request;
use App\Services\EmployeeLeaveLedgerService;
use App\Services\FirebaseNotificationService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class EmployeeLeaveManagerController extends Controller
{
    /**
     * Format a date value as Y-m-d (no timezone shift).
     */
    private function formatDate($value)
    {
        return $value ? Carbon::parse($value)->format('Y-m-d') : null;
    }

    /**
     * Format a datetime value as Y-m-d H:i:s in app timezone (no UTC "Z").
     */
    private function formatDateTime($value)
    {
        return $value ? Carbon::parse($value)->format('Y-m-d H:i:s') : null;
    }

    /**
     * Manager site-wise assigned employee leave list
     */
    public function managerEmployeeLeaveList(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'status'      => 'nullable|in:pending,accepted,reject',
            'leave_date'  => 'nullable|date',
            'employee_id' => 'nullable|integer|exists:employee_master,employee_id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $loginEmployeeId = auth()->user()->employee_id ?? auth()->id();

        // Manager may handle more than one site, so take all active sites (not only the first)
        $siteIds = $this->managerSiteIds((int) $loginEmployeeId);

        if (empty($siteIds)) {
            return response()->json([
                'success' => false,
                'message' => 'Only site manager can view employee leave list',
            ], 403);
        }

        $manager = EmployeeMaster::where('employee_id', $loginEmployeeId)->first();

        // Show a leave only to the manager(s) of the site for which it was applied.
        // Leaves without a site_id (NULL or 0) fall back to the employee's assigned sites.
        $query = EmployeeLeaveMaster::query()
            ->join('employee_master', 'employee_master.employee_id', '=', 'employee_leave_master.employee_id')
            ->where(function ($q) use ($siteIds) {
                $q->whereIn('employee_leave_master.site_id', $siteIds)
                    ->orWhere(function ($old) use ($siteIds) {
                        $old->where(function ($noSite) {
                                $noSite->whereNull('employee_leave_master.site_id')
                                    ->orWhere('employee_leave_master.site_id', 0);
                            })
                            ->whereExists(function ($sub) use ($siteIds) {
                                $sub->select(DB::raw(1))
                                    ->from('site_assign_employees')
                                    ->whereColumn('site_assign_employees.site_emp_id', 'employee_leave_master.employee_id')
                                    ->whereIn('site_assign_employees.site_id', $siteIds)
                                    ->where('site_assign_employees.iStatus', 1)
                                    ->where('site_assign_employees.isDelete', 0);
                            });
                    });
            })
            ->where('employee_leave_master.employee_id', '!=', $loginEmployeeId)
            ->where('employee_leave_master.iStatus', 1)
            ->where('employee_leave_master.isDelete', 0)
            ->select(
                'employee_leave_master.emp_leave_id',
                'employee_leave_master.employee_id',
                'employee_master.employee_name',
                'employee_leave_master.site_id',
                'employee_leave_master.leave_date',
                'employee_leave_master.leave_type',
                'employee_leave_master.comment',
                'employee_leave_master.reason',
                'employee_leave_master.status',
                'employee_leave_master.approved_by',
                'employee_leave_master.created_at',
                'employee_leave_master.updated_at'
            );

        if ($request->filled('status')) {
            $query->where('employee_leave_master.status', $request->status);
        }

        if ($request->filled('leave_date')) {
            $query->whereDate('employee_leave_master.leave_date', $request->leave_date);
        }

        if ($request->filled('employee_id')) {
            $query->where('employee_leave_master.employee_id', $request->employee_id);
        }

        $rows = $query->orderBy('employee_leave_master.emp_leave_id', 'desc')->get();

        // Employee's assignments on this manager's sites
        $assignments = DB::table('site_assign_employees')
            ->whereIn('site_emp_id', $rows->pluck('employee_id')->unique()->values()->all())
            ->whereIn('site_id', $siteIds)
            ->where('iStatus', 1)
            ->where('isDelete', 0)
            ->orderBy('assign_id')
            ->get(['site_emp_id', 'site_id', 'is_site_manager'])
            ->groupBy('site_emp_id');

        $data = $rows->map(function ($row) use ($assignments) {
            $employeeSites = $assignments->get($row->employee_id, collect());
            $assign = $employeeSites->firstWhere('site_id', $row->site_id) ?? $employeeSites->first();

            return [
                'emp_leave_id'     => $row->emp_leave_id,
                'employee_id'      => $row->employee_id,
                'employee_name'    => $row->employee_name,
                'site_id'          => $row->site_id ?: ($assign->site_id ?? null),
                'is_site_manager'  => (int) ($assign->is_site_manager ?? 0),
                'leave_date'       => $this->formatDate($row->leave_date),
                'leave_type'       => $row->leave_type,
                'comment'          => $row->comment,
                'reason'           => $row->reason,
                'status'           => $row->status ?: 'pending',
                'status_text'      => ucfirst($row->status ?: 'pending'),
                'approved_by'      => $row->approved_by,
                'created_at'       => $this->formatDateTime($row->created_at),
                'updated_at'       => $this->formatDateTime($row->updated_at),
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Site-wise employee leave list fetched successfully',
            'manager' => [
                'employee_id'      => $loginEmployeeId,
                'employee_name'    => $manager->employee_name ?? '',
                'site_id'          => $siteIds[0],
                'site_ids'         => $siteIds,
                'is_site_manager'  => 1,
            ],
            'count' => $data->count(),
            'data'  => $data,
        ]);
    }

    /**
     * Manager approve or reject employee leave
     */
    public function managerEmployeeLeaveAction(Request $request, EmployeeLeaveLedgerService $ledgerService, FirebaseNotificationService $firebase)
    {
        $validator = Validator::make($request->all(), [
            'emp_leave_id' => 'required|integer|exists:employee_leave_master,emp_leave_id',
            'status'       => 'required|in:accepted,reject',
            'reason'       => 'nullable|string|max:500',
        ], [
            'status.in' => 'Status must be accepted or reject.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $loginEmployeeId = auth()->user()->employee_id ?? auth()->id();

        $siteIds = $this->managerSiteIds((int) $loginEmployeeId);

        if (empty($siteIds)) {
            return response()->json([
                'success' => false,
                'message' => 'Only site manager can approve or reject leave',
            ], 403);
        }

        $leave = EmployeeLeaveMaster::where('emp_leave_id', $request->emp_leave_id)
            ->where('iStatus', 1)
            ->where('isDelete', 0)
            ->first();

        if (!$leave) {
            return response()->json([
                'success' => false,
                'message' => 'Leave record not found',
            ], 404);
        }

        // Only the manager of the site for which the leave was applied can take action
        if (!empty($leave->site_id)) {
            $canManage = in_array((int) $leave->site_id, $siteIds, true);
        } else {
            $canManage = DB::table('site_assign_employees')
                ->where('site_emp_id', $leave->employee_id)
                ->whereIn('site_id', $siteIds)
                ->where('iStatus', 1)
                ->where('isDelete', 0)
                ->exists();
        }

        if (!$canManage) {
            return response()->json([
                'success' => false,
                'message' => 'You can only approve or reject leave of your assigned site',
            ], 403);
        }

        if ((int) $leave->employee_id === (int) $loginEmployeeId) {
            return response()->json([
                'success' => false,
                'message' => 'Manager cannot approve or reject own leave',
            ], 403);
        }

        $currentStatus = $leave->status ?: 'pending';

        if (in_array($currentStatus, ['accepted', 'reject'])) {
            return response()->json([
                'success' => false,
                'message' => 'This leave is already ' . $currentStatus,
            ], 409);
        }

        $updates = [
            'status'      => $request->status,
            'approved_by' => $loginEmployeeId,
        ];

        if ($request->filled('reason')) {
            $updates['reason'] = $request->reason;
        }

        // Update only if still pending, so two managers cannot process the same leave together
        $updated = EmployeeLeaveMaster::where('emp_leave_id', $leave->emp_leave_id)
            ->where(function ($q) {
                $q->whereNull('status')->orWhereNotIn('status', ['accepted', 'reject']);
            })
            ->update($updates);

        $leave->refresh();

        if (!$updated) {
            return response()->json([
                'success' => false,
                'message' => 'This leave is already ' . $leave->status,
            ], 409);
        }

        if ($leave->status === 'accepted') {
            $ledgerService->debitApprovedLeave($leave, (int) $loginEmployeeId);
        }

        $employee = EmployeeMaster::find($leave->employee_id);
        $title = $leave->status === 'accepted' ? 'Leave Approved' : 'Leave Rejected';
        $statusText = $leave->status === 'accepted' ? 'approved' : 'rejected';
        $message = 'Your leave request for ' . Carbon::parse($leave->leave_date)->format('d-m-Y') . ' has been ' . $statusText . '.';
        $payload = [
            'type' => 'leave_' . $leave->status,
            'emp_leave_id' => $leave->emp_leave_id,
            'status' => $leave->status,
            'leave_date' => $this->formatDate($leave->leave_date),
        ];

        DB::table('employee_notifications')->insert([
            'employee_id' => $leave->employee_id,
            'sender_employee_id' => $loginEmployeeId,
            'type' => 'leave_' . $leave->status,
            'title' => $title,
            'message' => $message,
            'reference_table' => 'employee_leave_master',
            'reference_id' => $leave->emp_leave_id,
            'payload' => json_encode($payload),
            'is_read' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($employee && !empty($employee->device_token)) {
            $firebase->sendToTokens([$employee->device_token], $title, $message, $payload);
        }

        return response()->json([
            'success' => true,
            'message' => 'Leave ' . $leave->status . ' successfully',
            'data' => [
                'emp_leave_id' => $leave->emp_leave_id,
                'employee_id'  => $leave->employee_id,
                'leave_date'   => $this->formatDate($leave->leave_date),
                'status'       => $leave->status,
                'status_text'  => ucfirst($leave->status),
                'reason'       => $leave->reason,
                'approved_by'  => $leave->approved_by,
                'updated_at'   => $this->formatDateTime($leave->updated_at),
            ],
        ]);
    }

    /**
     * All active site ids where the given employee is site manager
     */
    private function managerSiteIds(int $managerId): array
    {
        return DB::table('site_assign_employees')
            ->where('site_emp_id', $managerId)
            ->where('is_site_manager', 1)
            ->where('iStatus', 1)
            ->where('isDelete', 0)
            ->orderBy('assign_id')
            ->pluck('site_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }
}