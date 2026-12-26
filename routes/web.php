<?php

use App\Http\Controllers\Admin\AnulacionController;
use App\Http\Controllers\Admin\AuditoriaController;
use App\Http\Controllers\Admin\ComidaController;
use App\Http\Controllers\Admin\ContingenciaController as AdminContingenciaController;
use App\Http\Controllers\Admin\DesayunoHabitacionController;
use App\Http\Controllers\Admin\HotelController;
use App\Http\Controllers\Admin\PanelController;
use App\Http\Controllers\Admin\PeriodoController;
use App\Http\Controllers\Admin\RestauranteController;
use App\Http\Controllers\Admin\TipoComidaController;
use App\Http\Controllers\Admin\UsuarioController;
use App\Http\Controllers\Auth\SesionController;
use App\Http\Controllers\Caja\EscanerController;
use App\Http\Controllers\ConsultaTarjetaController;
use App\Http\Controllers\IconoController;
use App\Http\Controllers\Pagos\CierrePagoController;
use App\Http\Controllers\Restaurante\ContingenciaController;
use App\Http\Controllers\Restaurante\CorreccionController;
use App\Http\Controllers\Tableros\ProyeccionController;
use App\Http\Controllers\Tableros\TableroHotelController;
use App\Http\Controllers\Tableros\TableroRestauranteController;
use App\Http\Controllers\Tarjetas\BeneficiarioController;
use App\Http\Controllers\Tarjetas\BuscarTarjetaController;
use App\Http\Controllers\Tarjetas\TicketManualController;
use App\Models\User;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::get('/', function (Request $request) {
    return redirect()->route($request->user()?->rutaInicio() ?? 'login');
})->name('inicio');

// Icono de la pestaña: el logo del hotel o sus iniciales. Sin sesión ni cookies: lo pide el navegador solo.
$sinSesion = [
    EncryptCookies::class,
    AddQueuedCookiesToResponse::class,
    StartSession::class,
    ShareErrorsFromSession::class,
    PreventRequestForgery::class,
];
Route::get('/icono', IconoController::class)->withoutMiddleware($sinSesion)->middleware('throttle:60,1')->name('icono');
Route::get('/favicon.ico', IconoController::class)->withoutMiddleware($sinSesion)->middleware('throttle:60,1');

// Página del huésped: solo consulta, sin sesión (SPEC §3.2).
Route::get('/t/{token}', ConsultaTarjetaController::class)->middleware('throttle:30,1')->name('tarjeta.consulta');

