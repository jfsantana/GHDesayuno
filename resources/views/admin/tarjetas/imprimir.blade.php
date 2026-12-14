{{--
    Hoja Carta (21,59 × 27,94 cm): 10 tarjetas horizontales (2 columnas × 5 filas).
    Cada una lleva una guía punteada de corte, un marco interior, el QR a la izquierda
    y los datos a la derecha. Las tarjetas van solo en blanco y negro (sin logo ni colores
    de marca) para no gastar tinta de color. Es una página independiente, sin el menú del sistema.
--}}
@php $empresa = $marca->empresa; @endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tarjetas QR · {{ $evento->nombre }}</title>

    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        :root {
            --marca-primario: {{ $marca->primario }};
            --marca-primario-contraste: {{ $marca->primarioContraste }};
            --marca-secundario: {{ $marca->secundario }};
            --marca-secundario-contraste: {{ $marca->secundarioContraste }};
        }

        @page { size: letter; margin: 0.6cm; }

        * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }

        /* 5 filas de 4,7 cm + 4 separaciones caben en los 26,74 cm útiles (y aun con márgenes de 1 cm). */
        .hoja {
            box-sizing: border-box;
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            grid-auto-rows: 4.7cm;
            gap: 6px;
            align-content: start;
            background: #fff;
            color: #000000;
        }

        /* Guía punteada para cortar con guillotina. */
        .tarjeta {
            box-sizing: border-box;
            display: flex;
            min-width: 0;
            padding: 0.1cm;
            border: 1px dotted #999999;
            break-inside: avoid;
            page-break-inside: avoid;
            color: #000000;
        }

        .tarjeta-marco {
            position: relative;
            box-sizing: border-box;
            display: flex;
            flex: 1;
            min-width: 0;
            padding-left: 0.15cm;
            overflow: hidden;
            border: 1px solid #333333;
            border-radius: 8px;
        }

        .tarjeta-qr { display: flex; flex: 0 0 38%; align-items: center; justify-content: center; }
        .qr { flex-shrink: 0; width: 3.4cm; height: 3.4cm; }
        /* La librería decide cuál de los dos se muestra; aquí solo se fija el tamaño. */
        .qr img, .qr canvas { width: 100% !important; height: 100% !important; }

        .tarjeta-datos {
            display: flex;
            flex: 1;
            flex-direction: column;
            min-width: 0;
            padding: 0.25cm 0.25cm 0.25cm 0.2cm;
        }
        .tarjeta-datos > * { flex-shrink: 0; }

        .tarjeta-empresa { color: #333333; font-size: 7.5pt; font-weight: 700; line-height: 1.15; }

        .tarjeta-empresa,
        .tarjeta-evento,
        .tarjeta-mensaje {
            display: -webkit-box;
            min-width: 0;
            overflow: hidden;
            overflow-wrap: anywhere;
            -webkit-box-orient: vertical;
            -webkit-line-clamp: 2;
            line-clamp: 2;
        }

        .tarjeta-evento { margin-top: 3px; font-size: 11pt; font-weight: 800; line-height: 1.1; text-transform: uppercase; }
        .tarjeta-linea { margin: 4px 0 3px; border: 0; border-top: 1px solid #cccccc; }
        .tarjeta-etiqueta { color: #666666; font-size: 6pt; font-weight: 700; line-height: 1.2; letter-spacing: 0.12em; }
        .tarjeta-codigo {
            padding-bottom: 3px; /* espacio para la cola de la Q */
            font-family: ui-monospace, 'Cascadia Mono', Consolas, 'Courier New', monospace;
            font-size: 20pt;
            font-weight: 800;
            line-height: 1.1;
            letter-spacing: 0.2em;
            white-space: nowrap;
        }
        .tarjeta-ayuda { color: #666666; font-size: 5.8pt; font-weight: 600; line-height: 1.25; }

        /* La frase queda anclada al pie. */
        .tarjeta-mensaje {
            margin-top: auto;
            padding-top: 2px;
            color: #333333;
            font-family: Georgia, 'Times New Roman', serif;
            font-size: 7pt;
            font-style: italic;
            line-height: 1.2;
        }

        /* Crédito de VeneCode en la esquina; gris neutro para no usar tinta de color. */
        .tarjeta-credito { position: absolute; right: 8px; bottom: 2px; color: #999999; font-size: 7px; font-weight: 600; line-height: 1; }

        .solo-impresion { display: none; }

        @media screen {
            body { background: #e7e5e4; }
            /* Simula la hoja Carta; en pantallas angostas se reduce para no desplazarse de lado. */
            .hoja {
                width: 21.59cm;
                min-height: 27.94cm;
                margin: 0 auto 16px;
                padding: 0.6cm;
                box-shadow: 0 4px 16px rgb(0 0 0 / 0.15);
                zoom: var(--escala, 1);
            }
        }

        @media print {
            body { margin: 0; background: #fff; }
            .no-imprimir { display: none !important; }
            .hoja { break-after: page; }
            .hoja:last-of-type { break-after: auto; }
            /* Nunca imprimir hojas a medio generar. */
            body:not(.listo) .hojas { display: none; }
            body:not(.listo) .solo-impresion { display: block; padding: 20mm; font-size: 14pt; }
        }
    </style>
</head>
<body class="font-sans text-stone-900">
    <header class="no-imprimir mx-auto max-w-3xl space-y-3 p-4">
        <div class="panel space-y-3">
            <div>
                <h1 class="text-xl font-extrabold">Imprimir Tarjetas Nuevas sin uso</h1>
                <p class="font-semibold wrap-break-word text-stone-600">
                    {{ $evento->nombre }} · {{ $total }} {{ $total === 1 ? 'tarjeta' : 'tarjetas' }} en {{ $hojas->count() }} {{ $hojas->count() === 1 ? 'hoja' : 'hojas' }}
                </p>
            </div>

            <nav aria-label="Qué tarjetas imprimir" class="grid grid-cols-2 gap-2">
                @foreach (['ultimo' => 'Último lote', 'todas' => 'Todas las nuevas sin uso'] as $valor => $texto)
                    <a href="{{ route('admin.tarjetas.imprimir', ['lote' => $valor]) }}"
                       @class(['btn px-2 text-center', 'btn-primario' => $lote === $valor, 'btn-secundario' => $lote !== $valor])
                       @if ($lote === $valor) aria-current="true" @endif>{{ $texto }}</a>
                @endforeach
            </nav>

            <div class="grid gap-2 sm:grid-cols-2">
                <a href="{{ route('admin.tarjetas.index') }}" class="btn btn-secundario">Volver</a>
                <button type="button" class="btn btn-primario min-h-14 sm:min-h-12" onclick="window.print()" data-imprimir disabled>
                    Imprimir (Ctrl + P)
                </button>
            </div>

            @if ($total)
                <p role="status" class="font-bold" data-progreso>Preparando los códigos QR…</p>
            @endif
        </div>

        @if ($total)
            <div @class(['rounded-2xl border-2 p-4 text-sm font-semibold', 'border-red-600 bg-red-50 text-red-900' => $avisoDireccion, 'border-stone-300 bg-white' => ! $avisoDireccion])>
                <p class="wrap-break-word">Los QR abren: <strong>{{ url('/t') }}/CÓDIGO</strong></p>
                @if ($avisoDireccion)
                    <p class="mt-1 font-extrabold">{{ $avisoDireccion }}</p>
                @endif
            </div>

            <p class="rounded-2xl border border-stone-300 bg-white p-4 text-sm font-semibold">
                En el cuadro de impresión usa: papel <strong>Carta</strong>, orientación vertical, escala <strong>100 %</strong>,
                márgenes <strong>predeterminados</strong>, desactiva <strong>encabezados y pies de página</strong> y activa los <strong>gráficos de fondo</strong>. Salen 10 tarjetas por hoja.
            </p>
        @endif
    </header>

    <p class="solo-impresion">Las tarjetas todavía se están preparando. Cierra esta ventana de impresión y espera un momento.</p>

    <main class="hojas">
        @forelse ($hojas as $hoja)
            <section class="hoja">
                @foreach ($hoja as $tarjeta)
                    <article class="tarjeta">
                        <div class="tarjeta-marco">
                            <div class="tarjeta-qr">
                                <div class="qr" data-qr="{{ url('/t/'.$tarjeta->codigo) }}" role="img" aria-label="Código QR de la tarjeta {{ $tarjeta->codigo }}"></div>
                            </div>
                            <div class="tarjeta-datos">
                                <p class="tarjeta-empresa">{{ $empresa->nombre }}</p>
                                <p class="tarjeta-evento">{{ $evento->nombre }}</p>
                                <hr class="tarjeta-linea">
                                <p class="tarjeta-etiqueta">TU CÓDIGO</p>
                                <p class="tarjeta-codigo">{{ $tarjeta->codigo }}</p>
                                <p class="tarjeta-ayuda">Escanea este código para ver qué te falta retirar.</p>
                                @if ($empresa->mensaje_ticket)
                                    <p class="tarjeta-mensaje">{{ $empresa->mensaje_ticket }}</p>
                                @endif
                            </div>
                            <p class="tarjeta-credito">venecode.com</p>
                        </div>
                    </article>
                @endforeach
            </section>
        @empty
            <div class="no-imprimir mx-auto max-w-3xl px-4">
                <p class="panel text-center font-bold">
                    No hay tarjetas nuevas sin uso {{ $lote === 'ultimo' ? 'en el último lote. Prueba con «Todas las nuevas sin uso».' : 'para este evento.' }}
                </p>
            </div>
        @endforelse
    </main>

    @if ($total)
        <script src="{{ config('librerias.qrcode.src') }}" integrity="{{ config('librerias.qrcode.integrity') }}"
                crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    @endif
    <script>
        (() => {
            const ANCHO_HOJA = 816; // 21,59 cm en píxeles CSS
            const escalar = () => document.documentElement.style.setProperty(
                '--escala', Math.min(1, (document.documentElement.clientWidth - 24) / ANCHO_HOJA),
            );

            escalar();
            window.addEventListener('resize', escalar);

            const cajas = [...document.querySelectorAll('[data-qr]')];
            const progreso = document.querySelector('[data-progreso]');

            if (!cajas.length) {
                return;
            }

            if (typeof QRCode === 'undefined') {
                progreso.textContent = 'No se pudo cargar el generador de códigos QR. Revisa tu conexión a internet y recarga la página.';
                progreso.classList.add('text-red-700');

                return;
            }

            let hechas = 0;

            const terminar = async () => {
                // La librería convierte cada código en imagen un instante después de dibujarlo.
                const limite = Date.now() + 15000;

                while (Date.now() < limite && !cajas.every((caja) => caja.querySelector('img')?.src.startsWith('data:'))) {
                    await new Promise((resolver) => setTimeout(resolver, 50));
                }

                await Promise.all([...document.images].map((imagen) => imagen.decode().catch(() => {})));

                document.body.classList.add('listo');
                document.querySelector('[data-imprimir]').disabled = false;
                progreso.textContent = 'Listas para imprimir.';
            };

            // Por tandas, para que la pantalla no se congele con lotes grandes.
            const generar = () => {
                cajas.slice(hechas, hechas + 24).forEach((caja) => new QRCode(caja, {
                    text: caja.dataset.qr,
                    width: 420,
                    height: 420,
                    correctLevel: QRCode.CorrectLevel.M,
                }));
                hechas = Math.min(hechas + 24, cajas.length);
                progreso.textContent = `Preparando ${hechas} de ${cajas.length}…`;

                if (hechas < cajas.length) {
                    setTimeout(generar);
                } else {
                    terminar();
                }
            };

            generar();
        })();
    </script>
</body>
</html>
