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

// Formulario de usuario: el restaurante solo se pide a los roles de restaurante.
const rol = document.querySelector('[data-rol]');
const campoRestaurante = document.querySelector('[data-campo-restaurante]');

if (rol && campoRestaurante) {
    const rolesRestaurante = campoRestaurante.dataset.roles.split(',');
    const selector = campoRestaurante.querySelector('select');

    const mostrarRestaurante = () => {
        const aplica = rolesRestaurante.includes(rol.value);

        campoRestaurante.hidden = !aplica;
        // Oculto no se envía: un rol del hotel nunca lleva restaurante.
        selector.disabled = !aplica;
    };

    rol.addEventListener('change', mostrarRestaurante);
    mostrarRestaurante();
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

// Secciones que dependen de otro campo del formulario: data-mostrar-si="campo=VALOR1|VALOR2".
// Lo oculto se deshabilita para que no se envíe ni bloquee la validación del navegador.
const valorDe = (formulario, nombre) => {
    const campos = [...formulario.querySelectorAll(`[name="${nombre}"]`)];
    const marcado = campos.find((c) => (c.type === 'checkbox' || c.type === 'radio') ? c.checked : true);

    return marcado ? marcado.value : '';
};

const aplicarCondiciones = (formulario) => {
    formulario.querySelectorAll('[data-mostrar-si]').forEach((seccion) => {
        const [nombre, valores] = seccion.dataset.mostrarSi.split('=');
        const visible = valores.split('|').includes(valorDe(formulario, nombre));

        seccion.hidden = !visible;
        seccion.querySelectorAll('input, select, textarea').forEach((c) => { c.disabled = !visible; });
    });
};

document.querySelectorAll('form').forEach((formulario) => {
    if (formulario.querySelector('[data-mostrar-si]')) {
        aplicarCondiciones(formulario);
        formulario.addEventListener('change', () => aplicarCondiciones(formulario));
    }
});

// Artículo del ICG de una comida (Fase 4.7): busca en el ICG mientras se escribe y llena la lista para elegir.
document.querySelectorAll('[data-articulo-icg]').forEach((caja) => {
    const campo = caja.querySelector('input');
    const lista = caja.querySelector('datalist');
    const elegido = caja.querySelector('[data-articulo-elegido]');
    const encontrados = new Map();
    let espera;

    const mostrar = () => {
        const articulo = encontrados.get(campo.value.trim());

        if (articulo) {
            elegido.textContent = `En el ICG: ${articulo.etiqueta}`;
        }
    };

    campo.addEventListener('input', () => {
        mostrar();
        window.clearTimeout(espera);
        const texto = campo.value.trim();

        if (texto.length < 2 || encontrados.has(texto)) {
            return;
        }

        espera = window.setTimeout(async () => {
            try {
                const respuesta = await fetch(`${caja.dataset.url}?buscar=${encodeURIComponent(texto)}`, { headers: { Accept: 'application/json' } });
                const datos = await respuesta.json();

                if (!respuesta.ok) {
                    elegido.textContent = datos.mensaje ?? 'No se pudo buscar en el ICG.';

                    return;
                }

                lista.replaceChildren(...datos.articulos.map((articulo) => {
                    encontrados.set(articulo.codigo, articulo);
                    const opcion = document.createElement('option');
                    opcion.value = articulo.codigo;
                    opcion.label = articulo.etiqueta;

                    return opcion;
                }));

                elegido.textContent = datos.articulos.length === 0 ? 'Ningún artículo del ICG coincide.' : '';
                mostrar();
            } catch {
                elegido.textContent = 'No se pudo buscar en el ICG.';
            }
        }, 300);
    });
});

// Menús desplegables (menú de la persona y "Más" del celular): se abren con [data-menu-boton],
// y se cierran al tocar fuera, con Escape o con cualquier [data-menu-cerrar].
const cambiarMenu = (boton, abrir) => {
    const panel = document.getElementById(boton.getAttribute('aria-controls'));

    if (!panel) {
        return;
    }

    panel.hidden = !abrir;
    boton.setAttribute('aria-expanded', String(abrir));

    if (abrir) {
        panel.querySelector('a, button')?.focus();
    }
};

const cerrarMenus = (excepto = null) => {
    document.querySelectorAll('[data-menu-boton][aria-expanded="true"]').forEach((boton) => {
        if (boton !== excepto) {
            cambiarMenu(boton, false);
        }
    });
};

document.addEventListener('click', (evento) => {
    const boton = evento.target.closest('[data-menu-boton]');

    if (boton) {
        const abrir = boton.getAttribute('aria-expanded') !== 'true';
        cerrarMenus(boton);
        cambiarMenu(boton, abrir);

        return;
    }

    if (evento.target.closest('[data-menu-cerrar]') || !evento.target.closest('[data-menu]')) {
        cerrarMenus();
    }
});

document.addEventListener('keydown', (evento) => {
    if (evento.key !== 'Escape') {
        return;
    }

    const abierto = document.querySelector('[data-menu-boton][aria-expanded="true"]');
    cerrarMenus();
    abierto?.focus();
});

// Preferencias del menú lateral, guardadas en cookies simples (el servidor las lee y pinta la pantalla ya
// con el menú oculto o con los grupos contraídos, sin parpadeo): `menu-lateral` y `menu-grupos`.
const guardarPreferencia = (nombre, valor) => {
    const segura = window.location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = `${nombre}=${encodeURIComponent(valor)}; path=/; max-age=31536000; SameSite=Lax${segura}`;
};

document.querySelectorAll('[data-lateral-alternar]').forEach((boton) => {
    boton.addEventListener('click', () => {
        const oculto = document.documentElement.dataset.lateral !== 'oculto';

        document.documentElement.dataset.lateral = oculto ? 'oculto' : 'visible';
        document.querySelectorAll('[data-lateral-alternar]').forEach((b) => b.setAttribute('aria-expanded', String(!oculto)));
        guardarPreferencia('menu-lateral', oculto ? 'oculto' : 'visible');
    });
});

// Acordeón: al abrir un grupo se cierran los demás. Al entrar, solo está abierto el de la página actual.
document.querySelectorAll('details[data-grupo]').forEach((grupo) => {
    grupo.addEventListener("toggle", () => {
        if (!grupo.open) return;

        document.querySelectorAll('details[data-grupo][open]').forEach((otro) => {
            if (otro !== grupo) otro.open = false;
        });
    });
});

// Filtros que se aplican al elegir (antes iban en línea, lo que la política de seguridad no permite).
document.querySelectorAll('select[data-autoenviar]').forEach((lista) => {
    lista.addEventListener('change', () => lista.form?.submit());
});
