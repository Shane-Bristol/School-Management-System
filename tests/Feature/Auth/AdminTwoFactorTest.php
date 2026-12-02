<?php

use App\Models\User;
use Livewire\Livewire;

it('sends an admin without two-factor to the security settings', function () {
    $admin = User::factory()->admin()->withoutTwoFactor()->create();

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertRedirect(route('security.edit'));
});

it('still lets that admin reach the security settings to set it up', function () {
    $admin = User::factory()->admin()->withoutTwoFactor()->create();

    $this->actingAs($admin)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))
        ->assertOk();
});

it('still lets that admin log out', function () {
    $admin = User::factory()->admin()->withoutTwoFactor()->create();

    $this->actingAs($admin)
        ->post(route('logout'))
        ->assertRedirect();

    $this->assertGuest();
});

it('redirects an admin without two-factor away from admin pages', function () {
    $admin = User::factory()->admin()->withoutTwoFactor()->create();

    $this->actingAs($admin)
        ->get('/admin/users')
        ->assertRedirect(route('security.edit'));
});

it('gives an admin without two-factor no privileges at all', function () {
    $admin = User::factory()->admin()->withoutTwoFactor()->create();

    expect($admin->hasAdminRole())->toBeTrue();
    expect($admin->isAdmin())->toBeFalse();
    expect($admin->can('manage-users'))->toBeFalse();
});

it('refuses admin components even if the redirect is bypassed', function () {
    $admin = User::factory()->admin()->withoutTwoFactor()->create();

    Livewire::actingAs($admin)
        ->test('pages::admin.users')
        ->assertForbidden();
});

it('does not count an unconfirmed two-factor setup', function () {
    $admin = User::factory()->admin()->withoutTwoFactor()->create([
        'two_factor_secret' => encrypt('secret'),
        'two_factor_confirmed_at' => null,
    ]);

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertRedirect(route('security.edit'));
});

it('lets an admin with confirmed two-factor work normally', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get(route('dashboard'))->assertOk();
    $this->actingAs($admin)->get('/admin/users')->assertOk();

    expect($admin->can('manage-users'))->toBeTrue();
});

it('does not affect teachers', function () {
    $this->actingAs(User::factory()->teacher()->create())
        ->get(route('dashboard'))
        ->assertOk();
});