Route::middleware('guest')->group(function () {
    Route::get('/login', [SesionController::class, 'create'])->name('login');
    Route::post('/login', [SesionController::class, 'store'])->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [SesionController::class, 'destroy'])->name('logout');

    // Buscar ticket por reserva, habitación o código; ocupantes, reenviar, imprimir y pedir anulación (V0.1 R15 a R17).
    $tarjetas = function () {
        Route::get('/tarjetas', [BuscarTarjetaController::class, 'index'])->name('tarjetas.index');
        Route::post('/tarjetas/buscar', [BuscarTarjetaController::class, 'buscar'])->middleware('throttle:60,1')->name('tarjetas.buscar');
        Route::get('/tarjetas/{tarjeta}/envios', [BuscarTarjetaController::class, 'envios'])->name('tarjetas.envios');
        Route::post('/tarjetas/{tarjeta}/reenvio', [BuscarTarjetaController::class, 'reenviar'])->middleware('throttle:30,1')->name('tarjetas.reenviar');
        Route::post('/tarjetas/{tarjeta}/anulacion', [BuscarTarjetaController::class, 'anular'])->name('tarjetas.anular');
        Route::post('/tarjetas/{tarjeta}/ocupante', [BuscarTarjetaController::class, 'corregirOcupante'])->middleware('throttle:30,1')->name('tarjetas.ocupante');
        Route::get('/tarjetas/{tarjeta}/imprimir', [BuscarTarjetaController::class, 'imprimir'])->name('tarjetas.imprimir');
        Route::post('/tarjetas/{tarjeta}/conciliar', [BuscarTarjetaController::class, 'conciliar'])->name('tarjetas.conciliar');
    };

    // Tickets manuales y sus beneficiarios (V0.1 R24 a R28): recepción y gerente.
    $manuales = function () {
        Route::get('/tickets-manuales', [TicketManualController::class, 'index'])->name('manuales.index');
        Route::get('/tickets-manuales/nuevo', [TicketManualController::class, 'create'])->name('manuales.create');
        Route::post('/tickets-manuales', [TicketManualController::class, 'store'])->middleware('throttle:30,1')->name('manuales.store');
        Route::resource('beneficiarios', BeneficiarioController::class)->except(['show', 'destroy']);
    };

    // admin_all entra a todas (lo resuelve el middleware `rol`).
    Route::middleware('rol:'.User::ADMIN_HOTEL)->prefix('admin')->name('admin.')->group(function () use ($tarjetas) {
        Route::get('/', PanelController::class)->name('panel');
        Route::get('/hotel', [HotelController::class, 'edit'])->name('hotel.edit');
        Route::put('/hotel', [HotelController::class, 'update'])->name('hotel.update');
        Route::post('/hotel/probar-icg', [HotelController::class, 'probarIcg'])->middleware('throttle:6,1')->name('hotel.probar-icg');
        Route::get('/periodos', [PeriodoController::class, 'index'])->name('periodos.index');
        Route::get('/indicadores', [TableroHotelController::class, 'index'])->name('indicadores');
        Route::get('/indicadores/pdf', [TableroHotelController::class, 'pdf'])->name('indicadores.pdf');
        Route::get('/auditoria', [AuditoriaController::class, 'index'])->name('auditoria.index');
        Route::get('/desayunos-habitacion', [DesayunoHabitacionController::class, 'index'])->name('desayunos.index');
        Route::post('/desayunos-habitacion/releer', [DesayunoHabitacionController::class, 'releer'])->middleware('throttle:30,1')->name('desayunos.releer');
        Route::resource('restaurantes', RestauranteController::class)->except(['show', 'destroy']);
        Route::get('/restaurantes/{restaurante}/costos', [RestauranteController::class, 'costos'])->name('restaurantes.costos');
        Route::put('/restaurantes/{restaurante}/costos', [RestauranteController::class, 'guardarCostos'])->name('restaurantes.costos.guardar');
        Route::get('/comidas/articulos-icg', [ComidaController::class, 'articulos'])->middleware('throttle:60,1')->name('comidas.articulos');
        Route::resource('comidas', ComidaController::class)->except(['show', 'destroy']);
        // Tipos de comida con su horario (Fase 4.8).
        Route::resource('tipos-comida', TipoComidaController::class)->except(['show', 'destroy'])->parameters(['tipos-comida' => 'tipo']);
        Route::resource('usuarios', UsuarioController::class)->except(['show', 'destroy']);
        Route::get('/anulaciones', [AnulacionController::class, 'index'])->name('anulaciones.index');
        Route::post('/anulaciones/{tarjeta}/aprobar', [AnulacionController::class, 'aprobar'])->name('anulaciones.aprobar');
        Route::post('/anulaciones/{tarjeta}/rechazar', [AnulacionController::class, 'rechazar'])->name('anulaciones.rechazar');
        Route::get('/contingencia', [AdminContingenciaController::class, 'index'])->name('contingencia.index');
        Route::post('/contingencia/{contingencia}/aprobar', [AdminContingenciaController::class, 'aprobar'])->name('contingencia.aprobar');
        Route::post('/contingencia/{contingencia}/rechazar', [AdminContingenciaController::class, 'rechazar'])->name('contingencia.rechazar');
        $tarjetas();
    });

    Route::middleware('rol:'.User::GERENTE_HOTEL)->prefix('gerente')->name('gerente.')->group(function () use ($manuales) {
        Route::get('/indicadores', [TableroHotelController::class, 'index'])->name('indicadores');
        Route::get('/indicadores/pdf', [TableroHotelController::class, 'pdf'])->name('indicadores.pdf');
        Route::get('/proyeccion', [ProyeccionController::class, 'index'])->name('proyeccion');
        $manuales();
        Route::get('/tickets-manuales/{tarjeta}/imprimir', [TicketManualController::class, 'imprimir'])->name('manuales.imprimir');
        Route::post('/tickets-manuales/{tarjeta}/anular', [TicketManualController::class, 'anular'])->name('manuales.anular');
        // Las anulaciones de tickets manuales las aprueba el gerente (Fase 4.4, decisión 3).
        Route::get('/anulaciones', [AnulacionController::class, 'index'])->name('anulaciones.index');
        Route::post('/anulaciones/{tarjeta}/aprobar', [AnulacionController::class, 'aprobar'])->name('anulaciones.aprobar');
        Route::post('/anulaciones/{tarjeta}/rechazar', [AnulacionController::class, 'rechazar'])->name('anulaciones.rechazar');
        // Solo el gerente revierte un cierre de pago (V0.1 R37).
        Route::get('/cierres', [CierrePagoController::class, 'index'])->name('cierres.index');
        Route::get('/cierres/{cierre}/pdf', [CierrePagoController::class, 'descargar'])->name('cierres.descargar');
        Route::post('/cierres/{cierre}/revertir', [CierrePagoController::class, 'revertir'])->name('cierres.revertir');
    });

    // Administrador financiero (V0.1 §2.9): indicadores, cierre de pago y ajustes de cuadre (Fase 4.6).
    Route::middleware('rol:'.User::ADMIN_FINANCIERO)->prefix('financiero')->name('financiero.')->group(function () {
        Route::get('/indicadores', [TableroHotelController::class, 'index'])->name('indicadores');
        Route::get('/indicadores/pdf', [TableroHotelController::class, 'pdf'])->name('indicadores.pdf');
        Route::get('/cierres', [CierrePagoController::class, 'index'])->name('cierres.index');
        Route::get('/cierres/nuevo', [CierrePagoController::class, 'create'])->name('cierres.create');
        Route::post('/cierres', [CierrePagoController::class, 'store'])->middleware('throttle:20,1')->name('cierres.store');
        Route::get('/cierres/{cierre}/pdf', [CierrePagoController::class, 'descargar'])->name('cierres.descargar');
        Route::get('/ajustes', [CierrePagoController::class, 'ajustes'])->name('ajustes.index');
        Route::post('/ajustes', [CierrePagoController::class, 'ajustar'])->middleware('throttle:30,1')->name('ajustes.store');
    });

    Route::middleware('rol:'.User::RECEPCIONISTA)->prefix('recepcion')->name('recepcion.')->group(function () use ($tarjetas, $manuales) {
        $tarjetas();
        $manuales();
    });

    Route::middleware('rol:'.User::CAJERO_RESTAURANTE)->prefix('caja')->name('caja.')->group(function () {
        Route::get('/escaner', [EscanerController::class, 'index'])->name('escaner');
        Route::post('/leer', [EscanerController::class, 'leer'])->middleware('throttle:120,1')->name('leer');
        Route::post('/entregar', [EscanerController::class, 'entregar'])->middleware('throttle:60,1')->name('entregar');
    });

    Route::middleware('rol:'.User::ADMIN_RESTAURANTE)->prefix('restaurante')->name('restaurante.')->group(function () {
        Route::get('/tablero', [TableroRestauranteController::class, 'index'])->name('tablero');
        Route::get('/tablero/pdf', [TableroRestauranteController::class, 'pdf'])->name('tablero.pdf');
        Route::get('/contingencia', [ContingenciaController::class, 'index'])->name('contingencia.index');
        Route::get('/contingencia/planilla', [ContingenciaController::class, 'planilla'])->name('contingencia.planilla');
        Route::post('/contingencia', [ContingenciaController::class, 'store'])->middleware('throttle:20,1')->name('contingencia.store');
        // Corrección de entregas hechas por error (Fase 4.8).
        Route::get('/correcciones', [CorreccionController::class, 'index'])->name('correcciones.index');
        Route::post('/correcciones/{consumo}', [CorreccionController::class, 'store'])->middleware('throttle:30,1')->name('correcciones.store');
        // Sus cierres pagados y el reporte (V0.1 R39).
        Route::get('/cierres', [CierrePagoController::class, 'index'])->name('cierres.index');
        Route::get('/cierres/{cierre}/pdf', [CierrePagoController::class, 'descargar'])->name('cierres.descargar');
    });
});
