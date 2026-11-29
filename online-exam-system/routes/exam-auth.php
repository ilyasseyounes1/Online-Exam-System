<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Middleware\RequireRole;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::view('/login', 'auth.login')->name('login');

    Route::post('/login', [LoginController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('login.store')  ;
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy']) ->name('logout');
     Route::get('/dashboard',  DashboardController::class)->name('dashboard');

    Route::view('/admin/dashboard', 'dashboard', ['title' => 'Administrator dashboard'])
        ->middleware(RequireRole::class.':admin')
        ->name('admin.dashboard') ; 

    Route::view('/teacher/dashboard', 'dashboard', ['title' => 'Teacher dashboard'])
        ->middleware(RequireRole::class.':teacher')
        ->name('teacher.dashboard') ;

    Route::view('/student/dashboard', 'dashboard',  ['title' => 'Student dashboard'])
        ->middleware(RequireRole::class.':student')
        ->name ('student.dashboard') ;
});