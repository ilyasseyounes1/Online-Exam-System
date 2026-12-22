<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\CsvTemplateController;
use App\Http\Controllers\Teacher\ExamController;
use App\Http\Controllers\Teacher\ExamPreviewController;
use App\Http\Controllers\Teacher\QuestionImportController;
use App\Http\Controllers\admin\GroupeController;
use App\Http\Controllers\admin\StudentController;
use App\Http\Controllers\admin\StudentImportController;
use App\Http\Controllers\admin\TeacherController;

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Student\ExamController as StudentExamController;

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

    // EXAM-7: /dashboard redirects each user to the dashboard of their role.
    Route::get('/dashboard',  [DashboardController::class,'dashboard'])->name('dashboard');

    // EXAM-23: Account page with an optional password change (every role).
    Route::get('/account/password', [PasswordController::class, 'edit'])->name('account.password.edit');
    Route::put('/account/password', [PasswordController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('account.password.update');

    // ── Admin ──────────────────────────────────────────────
    Route::get('/admin/dashboard', [DashboardController::class, 'admin'])
        ->middleware(RequireRole::class . ':admin')
        ->name('admin.dashboard');

    Route::get('/admin/exam', [ExamController::class, 'index'])
        ->middleware(RequireRole::class . ':admin')
        ->name('admin.index');

    // groupe admin routing
    Route::resource('groupe', GroupeController::class );

    Route::prefix('admin')
        ->name('admin.')
        ->middleware(RequireRole::class . ':admin')
        ->group(function () {
            // EXAM-16: CSV import. Declared before the resource so "import" is not read as a student id.
            Route::get('students/import', [StudentImportController::class, 'create'])
                ->name('students.import');
            // EXAM-36: the README template, as a download.
            Route::get('students/import/template', [CsvTemplateController::class, 'students'])
                ->name('students.import.template');
            Route::post('students/import', [StudentImportController::class, 'store'])
                ->middleware('throttle:10,1')
                ->name('students.import.store');
            Route::resource('students', StudentController::class);
            Route::resource('teachers', TeacherController::class);
        });

    // ── Student ────────────────────────────────────────────
    Route::get('/student/dashboard', [DashboardController::class, 'student'])
        ->middleware(RequireRole::class . ':student')
        ->name('student.dashboard');

    Route::middleware(RequireRole::class . ':student')->group(function () {
        Route::get('/student/exams', [StudentExamController::class, 'index'])
            ->name('student.exams.index');
        Route::get('/student/results', [StudentExamController::class, 'results'])
            ->name('student.results');
        // EXAM-9: POST starts (or resumes) the timed attempt, GET shows it.
        Route::post('/student/exams/{exam}/start', [StudentExamController::class, 'start'])
            ->middleware('throttle:10,1')
            ->name('student.exams.start');
        Route::get('/student/exams/{exam}/attempt', [StudentExamController::class, 'show'])
            ->name('student.exams.attempt');
        Route::post('/student/exams/{exam}/submit', [StudentExamController::class, 'submit'])
            ->middleware('throttle:10,1')
            ->name('student.exams.submit');
        Route::post('/student/exams/{exam}/expire', [StudentExamController::class, 'expire'])
            ->middleware('throttle:30,1')
            ->name('student.exams.expire');
        // EXAM-12: autosave one question's answer. scopeBindings → the question must belong to the exam (else 404).
        Route::put('/student/exams/{exam}/answers/{question}', [StudentExamController::class, 'saveAnswer'])
            ->middleware('throttle:120,1')
            ->scopeBindings()
            ->name('student.exams.answers.save');
    });

    // ── Teacher ────────────────────────────────────────────
    Route::get('/teacher/dashboard', [DashboardController::class, 'teacher'])
        ->middleware(RequireRole::class . ':teacher')
        ->name('teacher.dashboard');

    Route::middleware(RequireRole::class . ':teacher')->group(function () {
        Route::get('/teacher/exam', [ExamController::class, 'index'])->name('teacher.index');
        Route::get('/teacher/create', [ExamController::class, 'create'])->name('teacher.create');
        Route::post('/teacher/store', [ExamController::class, 'store'])->name('teacher.store');
        // EXAM-36: the README question template, as a download.
        Route::get('/teacher/questions/import/template', [CsvTemplateController::class, 'questions'])
            ->name('teacher.questions.import.template');
    });

    Route::get('/teacher/{exam}/edit', [ExamController::class, 'edit'])
        ->middleware('can:update,exam')
        ->name('teacher.edit');
    // EXAM-19: read-only preview of the exam as students see it (no answers saved, no key shown).
    Route::get('/teacher/{exam}/preview', [ExamPreviewController::class, 'show'])
        ->middleware('can:preview,exam')
        ->name('teacher.preview');
    // EXAM-17: append questions from a CSV file to the draft (same rule as editing it).
    Route::get('/teacher/{exam}/questions/import', [QuestionImportController::class, 'create'])
        ->middleware('can:update,exam')
        ->name('teacher.questions.import');
    Route::post('/teacher/{exam}/questions/import', [QuestionImportController::class, 'store'])
        ->middleware(['can:update,exam', 'throttle:10,1'])
        ->name('teacher.questions.import.store');
    Route::get('/teacher/{exam}/results', [ExamController::class, 'results'])
        ->middleware('can:viewResults,exam')
        ->name('teacher.results');
    Route::patch('/teacher/{exam}/results', [ExamController::class, 'publishResults'])
        ->middleware('can:publishResults,exam')
        ->name('teacher.results.publish');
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
