@php
    $nueva = ! $empresa->exists;
    $esSuperadmin = auth()->user()->rol === 'superadmin';
    $logoActual = $nueva ? null : \App\Support\Marca::de($empresa)->logo;
@endphp

<x-layouts.app :titulo="$nueva ? 'Nueva iglesia' : 'Datos de la iglesia'">
    <x-admin.encabezado :titulo="$nueva ? 'Nueva iglesia' : 'Datos de la iglesia'" subtitulo="Así se verá en el sistema y en las tarjetas." />

    <form method="POST" action="{{ $nueva ? route('admin.empresas.store') : route('admin.empresas.update', $empresa) }}" enctype="multipart/form-data" class="panel max-w-2xl space-y-5">
        @csrf
        @unless ($nueva)
            @method('PUT')
        @endunless

        <x-entrada nombre="nombre" etiqueta="Nombre" :valor="$empresa->nombre" maxlength="255" required />

        @if ($esSuperadmin)
            <x-entrada nombre="slug" etiqueta="Identificador" :valor="$empresa->slug" maxlength="100" autocapitalize="none" spellcheck="false"
                       ayuda="Se usa en la dirección de acceso. Si lo dejas vacío, se crea a partir del nombre." />
        @endif

        <x-campo nombre="logo" etiqueta="Logo" ayuda="Imagen JPG, PNG o WEBP de máximo 2 MB. Se ve mejor si es cuadrada.">
            <div class="flex flex-wrap items-center gap-4">
                @if ($logoActual)
                    <figure class="text-center">
                        <img src="{{ $logoActual }}" alt="Logo actual" class="size-24 rounded-2xl border border-stone-200 bg-white object-contain p-1">
                        <figcaption class="text-xs font-bold text-stone-600">Actual</figcaption>
                    </figure>
                @endif
                <img alt="Vista previa del logo nuevo" class="size-24 rounded-2xl border-2 border-acento bg-white object-contain p-1" data-logo-vista hidden>
            </div>

            <input id="logo" name="logo" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                   class="mt-3 block w-full min-w-0 rounded-xl border-2 border-dashed border-stone-300 bg-white p-2 font-semibold file:mr-3 file:min-h-12 file:cursor-pointer file:rounded-lg file:border-0 file:bg-stone-200 file:px-4 file:font-extrabold"
                   data-logo-entrada data-max-bytes="{{ \App\Http\Requests\Admin\EmpresaRequest::LOGO_MAX_KB * 1024 }}">
            <p class="mt-1 text-sm font-bold text-red-700" data-logo-error hidden>Esa imagen pesa más de 2 MB. Elige una más liviana.</p>
        </x-campo>

        @if ($empresa->logo_url)
            <x-interruptor nombre="quitar_logo" etiqueta="Quitar el logo actual" ayuda="Se mostrarán las iniciales." />
        @endif

        <div class="grid gap-4 sm:grid-cols-2">
            @foreach (['color_primario' => ['Color principal', '#1D4ED8'], 'color_secundario' => ['Color de acento', '#F59E0B']] as $campo => [$etiqueta, $porDefecto])
                @php $color = old($campo, $empresa->{$campo} ?: $porDefecto); @endphp
                <x-campo :nombre="$campo" :etiqueta="$etiqueta">
                    <div class="flex items-center gap-3 rounded-xl border-2 border-stone-300 bg-white p-2">
                        <input id="{{ $campo }}" name="{{ $campo }}" type="color" value="{{ $color }}" class="h-12 w-20 cursor-pointer" data-color>
                        <output for="{{ $campo }}" class="font-mono text-lg font-bold">{{ strtoupper($color) }}</output>
                    </div>
                </x-campo>
            @endforeach
        </div>

        <x-campo nombre="mensaje_ticket" etiqueta="Frase de las tarjetas" ayuda="Opcional. Aparecerá impresa en cada tarjeta QR.">
            <textarea id="mensaje_ticket" name="mensaje_ticket" rows="2" maxlength="255" class="campo py-3"
                      @error('mensaje_ticket') aria-invalid="true" @enderror>{{ old('mensaje_ticket', $empresa->mensaje_ticket) }}</textarea>
        </x-campo>

        @if ($esSuperadmin)
            <x-interruptor nombre="activo" etiqueta="Iglesia activa" :marcado="$empresa->activo" ayuda="Si se desactiva, su equipo no podrá entrar." />
        @endif

        <x-acciones-formulario :cancelar="$esSuperadmin ? route('admin.empresas.index') : route('admin.dashboard')" />
    </form>
</x-layouts.app>
