<?php

use App\Models\User;

it('stops repeated failed logins for one email', function () {
    $user = User::factory()->create();

    for ($i = 0; $i < 5; $i++) {
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
    }

    $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])
        ->assertStatus(429);
});

it('limits login attempts from one IP address across different emails', function () {
    for ($i = 1; $i <= 20; $i++) {
        $this->post('/login', ['email' => "nobody{$i}@example.test", 'password' => 'wrong-password']);
    }

    $this->post('/login', ['email' => 'another@example.test', 'password' => 'wrong-password'])
        ->assertStatus(429);
});
