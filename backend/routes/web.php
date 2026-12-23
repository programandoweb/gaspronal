<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json([
    'name' => 'Gaspronal API',
    'status' => 'ok',
]));

// One-time backend-only content migration; no Next.js route, queue or console required.
Route::prefix('content-sync')->name('content-sync.')
    ->middleware(\App\Http\Middleware\ContentSyncAccess::class)->group(function (): void {
        $controller = \App\Http\Controllers\ContentSyncController::class;
        Route::get('/', [$controller, 'index'])->name('index');
        Route::post('login', [$controller, 'login'])->middleware('throttle:login')->name('login');
        Route::post('logout', [$controller, 'logout'])->name('logout');
        Route::post('export', [$controller, 'createExport'])->middleware('throttle:5,1')->name('create-export');
        Route::post('revoke', [$controller, 'revoke'])->name('revoke');
        Route::get('export/manifest', [$controller, 'manifest'])->middleware('throttle:60,1')->name('export.manifest');
        Route::get('export/media/{index}', [$controller, 'media'])->whereNumber('index')->middleware('throttle:240,1')->name('export.media');
        Route::post('prepare', [$controller, 'prepare'])->middleware('throttle:5,1')->name('prepare');
        Route::get('runs/{id}', [$controller, 'run'])->whereUuid('id')->name('run');
        Route::post('runs/{id}/step', [$controller, 'step'])->whereUuid('id')->middleware('throttle:240,1')->name('step');
        Route::get('runs/{id}/backup', [$controller, 'backup'])->whereUuid('id')->name('backup');
        Route::post('close', [$controller, 'close'])->name('close');
    });
