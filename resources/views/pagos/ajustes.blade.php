{{-- Ajustes de cuadre del financiero (V0.1 R38): a un día no pagado; cada uno avisa al gerente. --}}
@php $d = fn ($v) => \App\Support\Dinero::formato($v); @endphp
<x-layouts.app titulo="Ajustes de cuadre">
    <x-encabezado titulo="Ajustes de cuadre" subtitulo="Monto en USD a un día no pagado del restaurante. Cada ajuste le llega por correo al gerente." />

    @error('ajuste')
        <p role="alert" class="rounded-2xl border-2 border-red-600 bg-red-50 p-4 font-bold text-red-900">{{ $message }}</p>
    @enderror

    <form method="POST" action="{{ route('financiero.ajustes.store') }}" class="panel max-w-3xl space-y-4" data-una-vez>
        @csrf
        <div class="grid gap-3 sm:grid-cols-3">
            <x-campo nombre="restaurante" etiqueta="Restaurante">
                <select id="restaurante" name="restaurante" class="campo" required>
                    <option value="">Elige…</option>
                    @foreach ($restaurantes as $r)
                        <option value="{{ $r->id }}" @selected((int) old('restaurante') === $r->id)>{{ $r->nombre }}</option>
                    @endforeach
                </select>
            </x-campo>
            <x-entrada nombre="dia" etiqueta="Día" type="date" :max="$hoy" required />
            <x-entrada nombre="monto" etiqueta="Monto (USD)" inputmode="decimal" maxlength="12" required ayuda="Negativo para descontar. Ej. -12,50" />
        </div>
        <x-campo nombre="motivo" etiqueta="Motivo">
            <textarea id="motivo" name="motivo" rows="2" minlength="10" maxlength="500" required class="campo">{{ old('motivo') }}</textarea>
        </x-campo>
        <x-acciones-formulario texto="Registrar ajuste" />
    </form>

    @if ($ajustes->isEmpty())
        <x-vacio icono="ok" titulo="Sin ajustes"><p>Aún no hay ajustes de cuadre.</p></x-vacio>
    @else
        <table class="tabla">
            <thead><tr><th>Día</th><th>Restaurante</th><th>USD</th><th>Motivo</th><th>Hecho por</th><th>Pago</th></tr></thead>
            <tbody>
                @foreach ($ajustes as $a)
                    <tr>
                        <td class="tabla-titulo">{{ $a->dia?->format('d/m/Y') ?? 'Semana '.$a->periodo?->codigo }}</td>
                        <td data-label="Restaurante"><span>{{ $a->restaurante->nombre }}</span></td>
                        <td data-label="USD"><span>{{ $d($a->monto_usd) }}</span></td>
                        <td data-label="Motivo"><span>{{ $a->motivo }}</span></td>
                        <td data-label="Hecho por"><span>{{ $a->creador?->name }} · {{ $a->created_at?->format('d/m/Y H:i') }}</span></td>
                        <td data-label="Pago"><span>{{ $a->cierre ? 'Cierre N.º '.$a->cierre_pago_id : 'Pendiente' }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        {{ $ajustes->links('components.paginacion') }}
    @endif
</x-layouts.app>
