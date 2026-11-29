/**
 * modules/3_ecommerce/ui/trackingValidaciones.js
 *
 * Funciones puras del seguimiento de pedidos (HU6). No dependen del DOM.
 * Se extraen de trackingUI.js para probar el estado de la línea de tiempo,
 * las clases de estado y los formatos de presentación.
 */

/** Clases CSS asociadas a cada estado del pedido. */
export const CLASES_POR_ESTADO = {
    'Pendiente': 'badge-estado-pendiente',
    'En Proceso': 'badge-estado-en-proceso',
    'En Ruta': 'badge-estado-en-ruta',
    'Entregado': 'badge-estado-entregado',
    'Cancelado': 'badge-estado-cancelado',
};

/**
 * Devuelve la clase CSS del estado. Si el estado es desconocido, usa la de
 * "Pendiente" como respaldo.
 *
 * @param {string} estado Estado del pedido.
 * @returns {string} Clase CSS.
 */
export function obtenerClaseEstado(estado) {
    return CLASES_POR_ESTADO[estado] || 'badge-estado-pendiente';
}

/**
 * Indica si el cliente todavía puede cancelar el pedido.
 * Solo se permite mientras siga en estado "Pendiente".
 *
 * @param {Object} pedido Pedido a evaluar.
 * @returns {boolean}
 */
export function puedeCancelarPedido(pedido) {
    return pedido?.estado === 'Pendiente';
}

/**
 * Devuelve los pasos de la línea de tiempo según el estado del pedido.
 *
 * @param {Object} pedido Pedido a evaluar.
 * @returns {string[]} Pasos de la línea de tiempo.
 */
export function obtenerPasosPedido(pedido) {
    if (pedido?.estado === 'Cancelado') {
        return ['Pendiente', 'En Proceso', 'En Ruta', 'Cancelado'];
    }

    return ['Pendiente', 'En Proceso', 'En Ruta', 'Entregado'];
}

/**
 * Determina las clases visuales de un paso de la línea de tiempo.
 *
 * @param {Object} pedido Pedido a evaluar.
 * @param {number} indice Índice del paso.
 * @param {string[]} [pasos] Pasos calculados; se obtienen del pedido si se omiten.
 * @returns {string} Clases separadas por espacio: "completado", "actual", etc.
 */
export function determinarEstadoPaso(pedido, indice, pasos = obtenerPasosPedido(pedido)) {
    const estaCancelado = pedido?.estado === 'Cancelado';
    const indiceActual = pasos.indexOf(pedido?.estado);

    if (estaCancelado) {
        const completado = indice === 0
            || (indice === 1 && Boolean(pedido.fecha_aceptacion))
            || (indice === 2 && Boolean(pedido.fecha_entrega));

        if (indice === pasos.length - 1) {
            return 'cancelado actual';
        }

        return completado ? 'completado' : 'pendiente';
    }

    if (indice < indiceActual) {
        return 'completado';
    }

    if (indice === indiceActual) {
        return indice === pasos.length - 1 ? 'completado actual' : 'actual';
    }

    return 'pendiente';
}

/**
 * Formatea una cantidad con hasta dos decimales.
 *
 * @param {number|string} valor Cantidad.
 * @returns {string} Cantidad formateada.
 */
export function formatearCantidad(valor) {
    return Number(valor).toLocaleString('es-MX', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 2,
    });
}

/**
 * Formatea una fecha de MySQL para mostrarla en español.
 *
 * @param {string|null} valor Fecha en formato MySQL.
 * @returns {string} Fecha formateada o un texto de respaldo.
 */
export function formatearFecha(valor) {
    if (!valor) {
        return 'No especificada';
    }

    const fecha = new Date(String(valor).replace(' ', 'T'));

    if (Number.isNaN(fecha.getTime())) {
        return String(valor);
    }

    return fecha.toLocaleString('es-MX', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

/**
 * Formatea una fecha corta para un paso de la línea de tiempo.
 *
 * @param {string|null} valor Fecha en formato MySQL.
 * @returns {string} Fecha corta o cadena vacía si no es válida.
 */
export function formatearFechaPaso(valor) {
    if (!valor) {
        return '';
    }

    const fecha = new Date(String(valor).replace(' ', 'T'));

    if (Number.isNaN(fecha.getTime())) {
        return '';
    }

    return fecha.toLocaleString('es-MX', {
        day: '2-digit',
        month: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
    });
}
