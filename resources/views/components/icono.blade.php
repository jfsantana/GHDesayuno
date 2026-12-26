@props(['nombre'])

<svg {{ $attributes->class('shrink-0') }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($nombre)
        @case('panel')
            <path d="M4 20V10M10 20V4M16 20v-7M3 20h18" />
            @break
        @case('caja')
            <rect x="3" y="6" width="18" height="13" rx="2.5" />
            <path d="M3 10.5h18M7 15h4" />
            @break
        @case('puesto')
            <path d="M4 9.5 5.5 4h13L20 9.5M4 9.5a2.7 2.7 0 0 0 5.33 0 2.7 2.7 0 0 0 5.34 0 2.7 2.7 0 0 0 5.33 0M5.5 12v8h13v-8" />
            @break
        @case('salir')
            <path d="M14 4h4a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-4M10 8l-4 4 4 4M6 12h10" />
            @break
        @case('evento')
            <rect x="3.5" y="5" width="17" height="15.5" rx="2.5" />
            <path d="M3.5 10h17M8 3v4M16 3v4" />
            @break
        @case('buscar')
            <circle cx="11" cy="11" r="7" /><path d="m20 20-3.5-3.5" />
            @break
        @case('qr')
            <path d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h2v2h-2zM18 18h2v2h-2zM18 14h2M14 20v-1" />
            @break
        @case('equipo')
            <circle cx="9" cy="8" r="3.5" />
            <path d="M3 20a6 6 0 0 1 12 0M16 4.8a3.5 3.5 0 0 1 0 6.4M18 14.5a6 6 0 0 1 3 5.5" />
            @break
        @case('hotel')
            <path d="M3 21h18M5 21V4.5A1.5 1.5 0 0 1 6.5 3h11A1.5 1.5 0 0 1 19 4.5V21M9 7h1.5M13.5 7H15M9 11h1.5M13.5 11H15M9 15h1.5M13.5 15H15M10 21v-3h4v3" />
            @break
        @case('producto')
            <path d="M12 3 4 7v10l8 4 8-4V7zM4 7l8 4 8-4M12 11v10" />
            @break
        @case('mas')
            <path d="M12 5v14M5 12h14" />
            @break
        @case('editar')
            <path d="M4 20h4L19 9l-4-4L4 16zM13.5 6.5l4 4" />
            @break
        @case('eliminar')
            <path d="M4 7h16M9 7V4.5h6V7M6.5 7l1 13h9l1-13" />
            @break
        @case('ok')
            <circle cx="12" cy="12" r="9" />
            <path d="m8 12.5 2.8 2.8L16.5 9.5" />
            @break
        @case('alerta')
            <path d="M12 4 2.8 19.5h18.4zM12 10v4M12 17v.01" />
            @break
        @case('inicio')
            <path d="M4 11 12 4l8 7M6 10v10h12V10M10 20v-5h4v5" />
            @break
        @case('tipos')
            <path d="M7 3v8M5 3v5a2 2 0 0 0 4 0V3M7 11v10M17 3c-2 1.5-3 4-3 6.5V13h3v8" />
            @break
        @case('dinero')
            <circle cx="12" cy="12" r="9" /><path d="M14.5 9.5a2.5 2 0 0 0-2.5-1.5c-1.5 0-2.5.8-2.5 2s1 1.7 2.5 2 2.5.8 2.5 2-1 2-2.5 2a2.7 2 0 0 1-2.6-1.6M12 6.5v1.5M12 16v1.5" />
            @break
        @case('auditoria')
            <path d="M12 3 5 6v5c0 5 3 8.5 7 10 4-1.5 7-5 7-10V6z" /><path d="m9 12 2 2 4-4" />
            @break
        @case('cama')
            <path d="M3 19V8M3 15h18v4M21 15v-3a3 3 0 0 0-3-3h-7v6" /><circle cx="7" cy="12" r="1.5" />
            @break
        @case('lista')
            <rect x="6" y="4" width="12" height="17" rx="2" /><path d="M9 4V3h6v1M9 10h6M9 14h6M9 18h3" />
            @break
        @case('ajustes')
            <path d="M4 7h10M18 7h2M4 17h2M10 17h10" /><circle cx="16" cy="7" r="2" /><circle cx="8" cy="17" r="2" />
            @break
        @case('abajo')
            <path d="m6 9 6 6 6-6" />
            @break
        @case('menu')
            <path d="M4 7h16M4 12h16M4 17h16" />
            @break
        @case('cerrar')
            <path d="M6 6l12 12M18 6 6 18" />
            @break
    @endswitch
</svg>
