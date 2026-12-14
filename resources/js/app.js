// Confirmación para formularios sensibles (p. ej. cerrar sesión con un toque accidental).
document.addEventListener('submit', (evento) => {
    // El botón pulsado puede traer su propio mensaje.
    const mensaje = evento.submitter?.dataset.confirmar ?? evento.target.dataset.confirmar;

    if (mensaje && !window.confirm(mensaje)) {
        evento.preventDefault();

        return;
    }

    // Evita crear dos lotes con un doble toque. Se espera a que el navegador tome los datos.
    if (evento.target.hasAttribute('data-una-vez')) {
        window.setTimeout(() => {
            evento.target.querySelectorAll('button').forEach((boton) => { boton.disabled = true; });
        });
    }
});

// Al volver con "atrás", los botones deben quedar utilizables.
window.addEventListener('pageshow', () => {
    document.querySelectorAll('[data-una-vez] button').forEach((boton) => { boton.disabled = false; });
});

// Consulta pública: refresca el pedido sin recargar la página. Si no hay señal,
// se conserva lo que ya está en pantalla (el cliente la muestra en los puestos).
if (document.querySelector('[data-en-vivo]')) {
    let ultima = Date.now();

    const actualizar = async (esperaMinima) => {
        const contenido = document.querySelector('[data-contenido]');

        if (!contenido.hasAttribute('data-en-vivo') || document.visibilityState !== 'visible' || Date.now() - ultima < esperaMinima) {
            return;
        }

        ultima = Date.now();

        try {
            const respuesta = await fetch(window.location.href, { cache: 'no-store' });

            if (!respuesta.ok) {
                return;
            }

            const pagina = new DOMParser().parseFromString(await respuesta.text(), 'text/html');
            const nuevo = pagina.querySelector('[data-contenido]');

            if (nuevo) {
                contenido.replaceWith(nuevo);
            }
        } catch {
            // Sin conexión: se reintenta en la siguiente vuelta.
        }
    };

    window.setInterval(() => actualizar(30000), 5000);
    // Al volver a la pestaña (p. ej. después de retirar en un puesto) se refresca antes.
    document.addEventListener('visibilitychange', () => actualizar(5000));
}

// Si un logo no carga, se muestran las iniciales de la empresa.
document.querySelectorAll('img[data-logo]').forEach((imagen) => {
    const mostrarIniciales = () => {
        imagen.hidden = true;
        imagen.nextElementSibling.hidden = false;
    };

    imagen.addEventListener('error', mostrarIniciales);

    if (imagen.complete && imagen.naturalWidth === 0) {
        mostrarIniciales();
    }
});

// Formulario de empresa: muestra el código del color elegido.
document.querySelectorAll('input[type="color"][data-color]').forEach((entrada) => {
    entrada.addEventListener('input', () => {
        entrada.nextElementSibling.textContent = entrada.value.toUpperCase();
    });
});

// Formulario de empresa: vista previa del logo y aviso si pesa demasiado (el servidor vuelve a validar).
const logoEntrada = document.querySelector('[data-logo-entrada]');

if (logoEntrada) {
    const vista = document.querySelector('[data-logo-vista]');
    const error = document.querySelector('[data-logo-error]');

    logoEntrada.addEventListener('change', () => {
        const archivo = logoEntrada.files[0];
        const demasiadoGrande = Boolean(archivo) && archivo.size > Number(logoEntrada.dataset.maxBytes);

        error.hidden = !demasiadoGrande;

        if (demasiadoGrande) {
            logoEntrada.value = '';
        }

        if (vista.src.startsWith('blob:')) {
            URL.revokeObjectURL(vista.src);
        }

        vista.hidden = !archivo || demasiadoGrande;

        if (!vista.hidden) {
            vista.src = URL.createObjectURL(archivo);
        }
    });
}

// Formulario de usuario: el puesto solo se pide a quien tiene ese rol.
const rol = document.querySelector('[data-rol]');
const campoPuesto = document.querySelector('[data-campo-puesto]');

if (rol && campoPuesto) {
    const mostrarPuesto = () => {
        campoPuesto.hidden = rol.value !== 'puesto';
    };

    rol.addEventListener('change', mostrarPuesto);
    mostrarPuesto();
}

// Botones "Ver / Ocultar" de los campos de clave.
document.querySelectorAll('[data-ver-clave]').forEach((boton) => {
    const campo = document.getElementById(boton.getAttribute('aria-controls'));

    boton.hidden = false;
    boton.addEventListener('click', () => {
        const mostrar = campo.type === 'password';

        campo.type = mostrar ? 'text' : 'password';
        boton.setAttribute('aria-pressed', String(mostrar));
        boton.textContent = mostrar ? 'Ocultar' : 'Ver';
    });
});

// Pantalla de acceso: modo contraseña o PIN con teclado numérico grande.
const acceso = document.querySelector('[data-acceso]');

if (acceso) {
    const campo = acceso.querySelector('[data-clave]');
    const modos = acceso.querySelector('[data-modos]');
    const teclado = acceso.querySelector('[data-teclado]');
    const botonesModo = modos.querySelectorAll('[data-modo]');
    const PREFERENCIA = 'modo-acceso';

    const leerPreferencia = () => {
        try {
            return window.localStorage.getItem(PREFERENCIA);
        } catch {
            return null;
        }
    };

    const aplicarModo = (modo) => {
        const esPin = modo === 'pin';

        teclado.hidden = !esPin;
        // En modo PIN se usa el teclado en pantalla y se evita abrir también el del teléfono.
        campo.setAttribute('inputmode', esPin ? 'none' : 'text');
        botonesModo.forEach((boton) => boton.setAttribute('aria-pressed', String(boton.dataset.modo === modo)));

        try {
            window.localStorage.setItem(PREFERENCIA, modo);
        } catch {
            // Navegación privada: simplemente no se recuerda la preferencia.
        }
    };

    botonesModo.forEach((boton) => boton.addEventListener('click', () => {
        campo.value = '';
        aplicarModo(boton.dataset.modo);
    }));

    teclado.addEventListener('click', (evento) => {
        const tecla = evento.target.closest('[data-tecla]')?.dataset.tecla;

        if (tecla === undefined) {
            return;
        }

        if (tecla === 'limpiar') {
            campo.value = '';
        } else if (tecla === 'borrar') {
            campo.value = campo.value.slice(0, -1);
        } else {
            campo.value += tecla;
        }
    });

    modos.hidden = false;
    aplicarModo(leerPreferencia() === 'pin' ? 'pin' : 'clave');
}
