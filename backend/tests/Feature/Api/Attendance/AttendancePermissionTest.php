<?php

use App\Models\DailyAttendance;
use App\Models\Employee;
use App\Models\User;
use Spatie\Permission\Models\Permission;

function attendanceUser(string ...$permissions): User
{
    $user = User::factory()->create();

    foreach ($permissions as $permission) {
        $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }

    return $user;
}

function attendanceRecord(): DailyAttendance
{
    $employee = Employee::factory()->create();

    return DailyAttendance::create([
        'employee_auto_id' => $employee->id,
        'attendance_date' => '2026-12-15',
        'status' => 'present',
    ]);
}

it('requires attendance.view to list or show attendance', function () {
    $attendance = attendanceRecord();
    $noPermission = User::factory()->create();

    $this->actingAs($noPermission, 'sanctum')->getJson('/api/attendance')->assertForbidden();
    $this->actingAs($noPermission, 'sanctum')->getJson("/api/attendance/{$attendance->id}")->assertForbidden();

    $viewer = attendanceUser('attendance.view');

    $this->actingAs($viewer, 'sanctum')->getJson('/api/attendance')->assertOk();
    $this->actingAs($viewer, 'sanctum')->getJson("/api/attendance/{$attendance->id}")->assertOk();
});

it('requires attendance.update to edit and attendance.delete to delete attendance', function () {
    $noPermission = User::factory()->create();
    $attendance = attendanceRecord();

    $this->actingAs($noPermission, 'sanctum')
        ->putJson("/api/attendance/{$attendance->id}", ['status' => 'present'])
        ->assertForbidden();

    $this->actingAs($noPermission, 'sanctum')
        ->deleteJson("/api/attendance/{$attendance->id}")
        ->assertForbidden();

    $editor = attendanceUser('attendance.update');

    $this->actingAs($editor, 'sanctum')
        ->putJson("/api/attendance/{$attendance->id}", ['status' => 'present'])
        ->assertOk();

    $deleter = attendanceUser('attendance.delete');

    $this->actingAs($deleter, 'sanctum')
        ->deleteJson("/api/attendance/{$attendance->id}")
        ->assertOk();
});

it('requires attendance permissions for employee pickers', function () {
    $noPermission = User::factory()->create();

    $this->actingAs($noPermission, 'sanctum')->getJson('/api/attendance/get-employees-for-attendance-in?date=2026-12-15')->assertForbidden();
    $this->actingAs($noPermission, 'sanctum')->getJson('/api/attendance/get-employees-for-attendance-out?date=2026-12-15')->assertForbidden();

    $viewer = attendanceUser('attendance.view');

    $this->actingAs($viewer, 'sanctum')->getJson('/api/attendance/get-employees-for-attendance-in?date=2026-12-15')->assertOk();
    $this->actingAs($viewer, 'sanctum')->getJson('/api/attendance/get-employees-for-attendance-out?date=2026-12-15')->assertOk();
});

it('requires attendance.process for logs, periods and log processing', function () {
    $noPermission = User::factory()->create();

    $this->actingAs($noPermission, 'sanctum')->getJson('/api/attendance/logs')->assertForbidden();
    $this->actingAs($noPermission, 'sanctum')->getJson('/api/attendance/periods')->assertForbidden();
    $this->actingAs($noPermission, 'sanctum')
        ->postJson('/api/attendance/periods/submit', ['year' => 2026, 'month' => 1])
        ->assertForbidden();
    $this->actingAs($noPermission, 'sanctum')
        ->postJson('/api/attendance/periods/approve', ['year' => 2026, 'month' => 1])
        ->assertForbidden();
    $this->actingAs($noPermission, 'sanctum')
        ->postJson('/api/attendance/periods/lock', ['year' => 2026, 'month' => 1])
        ->assertForbidden();
    $this->actingAs($noPermission, 'sanctum')
        ->postJson('/api/attendance/process-logs', ['date' => '2026-12-15'])
        ->assertForbidden();

    $processor = attendanceUser('attendance.process');

    $this->actingAs($processor, 'sanctum')->getJson('/api/attendance/logs')->assertOk();
    $this->actingAs($processor, 'sanctum')->getJson('/api/attendance/periods')->assertOk();
    $this->actingAs($processor, 'sanctum')
        ->postJson('/api/attendance/periods/submit', ['year' => 2026, 'month' => 1])
        ->assertOk();
    $this->actingAs($processor, 'sanctum')
        ->postJson('/api/attendance/periods/approve', ['year' => 2026, 'month' => 1])
        ->assertOk();
    $this->actingAs($processor, 'sanctum')
        ->postJson('/api/attendance/periods/lock', ['year' => 2026, 'month' => 1])
        ->assertOk();
    $this->actingAs($processor, 'sanctum')
        ->postJson('/api/attendance/process-logs', ['date' => '2026-12-15'])
        ->assertOk();
});

it('lets attendance.check_in load the work-orders dropdown', function () {
    $checkInUser = attendanceUser('attendance.check_in');

    $this->actingAs($checkInUser, 'sanctum')
        ->getJson('/api/work-orders-list')
        ->assertOk();
});
