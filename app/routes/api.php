<?php

use App\Http\Controllers\Api\ExtensionController;
use App\Http\Middleware\EnsureExtensionClient;
use Illuminate\Support\Facades\Route;

Route::prefix('ext')
    ->middleware(['auth:sanctum', EnsureExtensionClient::class, 'throttle:60,1'])
    ->group(function (): void {
        Route::get('me', [ExtensionController::class, 'me'])->name('ext.me');
        Route::get('projects', [ExtensionController::class, 'projects'])->name('ext.projects');
        Route::post('projects/{project}/tickets', [ExtensionController::class, 'storeTicket'])->middleware('throttle:10,1')->name('ext.tickets.store');
        Route::post('logout', [ExtensionController::class, 'logout'])->name('ext.logout');
    });
