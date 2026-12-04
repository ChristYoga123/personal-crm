<?php

use App\Http\Controllers\DocumentController;
use App\Http\Controllers\ExtensionConnectController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\VerificationController;
use App\Models\Setting;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/client');

Route::get('/undangan/{user}', [InvitationController::class, 'accept'])->middleware(['signed', 'throttle:20,1'])->name('invitation.accept');

Route::get('/privasi', fn () => view('privacy', ['business' => Setting::get(Setting::BusinessProfile)]))->name('privacy');

Route::get('/documents/bast/{bast}', [DocumentController::class, 'bast'])->name('documents.bast');
Route::get('/documents/invoice/{invoice}', [DocumentController::class, 'invoice'])->name('documents.invoice');
Route::get('/documents/contract/{contractVersion}', [DocumentController::class, 'contract'])->name('documents.contract');

Route::middleware('throttle:30,1')->group(function () {
    Route::get('/verifikasi', [VerificationController::class, 'index'])->name('verify.index');
    Route::get('/verifikasi/{hash}', [VerificationController::class, 'show'])->name('verify.show');
});

Route::middleware('throttle:20,1')->group(function () {
    Route::get('/ext/connect', [ExtensionConnectController::class, 'show'])->name('ext.connect');
    Route::post('/ext/connect', [ExtensionConnectController::class, 'store'])->name('ext.connect.store');
    Route::post('/ext/connect/switch', [ExtensionConnectController::class, 'switchAccount'])->name('ext.connect.switch');
});
