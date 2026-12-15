{{-- Contacto de la tarjeta (CLAUDE.md regla 7b): enmascarado, con su origen; recepción lo corrige o lo escribe. --}}
@php
    $telefono = $contacto?->telefono();
    $correo = $contacto?->correo();
    $origen = fn (string $canal) => match ($contacto?->origen($canal)) {
        'reserva' => 'de la reserva',
        'ocupante' => 'del huésped principal',
        default => null,
    };
@endphp

<fieldset class="space-y-4">
    <legend class="text-lg font-extrabold">Contacto para enviar la tarjeta</legend>

    <div class="grid gap-4 sm:grid-cols-2">
        <x-campo nombre="telefono" etiqueta="Teléfono (WhatsApp)"
                 :ayuda="$telefono ? 'En el ICG: '.\App\Support\Enmascarar::telefono($telefono).' ('.$origen('telefono').'). Escribe otro solo si hay que corregirlo.' : 'La reserva no tiene teléfono: escríbelo con código de país.'">
            <input id="telefono" name="telefono" type="tel" inputmode="tel" maxlength="30" autocomplete="off"
                   value="{{ old('telefono') }}" placeholder="{{ $telefono ? 'Dejar vacío para usar el del ICG' : '+58 412 0000000' }}"
                   @required(! $telefono) class="campo" @error('telefono') aria-invalid="true" @enderror>
        </x-campo>

        <x-campo nombre="correo" etiqueta="Correo"
                 :ayuda="$correo ? 'En el ICG: '.\App\Support\Enmascarar::correo($correo).' ('.$origen('correo').'). Escribe otro solo si hay que corregirlo.' : 'La reserva no tiene correo: escríbelo.'">
            <input id="correo" name="correo" type="email" maxlength="255" autocomplete="off"
                   value="{{ old('correo') }}" placeholder="{{ $correo ? 'Dejar vacío para usar el del ICG' : 'huesped@correo.com' }}"
                   @required(! $correo) class="campo" @error('correo') aria-invalid="true" @enderror>
        </x-campo>
    </div>

    <label class="flex min-h-12 items-start gap-3 font-semibold">
        <input type="hidden" name="guardar_en_icg" value="0">
        <input type="checkbox" name="guardar_en_icg" value="1" class="mt-1 size-5" @checked(! session('contacto_no_guardado') && old('guardar_en_icg', '1') === '1')>
        <span>Guardar en la reserva del ICG lo que escriba aquí
            @if (session('contacto_no_guardado'))
                <span class="block text-sm text-amber-800">No se pudo guardar en el ICG. Reintenta marcando esta casilla, o déjala sin marcar para enviar la tarjeta sin guardarlo.</span>
            @endif
        </span>
    </label>
</fieldset>
