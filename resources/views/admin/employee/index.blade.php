@extends('layouts.app')
@section('title', 'Employee List')
@section('content')
<style>
    .inventory-badge {
        display: inline-block;
        padding: 0.25rem 0.5rem;
        font-size: 0.75rem;
        font-weight: 600;
        line-height: 1;
        color: #fff;
        background-color: #0d6efd;
        border-radius: 0.25rem;
    }
    
    .table-inventory {
        font-size: 0.9rem;
    }
    
    .table-inventory th {
        background-color: #f8f9fa;
        font-weight: 600;
        color: #495057;
        border-bottom: 2px solid #dee2e6;
    }
    
    .table-inventory td {
        vertical-align: middle;
    }
    
    .modal-inventory .modal-header {
        background: #f1963b;
        color: white;
    }
    
    .modal-inventory .modal-header .btn-close {
        filter: brightness(0) invert(1);
    }
    
    .inventory-icon {
        transition: transform 0.2s;
    }
    
    .inventory-icon:hover {
        transform: scale(1.2);
    }
    
    .badge-inventory {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        padding: 0.4rem 0.8rem;
        border-radius: 0.5rem;
        font-size: 0.85rem;
    }
</style>


<div class="main-content">
    <div class="page-content">
        <div class="container-fluid">
          <div class="col-lg-12">
            <div class="card">
                <div class="card-header" style="display: flex;justify-content: space-between;">
                    <h5 class="card-title mb-0">Employee List</h5>
                    <a class="btn btn-primary" href="{{ route('admin.employee.create') }}">Add Employee</a>
                </div>
@include('common.alert')

                <div class="card-body">
                    <div class="col-md-12 mt-3">

                        <div class="d-flex justify-content-between align-items-center mb-3">
                             <form action="{{ route('admin.employee.search') }}" method="POST" class="d-flex">
                         @csrf
                                <input type="text" name="employee_name" value="{{ $employee ?? '' }}" placeholder="Search Name" class="form-control me-2">
                                <input type="text" name="employee_phone" value="{{ $phone ?? '' }}" placeholder="Search Phone" class="form-control me-2">
                                <input type="text" name="employee_email" value="{{ $email ?? '' }}" placeholder="Search Email" class="form-control me-2">
                                <button class="btn btn-primary">Search</button>
                                <a class="btn btn-light  me-2" href="{{ route('admin.employee.index') }}">Clear</a>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="card-body table-responsive">
                    <form id="bulkDeleteForm">
                        <button type="button" id="bulkDeleteBtn" class="btn btn-danger mb-2">Delete Selected</button>
                        <table class="table table-bordered align-middle">
                            <thead>
                                <tr>
                                    <th><input type="checkbox" id="checkAll"></th>
                                    <th>Member Id</th>
                                    <th>Name</th>
                                    <th>Phone</th>
                                    <th>Email</th>
                                    <th>Designation</th>
                                    <th>Salary</th>
                                    <th>Vehicle</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($employees as $employee)
                                <tr>
                                    <td><input type="checkbox" class="record-checkbox" value="{{ $employee->employee_id }}"></td>
                                    <td>{{ $employee->member_id }}</td>
                                    <td>{{ $employee->employee_name }}</td>
                                    <td>{{ $employee->employee_phone }}</td>
                                    <td>{{ $employee->employee_email }}</td>
                                    <td>{{ $employee->designation }}</td>
                                    <td>{{ $employee->basic_salary }}</td>
                                    <td>{{ $employee->vehicle->vehicle_name ?? '' }} {{ $employee->vehicle->vehicle_no ?? '' }}</td>
                                       <td>
                                        <div class="form-check form-switch d-flex align-items-center gap-2">
                                            <input
                                                class="form-check-input employee-status-toggle"
                                                type="checkbox"
                                                role="switch"
                                                data-id="{{ $employee->employee_id }}"
                                                {{ $employee->iStatus ? 'checked' : '' }}
                                            >
                                            <span class="employee-status-label {{ $employee->iStatus ? 'text-success' : 'text-danger' }}">
                                                {{ $employee->iStatus ? 'Active' : 'Inactive' }}
                                            </span>
                                        </div>
                                    </td>
                                    <td>
                                        <a href="{{ route('admin.employee.edit', $employee->employee_id) }}" class="text-primary me-2"><i class="fas fa-edit"></i></a>
                                        <a href="javascript:void(0);" class="text-danger deleteRecord" data-id="{{ $employee->employee_id }}"><i class="fas fa-trash"></i></a>
                                        <a href="javascript:void(0);" class="text-warning changePasswordBtn" data-id="{{ $employee->employee_id }}"><i class="fas fa-key"></i></a>
                                        <a href="javascript:void(0);" class="text-secondary ms-1 resignBtn" data-id="{{ $employee->employee_id }}" title="Resign"><i class="fas fa-user-slash"></i></a>
                                        <a href="javascript:void(0);" class="text-info inventory-icon inventoryBtn" data-id="{{ $employee->employee_id }}" data-name="{{ $employee->employee_name }}" title="Assign Inventory"><i class="fas fa-box"></i></a>
                                        <!-- <a href="javascript:void(0);" class="text-success vehicleInfoBtn" data-id="{{ $employee->employee_id }}"><i class="fas fa-car"></i></a> -->
                                    </td>
                                </tr>
                                @empty
                                <tr><td colspan="9">No records found.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </form>
                    <div class="d-flex justify-content-center">
                        {{ $employees->appends(request()->except('page'))->links() }}
                    </div>
                </div>
            </div>
        </div>
