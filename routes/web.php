<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\ForcePasswordChangeController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeploymentActionController;
use App\Http\Controllers\DeploymentController;
use Illuminate\Support\Facades\Route;

// Owner-only console. There is deliberately NO public registration route:
// the owner account is seeded from OWNER_EMAIL / OWNER_PASSWORD.
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])
        ->middleware('throttle:10,1')->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/password/change', [ForcePasswordChangeController::class, 'edit'])
        ->name('password.change');
    Route::post('/password/change', [ForcePasswordChangeController::class, 'update'])
        ->name('password.update');

    Route::get('/', DashboardController::class)->name('dashboard');

    // Deployments registry CRUD.
    Route::get('/deployments', [DeploymentController::class, 'index'])->name('deployments.index');
    Route::get('/deployments/create', [DeploymentController::class, 'create'])->name('deployments.create');
    Route::post('/deployments', [DeploymentController::class, 'store'])->name('deployments.store');
    Route::get('/deployments/{deployment}/edit', [DeploymentController::class, 'edit'])->name('deployments.edit');
    Route::put('/deployments/{deployment}', [DeploymentController::class, 'update'])->name('deployments.update');
    Route::delete('/deployments/{deployment}', [DeploymentController::class, 'destroy'])->name('deployments.destroy');

    // Live operations against one instance (signed management API).
    Route::get('/deployments/{deployment}', [DeploymentActionController::class, 'show'])
        ->name('deployments.show');
    Route::post('/deployments/{deployment}/refresh-health', [DeploymentActionController::class, 'refreshHealth'])
        ->name('deployments.refresh-health');
    Route::post('/deployments/{deployment}/admins/bootstrap', [DeploymentActionController::class, 'issueBootstrap'])
        ->name('deployments.admins.bootstrap');
    Route::post('/deployments/{deployment}/admins/{adminId}/reset-bootstrap', [DeploymentActionController::class, 'resetAdmin'])
        ->name('deployments.admins.reset');
    Route::delete('/deployments/{deployment}/admins/{adminId}', [DeploymentActionController::class, 'deleteAdmin'])
        ->name('deployments.admins.delete');
    Route::post('/deployments/{deployment}/modules/{level}/reset', [DeploymentActionController::class, 'resetModule'])
        ->name('deployments.modules.reset');
    Route::delete('/deployments/{deployment}/modules/{level}', [DeploymentActionController::class, 'deleteModule'])
        ->name('deployments.modules.delete');
    Route::put('/deployments/{deployment}/service-status', [DeploymentActionController::class, 'updateServiceStatus'])
        ->name('deployments.service-status');
    Route::put('/deployments/{deployment}/entitlements', [DeploymentActionController::class, 'updateEntitlements'])
        ->name('deployments.entitlements');

    Route::get('/audit', [AuditLogController::class, 'index'])->name('audit.index');
});
