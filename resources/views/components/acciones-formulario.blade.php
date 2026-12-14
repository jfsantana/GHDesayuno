@props(['cancelar' => null, 'texto' => 'Guardar'])

<div class="flex flex-col-reverse gap-2 pt-2 sm:flex-row sm:justify-end">
    @if ($cancelar)
        <a href="{{ $cancelar }}" class="btn btn-secundario">Cancelar</a>
    @endif
    <button type="submit" class="btn btn-primario min-h-14 sm:min-h-12 sm:px-10">{{ $texto }}</button>
</div>
