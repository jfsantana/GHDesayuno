{{-- Todos los envíos de una tarjeta, paginados (P2.3-15). --}}
<x-layouts.app titulo="Envíos de la tarjeta">
    <x-encabezado :titulo="'Envíos de la tarjeta '.$tarjeta->codigo">
        <a href="{{ route($ruta.'.index') }}" class="btn btn-secundario">Volver</a>
    </x-encabezado>

    <table class="tabla">
        <thead>
            <tr><th>Fecha</th><th>Canal</th><th>Destino</th><th>Tipo</th><th>Estado</th><th>Intentos</th><th>Pedido por</th></tr>
        </thead>
        <tbody>
            @foreach ($envios as $envio)
                <tr>
                    <td class="tabla-titulo">{{ $envio->created_at->format('d/m/Y H:i') }}</td>
                    <td data-label="Canal"><span>{{ $envio->canal === \App\Models\Envio::CORREO ? 'Correo' : 'WhatsApp' }}</span></td>
                    <td data-label="Destino"><span>{{ $envio->destino_enmascarado }}</span></td>
                    <td data-label="Tipo"><span>{{ $envio->tipo === \App\Models\Envio::REENVIO ? 'Reenvío' : 'Envío' }}</span></td>
                    <td data-label="Estado"><span>{{ $envio->nombreEstado() }}@if ($envio->ultimo_error && $envio->estado !== \App\Models\Envio::ENVIADO) · {{ $envio->ultimo_error }}@endif</span></td>
                    <td data-label="Intentos"><span>{{ $envio->intentos }}</span></td>
                    <td data-label="Pedido por"><span>{{ $envio->solicitante?->name ?? 'Sistema' }}</span></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{ $envios->links('components.paginacion') }}
</x-layouts.app>
