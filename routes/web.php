<?php

use App\Http\Controllers\DocumentAdminController;
use App\Http\Controllers\DocumentDashboardController;
use App\Http\Controllers\DocumentOpenController;
use App\Http\Controllers\DocumentUploadController;
use App\Http\Controllers\Settings\DesktopEditorController;
use App\Models\User;
use App\Services\DocumentAccess;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

Gate::define('administer-documents', fn (User $user): bool => DocumentAccess::role($user) === 'admin');

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DocumentDashboardController::class)->name('dashboard');
    Route::post('documents', DocumentUploadController::class)->middleware('throttle:20,1')->name('document-upload.store');
    Route::get('settings/desktop-editor', [DesktopEditorController::class, 'edit'])->name('desktop-editor.edit');
    Route::patch('settings/desktop-editor', [DesktopEditorController::class, 'update'])->name('desktop-editor.update');
    Route::post('documents/{document}/open', [DocumentOpenController::class, 'launch'])->whereNumber('document')->middleware('throttle:30,1')->name('document-open.launch');
    Route::get('documents/{document}/versions/{version}', [DocumentOpenController::class, 'revision'])->whereNumber(['document', 'version'])->middleware('can:administer-documents')->name('document-open.revision');
    Route::get('documents/{document}/preview', [DocumentOpenController::class, 'preview'])->whereNumber('document')->name('document-open.preview');
    Route::prefix('admin/documents')->name('document-admin.')->middleware('can:administer-documents')->group(function (): void {
        Route::get('/', [DocumentAdminController::class, 'index'])->name('index');
        Route::get('/{document}', [DocumentAdminController::class, 'show'])->whereNumber('document')->name('show');
        Route::patch('/staff/{user}', [DocumentAdminController::class, 'updateRole'])->name('role');
        Route::post('/staff/{user}/key', [DocumentAdminController::class, 'updateKey'])->name('key');
        Route::patch('/{document}', [DocumentAdminController::class, 'updateDocument'])->whereNumber('document')->name('update');
        Route::get('/{document}/versions/{version}', [DocumentOpenController::class, 'revision'])->whereNumber(['document', 'version'])->name('revision');
        Route::post('/{document}/versions/{version}/restore', [DocumentAdminController::class, 'restoreVersion'])->whereNumber(['document', 'version'])->name('restore');
        Route::put('/{document}/permissions', [DocumentAdminController::class, 'updateGrant'])->whereNumber('document')->name('grant');
    });
});

require __DIR__.'/settings.php';
