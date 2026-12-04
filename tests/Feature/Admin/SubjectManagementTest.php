<?php

use App\Models\AuditLog;
use App\Models\Subject;
use App\Models\User;
use Livewire\Livewire;

it('forbids teachers from the subjects page', function () {
    $this->actingAs(User::factory()->teacher()->create())
        ->get('/admin/subjects')
        ->assertForbidden();
});

it('forbids a teacher from using the subjects component directly', function () {
    Livewire::actingAs(User::factory()->teacher()->create())
        ->test('pages::admin.subjects')
        ->assertForbidden();
});

it('lets an admin open the subjects page', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin/subjects')
        ->assertOk();
});

it('lets an admin add a subject and audits it', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test('pages::admin.subjects')
        ->set('name', 'Mathematics')
        ->call('createSubject')
        ->assertHasNoErrors();

    $subject = Subject::where('name', 'Mathematics')->first();

    expect($subject)->not->toBeNull();
    expect($subject->is_active)->toBeTrue();

    $log = AuditLog::where('action', 'created')->where('auditable_id', $subject->id)->first();
    expect($log)->not->toBeNull();
    expect($log->user_id)->toBe($admin->id);
});

it('rejects a duplicate subject regardless of capital letters', function () {
    $admin = User::factory()->admin()->create();
    Subject::create(['name' => 'Mathematics']);

    Livewire::actingAs($admin)
        ->test('pages::admin.subjects')
        ->set('name', 'mathematics')
        ->call('createSubject')
        ->assertHasErrors(['name']);

    expect(Subject::count())->toBe(1);
});

it('lets an admin disable and re-enable a subject, with an audit entry each time', function () {
    $admin = User::factory()->admin()->create();
    $subject = Subject::create(['name' => 'Mathematics'])->refresh();

    Livewire::actingAs($admin)
        ->test('pages::admin.subjects')
        ->call('toggleActive', $subject->id)
        ->call('toggleActive', $subject->id);

    expect($subject->refresh()->is_active)->toBeTrue();
    expect(AuditLog::where('action', 'disabled')->where('auditable_id', $subject->id)->exists())->toBeTrue();
    expect(AuditLog::where('action', 'enabled')->where('auditable_id', $subject->id)->exists())->toBeTrue();
});
