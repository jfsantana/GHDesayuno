@props(['marca', 'titulo'])

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="{{ $marca->primario }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $titulo }} · {{ $marca->nombre }}</title>

    {{-- Icono de la pestaña: el logo del hotel o, sin logo, sus iniciales. --}}
    @if ($marca->logo)
        <link rel="icon" href="{{ $marca->logo }}">
    @else
        <link rel="icon" type="image/svg+xml" href="{{ route('icono') }}">
    @endif

    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        :root {
            --marca-primario: {{ $marca->primario }};
            --marca-primario-contraste: {{ $marca->primarioContraste }};
            --marca-secundario: {{ $marca->secundario }};
            --marca-secundario-contraste: {{ $marca->secundarioContraste }};
        }
    </style>
</head>
