<?php

use App\Http\Controllers\Auth\SesionController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    return redirect()->route($request->user()?->rutaInicio() ?? 'login');
})->name('inicio');

Route::middleware('guest')->group(function () {
    Route::get('/login', [SesionController::class, 'create'])->name('login');
    Route::post('/login', [SesionController::class, 'store'])->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [SesionController::class, 'destroy'])->name('logout');

    // Pantalla provisional común a todos los roles. La 1.2 pone la pantalla propia de cada rol.
    Route::view('/panel', 'inicio.panel')->name('inicio.panel');
});
