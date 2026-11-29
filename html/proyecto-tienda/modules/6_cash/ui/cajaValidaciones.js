/**
 * modules/6_cash/ui/cajaValidaciones.js
 *
 * Funciones puras de la caja (HU9). No dependen del DOM.
 * Se extraen de cajaUI.js para probar el cálculo de cambio y los formatos.
 */

/**
 * Formatea un monto como moneda con dos decimales.
 *
 * @param {number|string} monto Monto a formatear.
 * @returns {string} Monto formateado, por ejemplo "$12.50".
 */
export function formatearMoneda(monto) {
    return `$${Number(monto).toFixed(2)}`;
}

/**
 * Calcula el cambio y el faltante de un cobro.
 *
 * @param {number|string} total Total del pedido.
 * @param {number|string} efectivo Efectivo recibido.
 * @returns {{valido: boolean, cambio: number, faltante: number, mensajeFaltante: string}}
 */
export function calcularCambio(total, efectivo) {
    const totalNum = Number(total);
    const efectivoNum = Number(efectivo);
    const efectivoValido = Number.isFinite(efectivoNum);
    const valido = efectivoValido && efectivoNum >= totalNum;
    const faltante = Math.max(totalNum - (efectivoValido ? efectivoNum : 0), 0);

    return {
        valido,
        cambio: valido ? efectivoNum - totalNum : 0,
        faltante,
        mensajeFaltante: !valido && efectivoNum > 0
            ? `Faltan $${faltante.toFixed(2)}.`
            : '',
    };
}

/**
 * Formatea el identificador de un pedido con el prefijo PED- y seis dígitos.
 *
 * @param {number|string} idPedido Identificador del pedido.
 * @returns {string} Número formateado.
 */
export function formatearNumeroPedido(idPedido) {
    return `PED-${String(idPedido).padStart(6, '0')}`;
}
