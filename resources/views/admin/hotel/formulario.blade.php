<x-layouts.app titulo="Hotel">
    <x-encabezado titulo="Hotel" subtitulo="Identidad del hotel y datos para enviar las tarjetas." />

    <form method="POST" action="{{ route('admin.hotel.update') }}" enctype="multipart/form-data" class="panel space-y-5">
        @csrf
        @method('PUT')

        <h2 class="text-lg font-extrabold">Identidad</h2>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <p class="etiqueta">Código</p>
                <p class="campo bg-stone-100 font-mono">{{ $hotel->codigo }}</p>
            </div>
            <x-entrada nombre="nombre" etiqueta="Nombre" :valor="$hotel->nombre" maxlength="120" required />
            <x-entrada nombre="ciudad" etiqueta="Ciudad" :valor="$hotel->ciudad" maxlength="80" />
        </div>

        <x-campo nombre="logo" etiqueta="Logo" ayuda="Imagen JPG, PNG o WEBP de máximo 2 MB. Se ve mejor si es cuadrada.">
            <div class="flex flex-wrap items-center gap-4">
                @if ($logo)
                    <figure class="text-center">
                        <img src="{{ $logo }}" alt="Logo actual" class="size-24 rounded-2xl border border-stone-200 bg-white object-contain p-1">
                        <figcaption class="text-xs font-bold text-stone-600">Actual</figcaption>
                    </figure>
                @endif
                <img alt="Vista previa del logo nuevo" class="size-24 rounded-2xl border-2 border-acento bg-white object-contain p-1" data-logo-vista hidden>
            </div>

            <input id="logo" name="logo" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                   class="mt-3 block w-full min-w-0 rounded-xl border-2 border-dashed border-stone-300 bg-white p-2 font-semibold file:mr-3 file:min-h-12 file:cursor-pointer file:rounded-lg file:border-0 file:bg-stone-200 file:px-4 file:font-extrabold"
                   data-logo-entrada data-max-bytes="{{ \App\Http\Requests\Admin\HotelRequest::LOGO_MAX_KB * 1024 }}">
            <p class="mt-1 text-sm font-bold text-red-700" data-logo-error hidden>Esa imagen pesa más de 2 MB. Elige una más liviana.</p>
        </x-campo>

        @if ($hotel->logo)
            <x-interruptor nombre="quitar_logo" etiqueta="Quitar el logo actual" ayuda="Se mostrarán las iniciales." />
        @endif

        <h2 class="pt-2 text-lg font-extrabold">Horario del desayuno</h2>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-entrada nombre="desayuno_inicio" etiqueta="Hora de inicio" type="time" :valor="$hotel->desayuno_inicio" required ayuda="Es el mismo todos los días." />
            <x-entrada nombre="desayuno_cierre" etiqueta="Hora de cierre" type="time" :valor="$hotel->desayuno_cierre" required ayuda="Después de esta hora el restaurante no puede entregar desayunos." />
        </div>

        <h2 class="pt-2 text-lg font-extrabold">Envío de la tarjeta al huésped</h2>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-entrada nombre="nombre_remitente" etiqueta="Nombre del remitente" :valor="$hotel->nombre_remitente" maxlength="120" />
            <x-entrada nombre="correo_remitente" etiqueta="Correo del remitente" type="email" :valor="$hotel->correo_remitente" maxlength="255" />
            <x-entrada nombre="whatsapp_numero" etiqueta="Número de WhatsApp" :valor="$hotel->whatsapp_numero" maxlength="30" inputmode="tel" />
            <x-entrada nombre="whatsapp_plantilla" etiqueta="Plantilla de WhatsApp" :valor="$hotel->whatsapp_plantilla" maxlength="120" ayuda="Nombre de la plantilla aprobada por el proveedor." />
        </div>

        <x-campo nombre="mensaje_huesped" etiqueta="Mensaje al huésped" ayuda="Se incluye en el correo y el WhatsApp junto con la tarjeta.">
            <textarea id="mensaje_huesped" name="mensaje_huesped" rows="3" maxlength="1000" class="campo" @error('mensaje_huesped') aria-invalid="true" @enderror>{{ old('mensaje_huesped', $hotel->mensaje_huesped) }}</textarea>
        </x-campo>

        <h2 class="pt-2 text-lg font-extrabold">Avisos por correo</h2>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-entrada nombre="correo_alertas" etiqueta="Correo de alertas" type="email" :valor="$hotel->correo_alertas" maxlength="255" ayuda="Recibe las alertas del sistema." />
            <x-entrada nombre="correo_gerente" etiqueta="Correo del gerente" type="email" :valor="$hotel->correo_gerente" maxlength="255" ayuda="Recibe el aviso semanal de los lunes." />
            <x-entrada nombre="correo_financiero" etiqueta="Correo del administrador financiero" type="email" :valor="$hotel->correo_financiero" maxlength="255" ayuda="Recibe el aviso semanal de los lunes." />
        </div>

        <x-campo nombre="correos_aviso_semanal" etiqueta="Otros correos del aviso semanal" ayuda="Separados por comas. Ej. dueno@correo.com, contador@correo.com. El aviso sale los lunes a las 07:00 con la semana anterior.">
            <textarea id="correos_aviso_semanal" name="correos_aviso_semanal" rows="2" maxlength="1000" class="campo" @error('correos_aviso_semanal') aria-invalid="true" @enderror>{{ old('correos_aviso_semanal', $hotel->correos_aviso_semanal) }}</textarea>
        </x-campo>

        <h2 class="pt-2 text-lg font-extrabold">Desayunos desde el ICG</h2>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-entrada nombre="articulos_desayuno" etiqueta="Artículos de desayuno adicional" :valor="$hotel->articulos_desayuno" maxlength="255" required ayuda="Códigos de artículo del ICG separados por comas. Ej. 2173 (DESAYUNO)." />
            <div class="self-end">
                <x-interruptor nombre="bebes_desayunan" etiqueta="Los bebés desayunan" :marcado="$hotel->bebes_desayunan" ayuda="Si está apagado, solo cuentan adultos y niños." />
            </div>
        </div>

        <h2 class="pt-2 text-lg font-extrabold">Carta blanca</h2>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-entrada nombre="carta_blanca_campos" etiqueta="Campos de carta blanca" :valor="$hotel->carta_blanca_campos" maxlength="255" ayuda="Campo libre de la reserva en el ICG y el valor que la marca, separados por comas. Ej. CARGOCOMTC=T." />
            <x-entrada nombre="carta_blanca_limite" etiqueta="Campo del límite de carta blanca" :valor="$hotel->carta_blanca_limite" maxlength="60" ayuda="Opcional. Nombre del campo del ICG con el límite." />
        </div>

        <x-acciones-formulario />
    </form>

    <section class="panel space-y-3">
        <h2 class="text-lg font-extrabold">Conexiones</h2>
        <p class="text-sm font-semibold text-stone-600">Las claves se configuran en el servidor y nunca se muestran aquí.</p>

        <ul class="divide-y divide-stone-200">
            @foreach ($conexiones as $clave => $conexion)
                <li class="flex flex-wrap items-center justify-between gap-2 py-3">
                    <span>
                        <span class="block font-extrabold">{{ $conexion['nombre'] }}</span>
                        <span class="block text-sm font-semibold text-stone-600">{{ $conexion['detalle'] }}</span>
                    </span>
                    <span class="flex items-center gap-2">
                        <x-estado :activo="$conexion['configurada']" si="Configurada" no="Sin configurar" />
                        @if ($clave === 'icg' && $conexion['configurada'])
                            <form method="POST" action="{{ route('admin.hotel.probar-icg') }}">
                                @csrf
                                <button type="submit" class="btn btn-secundario px-4">Probar</button>
                            </form>
                        @endif
                    </span>
                </li>
            @endforeach
        </ul>
    </section>

</x-layouts.app>
