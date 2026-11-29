/**
 * modules/3_ecommerce/ui/checkoutValidaciones.js
 *
 * Funciones puras del carrito y del checkout (HU5). No dependen del DOM.
 * Se extraen de checkout.js para poder probar cálculos, horarios y
 * construcción de la carga útil sin simular la interfaz.
 */

/**
 * Calcula el subtotal, el total y la cantidad total de artículos.
 *
 * @param {Array} carrito Lista de artículos del carrito.
 * @returns {{subtotal: number, totalArticulos: number, total: number}}
 */
export function calcularTotales(carrito = []) {
    const totales = carrito.reduce(
        (acumulado, item) => {
            const cantidad = Number(item?.cantidad ?? 0);
            const precio = Number(item?.precio_unitario ?? 0);

            acumulado.subtotal += cantidad * precio;
            acumulado.totalArticulos += cantidad;
            return acumulado;
        },
        { subtotal: 0, totalArticulos: 0 }
    );

    return {
        subtotal: totales.subtotal,
        totalArticulos: totales.totalArticulos,
        total: totales.subtotal,
    };
}

/**
 * Agrega un artículo al carrito. Si el producto ya existe, incrementa su
 * cantidad; si no, lo agrega al final. No modifica el arreglo original.
 *
 * @param {Array} carrito Carrito actual.
 * @param {Object} item Artículo a agregar.
 * @returns {Array} Nuevo carrito.
 */
export function agregarItemAlCarrito(carrito = [], item) {
    const existente = carrito.find(
        (itemActual) => itemActual.id_producto === item.id_producto
    );

    if (existente) {
        return carrito.map((itemActual) => (
            itemActual.id_producto === item.id_producto
                ? { ...itemActual, cantidad: itemActual.cantidad + item.cantidad }
                : itemActual
        ));
    }

    return [...carrito, { ...item }];
}

/**
 * Valida que la fecha de entrega o recogida sea futura y esté dentro del
 * horario permitido (07:00 a 17:00).
 *
 * @param {string|Date} fechaEntrega Fecha y hora seleccionada.
 * @param {string} [tipoEntrega] "Domicilio" o "Recoger en local".
 * @param {Date} [ahora] Fecha actual, inyectable para pruebas.
 * @returns {{valido: boolean, mensaje: string}}
 */
export function validarHorarioEntrega(fechaEntrega, tipoEntrega = 'Domicilio', ahora = new Date()) {
    const esRecogidaLocal = tipoEntrega === 'Recoger en local';
    const fecha = fechaEntrega instanceof Date ? fechaEntrega : new Date(fechaEntrega);
    const momentoActual = ahora instanceof Date ? ahora : new Date(ahora);

    if (!fechaEntrega || Number.isNaN(fecha.getTime())) {
        return {
            valido: false,
            mensaje: esRecogidaLocal
                ? 'Selecciona una fecha y hora de recogida.'
                : 'Selecciona una fecha y hora de entrega.',
        };
    }

    if (fecha <= momentoActual) {
        return {
            valido: false,
            mensaje: esRecogidaLocal
                ? 'La fecha y hora de recogida debe ser futura.'
                : 'La fecha y hora de entrega debe ser futura.',
        };
    }

    const minutosEntrega = fecha.getHours() * 60 + fecha.getMinutes();

    if (minutosEntrega < 420 || minutosEntrega > 1020) {
        return {
            valido: false,
            mensaje: esRecogidaLocal
                ? 'La hora de recogida en local debe estar dentro del horario de 07:00 a 17:00 hrs.'
                : 'La hora de entrega debe estar dentro del horario de 07:00 a 17:00.',
        };
    }

    return { valido: true, mensaje: '' };
}

/**
 * Indica si el mensaje del backend corresponde a una dirección fuera de
 * cobertura, caso en el que el checkout muestra un modal adicional.
 *
 * @param {string} mensaje Mensaje devuelto por el servidor.
 * @returns {boolean}
 */
export function esErrorFueraDeCobertura(mensaje) {
    return String(mensaje ?? '').includes('no podemos cubrir su pedido');
}

/**
 * Construye la carga útil que se envía al endpoint de creación de pedidos.
 *
 * @param {Object} opciones Datos del pedido.
 * @param {Array} [opciones.carrito] Artículos del carrito.
 * @param {string} [opciones.tipoEntrega] Tipo de entrega.
 * @param {string|null} [opciones.fechaHoraEntrega] Fecha y hora solicitada.
 * @param {string|number|null} [opciones.idDireccion] Dirección guardada.
 * @param {Object|null} [opciones.direccion] Dirección capturada manualmente.
 * @returns {Object} Carga útil para el backend.
 */
export function construirDatosPedido({
    carrito = [],
    tipoEntrega = 'Domicilio',
    fechaHoraEntrega = null,
    idDireccion = null,
    direccion = null,
} = {}) {
    const datosPedido = {
        items: carrito.map((item) => ({
            id_producto: item.id_producto,
            cantidad: item.cantidad,
        })),
        tipo_entrega: tipoEntrega,
        fecha_hora_entrega_solicitada: fechaHoraEntrega,
    };

    if (tipoEntrega === 'Domicilio') {
        if (idDireccion !== null && idDireccion !== undefined && idDireccion !== '') {
            datosPedido.id_direccion = idDireccion;
        } else if (direccion) {
            datosPedido.direccion = {
                calle: direccion.calle ?? '',
                colonia: direccion.colonia ?? '',
                municipio: direccion.municipio ?? '',
                codigo_postal: direccion.codigo_postal ?? '',
                referencia: direccion.referencia ?? '',
            };
        }
    }

    return datosPedido;
}
