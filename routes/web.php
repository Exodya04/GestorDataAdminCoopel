<?php

use App\Http\Controllers\ClassifyController;
use App\Http\Controllers\DocumentScanController;
use App\Http\Controllers\ScanController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
    ]);
})->name('home');

// Escáner público: cualquiera puede escanear sin iniciar sesión.
Route::get('/escaner', [ScanController::class, 'create'])->name('escaner');
Route::post('/escaner/clasificar', [ClassifyController::class, 'store'])
    ->middleware('throttle:clasificador')
    ->name('escaner.clasificar');
Route::post('/escaner/extraer', [ScanController::class, 'store'])
    ->middleware('throttle:escaner')
    ->name('escaner.extraer');

// Consulta de escaneos: solo con sesión iniciada.
Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
])->group(function () {
    Route::get('/dashboard', [DocumentScanController::class, 'index'])->name('dashboard');
    Route::get('/escaneos/{scan}', [DocumentScanController::class, 'show'])->name('escaneos.show');
});
