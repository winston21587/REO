<?php

use App\Http\Controllers\SuperAdmin\AcademicController;
use App\Http\Controllers\SuperAdmin\AccountController;
use App\Http\Controllers\SuperAdmin\AuditLogController;
use App\Http\Controllers\SuperAdmin\CategoryFeeController;
use App\Http\Controllers\SuperAdmin\CmsController;
use App\Http\Controllers\SuperAdmin\ErrorReportController;
use App\Http\Controllers\SuperAdmin\RequirementController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'password.changed', 'role:super_admin'])
    ->prefix('super-admin')
    ->name('super_admin.')
    ->group(function (): void {
        Route::get('/', [AccountController::class, 'redirectToAccounts'])->name('accounts');

        // Account Governance
        Route::get('/accounts', [AccountController::class, 'index'])->name('accounts.index');
        Route::post('/accounts', [AccountController::class, 'store'])->name('accounts.store');
        Route::patch('/accounts/{user}', [AccountController::class, 'update'])->name('accounts.update');
        Route::post('/accounts/{user}/toggle-status', [AccountController::class, 'toggleStatus'])->name('accounts.toggle');
        Route::post('/accounts/{user}/reset-password', [AccountController::class, 'resetPassword'])->name('accounts.reset_password');
        Route::delete('/accounts/{user}', [AccountController::class, 'destroy'])->name('accounts.destroy');

        // Research Categories & Review Fees
        Route::get('/fees', [CategoryFeeController::class, 'index'])->name('fees.index');
        Route::post('/fees', [CategoryFeeController::class, 'store'])->name('fees.store');
        Route::patch('/fees/{category}', [CategoryFeeController::class, 'update'])->name('fees.update');
        Route::delete('/fees/{category}', [CategoryFeeController::class, 'destroy'])->name('fees.destroy');

        // Document Requirements Matrix
        Route::get('/requirements', [RequirementController::class, 'index'])->name('requirements.index');
        Route::post('/requirements', [RequirementController::class, 'store'])->name('requirements.store');
        Route::patch('/requirements/{requirement}', [RequirementController::class, 'update'])->name('requirements.update');
        Route::delete('/requirements/{requirement}', [RequirementController::class, 'destroy'])->name('requirements.destroy');

        // Academic Structure (Colleges / Departments / Programs)
        Route::get('/academics', [AcademicController::class, 'index'])->name('academics.index');
        Route::post('/academics/colleges', [AcademicController::class, 'storeCollege'])->name('academics.colleges.store');
        Route::patch('/academics/colleges/{college}', [AcademicController::class, 'updateCollege'])->name('academics.colleges.update');
        Route::delete('/academics/colleges/{college}', [AcademicController::class, 'destroyCollege'])->name('academics.colleges.destroy');

        Route::post('/academics/departments', [AcademicController::class, 'storeDepartment'])->name('academics.departments.store');
        Route::patch('/academics/departments/{department}', [AcademicController::class, 'updateDepartment'])->name('academics.departments.update');
        Route::delete('/academics/departments/{department}', [AcademicController::class, 'destroyDepartment'])->name('academics.departments.destroy');

        Route::post('/academics/programs', [AcademicController::class, 'storeProgram'])->name('academics.programs.store');
        Route::patch('/academics/programs/{program}', [AcademicController::class, 'updateProgram'])->name('academics.programs.update');
        Route::delete('/academics/programs/{program}', [AcademicController::class, 'destroyProgram'])->name('academics.programs.destroy');

        // CMS Content & Downloadable Resources
        Route::get('/cms', [CmsController::class, 'index'])->name('cms.index');
        Route::post('/cms', [CmsController::class, 'update'])->name('cms.update');
        Route::post('/cms/resources', [CmsController::class, 'storeResource'])->name('cms.resources.store');
        Route::patch('/cms/resources/{resource}', [CmsController::class, 'updateResource'])->name('cms.resources.update');
        Route::delete('/cms/resources/{resource}', [CmsController::class, 'destroyResource'])->name('cms.resources.destroy');

        // Read-Only Audit Logs, Governance KPIs & Verified OR Revenue Summary
        Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit_logs.index');

        // Crash / Error Reports Console
        Route::get('/error-reports', [ErrorReportController::class, 'index'])->name('error_reports.index');
        Route::patch('/error-reports/{errorReport}', [ErrorReportController::class, 'update'])->name('error_reports.update');
        Route::delete('/error-reports/{errorReport}', [ErrorReportController::class, 'destroy'])->name('error_reports.destroy');
    });
