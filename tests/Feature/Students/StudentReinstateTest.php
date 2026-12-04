<?php

use App\Enums\StudentStatus;
use App\Models\AuditLog;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Livewire\Livewire;

function reinStudent(bool $withdrawn = true): Student
{
    $class = SchoolClass::create(['name' => 'Grade 6A', 'school_year' => '2026-2027']);

    $student = Student::create([
        'first_name' => 'Pat',
        'last_name' => 'Alphaston',
        'date_of_birth' => '2015-05-01',
        'school_class_id' => $class->id,
    ])->refresh();

    if ($withdrawn) {
        $student->forceFill(['status' => StudentStatus::Withdrawn->value])->save();
    }

    return $student->refresh();
}

it('lets an admin reinstate a withdrawn student and audits it', function () {
    $admin = User::factory()->admin()->create();
    $student = reinStudent();

    Livewire::actingAs($admin)
        ->test('pages::students.index')
        ->call('reinstate', $student->id);

    expect($student->refresh()->status)->toBe(StudentStatus::Active);

    $log = AuditLog::where('action', 'reinstated')->where('auditable_id', $student->id)->first();

    expect($log)->not->toBeNull();
    expect($log->user_id)->toBe($admin->id);
    expect($log->old_values['status'])->toBe('withdrawn');
    expect($log->new_values['status'])->toBe('active');
});

it('forbids teachers from reinstating students', function () {
    $teacher = User::factory()->teacher()->create();
    $student = reinStudent();

    Livewire::actingAs($teacher)
        ->test('pages::students.index')
        ->call('reinstate', $student->id)
        ->assertForbidden();

    expect($student->refresh()->status)->toBe(StudentStatus::Withdrawn);
});

it('writes no audit entry when the student is already active', function () {
    $admin = User::factory()->admin()->create();
    $student = reinStudent(withdrawn: false);

    Livewire::actingAs($admin)
        ->test('pages::students.index')
        ->call('reinstate', $student->id);

    expect(AuditLog::where('action', 'reinstated')->count())->toBe(0);
});

it('shows admins a reinstate button for withdrawn students only', function () {
    $admin = User::factory()->admin()->create();
    reinStudent();

    $this->actingAs($admin)
        ->get('/students')
        ->assertOk()
        ->assertSee('Reinstate');

    $this->actingAs(User::factory()->teacher()->create())
        ->get('/students')
        ->assertOk()
        ->assertDontSee('Reinstate');
});
