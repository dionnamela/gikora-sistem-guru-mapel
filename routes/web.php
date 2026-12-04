<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');
    Route::livewire('class-groups', 'pages::class-groups.index')->name('class-groups.index');
    Route::livewire('students', 'pages::students.index')->name('students.index');
    Route::livewire('attendance', 'pages::attendance.index')->name('attendance.index');
});

require __DIR__.'/settings.php';
