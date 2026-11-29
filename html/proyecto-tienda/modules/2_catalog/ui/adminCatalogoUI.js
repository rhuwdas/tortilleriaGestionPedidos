/**
 * modules/2_catalog/ui/adminCatalogoUI.js
 *
 * Lógica de UI del panel de administración de productos (HU13).
 *
 * Responsabilidades:
 *  - Cargar y renderizar la tabla de productos (activos e inactivos).
 *  - Modal de alta/edición con validación de precio > 0.
 *  - Desactivar/activar productos (baja lógica).
 *  - Reflejo automático: tras cada cambio, recarga el listado desde la BD.
 *
 * Restricciones (AGENTS.md):
 *  - Vanilla JavaScript, sin frameworks.
 *  - Sin JavaScript en línea. Cargado con defer.
 */
const AdminCatalogoUI = (() => {

    // ─── Constantes ─────────────────────────────────────────────────────────

    const MENSAJE_PRECIO_INVALIDO = 'El precio debe ser un monto mayor a cero';
    const IMAGEN_PLACEHOLDER = 'https://placehold.co/400x300/f5e6d3/a64c32?text=Producto';

    // ─── Referencias al DOM ────────────────────────────────────────────────

    const cuerpoTabla          = document.getElementById('cuerpo-tabla');
    const alertaAdmin          = document.getElementById('alerta-admin');
    const btnNuevo             = document.getElementById('btn-nuevo-producto');
    const gridReflejoPublico   = document.getElementById('grid-reflejo-publico');
    const badgeReflejoPublico  = document.getElementById('badge-reflejo-publico');

    const modalProducto        = document.getElementById('modal-producto');
    const tituloModal          = document.getElementById('modal-producto-titulo');
    const formulario           = document.getElementById('formulario-producto');
    const campoId              = document.getElementById('campo-id-producto');
    const campoNombre          = document.getElementById('campo-nombre');
    const campoPrecio          = document.getElementById('campo-precio');
    const campoUnidad          = document.getElementById('campo-unidad');
    const campoFoto            = document.getElementById('campo-foto');
    const previewFoto          = document.getElementById('preview-foto');
    const errorNombre          = document.getElementById('error-nombre');
    const errorPrecio          = document.getElementById('error-precio');
    const btnGuardar           = document.getElementById('btn-guardar-producto');

    const modalDesactivar      = document.getElementById('modal-desactivar');
    const nombreADesactivar    = document.getElementById('nombre-a-desactivar');
    const btnConfirmarDesactivar = document.getElementById('btn-confirmar-desactivar');

    // ─── Estado interno ────────────────────────────────────────────────────

    let instanciaModalProducto    = null;
    let instanciaModalDesactivar  = null;
    let idProductoADesactivar    = null;

    // ─── Utilidades ────────────────────────────────────────────────────────

    const escaparHtml = (texto) => {
        const div = document.createElement('div');
        div.textContent = String(texto ?? '');
        return div.innerHTML;
    };

    const formatearMoneda = (monto) =>
        new Intl.NumberFormat('es-MX', {
            style: 'currency',
            currency: 'MXN',
            minimumFractionDigits: 2,
        }).format(Number(monto));

    const mostrarAlerta = (mensaje, tipo = 'danger') => {
        alertaAdmin.innerHTML = `
            <div class="alert alert-${tipo} alert-dismissible fade show m-0 rounded-0" role="alert">
                ${escaparHtml(mensaje)}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
            </div>`;
        setTimeout(() => {
            alertaAdmin.innerHTML = '';
        }, 4000);
    };

    const mostrarError = (nodo, mensaje) => {
        nodo.textContent = mensaje;
        nodo.classList.add('visible');
    };

    const limpiarError = (nodo) => {
        nodo.textContent = '';
        nodo.classList.remove('visible');
    };

    // ─── Renderizado de la tabla ───────────────────────────────────────────

    const construirFila = (producto) => {
        const activo = Number(producto.disponible) === 1;

        const insignia = activo
            ? '<span class="insignia-activo"><i class="bi bi-check-circle me-1"></i>Visible</span>'
            : '<span class="insignia-inactivo"><i class="bi bi-eye-slash me-1"></i>Oculto</span>';

        const botonAccion = activo
            ? `<button type="button" class="btn-desactivar" data-accion="desactivar" data-id="${producto.id}" data-nombre="${escaparHtml(producto.nombre)}">
                   <i class="bi bi-eye-slash me-1"></i>Desactivar
               </button>`
            : `<button type="button" class="btn-activar" data-accion="activar" data-id="${producto.id}">
                   <i class="bi bi-eye me-1"></i>Activar
               </button>`;

        const imagenSrc = producto.imagen_url || IMAGEN_PLACEHOLDER;

        return `
        <tr data-id="${producto.id}">
            <td>
                <img
                    src="${escaparHtml(imagenSrc)}"
                    alt="Foto de ${escaparHtml(producto.nombre)}"
                    class="miniatura-producto"
                    loading="lazy"
                >
            </td>
            <td class="fw-bold">${escaparHtml(producto.nombre)}</td>
            <td>${formatearMoneda(producto.precio_kilo)}</td>
            <td>${escaparHtml(producto.unidad ?? '—')}</td>
            <td>${insignia}</td>
            <td>
                <div class="acciones-fila">
                    <button type="button" class="btn-editar" data-accion="editar" data-id="${producto.id}">
                        <i class="bi bi-pencil me-1"></i>Editar
                    </button>
                    ${botonAccion}
                </div>
            </td>
        </tr>`;
    };

    const renderizarTabla = (productos) => {
        if (!productos || productos.length === 0) {
            cuerpoTabla.innerHTML = `
                <tr>
                    <td colspan="6" class="tabla-vacia">
                        <i class="bi bi-box" aria-hidden="true"></i>
                        No hay productos registrados. Agrega el primero.
                    </td>
                </tr>`;
            return;
        }

        cuerpoTabla.innerHTML = productos.map(construirFila).join('');
    };

    const renderizarReflejoPublico = (productos) => {
        if (!gridReflejoPublico) return;
        if (!productos || productos.length === 0) {
            gridReflejoPublico.innerHTML = '<p class="text-muted mb-0">No hay productos visibles actualmente en el catálogo público.</p>';
            if (badgeReflejoPublico) {
                badgeReflejoPublico.innerHTML = '<i class="bi bi-info-circle"></i>0 visibles';
            }
            return;
        }

        gridReflejoPublico.innerHTML = productos.map((p) => {
            const imagen = p.imagen_url || IMAGEN_PLACEHOLDER;
            return `
            <article class="tarjeta-reflejo">
                <img src="${escaparHtml(imagen)}" alt="Vista pública de ${escaparHtml(p.nombre)}" loading="lazy">
                <div class="tarjeta-reflejo-cuerpo">
                    <p class="tarjeta-reflejo-nombre">${escaparHtml(p.nombre)}</p>
                    <span class="tarjeta-reflejo-precio">${formatearMoneda(p.precio_kilo)}</span>
                    <span class="text-muted" style="font-size:.78rem"> / ${escaparHtml(p.unidad ?? 'unidad')}</span>
                </div>
            </article>`;
        }).join('');

        if (badgeReflejoPublico) {
            badgeReflejoPublico.innerHTML = `<i class="bi bi-check2-circle"></i>Sincronizado (${productos.length} visibles)`;
        }
    };

    const cargarReflejoPublico = async () => {
        if (!gridReflejoPublico) return;
        try {
            const respuesta = await AdminCatalogoService.obtenerCatalogoPublico();
            if (respuesta && respuesta.exito) {
                renderizarReflejoPublico(respuesta.productos);
            }
        } catch (_) {
            if (badgeReflejoPublico) {
                badgeReflejoPublico.innerHTML = '<i class="bi bi-exclamation-circle"></i>Sin conexión';
            }
        }
    };

    const cargarProductos = async () => {
        try {
            const respuesta = await AdminCatalogoService.listar();
            if (respuesta && respuesta.exito) {
                renderizarTabla(respuesta.productos);
                await cargarReflejoPublico();
            } else {
                mostrarAlerta((respuesta && respuesta.mensaje) || 'No se pudo cargar el listado.');
            }
        } catch (error) {
            mostrarAlerta('Error de conexión al cargar los productos.');
        }
    };

    // ─── Validaciones ──────────────────────────────────────────────────────

    /**
     * Valida el formulario. Devuelve true si es correcto.
     * Mensaje exacto requerido por HU13:
     * "El precio debe ser un monto mayor a cero"
     */
    const validarFormulario = () => {
        let valido = true;

        limpiarError(errorNombre);
        limpiarError(errorPrecio);

        if (campoNombre.value.trim() === '') {
            mostrarError(errorNombre, 'El nombre del producto es obligatorio.');
            valido = false;
        }

        const precio = campoPrecio.value.trim();
        const precioNum = Number(precio);
        if (precio === '' || !Number.isFinite(precioNum) || precioNum <= 0) {
            mostrarError(errorPrecio, MENSAJE_PRECIO_INVALIDO);
            valido = false;
        }

        return valido;
    };

    // ─── Modal producto (crear / editar) ───────────────────────────────────

    const abrirModalNuevo = () => {
        campoId.value = '';
        campoNombre.value = '';
        campoPrecio.value = '';
        campoUnidad.value = '';
        campoFoto.value = '';
        previewFoto.classList.remove('visible');
        previewFoto.removeAttribute('src');
        limpiarError(errorNombre);
        limpiarError(errorPrecio);
        tituloModal.textContent = 'Agregar producto';
        btnGuardar.innerHTML = '<i class="bi bi-floppy me-1"></i>Guardar';
        instanciaModalProducto.show();
        campoNombre.focus();
    };

    const abrirModalEditar = async (idProducto) => {
        try {
            const productos = await AdminCatalogoService.listar();
            if (!productos.exito) {
                mostrarAlerta('No fue posible cargar el producto.');
                return;
            }
            const producto = productos.productos.find((p) => Number(p.id) === Number(idProducto));
            if (!producto) {
                mostrarAlerta('El producto no existe.');
                return;
            }

            campoId.value = producto.id;
            campoNombre.value = producto.nombre;
            campoPrecio.value = Number(producto.precio_kilo).toFixed(2);
            campoUnidad.value = producto.unidad ?? '';
            campoFoto.value = '';
            if (producto.imagen_url) {
                previewFoto.src = producto.imagen_url;
                previewFoto.classList.add('visible');
            } else {
                previewFoto.classList.remove('visible');
                previewFoto.removeAttribute('src');
            }
            limpiarError(errorNombre);
            limpiarError(errorPrecio);
            tituloModal.textContent = `Editar: ${producto.nombre}`;
            btnGuardar.innerHTML = '<i class="bi bi-floppy me-1"></i>Guardar cambios';
            instanciaModalProducto.show();
        } catch (error) {
            mostrarAlerta('Error de conexión al cargar el producto.');
        }
    };

    const guardarProducto = async (evento) => {
        evento.preventDefault();
        if (!validarFormulario()) {
            return;
        }

        btnGuardar.disabled = true;
        try {
            const nombre     = campoNombre.value.trim();
            const precio     = Number(campoPrecio.value.trim());
            const unidad     = campoUnidad.value.trim();
            const foto       = (campoFoto.files && campoFoto.files[0]) || null;
            const idProducto = campoId.value ? Number(campoId.value) : null;

            const respuesta = idProducto
                ? await AdminCatalogoService.editar(idProducto, nombre, precio, unidad, foto)
                : await AdminCatalogoService.crear(nombre, precio, unidad, foto);

            if (respuesta && respuesta.exito) {
                instanciaModalProducto.hide();
                mostrarAlerta(respuesta.mensaje, 'success');
                // Reflejo automático: recargar la tabla y vista previa pública tras el cambio.
                await cargarProductos();
            } else {
                const mensaje = (respuesta && respuesta.mensaje) || 'No fue posible guardar el producto.';
                // El backend repite el mensaje exacto cuando el precio es inválido.
                if (mensaje.includes(MENSAJE_PRECIO_INVALIDO)) {
                    mostrarError(errorPrecio, MENSAJE_PRECIO_INVALIDO);
                } else {
                    mostrarAlerta(mensaje);
                }
            }
        } catch (error) {
            const mensaje = error.message || 'Error de conexión.';
            if (mensaje.includes(MENSAJE_PRECIO_INVALIDO)) {
                mostrarError(errorPrecio, MENSAJE_PRECIO_INVALIDO);
            } else {
                mostrarAlerta(mensaje);
            }
        } finally {
            btnGuardar.disabled = false;
        }
    };

    // ─── Desactivar / activar ──────────────────────────────────────────────

    const confirmarDesactivar = async () => {
        if (!idProductoADesactivar) return;

        btnConfirmarDesactivar.disabled = true;
        try {
            const respuesta = await AdminCatalogoService.desactivar(idProductoADesactivar);
            if (respuesta && respuesta.exito) {
                instanciaModalDesactivar.hide();
                mostrarAlerta(respuesta.mensaje, 'success');
                await cargarProductos();
            } else {
                mostrarAlerta((respuesta && respuesta.mensaje) || 'No fue posible desactivar el producto.');
            }
        } catch (error) {
            mostrarAlerta(error.message || 'Error de conexión al desactivar.');
        } finally {
            btnConfirmarDesactivar.disabled = false;
            idProductoADesactivar = null;
        }
    };

    const activarProducto = async (idProducto) => {
        try {
            const respuesta = await AdminCatalogoService.activar(idProducto);
            if (respuesta && respuesta.exito) {
                mostrarAlerta(respuesta.mensaje, 'success');
                await cargarProductos();
            } else {
                mostrarAlerta((respuesta && respuesta.mensaje) || 'No fue posible activar el producto.');
            }
        } catch (error) {
            mostrarAlerta(error.message || 'Error de conexión al activar.');
        }
    };

    // ─── Eventos ───────────────────────────────────────────────────────────

    const registrarEventos = () => {
        btnNuevo.addEventListener('click', abrirModalNuevo);

        formulario.addEventListener('submit', guardarProducto);

        campoPrecio.addEventListener('input', () => {
            const valor = Number(campoPrecio.value.trim());
            if (campoPrecio.value.trim() !== '' && Number.isFinite(valor) && valor > 0) {
                limpiarError(errorPrecio);
            }
        });

        campoNombre.addEventListener('input', () => {
            if (campoNombre.value.trim() !== '') {
                limpiarError(errorNombre);
            }
        });

        // Preview de la foto seleccionada
        campoFoto.addEventListener('change', () => {
            const archivo = campoFoto.files && campoFoto.files[0];
            if (archivo) {
                previewFoto.src = URL.createObjectURL(archivo);
                previewFoto.classList.add('visible');
            } else {
                previewFoto.classList.remove('visible');
                previewFoto.removeAttribute('src');
            }
        });

        // Delegación de eventos en la tabla
        cuerpoTabla.addEventListener('click', (evento) => {
            const boton = evento.target.closest('button[data-accion]');
            if (!boton) return;

            const accion = boton.dataset.accion;
            const id = Number(boton.dataset.id);

            if (accion === 'editar') {
                abrirModalEditar(id);
            } else if (accion === 'desactivar') {
                idProductoADesactivar = id;
                nombreADesactivar.textContent = boton.dataset.nombre || '';
                instanciaModalDesactivar.show();
            } else if (accion === 'activar') {
                activarProducto(id);
            }
        });

        btnConfirmarDesactivar.addEventListener('click', confirmarDesactivar);
    };

    // ─── Inicialización ────────────────────────────────────────────────────

    const inicializar = () => {
        if (modalProducto) {
            instanciaModalProducto = new bootstrap.Modal(modalProducto);
        }
        if (modalDesactivar) {
            instanciaModalDesactivar = new bootstrap.Modal(modalDesactivar);
        }
        registrarEventos();
        cargarProductos();
    };

    document.addEventListener('DOMContentLoaded', inicializar);

    return { cargarProductos };
})();
