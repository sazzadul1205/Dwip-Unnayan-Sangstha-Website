<?php

// ============================================
// BACKUP ROUTES
// URL: /backend/backup/*
// ============================================

use App\Http\Controllers\Backup\BackupController;
use Illuminate\Support\Facades\Route;

Route::prefix('backup')->name('backup.')->group(function () {
    Route::get('/', [BackupController::class, 'index'])->name('index');
    Route::post('/create-manual', [BackupController::class, 'createManual'])->name('create-manual');
    Route::post('/create-auto', [BackupController::class, 'createAuto'])->name('create-auto');
    Route::post('/restore', [BackupController::class, 'restore'])->name('restore');
    Route::delete('/delete', [BackupController::class, 'delete'])->name('delete');
    Route::get('/download', [BackupController::class, 'download'])->name('download');
    Route::get('/status', [BackupController::class, 'status'])->name('status');
});
