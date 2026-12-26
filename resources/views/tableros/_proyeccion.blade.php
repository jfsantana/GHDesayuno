{{-- Proyección de comidas por día (en casa y por llegar). La usan el tablero del restaurante y el del gerente. Solo cantidades. --}}
<section class="space-y-3" aria-labelledby="proyeccion">
        <div>
            <h2 id="proyeccion" class="text-lg font-extrabold">Proyección de comidas</h2>
            <p class="text-sm font-semibold text-stone-600">
                Comidas a las que tienen derecho los huéspedes del hotel, por día, para que el restaurante se prepare.
                Se pueden canjear en cualquiera de los restaurantes del hotel. Hasta {{ \App\Support\Tableros\Proyeccion::DIAS_MAXIMOS }} días desde hoy.
            </p>
        </div>

        <form method="GET" class="flex flex-wrap items-end gap-2" aria-label="Rango de la proyección">
            @if (request('periodo'))<input type="hidden" name="periodo" value="{{ request('periodo') }}">@endif
            @if (request('restaurante'))<input type="hidden" name="restaurante" value="{{ request('restaurante') }}">@endif
            <div>
                <label for="desde" class="etiqueta">Desde</label>
                <input id="desde" type="date" name="desde" class="campo" value="{{ $proyeccion->desde->toDateString() }}"
                    min="{{ now()->toDateString() }}" max="{{ \App\Support\Tableros\Proyeccion::limite()->toDateString() }}">
            </div>
            <div>
                <label for="hasta" class="etiqueta">Hasta</label>
                <input id="hasta" type="date" name="hasta" class="campo" value="{{ $proyeccion->hasta->toDateString() }}"
                    min="{{ now()->toDateString() }}" max="{{ \App\Support\Tableros\Proyeccion::limite()->toDateString() }}">
            </div>
            <button type="submit" class="btn btn-primario px-4">Consultar</button>
        </form>

        @if ($erroresRango)
            <div role="alert" class="rounded-2xl border-2 border-red-600 bg-red-50 p-4 font-bold text-red-900">
                @foreach ($erroresRango as $error)<p>{{ $error }}</p>@endforeach
                <p class="mt-1 text-sm">Se muestra el rango por defecto: de hoy a {{ \App\Support\Tableros\Proyeccion::DIAS_POR_DEFECTO }} días.</p>
            </div>
        @endif

        <p class="text-sm font-bold text-stone-700">
            Del {{ $proyeccion->desde->format('d/m/Y') }} al {{ $proyeccion->hasta->format('d/m/Y') }} ·
            {{ $totalProyectado }} comida(s) por régimen en el rango.
        </p>

        <div class="overflow-x-auto rounded-2xl border border-stone-200 bg-white">
            <table class="reporte">
                <thead>
                    <tr><th rowspan="2">Día</th><th rowspan="2">Comida</th><th class="n" colspan="2">Por régimen</th><th class="n" colspan="2">Adicionales vigentes</th></tr>
                    <tr><th class="n">En casa</th><th class="n">Por llegar</th><th class="n">En casa</th><th class="n">Por llegar</th></tr>
                </thead>
                <tbody>
                    @forelse ($proyectadas as $f)
                        <tr>
                            <td>{{ $f->dia->format('d/m/Y') }}</td>
                            <td>{{ \App\Models\Producto::etiquetaTipo($f->tipo) }}</td>
                            <td class="n">{{ $f->regimen_casa }}</td>
                            <td class="n">{{ $f->regimen_llegar }}</td>
                            <td class="n">{{ $f->adicionales_casa }}</td>
                            <td class="n">{{ $f->adicionales_llegar }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6">Sin comidas proyectadas en ese rango.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $proyectadas->links('components.paginacion') }}
        <p class="text-xs font-semibold text-stone-500">
            <strong>En casa:</strong> huéspedes que ya hicieron check-in. <strong>Por llegar:</strong> reservas futuras que todavía no llegan; son una previsión y pueden cambiar o no presentarse.
            Los adicionales son comidas cargadas aparte en la reserva: se pueden retirar cualquiera de sus días, así que no se suman entre días.
            Es una proyección con lo que hoy dice el ICG; cambia si la reserva cambia.
        </p>
    </section>
