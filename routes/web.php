<?php

use App\Http\Controllers\Admin\CategoriaController;
use App\Http\Controllers\Admin\EmpresaController;
use App\Http\Controllers\Admin\EventoController;
use App\Http\Controllers\Admin\ProductoController;
use App\Http\Controllers\Admin\PuestoController as AdminPuestoController;
use App\Http\Controllers\Admin\ReporteController;
use App\Http\Controllers\Admin\TarjetaController;
use App\Http\Controllers\Admin\UsuarioController;
use App\Http\Controllers\Auth\SesionController;
use App\Http\Controllers\CajaController;
use App\Http\Controllers\ConsultaTarjetaController;
use App\Http\Controllers\PuestoController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    return redirect()->route($request->user()?->rutaInicio() ?? 'login');
})->name('inicio');

// Consulta pública del cliente: es la dirección impresa en cada QR.
Route::get('/t/{codigo}', ConsultaTarjetaController::class)->name('tarjeta.publica');

Route::middleware('guest')->group(function () {
    Route::get('/login', [SesionController::class, 'create'])->name('login');
    Route::post('/login', [SesionController::class, 'store'])->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [SesionController::class, 'destroy'])->name('logout');

    Route::middleware('rol:caja,admin')->prefix('caja')->name('caja.')->group(function () {
        Route::get('/', [CajaController::class, 'index'])->name('index');
        Route::get('catalogo', [CajaController::class, 'catalogo'])->name('catalogo');
        Route::get('buscar', [CajaController::class, 'buscar'])->name('buscar');
        Route::post('procesar', [CajaController::class, 'procesar'])->name('procesar');
    });

    // `empresa` deja fijada la iglesia (el superadmin debe haber elegido una).
    Route::middleware(['rol:puesto,admin,superadmin', 'empresa'])->prefix('puesto')->name('puesto.')->group(function () {
        Route::get('/', [PuestoController::class, 'index'])->name('index');
        Route::get('consultar/{codigo}', [PuestoController::class, 'consultar'])->name('consultar');
        Route::post('entregar', [PuestoController::class, 'entregar'])->name('entregar');
    });

    Route::prefix('admin')->name('admin.')->middleware('rol:admin,superadmin')->group(function () {
        Route::get('dashboard', [ReporteController::class, 'index'])->name('dashboard');
        Route::get('dashboard/exportar', [ReporteController::class, 'exportar'])->middleware('empresa')->name('dashboard.exportar');

        Route::resource('empresas', EmpresaController::class)->only(['index', 'edit', 'update'])
            ->whereNumber('empresa');

        Route::middleware('rol:superadmin')->group(function () {
            Route::resource('empresas', EmpresaController::class)->only(['create', 'store', 'destroy'])
                ->whereNumber('empresa');
            Route::post('empresas/{empresa}/seleccionar', [EmpresaController::class, 'seleccionar'])
                ->whereNumber('empresa')->name('empresas.seleccionar');
        });

        // Todo lo siguiente opera únicamente dentro de la empresa de trabajo.
        Route::middleware('empresa')->group(function () {
            Route::resource('eventos', EventoController::class)->except('show')->whereNumber('evento');
            Route::post('eventos/{evento}/activar', [EventoController::class, 'activar'])
                ->whereNumber('evento')->name('eventos.activar');
            Route::post('eventos/{evento}/desactivar', [EventoController::class, 'desactivar'])
                ->whereNumber('evento')->name('eventos.desactivar');

            Route::resource('puestos', AdminPuestoController::class)->except('show')->whereNumber('puesto');
            Route::resource('productos', ProductoController::class)->except('show')->whereNumber('producto');

            Route::resource('categorias', CategoriaController::class)->only(['index', 'store', 'edit', 'update', 'destroy'])->whereNumber('categoria');
            Route::post('categorias/sugeridas', [CategoriaController::class, 'sugeridas'])->name('categorias.sugeridas');
            Route::post('categorias/{categoria}/mover/{direccion}', [CategoriaController::class, 'mover'])
                ->whereNumber('categoria')->whereIn('direccion', ['arriba', 'abajo'])->name('categorias.mover');
            Route::resource('usuarios', UsuarioController::class)->except('show')->whereNumber('usuario');

            Route::get('tarjetas', [TarjetaController::class, 'index'])->name('tarjetas.index');
            Route::post('tarjetas/generar', [TarjetaController::class, 'generar'])->name('tarjetas.generar');
            Route::get('tarjetas/imprimir', [TarjetaController::class, 'imprimir'])->name('tarjetas.imprimir');
        });
    });
});
