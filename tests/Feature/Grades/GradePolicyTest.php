<?php

use App\Enums\StudentStatus;
use App\Models\Grade;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;

function gpClass(string $name): SchoolClass
{
    return SchoolClass::create(['name' => $name, 'school_year' => '2026-2027']);
}

function gpStudent(?SchoolClass $class, bool $active = true): Student
{
    $student = Student::create([
        'first_name' => 'Pat',
        'last_name' => 'Alphaston',
        'date_of_birth' => '2015-05-01',
        'school_class_id' => $class?->id,
    ])->refresh();

    if (! $active) {
        $student->forceFill(['status' => StudentStatus::Withdrawn->value])->save();
    }

    return $student->refresh();
}

function gpGrade(Student $student, User $recorder, bool $finalized = false): Grade
{
    $subject = Subject::create(['name' => 'Subject '.fake()->unique()->numberBetween(1, 9999)]);

    $grade = new Grade([
        'student_id' => $student->id,
        'subject_id' => $subject->id,
        'school_year' => '2026-2027',
        'term' => 1,
        'score' => 75,
    ]);
    $grade->forceFill(['recorded_by' => $recorder->id])->save();

    if ($finalized) {
        $grade->forceFill(['finalized_at' => now(), 'finalized_by' => $recorder->id])->save();
    }

    return $grade->refresh();
}

it('lets a teacher enter scores for active students in their own class', function () {
    $teacher = User::factory()->teacher()->create();
    $class = gpClass('Grade 6A');
    $class->teachers()->attach($teacher->id);

    expect($teacher->can('enter', [Grade::class, gpStudent($class)]))->toBeTrue();
});

it('does not let a teacher enter scores for another class or an unassigned student', function () {
    $teacher = User::factory()->teacher()->create();
    $mine = gpClass('Grade 6A');
    $other = gpClass('Grade 7Z');
    $mine->teachers()->attach($teacher->id);

    expect($teacher->can('enter', [Grade::class, gpStudent($other)]))->toBeFalse();
    expect($teacher->can('enter', [Grade::class, gpStudent(null)]))->toBeFalse();
});

it('lets an admin enter scores for any active student', function () {
    $admin = User::factory()->admin()->create();

    expect($admin->can('enter', [Grade::class, gpStudent(gpClass('Grade 7Z'))]))->toBeTrue();
});

it('does not allow scores to be entered for withdrawn students', function () {
    $admin = User::factory()->admin()->create();

    expect($admin->can('enter', [Grade::class, gpStudent(gpClass('Grade 6A'), active: false)]))->toBeFalse();
});

it('locks a finalized grade against updates but not an open one', function () {
    $teacher = User::factory()->teacher()->create();
    $class = gpClass('Grade 6A');
    $class->teachers()->attach($teacher->id);
    $student = gpStudent($class);

    $open = gpGrade($student, $teacher);
    $locked = gpGrade($student, $teacher, finalized: true);

    expect($teacher->can('update', $open))->toBeTrue();
    expect($teacher->can('update', $locked))->toBeFalse();

    $admin = User::factory()->admin()->create();
    expect($admin->can('update', $locked))->toBeFalse();
});

it('lets the class teacher and admins finalize, but not other teachers', function () {
    $teacher = User::factory()->teacher()->create();
    $stranger = User::factory()->teacher()->create();
    $admin = User::factory()->admin()->create();
    $class = gpClass('Grade 6A');
    $class->teachers()->attach($teacher->id);

    expect($teacher->can('finalize', [Grade::class, $class]))->toBeTrue();
    expect($admin->can('finalize', [Grade::class, $class]))->toBeTrue();
    expect($stranger->can('finalize', [Grade::class, $class]))->toBeFalse();
});

it('lets only admins reopen finalized grades', function () {
    $teacher = User::factory()->teacher()->create();
    $admin = User::factory()->admin()->create();
    $class = gpClass('Grade 6A');
    $class->teachers()->attach($teacher->id);

    expect($admin->can('reopen', [Grade::class, $class]))->toBeTrue();
    expect($teacher->can('reopen', [Grade::class, $class]))->toBeFalse();
});

it('never lets anyone delete a grade', function () {
    $admin = User::factory()->admin()->create();
    $grade = gpGrade(gpStudent(gpClass('Grade 6A')), $admin);

    expect($admin->can('delete', $grade))->toBeFalse();
});

it('blocks disabled accounts from every grade action', function () {
    $disabled = User::factory()->teacher()->disabled()->create();
    $class = gpClass('Grade 6A');
    $class->teachers()->attach($disabled->id);
    $student = gpStudent($class);

    expect($disabled->can('enter', [Grade::class, $student]))->toBeFalse();
    expect($disabled->can('finalize', [Grade::class, $class]))->toBeFalse();
});

it('does not let recorded_by or the finalized fields be mass-assigned', function () {
    $grade = new Grade();
    $grade->fill([
        'score' => 80,
        'recorded_by' => 99,
        'finalized_at' => now(),
        'finalized_by' => 99,
    ]);

    expect($grade->score)->toBe(80);
    expect($grade->recorded_by)->toBeNull();
    expect($grade->finalized_at)->toBeNull();
    expect($grade->finalized_by)->toBeNull();
});
