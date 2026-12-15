{{-- Alerta de tasa vieja para el administrador (Fase 3.1, DECISIONES §2.22). La tasa sale solo de COTIZACIONES del ICG. --}}
@php
    $usuario = auth()->user();
    $mostrar = $usuario && in_array($usuario->rol, [\App\Models\User::ADMIN_HOTEL, \App\Models\User::ADMIN_ALL], true);
    if ($mostrar) {
        $tasas = app(\App\Support\Entregas\TasaDelDia::class);
        $tasa = $tasas->ultima();
        $dias = $tasas->diasSinActualizar($tasa);
        $mostrar = $tasas->vieja($tasa);
    }
@endphp

@if ($mostrar)
    <div role="alert" class="flex items-start gap-3 rounded-2xl border-2 border-amber-500 bg-amber-100 p-4 font-bold text-amber-950">
        <x-icono nombre="alerta" class="size-6 shrink-0" />
        @if ($tasa)
            <p>La última tasa del dólar en COTIZACIONES del ICG es del {{ $tasa->fecha->format('d/m/Y') }} (hace {{ $dias }} días). Los consumos se siguen registrando con esa tasa. Revisa que el ICG esté recibiendo la tasa del BCV.</p>
        @else
            <p>No hay tasa del dólar en COTIZACIONES del ICG: los restaurantes no pueden registrar entregas hasta que el ICG tenga la tasa.</p>
        @endif
    </div>
@endif
