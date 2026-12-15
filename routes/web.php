<?php

use App\Http\Controllers\Admin\AnulacionController;
use App\Http\Controllers\Admin\AuditoriaController;
use App\Http\Controllers\Admin\ComidaController;
use App\Http\Controllers\Admin\ContingenciaController as AdminContingenciaController;
use App\Http\Controllers\Admin\HotelController;
use App\Http\Controllers\Admin\PanelController;
use App\Http\Controllers\Admin\PeriodoController;
use App\Http\Controllers\Admin\RestauranteController;
use App\Http\Controllers\Admin\UsuarioController;
use App\Http\Controllers\Auth\SesionController;
use App\Http\Controllers\Caja\EscanerController;
use App\Http\Controllers\ConsultaTarjetaController;
use App\Http\Controllers\Gerente\AjusteController;
use App\Http\Controllers\Recepcion\EmitirController;
use App\Http\Controllers\Reportes\ReporteController;
use App\Http\Controllers\Restaurante\ContingenciaController;
use App\Http\Controllers\Tableros\TableroHotelController;
use App\Http\Controllers\Tableros\TableroRestauranteController;
use App\Http\Controllers\Tarjetas\BuscarTarjetaController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    return redirect()->route($request->user()?->rutaInicio() ?? 'login');
})->name('inicio');

// Página del huésped: solo consulta, sin sesión (SPEC §3.2).
Route::get('/t/{token}', ConsultaTarjetaController::class)->middleware('throttle:30,1')->name('tarjeta.consulta');

