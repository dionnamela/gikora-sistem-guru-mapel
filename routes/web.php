<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::livewire('class-groups', 'pages::class-groups.index')->name('class-groups.index');
    Route::livewire('students', 'pages::students.index')->name('students.index');
    Route::livewire('assignments', 'pages::assignments.index')->name('assignments.index');
    Route::livewire('grades', 'pages::grades.index')->name('grades.index');
    Route::livewire('grades/input', 'pages::grades.input')->name('grades.input');
    Route::livewire('attendance', 'pages::attendance.index')->name('attendance.index');
    Route::livewire('attendance/history', 'pages::attendance.history')->name('attendance.history');
});

require __DIR__.'/settings.php';
