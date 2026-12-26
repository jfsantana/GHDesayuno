// Pantalla del cajero (Fase 2.4): lee la tarjeta, muestra lo de hoy y entrega comidas (por tipo desde la Fase 4.8).
import { crearEscaner, nuevoIdentificador } from './comun/escaner';

const raiz = document.querySelector('[data-cajero]');

if (raiz) {
    iniciarCajero(raiz);
}

function iniciarCajero(raiz) {
    const $ = (selector) => raiz.querySelector(selector);
    const datos = JSON.parse($('[data-cajero-datos]').textContent);
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const manual = $('#codigo-manual');
    const listaComidas = $('[data-comidas]');

    let tarjeta = null; // código de la tarjeta en pantalla
    let comidas = []; // filas por tipo de comida, como las manda el servidor
    let ocupado = false;
    // Entrega enviada sin respuesta: se reintenta con el mismo identificador y no se duplica.
    let pendiente = null;

    // Acepta la dirección del QR (/t/{token}) o el código de 6 caracteres; el servidor decide.
    const patronCodigo = new RegExp(`^[${datos.alfabeto}]{6}$`);
    const extraer = (texto) => {
        const limpio = texto.trim();

        if (/\/t\/[a-f0-9]{48}\/?(?:[?#].*)?$/i.test(limpio)) {
            return limpio;
        }

        const codigo = limpio.replace(/[\s-]+/g, '').toUpperCase();

        // Número de habitación (V0.1 R20): de 1 a 5 dígitos.
        if (/^\d{1,5}$/.test(codigo) && Number(codigo) > 0) {
            return codigo;
        }

        return patronCodigo.test(codigo) ? codigo : null;
    };

    const escaner = crearEscaner({ base: raiz, libreria: datos.librerias.escaner, extraer, alLeer: (leido) => leer(leido) });

    const vista = (cual) => {
        raiz.querySelectorAll('[data-vista]').forEach((seccion) => {
            seccion.hidden = seccion.dataset.vista !== cual;
        });

        if (cual !== 'escanear') {
            escaner.detener();
        }
    };

    const mostrarError = (mensaje) => {
        const error = $('[data-error]');

        error.textContent = mensaje ?? '';
        error.hidden = !mensaje;
    };

    const pedir = async (url, cuerpo) => {
        try {
            const respuesta = await fetch(url, {
                method: 'POST',
                cache: 'no-store',
                signal: AbortSignal.timeout?.(20000),
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify(cuerpo),
            });
            const json = await respuesta.json().catch(() => ({}));

            if (respuesta.status === 401 || respuesta.status === 419) {
                window.alert('Tu sesión terminó. Vuelve a entrar.');
                window.location.assign(datos.urls.acceso);

                return { cortado: true };
            }

            if (respuesta.status >= 500) {
                return null;
            }

            return { estado: respuesta.status, json };
        } catch {
            return null;
        }
    };

    const mensajeDe = (json) => Object.values(json.errors ?? {})[0]?.[0] ?? json.mensaje ?? json.message ?? 'No se pudo completar.';

    function pintar(r) {
        const aviso = $('[data-aviso]');
        const aceptado = r.resultado === 'ACEPTADO';

        aviso.textContent = r.mensaje;
        aviso.className = `rounded-2xl p-3 text-lg font-extrabold ${aceptado ? 'bg-emerald-100 text-emerald-950' : 'bg-red-100 text-red-950'}`;

        $('[data-datos-tarjeta]').hidden = !r.tarjeta;
        $('[data-hoy]').hidden = !r.hoy;

        if (r.tarjeta) {
            $('[data-titular]').textContent = r.tarjeta.titular ?? '';
            $('[data-codigo]').textContent = r.tarjeta.codigo;
            $('[data-tipo]').textContent = r.tarjeta.tipo ?? '';
            $('[data-estado]').textContent = r.tarjeta.estado;
            $('[data-vigencia]').textContent = r.tarjeta.vigencia;
        }

        if (r.hoy) {
            $('[data-tocan]').textContent = r.hoy.tocan;
            $('[data-entregados]').textContent = r.hoy.entregados;
            $('[data-quedan]').textContent = r.hoy.quedan;
            $('[data-ultima-lectura]').hidden = !r.hoy.ultima_lectura;
            const adicionales = $('[data-adicionales]');
            adicionales.hidden = !(r.hoy.adicionales > 0);
            adicionales.textContent = r.hoy.adicionales === 1 ? 'Incluye 1 adicional.' : `Incluye ${r.hoy.adicionales} adicionales.`;
        }

        // Reserva, ocupantes y carta blanca: solo vienen en la lectura; tras entregar se conserva lo leído.
        if ('habitacion' in r) {
            pintarHabitacion(r.habitacion);
        }

        tarjeta = r.tarjeta?.codigo ?? null;
        comidas = r.comidas ?? [];
        $('[data-entrega]').hidden = !r.puede_entregar;
        pintarComidas();
        vista('tarjeta');
    }

    // Una fila por comida: la primera en horario con cupo arranca en 1; las cerradas se ven en gris, sin selector.
    function pintarComidas() {
        const primera = comidas.find((c) => c.abierto && c.quedan > 0);

        listaComidas.replaceChildren(...comidas.map((c) => {
            const fila = $('[data-plantilla-comida]').content.firstElementChild.cloneNode(true);
            const entrada = fila.querySelector('[data-cantidad]');
            const puede = c.abierto && c.quedan > 0;

            fila.dataset.tipo = c.tipo;
            fila.querySelector('[data-comida-nombre]').textContent = c.nombre;
            fila.querySelector('[data-comida-detalle]').textContent = c.abierto
                ? `Quedan ${c.quedan} hoy · entregados ${c.entregados}${c.adicionales > 0 ? ` · ${c.adicionales} adicional(es)` : ''}`
                : `Fuera de horario${c.horario ? ` (${c.horario})` : ''}`;
            fila.classList.toggle('opacity-50', !puede);
            fila.querySelector('[data-comida-selector]').hidden = !puede;
            entrada.id = `cantidad-${c.tipo}`;
            entrada.max = String(Math.max(0, c.quedan));
            entrada.value = c === primera ? '1' : '0';
            entrada.setAttribute('aria-label', `Cantidad de ${c.nombre}`);
            fila.querySelector('[data-menos]').setAttribute('aria-label', `Uno menos de ${c.nombre}`);
            fila.querySelector('[data-mas]').setAttribute('aria-label', `Uno más de ${c.nombre}`);

            const ajustar = (delta) => {
                pendiente = null;
                entrada.value = String(Math.min(Math.max(0, (parseInt(entrada.value, 10) || 0) + delta), c.quedan));
            };

            fila.querySelector('[data-menos]').addEventListener('click', () => ajustar(-1));
            fila.querySelector('[data-mas]').addEventListener('click', () => ajustar(1));
            entrada.addEventListener('input', () => {
                pendiente = null;
            });

            return fila;
        }));
    }

    const cantidades = () => Object.fromEntries(comidas
        .filter((c) => c.abierto && c.quedan > 0)
        .map((c) => [c.tipo, Math.min(Math.max(0, parseInt($(`#cantidad-${c.tipo}`).value, 10) || 0), c.quedan)])
        .filter(([, n]) => n > 0));

    function pintarHabitacion(info) {
        const reserva = $('[data-reserva]');
        const lista = $('[data-ocupantes]');
        const vip = $('[data-vip]');

        reserva.hidden = !info;
        reserva.textContent = info ? `Reserva ${info.reserva}${info.habitacion ? ` · Habitación ${info.habitacion}` : ''}` : '';
        lista.replaceChildren(...(info?.ocupantes ?? []).map((o) => {
            const item = document.createElement('li');
            item.textContent = `${o.nombre} (${o.adulto ? 'adulto' : 'niño'})`;

            return item;
        }));
        lista.hidden = !(info?.ocupantes?.length);
        $('[data-sin-icg]').hidden = !info?.sin_icg;
        vip.hidden = !info?.carta_blanca;
        $('[data-vip-limite]').textContent = info?.carta_blanca
            ? (info.carta_blanca.limite_usd ? `Límite: USD ${info.carta_blanca.limite_usd}` : 'Sin límite indicado en el ICG.')
            : '';
    }

    async function leer(leido) {
        if (ocupado) {
            return;
        }

        ocupado = true;
        mostrarError(null);
        $('[data-cargando-texto]').textContent = 'Buscando la tarjeta…';
        vista('cargando');

        const r = await pedir(datos.urls.leer, { lectura: leido });

        ocupado = false;

        if (r?.cortado) {
            return;
        }

        if (r?.estado === 200 && r.json.ok) {
            pendiente = null;
            pintar(r.json);

            return;
        }

        vista('escanear');
        manual.value = leido.length <= 12 ? leido : '';
        $('[data-reintentar-camara]').hidden = false;
        mostrarError(r ? mensajeDe(r.json) : 'No hubo respuesta. Revisa la conexión y vuelve a intentarlo.');
    }

    async function entregar() {
        if (ocupado || !tarjeta) {
            return;
        }

        const pedido = cantidades();

        if (!pendiente && Object.keys(pedido).length === 0) {
            mostrarError('Elige cuántas comidas entregar.');

            return;
        }

        pendiente ??= { codigo: tarjeta, cantidades: pedido, operacion: nuevoIdentificador() };
        ocupado = true;
        $('[data-entregar]').disabled = true;
        mostrarError(null);

        const r = await pedir(datos.urls.entregar, pendiente);

        ocupado = false;
        $('[data-entregar]').disabled = false;

        if (r?.cortado) {
            return;
        }

        if (r?.estado === 200 && r.json.ok) {
            pendiente = null;
            navigator.vibrate?.(r.json.resultado === 'ACEPTADO' ? 80 : [60, 60, 60]);
            pintar(r.json);

            return;
        }

        if (r) {
            pendiente = null;
            mostrarError(mensajeDe(r.json));

            return;
        }

        // Sin respuesta: el próximo intento usa el mismo identificador y no duplica la entrega.
        mostrarError('No hubo respuesta. Pulsa Entregar otra vez: no se entregará dos veces.');
    }

    const siguiente = () => {
        tarjeta = null;
        pendiente = null;
        manual.value = '';
        mostrarError(null);
        vista('escanear');
        window.scrollTo({ top: 0 });
        escaner.iniciar();
    };

    // ---------- Eventos ----------
    $('[data-manual]').addEventListener('submit', (evento) => {
        evento.preventDefault();

        const leido = extraer(manual.value);

        if (!leido) {
            mostrarError('Escribe el código de 6 caracteres de la tarjeta o el número de habitación.');

            return;
        }

        leer(leido);
    });

    $('[data-entrega]').addEventListener('submit', (evento) => {
        evento.preventDefault();
        entregar();
    });

    $('[data-siguiente]').addEventListener('click', siguiente);

    escaner.iniciar();
}
