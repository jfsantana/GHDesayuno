{{-- Cámara y entrada manual del código (resources/js/comun/escaner.js). --}}
@props(['boton', 'etiqueta' => 'O escribe el código de la tarjeta', 'ejemplo' => 'Ej. JY3PF3'])

<div class="space-y-3">
    <div class="relative mx-auto min-h-48 w-full max-w-sm overflow-hidden rounded-2xl bg-stone-900">
        <div id="lector" data-lector></div>
        <p role="status" class="absolute inset-x-0 bottom-0 bg-stone-900/80 p-2 text-center text-sm font-bold text-white" data-camara-estado></p>
    </div>
    <button type="button" class="btn btn-secundario w-full" data-reintentar-camara hidden>Activar la cámara otra vez</button>

    <form class="space-y-2" data-manual novalidate>
        <label for="codigo-manual" class="etiqueta">{{ $etiqueta }}</label>
        <input id="codigo-manual" type="text" class="campo text-center font-mono text-2xl uppercase" placeholder="{{ $ejemplo }}"
               autocomplete="off" autocapitalize="characters" autocorrect="off" spellcheck="false" enterkeyhint="go">
        <button type="submit" class="btn btn-primario min-h-14 w-full">{{ $boton }}</button>
    </form>
</div>
