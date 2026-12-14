// Lectura de tarjetas (cámara o teclado), compartida por Caja y Puestos.

const libreriasCargadas = new Map();

// Carga una librería del CDN una sola vez, verificando su integridad.
export function cargarLibreria({ src, integrity }) {
    if (!libreriasCargadas.has(src)) {
        libreriasCargadas.set(src, new Promise((resolver, rechazar) => {
            const script = document.createElement('script');

            script.src = src;
            script.integrity = integrity;
            script.crossOrigin = 'anonymous';
            script.referrerPolicy = 'no-referrer';
            script.onload = resolver;
            script.onerror = () => {
                libreriasCargadas.delete(src);
                script.remove();
                rechazar(new Error(`No se pudo cargar ${src}`));
            };
            document.head.append(script);
        }));
    }

    return libreriasCargadas.get(src);
}

// Identificador de una operación, para que reenviarla no la registre dos veces.
// randomUUID solo existe con https; getRandomValues funciona siempre.
export function nuevoIdentificador() {
    if (window.crypto.randomUUID) {
        return window.crypto.randomUUID();
    }

    const bytes = window.crypto.getRandomValues(new Uint8Array(16));

    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;

    return [...bytes]
        .map((byte, i) => ([4, 6, 8, 10].includes(i) ? '-' : '') + byte.toString(16).padStart(2, '0'))
        .join('');
}

// Acepta la URL del QR (https://dominio/t/CODIGO) o solo el código. Devuelve null si no es válido.
export function extractorDeCodigo(alfabeto) {
    const patron = new RegExp(`^[${alfabeto}]{6}$`);

    return (texto) => {
        const url = texto.trim().match(/\/t\/([^/?#\s]+)\/?(?:[?#].*)?$/i);
        const codigo = (url ? url[1] : texto).replace(/[\s-]+/g, '').toUpperCase();

        return patron.test(codigo) ? codigo : null;
    };
}

/**
 * Cámara trasera sobre el componente <x-escaner> contenido en `base`.
 * `alLeer(codigo)` se llama una sola vez por cada arranque.
 */
export function crearEscaner({ base, libreria, extraer, alLeer }) {
    const estado = base.querySelector('[data-camara-estado]');
    const reintento = base.querySelector('[data-reintentar-camara]');
    let lector = null;
    // Cambia con cada arranque o parada: descarta lo que llegue de un intento anterior.
    let turno = 0;

    const apagar = async (instancia) => {
        try {
            await instancia.stop();
            instancia.clear();
        } catch {
            // Ya estaba detenida.
        }
    };

    const detener = async () => {
        turno += 1;

        const actual = lector;

        lector = null;

        if (actual) {
            await apagar(actual);
        }
    };

    const sinCamara = (texto) => {
        estado.textContent = texto;
        reintento.hidden = false;
    };

    const iniciar = async () => {
        const parada = detener();
        const miTurno = ++turno;

        await parada;

        if (miTurno !== turno) {
            return;
        }

        reintento.hidden = true;

        if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
            sinCamara('La cámara solo funciona con https. Escribe el código abajo.');

            return;
        }

        estado.textContent = 'Abriendo la cámara…';

        try {
            await cargarLibreria(libreria);
        } catch {
            sinCamara('No se pudo cargar el escáner. Escribe el código abajo.');

            return;
        }

        if (miTurno !== turno) {
            return;
        }

        const nuevo = new window.Html5Qrcode(base.querySelector('[data-lector]').id, {
            verbose: false,
            formatsToSupport: [window.Html5QrcodeSupportedFormats.QR_CODE],
        });
        let leido = false;

        try {
            await nuevo.start(
                { facingMode: 'environment' },
                // Se analiza la imagen completa: con un recuadro de enfoque (qrbox) no se lee
                // la tarjeta cuando se acerca mucho a la cámara.
                { fps: 10 },
                (texto) => {
                    if (leido || miTurno !== turno) {
                        return;
                    }

                    const codigo = extraer(texto);

                    if (!codigo) {
                        estado.textContent = 'Ese QR no es una tarjeta del evento.';

                        return;
                    }

                    leido = true;
                    navigator.vibrate?.(80);
                    alLeer(codigo);
                },
            );
        } catch {
            if (miTurno === turno) {
                sinCamara('No se pudo abrir la cámara. Revisa el permiso o escribe el código abajo.');
            }

            return;
        }

        // Se dejó de escanear mientras la cámara arrancaba.
        if (miTurno !== turno) {
            await apagar(nuevo);

            return;
        }

        lector = nuevo;
        estado.textContent = 'Apunta al código QR de la tarjeta.';
    };

    reintento.addEventListener('click', iniciar);
    // Al salir de la pantalla se libera la cámara.
    window.addEventListener('pagehide', detener);

    return { iniciar, detener };
}