Route::middleware('guest')->group(function () {
    Route::get('/login', [SesionController::class, 'create'])->name('login');
    Route::post('/login', [SesionController::class, 'store'])->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [SesionController::class, 'destroy'])->name('logout');

    // Buscar tarjeta, reenviar y pedir anulación (SPEC §3.3): recepción y administración (P2.3-08).
    $tarjetas = function () {
        Route::get('/tarjetas', [BuscarTarjetaController::class, 'index'])->name('tarjetas.index');
        Route::post('/tarjetas/buscar', [BuscarTarjetaController::class, 'buscar'])->middleware('throttle:60,1')->name('tarjetas.buscar');
        Route::get('/tarjetas/{tarjeta}/envios', [BuscarTarjetaController::class, 'envios'])->name('tarjetas.envios');
        Route::post('/tarjetas/{tarjeta}/reenvio', [BuscarTarjetaController::class, 'reenviar'])->middleware('throttle:30,1')->name('tarjetas.reenviar');
        Route::post('/tarjetas/{tarjeta}/anulacion', [BuscarTarjetaController::class, 'anular'])->name('tarjetas.anular');
    };

    // Reportes de los periodos cerrados (Fase 3.2): admin., gerente. y restaurante. (este último solo los suyos).
    $reportes = function () {
        Route::get('/reportes', [ReporteController::class, 'index'])->name('reportes.index');
        Route::get('/reportes/{periodo}', [ReporteController::class, 'show'])->whereNumber('periodo')->name('reportes.show');
        Route::get('/reportes/{periodo}/ver/{tipo}/{restaurante?}', [ReporteController::class, 'ver'])->whereNumber(['periodo', 'restaurante'])->name('reportes.ver');
        Route::get('/reportes/{periodo}/pdf/{tipo}/{restaurante?}', [ReporteController::class, 'descargar'])->whereNumber(['periodo', 'restaurante'])->name('reportes.pdf');
    };

    // admin_all entra a todas (lo resuelve el middleware `rol`).
    Route::middleware('rol:'.User::ADMIN_HOTEL)->prefix('admin')->name('admin.')->group(function () use ($tarjetas, $reportes) {
        Route::get('/', PanelController::class)->name('panel');
        Route::get('/hotel', [HotelController::class, 'edit'])->name('hotel.edit');
        Route::put('/hotel', [HotelController::class, 'update'])->name('hotel.update');
        Route::post('/hotel/probar-icg', [HotelController::class, 'probarIcg'])->middleware('throttle:6,1')->name('hotel.probar-icg');
        Route::get('/periodos', [PeriodoController::class, 'index'])->name('periodos.index');
        Route::get('/indicadores', [TableroHotelController::class, 'index'])->name('indicadores');
        Route::get('/indicadores/pdf', [TableroHotelController::class, 'pdf'])->name('indicadores.pdf');
        Route::get('/auditoria', [AuditoriaController::class, 'index'])->name('auditoria.index');
        Route::resource('restaurantes', RestauranteController::class)->except(['show', 'destroy']);
        Route::get('/restaurantes/{restaurante}/costos', [RestauranteController::class, 'costos'])->name('restaurantes.costos');
        Route::put('/restaurantes/{restaurante}/costos', [RestauranteController::class, 'guardarCostos'])->name('restaurantes.costos.guardar');
        Route::resource('comidas', ComidaController::class)->except(['show', 'destroy']);
        Route::resource('usuarios', UsuarioController::class)->except(['show', 'destroy']);
        Route::get('/anulaciones', [AnulacionController::class, 'index'])->name('anulaciones.index');
        Route::post('/anulaciones/{tarjeta}/aprobar', [AnulacionController::class, 'aprobar'])->name('anulaciones.aprobar');
        Route::post('/anulaciones/{tarjeta}/rechazar', [AnulacionController::class, 'rechazar'])->name('anulaciones.rechazar');
        Route::get('/contingencia', [AdminContingenciaController::class, 'index'])->name('contingencia.index');
        Route::post('/contingencia/{contingencia}/aprobar', [AdminContingenciaController::class, 'aprobar'])->name('contingencia.aprobar');
        Route::post('/contingencia/{contingencia}/rechazar', [AdminContingenciaController::class, 'rechazar'])->name('contingencia.rechazar');
        $tarjetas();
        $reportes();
    });

    Route::middleware('rol:'.User::GERENTE_HOTEL)->prefix('gerente')->name('gerente.')->group(function () use ($reportes) {
        Route::get('/indicadores', [TableroHotelController::class, 'index'])->name('indicadores');
        Route::get('/indicadores/pdf', [TableroHotelController::class, 'pdf'])->name('indicadores.pdf');
        Route::get('/ajustes', [AjusteController::class, 'index'])->name('ajustes.index');
        Route::post('/ajustes', [AjusteController::class, 'store'])->middleware('throttle:20,1')->name('ajustes.store');
        $reportes();
    });

    Route::middleware('rol:'.User::RECEPCIONISTA)->prefix('recepcion')->name('recepcion.')->group(function () use ($tarjetas) {
        Route::get('/emitir', [EmitirController::class, 'index'])->name('emitir');
        Route::post('/emitir/consultar', [EmitirController::class, 'consultar'])->name('emitir.consultar');
        Route::post('/emitir/limpiar', [EmitirController::class, 'limpiar'])->name('emitir.limpiar');
        Route::post('/emitir', [EmitirController::class, 'store'])->middleware('throttle:30,1')->name('emitir.store');
        Route::post('/tarjetas/{tarjeta}/reenviar', [EmitirController::class, 'reenviar'])->middleware('throttle:30,1')->name('reenviar');
        $tarjetas();
    });

    Route::middleware('rol:'.User::CAJERO_RESTAURANTE)->prefix('caja')->name('caja.')->group(function () {
        Route::get('/escaner', [EscanerController::class, 'index'])->name('escaner');
        Route::post('/leer', [EscanerController::class, 'leer'])->middleware('throttle:120,1')->name('leer');
        Route::post('/entregar', [EscanerController::class, 'entregar'])->middleware('throttle:60,1')->name('entregar');
    });

    Route::middleware('rol:'.User::ADMIN_RESTAURANTE)->prefix('restaurante')->name('restaurante.')->group(function () use ($reportes) {
        Route::get('/tablero', [TableroRestauranteController::class, 'index'])->name('tablero');
        Route::get('/tablero/pdf', [TableroRestauranteController::class, 'pdf'])->name('tablero.pdf');
        Route::get('/contingencia', [ContingenciaController::class, 'index'])->name('contingencia.index');
        Route::get('/contingencia/planilla', [ContingenciaController::class, 'planilla'])->name('contingencia.planilla');
        Route::post('/contingencia', [ContingenciaController::class, 'store'])->middleware('throttle:20,1')->name('contingencia.store');
        $reportes();
    });
});
