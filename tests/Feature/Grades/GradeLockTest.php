<?php

use App\Models\Grade;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function lockGrade(): array
{
    $user = User::factory()->teacher()->create();
    $class = SchoolClass::create(['name' => 'Grade 6A', 'school_year' => '2026-2027']);
    $student = Student::create([
        'first_name' => 'Pat',
        'last_name' => 'Alphaston',
        'date_of_birth' => '2015-05-01',
        'school_class_id' => $class->id,
    ]);
    $subject = Subject::create(['name' => 'Mathematics']);

    $grade = new Grade([
        'student_id' => $student->id,
        'subject_id' => $subject->id,
        'school_year' => '2026-2027',
        'term' => 1,
        'score' => 70,
    ]);
    $grade->forceFill(['recorded_by' => $user->id])->save();

    return [$grade, $user];
}

it('lets an open grade be changed', function () {
    [$grade] = lockGrade();

    DB::table('grades')->where('id', $grade->id)->update(['score' => 85]);

    expect(DB::table('grades')->where('id', $grade->id)->value('score'))->toBe(85);
});

it('lets a grade be finalized', function () {
    [$grade, $user] = lockGrade();

    DB::table('grades')->where('id', $grade->id)->update([
        'finalized_at' => now(),
        'finalized_by' => $user->id,
    ]);

    expect(DB::table('grades')->where('id', $grade->id)->value('finalized_at'))->not->toBeNull();
});

it('makes the database refuse changes to a finalized grade', function () {
    [$grade, $user] = lockGrade();

    DB::table('grades')->where('id', $grade->id)->update(['finalized_at' => now(), 'finalized_by' => $user->id]);

    expect(fn () => DB::table('grades')->where('id', $grade->id)->update(['score' => 99]))
        ->toThrow(QueryException::class, 'finalized grades cannot be changed');

    expect(DB::table('grades')->where('id', $grade->id)->value('score'))->toBe(70);
});

it('makes the database refuse to delete a finalized grade', function () {
    [$grade, $user] = lockGrade();

    DB::table('grades')->where('id', $grade->id)->update(['finalized_at' => now(), 'finalized_by' => $user->id]);

    expect(fn () => DB::table('grades')->where('id', $grade->id)->delete())
        ->toThrow(QueryException::class, 'finalized grades cannot be deleted');

    expect(DB::table('grades')->where('id', $grade->id)->exists())->toBeTrue();
});

it('lets a reopened grade be changed again', function () {
    [$grade, $user] = lockGrade();

    DB::table('grades')->where('id', $grade->id)->update(['finalized_at' => now(), 'finalized_by' => $user->id]);
    DB::table('grades')->where('id', $grade->id)->update(['finalized_at' => null, 'finalized_by' => null]);
    DB::table('grades')->where('id', $grade->id)->update(['score' => 88]);

    expect(DB::table('grades')->where('id', $grade->id)->value('score'))->toBe(88);
});

it('allows only one score per student, subject, and term', function () {
    [$grade, $user] = lockGrade();

    $duplicate = new Grade([
        'student_id' => $grade->student_id,
        'subject_id' => $grade->subject_id,
        'school_year' => '2026-2027',
        'term' => 1,
        'score' => 50,
    ]);
    $duplicate->forceFill(['recorded_by' => $user->id]);

    expect(fn () => $duplicate->save())->toThrow(QueryException::class);
});