<!-- Resign Employee Modal -->
<div class="modal fade" id="resignModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" id="resignForm">
            @csrf
            <input type="hidden" name="employee_id" id="resign_employee_id">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Resign Employee</h5>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Resign Date <span style="color:red;">*</span></label>
                        <input type="date" name="resign_date" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Last Working Date <span style="color:red;">*</span></label>
                        <input type="date" name="last_working_date" class="form-control" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-primary">Save</button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Vehicle Info Modal -->
<div class="modal fade" id="vehicleModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" id="vehicleForm">
            @csrf
            <input type="hidden" name="employee_id" id="vehicle_employee_id">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Vehicle Details</h5>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Vehicle Name <span style="color:red;">*</span></label>
                        <input type="text" name="vehicle_name" id="vehicle_name" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Vehicle No <span style="color:red;">*</span></label>
                        <input type="text" name="vehicle_no" id="vehicle_no" class="form-control" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-primary">Save</button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Change Password Modal -->
<div class="modal fade" id="passwordModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" id="passwordForm">
            @csrf
            <input type="hidden" name="employee_id" id="password_employee_id">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Change Password</h5>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">New Password <span style="color:red;">*</span></label>
                        <input type="password" name="new_password" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Confirm Password <span style="color:red;">*</span></label>
                        <input type="password" name="confirm_password" class="form-control" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-primary">Update</button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- View Inventory Modal -->
<div class="modal fade modal-inventory" id="inventoryModal" tabindex="-1" aria-labelledby="inventoryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title mb-0" id="inventoryModalLabel">
                        <i class="fas fa-car me-2"></i>Employee Inventory Details
                    </h5>
                    <small>Employee: <strong id="inventory_employee_name"></strong></small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            
            <div class="modal-body">
                <!-- Employee Basic Info -->
                <div class="card mb-3">
                    <div class="card-header bg-light">
                        <h6 class="mb-0"><i class="fas fa-user me-2"></i>Employee Information</h6>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <p class="mb-2"><strong>Name:</strong> <span id="emp_name"></span></p>
                                <p class="mb-2"><strong>Phone:</strong> <span id="emp_phone"></span></p>
                            </div>
                            <div class="col-md-6">
                                <p class="mb-2"><strong>Email:</strong> <span id="emp_email"></span></p>
                                <p class="mb-0"><strong>Designation:</strong> <span id="emp_designation"></span></p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Vehicle/Inventory Details -->
                <div class="card mb-3">
                    <div class="card-header bg-light">
                        <h6 class="mb-0"><i class="fas fa-car me-2"></i>Assigned Vehicle (Inventory)</h6>
                    </div>
                    <div class="card-body" id="vehicleDetailsCard">
                        <div class="text-center py-4 text-muted">
                            <i class="fas fa-spinner fa-spin fa-2x mb-2 d-block"></i>
                            Loading vehicle details...
                        </div>
                    </div>
                </div>

                <!-- Site Assignments -->
                <div class="card">
                    <div class="card-header bg-light">
                        <h6 class="mb-0"><i class="fas fa-building me-2"></i>Construction Site Assignments</h6>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-inventory table-hover mb-0">
                                <thead>
                                    <tr>
                                        <th style="width: 5%;">#</th>
                                        <th style="width: 30%;">Site Name</th>
                                        <th style="width: 35%;">Address</th>
                                        <th style="width: 30%;">Vehicle Assigned</th>
                                    </tr>
                                </thead>
                                <tbody id="siteAssignmentTableBody">
                                    <tr>
                                        <td colspan="4" class="text-center py-4 text-muted">
                                            <i class="fas fa-spinner fa-spin"></i> Loading...
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    <i class="fas fa-times me-1"></i>Close
                </button>
            </div>
        </div>
    </div>
