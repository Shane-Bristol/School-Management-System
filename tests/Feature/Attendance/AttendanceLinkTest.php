<?php

use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;

function linkClass(string $name): SchoolClass
{
    return SchoolClass::create(['name' => $name, 'school_year' => '2026-2027']);
}

function linkStudent(SchoolClass $class, string $last): Student
{
    return Student::create([
        'first_name' => 'Pat',
        'last_name' => $last,
        'date_of_birth' => '2015-05-01',
        'school_class_id' => $class->id,
    ])->refresh();
}

it('opens the attendance page with the class from the link already chosen', function () {
    $teacher = User::factory()->teacher()->create();
    $class = linkClass('Grade 6A');
    $class->teachers()->attach($teacher->id);
    linkStudent($class, 'Alphaston');

    $this->actingAs($teacher)
        ->get('/attendance?classId='.$class->id)
        ->assertOk()
        ->assertSee('Alphaston');
});

it('ignores a class in the link that the teacher does not teach', function () {
    $teacher = User::factory()->teacher()->create();
    $mine = linkClass('Grade 6A');
    $other = linkClass('Grade 7Z');
    $mine->teachers()->attach($teacher->id);
    linkStudent($other, 'Zulumann');

    $this->actingAs($teacher)
        ->get('/attendance?classId='.$other->id)
        ->assertOk()
        ->assertDontSee('Zulumann');
});

it('links each dashboard class card straight to its attendance', function () {
    $teacher = User::factory()->teacher()->create();
    $class = linkClass('Grade 6A');
    $class->teachers()->attach($teacher->id);
    linkStudent($class, 'Alphaston');

    $this->actingAs($teacher)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('attendance?classId='.$class->id, false);
});
