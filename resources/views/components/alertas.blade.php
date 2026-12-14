@if (session('exito'))
    <div role="status" class="flex items-start gap-3 rounded-2xl border-2 border-emerald-600 bg-emerald-50 p-4 font-bold text-emerald-900">
        <x-icono nombre="ok" class="size-6" />
        <p>{{ session('exito') }}</p>
    </div>
@endif

@if (session('aviso'))
    <div role="alert" class="flex items-start gap-3 rounded-2xl border-2 border-amber-500 bg-amber-100 p-4 font-bold text-amber-950">
        <x-icono nombre="alerta" class="size-6" />
        <p>{{ session('aviso') }}</p>
    </div>
@endif

@if ($errors->any())
    <div role="alert" class="flex items-start gap-3 rounded-2xl border-2 border-red-600 bg-red-50 p-4 font-bold text-red-900">
        <x-icono nombre="alerta" class="size-6" />
        <ul>
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
