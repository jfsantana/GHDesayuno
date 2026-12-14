@props(['activo', 'si' => 'Activo', 'no' => 'Inactivo'])

<span @class([
    'inline-block rounded-full px-3 py-1 text-sm font-extrabold whitespace-nowrap',
    'bg-emerald-100 text-emerald-900' => $activo,
    'bg-stone-200 text-stone-700' => ! $activo,
])>{{ $activo ? $si : $no }}</span>
