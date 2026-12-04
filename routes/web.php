<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('dashboard', 'pages::dashboard')->name('dashboard');
    Route::livewire('students', 'pages::students.index')->name('students.index');
    Route::livewire('attendance', 'pages::attendance.index')->name('attendance.index');
    Route::livewire('subjects', 'pages::admin.subjects')->name('admin.subjects');
});

// Admin-only area. A teacher who types the URL gets a 403.
Route::middleware(['auth', 'verified', 'can:manage-users'])
    ->prefix('admin')
    ->group(function () {
        Route::livewire('users', 'pages::admin.users')->name('admin.users');
        Route::livewire('classes', 'pages::admin.classes')->name('admin.classes');
        Route::livewire('audit-log', 'pages::admin.audit-log')->name('admin.audit-log');
        Route::livewire('subjects', 'pages::admin.subjects')->name('admin.subjects');
        });

require __DIR__.'/settings.php';
