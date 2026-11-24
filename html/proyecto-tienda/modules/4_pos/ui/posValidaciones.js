/**
 * modules/4_pos/ui/posValidaciones.js
 *
 * Funciones puras de la bandeja de pedidos web (HU7). No dependen del DOM.
 * Se extraen de posUI.js para probar la búsqueda, el filtrado y los totales.
 */

/**
 * Normaliza un texto: elimina acentos, pasa a minúsculas y recorta espacios.
 *
 * @param {*} valor Valor a normalizar.
 * @returns {string} Texto normalizado.
 */
export function normalizarTexto(valor) {
    return String(valor ?? '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim();
}

/**
 * Formatea el identificador de un pedido con el prefijo PED- y seis dígitos.
 *
 * @param {number|string} idPedido Identificador del pedido.
 * @returns {string} Número formateado, por ejemplo "PED-000123".
 */
export function formatearNumeroPedido(idPedido) {
    return `PED-${String(idPedido).padStart(6, '0')}`;
}

/**
 * Construye el texto sobre el que se busca un pedido.
 *
 * @param {Object} pedido Pedido de la bandeja.
 * @returns {string} Texto normalizado con todos los campos buscables.
 */
export function textoBusquedaPedido(pedido = {}) {
    const numero = String(pedido.id_pedido).padStart(6, '0');

    return normalizarTexto([
        pedido.id_pedido,
        `PED-${numero}`,
        numero,
        pedido.nombre_cliente,
        pedido.apellidos_cliente,
        pedido.telefono,
        pedido.calle,
        pedido.colonia,
        pedido.municipio,
        pedido.canal,
        pedido.estado,
        pedido.tipo_entrega,
    ].filter(Boolean).join(' '));
}

/**
 * Filtra pedidos por uno o varios términos. Todos los términos deben aparecer.
 *
 * @param {Array} pedidos Lista de pedidos.
 * @param {string} termino Texto de búsqueda.
 * @returns {Array} Pedidos que coinciden.
 */
export function filtrarPedidos(pedidos = [], termino = '') {
    const terminos = normalizarTexto(termino).split(/\s+/).filter(Boolean);

    if (terminos.length === 0) {
        return pedidos;
    }

    return pedidos.filter((pedido) => {
        const texto = textoBusquedaPedido(pedido);
        return terminos.every((terminoActual) => texto.includes(terminoActual));
    });
}

/**
 * Calcula el total de un pedido a partir de sus detalles.
 *
 * @param {Object} pedido Pedido con detalles.
 * @returns {number} Total calculado.
 */
export function calcularTotalPedido(pedido = {}) {
    return (pedido.detalles || []).reduce(
        (suma, detalle) => suma + Number(detalle.cantidad) * Number(detalle.precio_unitario),
        0
    );
}

/**
 * Formatea una fecha de MySQL para mostrarla en la bandeja.
 *
 * @param {string|null} fecha Fecha en formato MySQL.
 * @returns {string} Fecha formateada o texto de respaldo.
 */
export function formatearFecha(fecha) {
    if (!fecha) {
        return 'Sin horario especificado';
    }

    const fechaValida = new Date(fecha.replace(' ', 'T'));

    if (Number.isNaN(fechaValida.getTime())) {
        return 'Horario no disponible';
    }

    return new Intl.DateTimeFormat('es-MX', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(fechaValida);
}
