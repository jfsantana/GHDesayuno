<?php

use App\Http\Controllers\Admin\UsuarioController;
use App\Http\Controllers\Auth\SesionController;
use App\Models\User;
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

    // admin_all entra a todas (lo resuelve el middleware `rol`).
    Route::middleware('rol:'.User::ADMIN_HOTEL)->prefix('admin')->name('admin.')->group(function () {
        Route::view('/', 'provisional', ['titulo' => 'Panel', 'fase' => '1.3'])->name('panel');
        Route::resource('usuarios', UsuarioController::class)->except(['show', 'destroy']);
    });

    Route::middleware('rol:'.User::GERENTE_HOTEL)->prefix('gerente')->name('gerente.')->group(function () {
        Route::view('/indicadores', 'provisional', ['titulo' => 'Indicadores', 'fase' => '3.3'])->name('indicadores');
    });

    Route::middleware('rol:'.User::RECEPCIONISTA)->prefix('recepcion')->name('recepcion.')->group(function () {
        Route::view('/vender', 'provisional', ['titulo' => 'Vender', 'fase' => '2.1'])->name('vender');
    });

    Route::middleware('rol:'.User::CAJERO_RESTAURANTE)->prefix('caja')->name('caja.')->group(function () {
        Route::view('/escaner', 'provisional', ['titulo' => 'Escáner', 'fase' => '2.4'])->name('escaner');
    });

    Route::middleware('rol:'.User::ADMIN_RESTAURANTE)->prefix('restaurante')->name('restaurante.')->group(function () {
        Route::view('/tablero', 'provisional', ['titulo' => 'Tablero', 'fase' => '3.3'])->name('tablero');
    });
});
