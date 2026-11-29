/**
 * modules/4_pos/ui/posOrderValidaciones.js
 *
 * Funciones puras de la captura de pedidos presenciales y telefónicos (HU8).
 * No dependen del DOM. Se extraen de posOrderUI.js para probar el ticket,
 * la búsqueda de clientes y las validaciones de entrega.
 */

/**
 * Calcula el total de un ticket.
 *
 * @param {Array} articulos Artículos del ticket.
 * @returns {number} Total del ticket.
 */
export function calcularTotalTicket(articulos = []) {
    return articulos.reduce(
        (total, articulo) => total + Number(articulo.cantidad) * Number(articulo.precio),
        0
    );
}

/**
 * Agrega un artículo al ticket. Si el producto ya existe, incrementa su
 * cantidad; si no, lo agrega al final. No modifica el arreglo original.
 *
 * @param {Array} articulos Artículos actuales.
 * @param {Object} nuevo Artículo a agregar.
 * @returns {Array} Nuevo ticket.
 */
export function agregarArticuloTicket(articulos = [], nuevo) {
    const existente = articulos.find(
        (articulo) => articulo.id_producto === nuevo.id_producto
    );

    if (existente) {
        return articulos.map((articulo) => (
            articulo.id_producto === nuevo.id_producto
                ? { ...articulo, cantidad: articulo.cantidad + nuevo.cantidad }
                : articulo
        ));
    }

    return [...articulos, { ...nuevo }];
}

/**
 * Indica si una cantidad es un número finito mayor que cero.
 *
 * @param {*} cantidad Cantidad a validar.
 * @returns {boolean}
 */
export function esCantidadValida(cantidad) {
    const valor = Number(cantidad);
    return Number.isFinite(valor) && valor > 0;
}

/**
 * Indica si el término de búsqueda de clientes tiene al menos dos caracteres.
 *
 * @param {string} termino Texto capturado.
 * @returns {boolean}
 */
export function esTerminoBusquedaClienteValido(termino) {
    return String(termino ?? '').trim().length >= 2;
}

/**
 * Valida que la fecha de entrega sea futura y esté dentro del horario
 * permitido (07:00 a 17:00).
 *
 * @param {string|Date} fechaEntrega Fecha y hora seleccionada.
 * @param {Date} [ahora] Fecha actual, inyectable para pruebas.
 * @returns {{valido: boolean, mensaje: string}}
 */
export function validarHorarioEntrega(fechaEntrega, ahora = new Date()) {
    const fecha = fechaEntrega instanceof Date ? fechaEntrega : new Date(fechaEntrega);
    const momentoActual = ahora instanceof Date ? ahora : new Date(ahora);

    if (!fechaEntrega || Number.isNaN(fecha.getTime()) || fecha <= momentoActual) {
        return {
            valido: false,
            mensaje: 'La fecha y hora de entrega debe ser futura.',
        };
    }

    const minutosEntrega = fecha.getHours() * 60 + fecha.getMinutes();

    if (minutosEntrega < 420 || minutosEntrega > 1020) {
        return {
            valido: false,
            mensaje: 'La hora de entrega debe estar dentro del horario de 07:00 a 17:00.',
        };
    }

    return { valido: true, mensaje: '' };
}

/**
 * Valida que una dirección a domicilio tenga calle y municipio.
 *
 * @param {Object} direccion Dirección capturada.
 * @returns {{valido: boolean, mensaje: string}}
 */
export function validarDireccionDomicilio(direccion) {
    if (!direccion?.calle || !direccion?.municipio) {
        return {
            valido: false,
            mensaje: 'Para entrega a domicilio captura la calle y selecciona el municipio.',
        };
    }

    return { valido: true, mensaje: '' };
}