</div>

</div>
</div>
</div>
<script>
    $('.vehicleInfoBtn').click(function () {
        const id = $(this).data('id');
        $('#vehicle_employee_id').val(id);


        $.get(`/admin/employee/${id}/vehicle`, function (res) {
            $('#vehicle_name').val(res.vehicle?.vehicle_name || '');
            $('#vehicle_no').val(res.vehicle?.vehicle_no || '');
            $('#vehicleModal').modal('show');
        });
    });


    $('#vehicleForm').submit(function (e) {
        e.preventDefault();
        $.post("/admin/employee/vehicle/save", $(this).serialize(), function () {
            $('#vehicleModal').modal('hide');
            location.reload();
        });
    });

    $('#checkAll').on('click', function () {
        $('.record-checkbox').prop('checked', $(this).prop('checked'));
    });
    $('#bulkDeleteBtn').click(function () {
        let ids = $('.record-checkbox:checked').map(function () {
            return $(this).val();
        }).get();
        if (ids.length > 0 && confirm('Are you sure to delete selected employees?')) {
            $.post("{{ route('admin.employee.bulk-delete') }}", {
                _token: '{{ csrf_token() }}',
                ids: ids
            }, function (res) {
                location.reload();
            });
        }
    });
 $('.employee-status-toggle').change(function () {
        const toggle = $(this);
        const employeeId = toggle.data('id');
        const status = toggle.is(':checked') ? 1 : 0;
        const label = toggle.closest('td').find('.employee-status-label');

        toggle.prop('disabled', true);

        $.post("{{ route('admin.employee.status') }}", {
            _token: '{{ csrf_token() }}',
            employee_id: employeeId,
            iStatus: status
        }, function (res) {
            label
                .text(res.employee_status || (status ? 'Active' : 'Inactive'))
                .toggleClass('text-success', status === 1)
                .toggleClass('text-danger', status === 0);
        }).fail(function (xhr) {
            toggle.prop('checked', !status);
            if (xhr.responseJSON && xhr.responseJSON.errors) {
                const errors = Object.values(xhr.responseJSON.errors).flat().join('\n');
                alert(errors);
                return;
            }
            alert('Unable to update employee status.');
        }).always(function () {
            toggle.prop('disabled', false);
        });
    });
    $('.deleteRecord').click(function () {
        let id = $(this).data('id');
        if (confirm('Are you sure to delete this record?')) {
            $.ajax({
                url: `/admin/employee/${id}`,
                type: 'DELETE',
                data: { _token: '{{ csrf_token() }}' },
                success: function () {
                    location.reload();
                }
            });
        }
    });

    $('.changePasswordBtn').click(function () {
        const id = $(this).data('id');
        $('#password_employee_id').val(id);
        $('#passwordModal').modal('show');
    });

    $('#passwordForm').submit(function (e) {
        e.preventDefault();
        $.post("../admin/employee/changepassword", $(this).serialize(), function () {
            $('#passwordModal').modal('hide');
            alert('Password updated successfully');
        });
    });
 $('.resignBtn').click(function () {
        const id = $(this).data('id');
        $('#resign_employee_id').val(id);
        $('#resignForm')[0].reset();
        $('#resign_employee_id').val(id);
        $('#resignModal').modal('show');
    });

    $('#resignForm').submit(function (e) {
        e.preventDefault();
        $.post("{{ route('admin.employee.resign') }}", $(this).serialize(), function (res) {
            $('#resignModal').modal('hide');
            alert(res.message || 'Resignation details saved successfully');
            location.reload();
        }).fail(function (xhr) {
            if (xhr.responseJSON && xhr.responseJSON.errors) {
                const errors = Object.values(xhr.responseJSON.errors).flat().join('\n');
                alert(errors);
                return;
            }
            alert('Unable to save resignation details.');
        });
    });
    
     // Inventory Modal - View Only (Display Vehicle/Inventory assigned to employee)
    $('.inventoryBtn').click(function () {
        const employeeId = $(this).data('id');
        const employeeName = $(this).data('name');
        
        $('#inventory_employee_name').text(employeeName);
        
        // Reset content
        $('#vehicleDetailsCard').html('<div class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin fa-2x mb-2 d-block"></i>Loading vehicle details...</div>');
        $('#siteAssignmentTableBody').html('<tr><td colspan="4" class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin"></i> Loading...</td></tr>');
        
        // Load employee inventory details
        $.get(`/admin/employee/${employeeId}/inventory-details`, function (res) {
            // Display employee basic info
            $('#emp_name').text(res.employee.employee_name);
            $('#emp_phone').text(res.employee.employee_phone);
            $('#emp_email').text(res.employee.employee_email);
            $('#emp_designation').text(res.employee.designation);
            
            // Display vehicle details
            if (res.vehicle) {
                $('#vehicleDetailsCard').html(`
                    <div class="row">
                        <div class="col-md-6">
                            <div class="d-flex align-items-center mb-3">
                                <div class="bg-primary bg-opacity-10 rounded p-3 me-3">
                                    <i class="fas fa-car fa-2x text-primary"></i>
                                </div>
                                <div>
                                    <h6 class="mb-0">${res.vehicle.vehicle_name || 'N/A'}</h6>
                                    <small class="text-muted">Vehicle Name</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="d-flex align-items-center mb-3">
                                <div class="bg-success bg-opacity-10 rounded p-3 me-3">
                                    <i class="fas fa-id-card fa-2x text-success"></i>
                                </div>
                                <div>
                                    <h6 class="mb-0">${res.vehicle.vehicle_no || 'N/A'}</h6>
                                    <small class="text-muted">Vehicle Number</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="alert alert-info mb-0">
                                <i class="fas fa-info-circle me-2"></i>
                                <strong>Status:</strong> ${res.vehicle.iStatus == 1 ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-danger">Inactive</span>'}
                            </div>
                        </div>
                    </div>
                `);
            } else {
                $('#vehicleDetailsCard').html(`
                    <div class="text-center py-4 text-muted">
                        <i class="fas fa-car-slash fa-3x mb-3 d-block text-secondary"></i>
                        <h6>No Vehicle Assigned</h6>
                        <p class="mb-0">This employee does not have any vehicle inventory assigned yet.</p>
                    </div>
                `);
            }
            
            // Display site assignments
            if (res.siteAssignments && res.siteAssignments.length > 0) {
                let siteHtml = '';
                res.siteAssignments.forEach(function (site, index) {
                    siteHtml += `
                        <tr>
                            <td class="fw-bold text-muted">${index + 1}</td>
                            <td>
                                <i class="fas fa-building text-primary me-2"></i>
                                <strong>${site.site_name}</strong>
                            </td>
                            <td>
                                <i class="fas fa-map-marker-alt text-danger me-1"></i>
                                ${site.site_address || 'N/A'}
                            </td>
                            <td>
                                ${site.vehicle_name ? 
                                    `<i class="fas fa-car text-success me-1"></i>${site.vehicle_name} (${site.vehicle_no})` 
                                    : '<span class="text-muted">No vehicle</span>'}
                            </td>
                        </tr>
                    `;
                });
                $('#siteAssignmentTableBody').html(siteHtml);
            } else {
                $('#siteAssignmentTableBody').html(`
                    <tr>
                        <td colspan="4" class="text-center py-4 text-muted">
                            <i class="fas fa-building-slash fa-2x mb-2 d-block"></i>
                            No construction site assignments found
                        </td>
                    </tr>
                `);
            }
            
            $('#inventoryModal').modal('show');
        }).fail(function () {
            alert('Failed to load employee inventory details');
        });
    });

</script>
@endsection
