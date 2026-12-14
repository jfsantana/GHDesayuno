// Punto de venta: arma el pedido, confirma el pago cobrado por fuera y lo carga en una tarjeta.
import { cargarLibreria, crearEscaner, extractorDeCodigo, nuevoIdentificador } from './comun/escaner';

const raiz = document.querySelector('[data-caja]');

if (raiz) {
    iniciarCaja(raiz);
}

function iniciarCaja(raiz) {
    const $ = (selector, base = raiz) => base.querySelector(selector);
    const datos = JSON.parse($('[data-caja-datos]').textContent);
    const csrf = document.querySelector('meta[name="csrf-token"]').content;

    let catalogo = datos.catalogo;
    const pedido = new Map(); // id del producto => cantidad
    // Identificador del cobro en curso: si se reenvía, el servidor no lo registra dos veces.
    let operacion = null;
    let codigoPendiente = null;
    let enviando = false;
    let sinConfirmar = false;
    // Filtro de productos: 'todas', el id de una categoría u 'otros' (sin categoría).
    let categoria = 'todas';

    // ---------- Dinero (en centavos, con las mismas fórmulas que el servidor) ----------
    const centavos = (monto) => Math.round(Number(monto) * 100);
    const aBolivares = (monto) => Math.floor((monto * centavos(catalogo.evento.tasa) + 50) / 100);
    const formato = (monto) => {
        const [entero, decimales] = (monto / 100).toFixed(2).split('.');

        return `${entero.replace(/\B(?=(\d{3})+(?!\d))/g, '.')},${decimales}`;
    };
    const dolares = (monto) => `$ ${formato(monto)}`;
    const bolivares = (monto) => `Bs. ${formato(monto)}`;

    const productos = () => new Map(catalogo.productos.map((producto) => [producto.id, producto]));
    const total = () => {
        const lista = productos();

        return [...pedido].reduce((suma, [id, cantidad]) => suma + centavos(lista.get(id).precio) * cantidad, 0);
    };
    const unidades = () => [...pedido.values()].reduce((suma, cantidad) => suma + cantidad, 0);

    // ---------- Catálogo y pedido ----------
    const rejilla = $('[data-productos]');

    const dibujarProductos = () => {
        rejilla.replaceChildren(...catalogo.productos.map((producto) => {
            const ficha = $('[data-plantilla-producto]').content.firstElementChild.cloneNode(true);
            const precio = centavos(producto.precio);

            ficha.dataset.id = producto.id;
            ficha.dataset.categoria = producto.categoria ?? 'otros';
            ficha.dataset.busqueda = sinAcentos(producto.nombre);
            $('[data-nombre]', ficha).textContent = producto.nombre;
            $('[data-puesto]', ficha).textContent = producto.puesto;
            $('[data-precio]', ficha).textContent = dolares(precio);
            $('[data-precio-bs]', ficha).textContent = bolivares(aBolivares(precio));
            $('[data-menos]', ficha).setAttribute('aria-label', `Quitar uno de ${producto.nombre}`);
            $('[data-mas]', ficha).setAttribute('aria-label', `Agregar uno de ${producto.nombre}`);

            return ficha;
        }));

        $('[data-sin-productos]').hidden = catalogo.productos.length > 0;
        document.querySelectorAll('[data-tasa]').forEach((nodo) => {
            nodo.textContent = bolivares(centavos(catalogo.evento.tasa));
        });

        if (centavos(catalogo.evento.tasa) <= 100) {
            avisar('La tasa de este evento es 1,00: los montos en Bs. no están convertidos. Pide al administrador que la configure antes de cobrar.');
        }

        dibujarCategorias();
        actualizarTotales();
        filtrar();
    };

    const actualizarTotales = () => {
        rejilla.querySelectorAll('li').forEach((ficha) => {
            const cantidad = pedido.get(Number(ficha.dataset.id)) ?? 0;

            $('[data-cantidad]', ficha).textContent = cantidad;
            $('[data-menos]', ficha).disabled = cantidad === 0;
            ficha.toggleAttribute('data-elegido', cantidad > 0);
        });

        const suma = total();
        const cuantos = unidades();

        $('[data-total]').textContent = dolares(suma);
        $('[data-total-bs]').textContent = bolivares(aBolivares(suma));
        $('[data-unidades]').textContent = `${cuantos} ${cuantos === 1 ? 'producto' : 'productos'}`;
        $('[data-cobrar]').disabled = cuantos === 0;
        $('[data-vaciar]').disabled = cuantos === 0;
        contarPorCategoria();
    };

    // ---------- Filtro por categoría y nombre ----------
    const barraCategorias = $('[data-categorias]');
    const buscador = $('#buscar-producto');

    const dibujarCategorias = () => {
        const opciones = catalogo.categorias.map((opcion) => ({ clave: String(opcion.id), nombre: opcion.nombre }));

        if (opciones.length && catalogo.productos.some((producto) => producto.categoria === null)) {
            opciones.push({ clave: 'otros', nombre: 'Otros' });
        }

        // La categoría elegida pudo desaparecer al actualizarse el catálogo.
        if (!opciones.some((opcion) => opcion.clave === categoria)) {
            categoria = 'todas';
        }

        barraCategorias.hidden = opciones.length === 0;
        barraCategorias.replaceChildren(...(opciones.length ? [{ clave: 'todas', nombre: 'Todas' }, ...opciones] : []).map((opcion) => {
            const boton = $('[data-plantilla-categoria]').content.firstElementChild.cloneNode(true);

            boton.dataset.clave = opcion.clave;
            $('[data-nombre]', boton).textContent = opcion.nombre;

            return boton;
        }));
    };

    const filtrar = () => {
        const texto = sinAcentos(buscador.value.trim());
        let visibles = 0;

        rejilla.querySelectorAll('li').forEach((ficha) => {
            const coincide = (categoria === 'todas' || ficha.dataset.categoria === categoria) && ficha.dataset.busqueda.includes(texto);

            ficha.hidden = !coincide;
            visibles += coincide ? 1 : 0;
        });

        barraCategorias.querySelectorAll('button').forEach((boton) => {
            boton.setAttribute('aria-pressed', String(boton.dataset.clave === categoria));
        });
        $('[data-sin-coincidencias]').hidden = visibles > 0 || catalogo.productos.length === 0;
    };

    // Cuántas unidades del pedido hay en cada categoría, aunque el filtro las oculte.
    function contarPorCategoria() {
        const lista = productos();
        const cuentas = new Map();

        pedido.forEach((cantidad, id) => {
            const clave = String(lista.get(id).categoria ?? 'otros');

            cuentas.set(clave, (cuentas.get(clave) ?? 0) + cantidad);
        });

        barraCategorias.querySelectorAll('button').forEach((boton) => {
            const marca = $('[data-marcados]', boton);
            const cantidad = boton.dataset.clave === 'todas' ? 0 : (cuentas.get(boton.dataset.clave) ?? 0);

            marca.textContent = cantidad;
            marca.hidden = cantidad === 0;
        });
    }

    barraCategorias.addEventListener('click', (evento) => {
        const boton = evento.target.closest('button');

        if (boton) {
            categoria = boton.dataset.clave;
            filtrar();
        }
    });

    buscador.addEventListener('input', filtrar);

    $('[data-ver-todos]').addEventListener('click', () => {
        categoria = 'todas';
        buscador.value = '';
        filtrar();
    });

    const pedidoCambio = () => {
        operacion = null;
        codigoPendiente = null;
        actualizarTotales();
    };

    rejilla.addEventListener('click', (evento) => {
        const boton = evento.target.closest('[data-mas], [data-menos]');

        if (!boton) {
            return;
        }

        const id = Number(boton.closest('li').dataset.id);
        const cantidad = Math.min(999, Math.max(0, (pedido.get(id) ?? 0) + (boton.hasAttribute('data-mas') ? 1 : -1)));

        if (cantidad) {
            pedido.set(id, cantidad);
        } else {
            pedido.delete(id);
        }

        $('[data-exito]').hidden = true;
        pedidoCambio();
    });

    const vaciar = () => {
        pedido.clear();
        pedidoCambio();
    };

    // «Siguiente cliente»: despeja el aviso del cobro anterior y vuelve al inicio de la pantalla.
    $('[data-exito-cerrar]').addEventListener('click', () => {
        $('[data-exito]').hidden = true;
        window.scrollTo({ top: 0, behavior: 'smooth' });
    });

    $('[data-vaciar]').addEventListener('click', () => {
        if (window.confirm('¿Vaciar el pedido?')) {
            vaciar();
        }
    });

    function avisar(mensaje) {
        const aviso = $('[data-aviso]');

        aviso.textContent = mensaje ?? '';
        aviso.hidden = !mensaje;
    }

    // Aplica un catálogo nuevo (precios, tasa o productos cambiados en el panel).
    const aplicarCatalogo = (nuevo) => {
        // Evento vencido, desactivado o reemplazado: se recarga la pantalla completa.
        if (nuevo.bloqueo || nuevo.evento.id !== catalogo.evento.id) {
            pedido.clear();
            window.location.reload();

            return false;
        }

        const cambio = JSON.stringify(nuevo) !== JSON.stringify(catalogo);

        catalogo = nuevo;

        if (cambio) {
            const disponibles = productos();

            [...pedido.keys()].filter((id) => !disponibles.has(id)).forEach((id) => pedido.delete(id));
            operacion = null;
            dibujarProductos();
        }

        return cambio;
    };

    const consultarCatalogo = async () => {
        if (document.visibilityState !== 'visible' || modal.open) {
            return;
        }

        try {
            const respuesta = await fetch(datos.urls.catalogo, { headers: { Accept: 'application/json' }, cache: 'no-store' });

            if (respuesta.ok && !modal.open) {
                const habiaPedido = pedido.size > 0;

                if (aplicarCatalogo(await respuesta.json()) && habiaPedido) {
                    avisar('Cambiaron productos, precios o la tasa. Revisa el total del pedido.');
                }
            }
        } catch {
            // Sin conexión: el servidor vuelve a comprobar todo al cobrar.
        }
    };

    // ---------- Ventana de cobro ----------
    const modal = $('[data-modal-cobro]');
    const formularioPago = $('[data-paso="pago"]');
    const nombre = $('#nombre-cliente');
    const referencia = $('#referencia');
    const manual = $('#codigo-manual');
    const botonConfirmar = $('[data-confirmar-pago]');

    const mostrarError = (mensaje) => {
        const error = $('[data-error]');

        error.textContent = mensaje ?? '';
        error.hidden = !mensaje;

        if (mensaje) {
            error.scrollIntoView({ block: 'nearest' });
        }
    };

    const paso = (cual) => {
        modal.querySelectorAll('[data-paso]').forEach((seccion) => {
            seccion.hidden = seccion.dataset.paso !== cual;
        });
        $('[data-cerrar]').disabled = cual === 'enviando';

        botonConfirmar.textContent = codigoPendiente
            ? `Confirmar y cargar en ${codigoPendiente}`
            : 'Confirmar Pago y Escanear QR';

        if (cual === 'escaneo') {
            escaner.iniciar();
        } else {
            escaner.detener();
        }
    };

    const pintarResumen = () => {
        const lista = productos();
        const suma = total();

        $('[data-modal-total]').textContent = dolares(suma);
        $('[data-modal-total-bs]').textContent = bolivares(aBolivares(suma));
        $('[data-modal-tasa]').textContent = bolivares(centavos(catalogo.evento.tasa));
        $('[data-resumen]').replaceChildren(...[...pedido].map(([id, cantidad]) => {
            const fila = document.createElement('li');
            const texto = document.createElement('span');
            const importe = document.createElement('span');

            fila.className = 'flex items-start justify-between gap-3 py-2 font-bold';
            texto.className = 'min-w-0 wrap-break-word';
            importe.className = 'shrink-0';
            texto.textContent = `${cantidad} × ${lista.get(id).nombre}`;
            importe.textContent = dolares(centavos(lista.get(id).precio) * cantidad);
            fila.append(texto, importe);

            return fila;
        }));
    };

    $('[data-cobrar]').addEventListener('click', () => {
        operacion ??= nuevoIdentificador();
        codigoPendiente = null;
        $('[data-exito]').hidden = true;
        avisar(sinConfirmar ? 'Hubo un cobro sin respuesta. Antes de volver a cobrarlo, busca al cliente en «Buscar tarjeta».' : null);
        mostrarError(null);
        pintarResumen();
        manual.value = '';
        paso('pago');
        modal.showModal();
    });

    const cerrar = () => {
        if (enviando) {
            return;
        }

        if (!$('[data-paso="sin-respuesta"]').hidden) {
            sinConfirmar = true;
            avisar('Quedó un cobro sin confirmar. Busca al cliente en «Buscar tarjeta» antes de volver a cobrarle.');
        }

        escaner.detener();
        modal.close();
    };

    $('[data-cerrar]').addEventListener('click', cerrar);
    // Tecla Escape o gesto "atrás".
    modal.addEventListener('cancel', (evento) => {
        evento.preventDefault();
        cerrar();
    });

    formularioPago.addEventListener('submit', (evento) => {
        evento.preventDefault();

        if (!formularioPago.querySelector('input[name="metodo_pago"]:checked')) {
            mostrarError('Elige cómo pagó el cliente.');

            return;
        }

        mostrarError(null);

        if (codigoPendiente) {
            enviar(codigoPendiente);
        } else {
            paso('escaneo');
        }
    });

    $('[data-volver]').addEventListener('click', () => {
        mostrarError(null);
        paso('pago');
    });

    // Con otra tarjeta se olvida el código recordado.
    $('[data-otra-tarjeta]').addEventListener('click', () => {
        codigoPendiente = null;
        manual.value = '';
        mostrarError(null);
        paso('escaneo');
    });

    $('[data-confirmar-recarga]').addEventListener('click', () => enviar(codigoPendiente, true));
    $('[data-reintentar]').addEventListener('click', () => enviar(codigoPendiente));

    // ---------- Código: cámara o teclado ----------
    const extraerCodigo = extractorDeCodigo(datos.alfabeto);
    const escaner = crearEscaner({ base: modal, libreria: datos.librerias.escaner, extraer: extraerCodigo, alLeer: (codigo) => enviar(codigo) });

    $('[data-manual]').addEventListener('submit', (evento) => {
        evento.preventDefault();

        const codigo = extraerCodigo(manual.value);

        if (!codigo) {
            mostrarError('Ese no es un código de tarjeta válido. Revisa los 6 caracteres.');

            return;
        }

        enviar(codigo);
    });

    // ---------- Registro del pago ----------
    async function enviar(codigo, confirmarRecarga = false) {
        if (enviando) {
            return;
        }

        enviando = true;
        codigoPendiente = codigo;
        mostrarError(null);
        paso('enviando');

        let respuesta;
        let cuerpo = {};

        try {
            respuesta = await fetch(datos.urls.procesar, {
                method: 'POST',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({
                    operacion,
                    codigo,
                    items: [...pedido].map(([id, cantidad]) => ({ producto_id: id, cantidad })),
                    total: (total() / 100).toFixed(2),
                    tasa: catalogo.evento.tasa,
                    nombre_cliente: nombre.value.trim() || null,
                    metodo_pago: formularioPago.querySelector('input[name="metodo_pago"]:checked').value,
                    referencia: referencia.value.trim() || null,
                    confirmar_recarga: confirmarRecarga,
                }),
                signal: AbortSignal.timeout?.(20000),
            });
            cuerpo = await respuesta.json().catch(() => ({}));
        } catch {
            respuesta = null;
        }

        enviando = false;

        // Sin respuesta clara: se reintenta con el mismo identificador, sin riesgo de doble cobro.
        if (!respuesta || respuesta.status >= 500 || (respuesta.ok && !cuerpo.ok)) {
            paso('sin-respuesta');

            return;
        }

        if (respuesta.ok) {
            registrado(cuerpo);

            return;
        }

        rechazado(respuesta.status, cuerpo, codigo);
    }

    function registrado(cuerpo) {
        modal.close();
        escaner.detener();
        vaciar();
        formularioPago.reset();
        buscador.value = '';
        filtrar();
        sinConfirmar = false;
        avisar(null);

        $('[data-exito-mensaje]').textContent = cuerpo.mensaje;
        $('[data-exito-codigo]').textContent = cuerpo.codigo;
        $('[data-exito-detalle]').textContent = `${cuerpo.recarga ? 'Recarga de ' : ''}${cuerpo.nombre_cliente} · ${cuerpo.total} · ${cuerpo.total_bs}`;
        $('[data-exito]').hidden = false;
        window.scrollTo({ top: 0, behavior: 'smooth' });
        navigator.vibrate?.([80, 60, 80]);
    }

    function rechazado(estado, cuerpo, codigo) {
        if (estado === 401 || estado === 419) {
            codigoPendiente = null;
            paso('pago');
            window.alert('Tu sesión terminó. Vuelve a entrar; no se registró el pago.');
            pedido.clear();
            window.location.assign(datos.urls.acceso);

            return;
        }

        // El evento activo ya no permite vender: se avisa y se recarga la pantalla bloqueada.
        if (cuerpo.catalogo?.bloqueo) {
            window.alert(cuerpo.mensaje);
            aplicarCatalogo(cuerpo.catalogo);

            return;
        }

        switch (cuerpo.motivo) {
            case 'falta_nombre':
                paso('pago');
                mostrarError(cuerpo.mensaje);
                nombre.focus();

                return;

            case 'confirmar_recarga':
                $('[data-recarga-texto]').textContent = cuerpo.mensaje;
                paso('recarga');

                return;

            case 'catalogo':
                codigoPendiente = null;
                aplicarCatalogo(cuerpo.catalogo);
                operacion = nuevoIdentificador();

                if (!pedido.size) {
                    modal.close();
                    escaner.detener();
                    avisar(cuerpo.mensaje);

                    return;
                }

                pintarResumen();
                paso('pago');
                mostrarError(cuerpo.mensaje);

                return;

            // Problemas de esa tarjeta en particular: el pedido sigue en pie.
            case 'no_existe':
            case 'anulada':
            case 'otro_evento':
            case 'vencido':
                codigoPendiente = null;
                manual.value = codigo;
                mostrarError(cuerpo.mensaje);
                // La cámara espera a que el cajero la reactive, para no releer la misma tarjeta.
                paso('pago');
                botonConfirmar.textContent = 'Escanear otra tarjeta';

                return;

            default:
                codigoPendiente = null;
                paso('pago');
                mostrarError(Object.values(cuerpo.errors ?? {})[0]?.[0] ?? cuerpo.mensaje ?? cuerpo.message ?? 'No se pudo registrar el pago.');
        }
    }

    // ---------- Pestañas ----------
    const pestanas = document.querySelectorAll('[data-pestana]');

    pestanas.forEach((pestana) => pestana.addEventListener('click', () => {
        pestanas.forEach((otra) => otra.setAttribute('aria-selected', String(otra === pestana)));
        raiz.querySelectorAll('[data-panel]').forEach((panel) => {
            panel.hidden = panel.dataset.panel !== pestana.dataset.pestana;
        });
    }));

    // ---------- Tarjetas perdidas ----------
    const estadoBusqueda = (texto) => {
        const estado = $('[data-buscar-estado]');

        estado.textContent = texto ?? '';
        estado.hidden = !texto;
    };

    let busqueda = 0;

    $('[data-buscar]').addEventListener('submit', async (evento) => {
        evento.preventDefault();

        const texto = $('#buscar-nombre').value.trim();
        const resultados = $('[data-resultados]');
        const mia = ++busqueda;

        resultados.replaceChildren();

        if (texto.length < 2) {
            estadoBusqueda('Escribe al menos 2 letras del nombre.');

            return;
        }

        estadoBusqueda('Buscando…');

        let respuesta;
        let cuerpo;

        try {
            respuesta = await fetch(`${datos.urls.buscar}?${new URLSearchParams({ nombre: texto })}`, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            cuerpo = await respuesta.json();
        } catch {
            if (mia === busqueda) {
                estadoBusqueda('No se pudo buscar. Revisa la conexión.');
            }

            return;
        }

        if (mia !== busqueda) {
            return;
        }

        if (!respuesta.ok) {
            estadoBusqueda(respuesta.status === 401 ? 'Tu sesión terminó. Vuelve a entrar.' : (cuerpo.mensaje ?? cuerpo.message ?? 'No se pudo buscar.'));

            return;
        }

        estadoBusqueda(cuerpo.tarjetas.length === 0
            ? `No hay tarjetas a nombre de «${texto}» en este evento.`
            : (cuerpo.hay_mas ? 'Hay muchos resultados: escribe el nombre más completo.' : null));
        resultados.replaceChildren(...cuerpo.tarjetas.map(fichaResultado));
    });

    function fichaResultado(tarjeta) {
        const ficha = $('[data-plantilla-resultado]').content.firstElementChild.cloneNode(true);
        const linea = (texto) => {
            const elemento = document.createElement('li');

            elemento.className = 'rounded-xl bg-amber-50 px-3 py-2 wrap-break-word';
            elemento.textContent = texto;

            return elemento;
        };

        $('[data-nombre]', ficha).textContent = tarjeta.nombre_cliente;
        $('[data-estado]', ficha).textContent = tarjeta.estado;
        $('[data-codigo]', ficha).textContent = tarjeta.codigo;
        $('[data-pendientes]', ficha).replaceChildren(...(tarjeta.pendientes.length
            ? tarjeta.pendientes.map((item) => linea(`Pendiente: ${item.cantidad} × ${item.producto} (${item.puesto})`))
            : [linea('Ya retiró todo.')]));
        $('[data-ver-qr]', ficha).addEventListener('click', () => verQr(tarjeta));

        return ficha;
    }

    const modalQr = $('[data-modal-qr]');

    async function verQr(tarjeta) {
        const caja = $('[data-qr-caja]');

        $('[data-qr-nombre]').textContent = tarjeta.nombre_cliente;
        $('[data-qr-codigo]').textContent = tarjeta.codigo;
        caja.replaceChildren();
        modalQr.showModal();

        try {
            await cargarLibreria(datos.librerias.qrcode);
            caja.replaceChildren();
            new window.QRCode(caja, { text: tarjeta.url, width: 480, height: 480, correctLevel: window.QRCode.CorrectLevel.M });
        } catch {
            caja.textContent = 'No se pudo dibujar el QR. Dicta el código.';
        }
    }

    $('[data-qr-cerrar]').addEventListener('click', () => modalQr.close());

    // ---------- Arranque ----------
    window.addEventListener('beforeunload',(evento) => {
        if (pedido.size) {
            evento.preventDefault();
        }
    });
    document.addEventListener('visibilitychange', consultarCatalogo);
    window.setInterval(consultarCatalogo, 60000);

    dibujarProductos();
}

// Para buscar sin importar mayúsculas ni tildes.
function sinAcentos(texto) {
    return texto.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();
}
