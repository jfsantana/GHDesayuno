// Despacho en un puesto: lee la tarjeta, muestra lo que se entrega aquí y lo descuenta.
import { crearEscaner, extractorDeCodigo, nuevoIdentificador } from './comun/escaner';

const raiz = document.querySelector('[data-puesto]');

if (raiz) {
    iniciarPuesto(raiz);
}

function iniciarPuesto(raiz) {
    const $ = (selector, base = raiz) => base.querySelector(selector);
    const datos = JSON.parse($('[data-puesto-datos]').textContent);
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const manual = $('#codigo-manual');

    let codigoActual = null;
    let ocupado = false;
    // Entrega enviada de la que no llegó respuesta; se reintenta con el mismo identificador.
    let sinRespuesta = null;

    const extraer = extractorDeCodigo(datos.alfabeto);
    const escaner = crearEscaner({ base: raiz, libreria: datos.librerias.escaner, extraer, alLeer: (codigo) => consultar(codigo) });

    const mostrarError = (mensaje) => {
        const error = $('[data-error]');

        error.textContent = mensaje ?? '';
        error.hidden = !mensaje;

        if (mensaje) {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    };

    const vista = (cual) => {
        raiz.querySelectorAll('[data-vista]').forEach((seccion) => {
            seccion.hidden = seccion.dataset.vista !== cual;
        });

        if (cual !== 'escanear') {
            escaner.detener();
        }
    };

    const siguiente = () => {
        codigoActual = null;
        sinRespuesta = null;
        manual.value = '';
        mostrarError(null);
        vista('escanear');
        window.scrollTo({ top: 0 });
        escaner.iniciar();
    };

    // ---------- Comunicación con el servidor ----------
    // Devuelve { estado, cuerpo } o null si no hubo una respuesta clara.
    const pedir = async (url, opciones = {}) => {
        try {
            const respuesta = await fetch(url, {
                cache: 'no-store',
                signal: AbortSignal.timeout?.(20000),
                ...opciones,
                headers: { Accept: 'application/json', ...opciones.headers },
            });
            const cuerpo = await respuesta.json().catch(() => ({}));

            if (respuesta.status >= 500 || (respuesta.ok && !cuerpo.ok)) {
                return null;
            }

            return { estado: respuesta.status, cuerpo };
        } catch {
            return null;
        }
    };

    const mensajeDe = (cuerpo) => Object.values(cuerpo.errors ?? {})[0]?.[0] ?? cuerpo.mensaje ?? cuerpo.message ?? 'No se pudo completar.';

    // Casos que obligan a salir de la pantalla.
    const sesionOEventoPerdido = ({ estado, cuerpo }) => {
        if (estado === 401 || estado === 419) {
            window.alert('Tu sesión terminó. Vuelve a entrar.');
            window.location.assign(datos.urls.acceso);

            return true;
        }

        if (cuerpo.motivo === 'vencido' || cuerpo.motivo === 'sin_evento' || cuerpo.motivo === 'sin_puesto') {
            window.alert(cuerpo.mensaje);
            window.location.reload();

            return true;
        }

        return false;
    };

    async function consultar(codigo) {
        if (ocupado) {
            return;
        }

        ocupado = true;
        mostrarError(null);
        $('[data-cargando-texto]').textContent = 'Buscando la tarjeta…';
        vista('cargando');

        const url = `${datos.urls.consultar.replace('__CODIGO__', encodeURIComponent(codigo))}?puesto=${datos.puesto}`;
        const r = await pedir(url);

        ocupado = false;

        if (r?.estado === 200) {
            codigoActual = codigo;
            sinRespuesta = null;
            $('[data-resultado]').hidden = true;
            pintar(r.cuerpo.tarjeta);

            return;
        }

        if (r && sesionOEventoPerdido(r)) {
            return;
        }

        // La cámara no se reactiva sola: volvería a leer la misma tarjeta.
        vista('escanear');
        manual.value = codigo;
        $('[data-camara-estado]').textContent = 'Pulsa el botón para leer otra tarjeta.';
        $('[data-reintentar-camara]').hidden = false;
        mostrarError(r ? mensajeDe(r.cuerpo) : 'No hubo respuesta. Revisa la conexión y vuelve a intentarlo.');
    }

    // ---------- Pintado ----------
    const clonar = (selector) => $(selector).content.firstElementChild.cloneNode(true);

    function pintar(tarjeta) {
        $('[data-sin-respuesta]').hidden = true;
        $('[data-cliente]').textContent = tarjeta.nombre_cliente;
        $('[data-codigo]').textContent = tarjeta.codigo;

        $('[data-mios]').replaceChildren(...tarjeta.mios.map(fichaPropia));
        $('[data-nada]').hidden = tarjeta.mios.length > 0;

        $('[data-otros]').replaceChildren(...tarjeta.otros.map((item) => {
            const ficha = clonar('[data-plantilla-otro]');
            const entregado = item.pendiente === 0;

            $('[data-producto]', ficha).textContent = `${item.comprada} × ${item.producto}`;
            $('[data-donde]', ficha).textContent = item.de_este_puesto ? 'Este puesto' : item.puesto;
            $('[data-situacion]', ficha).textContent = entregado ? 'Entregado' : `Faltan ${item.pendiente}`;

            return ficha;
        }));
        $('[data-bloque-otros]').hidden = tarjeta.otros.length === 0;

        vista('tarjeta');
    }

    function fichaPropia(item) {
        const ficha = clonar('[data-plantilla-mio]');
        const parcial = $('[data-parcial]', ficha);
        let cantidad = 1;

        $('[data-producto]', ficha).textContent = item.producto;
        $('[data-pendiente]', ficha).textContent = `Por entregar: ${item.pendiente} de ${item.comprada}`;
        $('[data-todo]', ficha).textContent = `Entregar todo (${item.pendiente})`;

        const actualizar = () => {
            $('[data-cantidad]', ficha).textContent = cantidad;
            $('[data-menos]', ficha).disabled = cantidad <= 1;
            $('[data-mas]', ficha).disabled = cantidad >= item.pendiente;
            $('[data-entregar-parcial]', ficha).textContent = `Entregar parcial (${cantidad})`;
        };

        $('[data-menos]', ficha).setAttribute('aria-label', `Uno menos de ${item.producto}`);
        $('[data-mas]', ficha).setAttribute('aria-label', `Uno más de ${item.producto}`);
        $('[data-menos]', ficha).addEventListener('click', () => { cantidad -= 1; actualizar(); });
        $('[data-mas]', ficha).addEventListener('click', () => { cantidad += 1; actualizar(); });
        $('[data-todo]', ficha).addEventListener('click', () => entregar(item.id, item.pendiente));
        $('[data-entregar-parcial]', ficha).addEventListener('click', () => entregar(item.id, cantidad));

        // Con una sola unidad pendiente, «Entregar todo» es la única opción.
        parcial.hidden = item.pendiente < 2;
        actualizar();

        return ficha;
    }

    // ---------- Entrega ----------
    function entregar(itemId, cantidad) {
        // Mientras haya una entrega sin respuesta no se permite iniciar otra.
        if (sinRespuesta) {
            return;
        }

        enviar({ operacion: nuevoIdentificador(), codigo: codigoActual, item_id: itemId, cantidad, puesto_id: datos.puesto });
    }

    async function enviar(entrega) {
        if (ocupado) {
            return;
        }

        ocupado = true;
        mostrarError(null);
        $('[data-resultado]').hidden = true;
        $('[data-cargando-texto]').textContent = 'Registrando la entrega…';
        vista('cargando');

        const r = await pedir(datos.urls.entregar, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify(entrega),
        });

        ocupado = false;

        if (!r) {
            sinRespuesta = entrega;
            vista('tarjeta');
            $('[data-sin-respuesta]').hidden = false;
            $('[data-bloque-mios]').hidden = true;
            window.scrollTo({ top: 0, behavior: 'smooth' });

            return;
        }

        sinRespuesta = null;
        $('[data-bloque-mios]').hidden = false;

        if (r.estado === 200) {
            celebrar(r.cuerpo);

            return;
        }

        if (sesionOEventoPerdido(r)) {
            return;
        }

        if (r.cuerpo.tarjeta) {
            pintar(r.cuerpo.tarjeta);
        } else {
            siguiente();
        }

        mostrarError(mensajeDe(r.cuerpo));
    }

    function celebrar(cuerpo) {
        const resultado = $('[data-resultado]');
        const pendiente = $('[data-resultado-pendiente]');

        pintar(cuerpo.tarjeta);
        resultado.toggleAttribute('data-completa', cuerpo.completada);
        $('[data-resultado-mensaje]').textContent = cuerpo.mensaje;
        $('[data-resultado-detalle]').textContent = cuerpo.repetida
            ? `${cuerpo.entregado} ya estaba registrado: no se descontó otra vez.`
            : `Entregaste ${cuerpo.entregado}.`;
        pendiente.textContent = cuerpo.pendiente_aqui ? `Ojo: en este puesto aún queda por entregar: ${cuerpo.pendiente_aqui}.` : '';
        pendiente.hidden = !cuerpo.pendiente_aqui;
        resultado.hidden = false;
        window.scrollTo({ top: 0, behavior: 'smooth' });
        navigator.vibrate?.(cuerpo.completada ? [100, 60, 100, 60, 200] : [80, 60, 80]);
    }

    $('[data-reintentar]').addEventListener('click', () => {
        const entrega = sinRespuesta;

        if (entrega) {
            enviar(entrega);
        }
    });

    $('[data-recargar]').addEventListener('click', () => {
        $('[data-bloque-mios]').hidden = false;
        consultar(codigoActual);
    });

    raiz.querySelectorAll('[data-siguiente]').forEach((boton) => boton.addEventListener('click', () => {
        $('[data-bloque-mios]').hidden = false;
        siguiente();
    }));

    $('[data-manual]').addEventListener('submit', (evento) => {
        evento.preventDefault();

        const codigo = extraer(manual.value);

        if (!codigo) {
            mostrarError('Ese no es un código de tarjeta válido. Revisa los 6 caracteres.');

            return;
        }

        consultar(codigo);
    });

    // Al bloquear el teléfono la cámara se suelta; al volver se enciende de nuevo.
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState !== 'visible') {
            escaner.detener();
        } else if (!$('[data-vista="escanear"]').hidden && !ocupado) {
            escaner.iniciar();
        }
    });

    escaner.iniciar();
}
