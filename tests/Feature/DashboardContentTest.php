<?php

use App\Enums\StudentStatus;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Carbon;

function dashClass(string $name): SchoolClass
{
    return SchoolClass::create(['name' => $name, 'school_year' => '2026-2027']);
}

function dashStudent(SchoolClass $class, string $last, bool $active = true): Student
{
    $student = Student::create([
        'first_name' => 'Pat',
        'last_name' => $last,
        'date_of_birth' => '2015-05-01',
        'school_class_id' => $class->id,
    ])->refresh();

    if (! $active) {
        $student->forceFill(['status' => StudentStatus::Withdrawn->value])->save();
    }

    return $student;
}

function dashAttendance(Student $student, User $recorder, string $date, string $status = 'present'): void
{
    $record = new Attendance([
        'student_id' => $student->id,
        'attendance_date' => $date,
        'status' => $status,
    ]);
    $record->forceFill(['recorded_by' => $recorder->id])->save();
}

beforeEach(function () {
    // A Wednesday, so "no attendance expected on weekends" does not interfere.
    $this->travelTo(Carbon::parse('2026-12-02 10:00:00'));
});

it('shows an admin the totals, leaving out withdrawn students and disabled teachers', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->teacher()->create();
    User::factory()->teacher()->disabled()->create();

    $class = dashClass('Grade 6A');
    dashStudent($class, 'Alphaston');
    dashStudent($class, 'Betaville');
    dashStudent($class, 'Withdrawnson', active: false);
    dashClass('Grade 6B');

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSeeHtml('data-test="stat-students">2</p>')
        ->assertSeeHtml('data-test="stat-classes">2</p>')
        ->assertSeeHtml('data-test="stat-teachers">1</p>');
});

it('counts only today for the attendance summary', function () {
    $admin = User::factory()->admin()->create();
    $class = dashClass('Grade 6A');
    $one = dashStudent($class, 'Alphaston');
    $two = dashStudent($class, 'Betaville');
    $three = dashStudent($class, 'Cedarwood');

    dashAttendance($one, $admin, '2026-12-02', 'present');
    dashAttendance($two, $admin, '2026-12-02', 'absent');
    dashAttendance($three, $admin, '2026-12-01', 'absent'); // yesterday

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSeeHtml('data-test="att-present">1</p>')
        ->assertSeeHtml('data-test="att-absent">1</p>')
        ->assertSeeHtml('data-test="att-late">0</p>')
        ->assertSeeHtml('data-test="att-excused">0</p>');
});

it('lists classes with no attendance recorded today on a weekday', function () {
    $admin = User::factory()->admin()->create();

    $done = dashClass('Grade 6A');
    $todo = dashClass('Grade 7Z');
    dashAttendance(dashStudent($done, 'Alphaston'), $admin, '2026-12-02');
    dashStudent($todo, 'Zulumann');

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Grade 7Z')
        ->assertDontSee('Grade 6A (2026-2027)');
});

it('does not expect attendance at the weekend', function () {
    $this->travelTo(Carbon::parse('2026-12-05 10:00:00')); // Saturday

    $admin = User::factory()->admin()->create();
    dashStudent(dashClass('Grade 7Z'), 'Zulumann');

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('No attendance is expected on weekends')
        ->assertDontSee('Grade 7Z');
});

it('shows an admin recent activity with a link to the audit log', function () {
    $admin = User::factory()->admin()->create(['name' => 'Ada Admin']);

    AuditLog::create([
        'user_id' => $admin->id,
        'action' => 'withdrawn',
        'auditable_type' => Student::class,
        'auditable_id' => 7,
    ]);

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Recent activity')
        ->assertSee('Ada Admin')
        ->assertSee('Student #7')
        ->assertSee('View full audit log');
});

it('shows a teacher only their own classes with progress', function () {
    $teacher = User::factory()->teacher()->create();
    $mine = dashClass('Grade 6A');
    $other = dashClass('Grade 7Z');
    $mine->teachers()->attach($teacher->id);

    $one = dashStudent($mine, 'Alphaston');
    dashStudent($mine, 'Betaville');
    dashStudent($other, 'Zulumann');
    dashAttendance($one, $teacher, '2026-12-02');

    $this->actingAs($teacher)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Grade 6A')
        ->assertDontSee('Grade 7Z')
        ->assertSeeHtml('data-test="class-'.$mine->id.'-progress">1 of 2 marked</p>')
        ->assertSee('Partly done');
});

it('shows a teacher absent students from their own classes only', function () {
    $teacher = User::factory()->teacher()->create();
    $mine = dashClass('Grade 6A');
    $other = dashClass('Grade 7Z');
    $mine->teachers()->attach($teacher->id);

    dashAttendance(dashStudent($mine, 'Alphaston'), $teacher, '2026-12-02', 'absent');
    dashAttendance(dashStudent($other, 'Zulumann'), $teacher, '2026-12-02', 'absent');

    $this->actingAs($teacher)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Pat Alphaston')
        ->assertDontSee('Zulumann');
});

it('tells a teacher with no classes that none are assigned', function () {
    $this->actingAs(User::factory()->teacher()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('not assigned to any classes');
});

it('keeps admin-only sections away from teachers', function () {
    $this->actingAs(User::factory()->teacher()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('Recent activity')
        ->assertDontSee('Active teachers')
        ->assertDontSee('View full audit log');
});
