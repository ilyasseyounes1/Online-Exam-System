<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Teacher\ExamController;
use App\Http\Controllers\admin\GroupeController;
use App\Http\Controllers\admin\StudentController;
use App\Http\Controllers\admin\TeacherController;

use App\Http\Controllers\DashboardController;

use App\Http\Middleware\RequireRole;

Route::get('/', function () {
    return view('welcome');
});


Route::middleware('guest')->group(function () {
    Route::view('/login', 'auth.login')->name('login');

    Route::post('/login', [LoginController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('login.store')  ;
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy']) ->name('logout');
     Route::get('/dashboard',  [DashboardController::class,'dashboard'])->name('dashboard');

     // EXAM-23: Account page with an optional password change (every role).
     Route::get('/account/password', [PasswordController::class, 'edit'])->name('account.password.edit');
     Route::put('/account/password', [PasswordController::class, 'update'])
         ->middleware('throttle:6,1')
         ->name('account.password.update');

     Route::get('/admin/dashboard',  [DashboardController::class,'dashboard'])->name('admin.dashboard') ;
     Route::get('/admin/exam', [ExamController::class, 'index'])
         ->middleware(RequireRole::class . ':admin')
         ->name('admin.index');

        //    groupe admin routing
        Route::resource('groupe', GroupeController::class );

        Route::prefix('admin')
            ->name('admin.')
            ->middleware(RequireRole::class . ':admin')
            ->group(function () {
                Route::resource('students', StudentController::class);
                Route::resource('teachers', TeacherController::class);
            });




     Route::get('/student/dashboard',  [DashboardController::class,'dashboard'])->name('student.dashboard') ;

     Route::get('/teacher/dashboard',  [DashboardController::class,'dashboard'])->name('teacher.dashboard') ;
     Route::middleware(RequireRole::class . ':teacher')->group(function () {
         Route::get('/teacher/exam', [ExamController::class, 'index'])->name('teacher.index');
         Route::get('/teacher/create', [ExamController::class, 'create'])->name('teacher.create');
         Route::post('/teacher/store', [ExamController::class, 'store'])->name('teacher.store');
     });


     Route::get('/teacher/{exam}/edit', [ExamController::class, 'edit'])
         ->middleware('can:update,exam')
         ->name('teacher.edit');
     Route::put('/teacher/{exam}', [ExamController::class, 'update'])
         ->middleware('can:update,exam')
         ->name('teacher.update');
     Route::delete('/teacher/{exam}', [ExamController::class, 'destroy'])
         ->middleware('can:delete,exam')
         ->name('teacher.destroy');
     Route::patch('/teacher/{exam}', [ExamController::class, 'publish'])
         ->middleware('can:publish,exam')
         ->name('teacher.publish');


});

    // Route::view('/admin/dashboard', 'dashboard', ['title' => 'Administrator dashboard'])
    //     ->middleware(RequireRole::class.':admin')
    //     ->name('admin.dashboard') ;

    // Route::view('/teacher/dashboard', 'dashboard', ['title' => 'Teacher dashboard'])
    //     ->middleware(RequireRole::class.':teacher')
    //     ->name('teacher.dashboard') ;

    // Route::view('/student/dashboard', 'dashboard',  ['title' => 'Student dashboard'])
    //     ->middleware(RequireRole::class.':student')
    //     ->name ('student.dashboard') ;