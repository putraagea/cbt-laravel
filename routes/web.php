<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ExamController;
use App\Http\Controllers\Admin\MonitorController;
use App\Http\Controllers\Admin\ParticipantController;
use App\Http\Controllers\Admin\QuestionController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\StudentExamController;
use Illuminate\Support\Facades\Route;

// Public / Auth
Route::get('/', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// Student Exam Portal
Route::middleware(['auth', 'role:student,admin,proctor'])->prefix('ujian')->name('student.')->group(function () {
    Route::get('/', [StudentExamController::class, 'index'])->name('exams.index');
    Route::post('/mulai/{exam}', [StudentExamController::class, 'start'])->name('exams.start');

    Route::get('/sesi/{session}', [StudentExamController::class, 'take'])->name('sessions.take');
    Route::post('/sesi/{session}/sync', [StudentExamController::class, 'syncAnswers'])
        ->middleware('throttle:180,1')
        ->name('sessions.sync');
    Route::post('/sesi/{session}/violation', [StudentExamController::class, 'reportViolation'])
        ->middleware('throttle:60,1')
        ->name('sessions.violation');
    Route::post('/sesi/{session}/submit', [StudentExamController::class, 'submit'])->name('sessions.submit');
    Route::get('/sesi/{session}/hasil', [StudentExamController::class, 'result'])->name('sessions.result');
});

// Admin & Proctor Panel
Route::middleware(['auth', 'role:admin,proctor'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // Monitoring & Grading (accessible to both admin and proctor)
    Route::get('/ujian/{exam}/monitor', [MonitorController::class, 'index'])->name('exams.monitor');
    Route::get('/ujian/{exam}/monitor/stats', [MonitorController::class, 'stats'])->name('exams.monitor.stats');
    Route::get('/ujian/{exam}/export', [MonitorController::class, 'exportCsv'])->name('exams.export');
    Route::post('/sesi/{session}/reset-login', [MonitorController::class, 'resetLogin'])->name('sessions.reset-login');
    Route::post('/sesi/{session}/extend-time', [MonitorController::class, 'extendTime'])->name('sessions.extend-time');
    Route::post('/sesi/{session}/force-submit', [MonitorController::class, 'forceSubmit'])->name('sessions.force-submit');
    Route::post('/sesi/{session}/reopen', [MonitorController::class, 'reopen'])->name('sessions.reopen');
    Route::get('/sesi/{session}/esai', [MonitorController::class, 'gradeEssayForm'])->name('sessions.essay');
    Route::post('/sesi/{session}/esai', [MonitorController::class, 'saveEssayGrades'])->name('sessions.essay.save');

    // Admin-only management routes
    Route::middleware('role:admin')->group(function () {
        Route::resource('ujian', ExamController::class)->parameters(['ujian' => 'exam'])->names('exams')->except(['show']);
        Route::post('/ujian/{exam}/token', [ExamController::class, 'regenerateToken'])->name('exams.token');
        Route::post('/ujian/{exam}/warm-cache', [ExamController::class, 'warmCache'])->name('exams.warm-cache');

        Route::get('/template/soal', [QuestionController::class, 'downloadTemplate'])->name('questions.template');
        Route::get('/ujian/{exam}/soal', [QuestionController::class, 'index'])->name('exams.questions.index');
        Route::post('/ujian/{exam}/soal', [QuestionController::class, 'store'])->name('exams.questions.store');
        Route::post('/ujian/{exam}/soal/import', [QuestionController::class, 'importCsv'])->name('exams.questions.import');
        Route::get('/ujian/{exam}/soal/{question}/edit', [QuestionController::class, 'edit'])->name('exams.questions.edit');
        Route::put('/ujian/{exam}/soal/{question}', [QuestionController::class, 'update'])->name('exams.questions.update');
        Route::delete('/ujian/{exam}/soal/{question}', [QuestionController::class, 'destroy'])->name('exams.questions.destroy');

        Route::get('/template/peserta', [ParticipantController::class, 'downloadTemplate'])->name('participants.template');
        Route::get('/peserta', [ParticipantController::class, 'index'])->name('participants.index');
        Route::post('/peserta', [ParticipantController::class, 'store'])->name('participants.store');
        Route::post('/peserta/import', [ParticipantController::class, 'importCsv'])->name('participants.import');
        Route::put('/peserta/{participant}', [ParticipantController::class, 'update'])->name('participants.update');
        Route::delete('/peserta/{participant}', [ParticipantController::class, 'destroy'])->name('participants.destroy');
    });
});
