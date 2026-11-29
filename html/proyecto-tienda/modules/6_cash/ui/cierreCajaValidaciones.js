/**
 * modules/6_cash/ui/cierreCajaValidaciones.js
 *
 * Funciones puras del cierre de caja (HU12). No dependen del DOM.
 * Se extraen de cierreCajaUI.js para probar la comparación entre el efectivo
 * contado y el monto esperado por el sistema.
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
 * Compara el efectivo contado contra el monto esperado en caja.
 *
 * @param {number|string} montoEsperado Monto que el sistema calcula en caja.
 * @param {number|string} efectivoContado Efectivo contado físicamente.
 * @returns {{valido: boolean, diferencia: number, tipo: string, mensaje: string, requiereJustificacion: boolean}}
 *          tipo: "cuadrada", "sobrante", "faltante" o "invalido".
 */
export function calcularDiferenciaCaja(montoEsperado, efectivoContado) {
    const esperado = Number(montoEsperado);
    const contado = Number(efectivoContado);
    const entradaVacia = efectivoContado === '' || efectivoContado === null || efectivoContado === undefined;

    if (!Number.isFinite(esperado) || !Number.isFinite(contado) || contado < 0 || entradaVacia) {
        return {
            valido: false,
            diferencia: 0,
            tipo: 'invalido',
            mensaje: 'Ingresa un efectivo contado válido.',
            requiereJustificacion: false,
        };
    }

    const diferencia = Math.round((contado - esperado) * 100) / 100;
    if (Math.abs(diferencia) < 0.005) {
        return {
            valido: true,
            diferencia: 0,
            tipo: 'cuadrada',
            mensaje: 'La caja está cuadrada.',
            requiereJustificacion: false,
        };
    }

    if (diferencia > 0) {
        return {
            valido: true,
            diferencia,
            tipo: 'sobrante',
            mensaje: `Sobrante de ${formatearMoneda(diferencia)}.`,
            requiereJustificacion: true,
        };
    }

    return {
        valido: true,
        diferencia,
        tipo: 'faltante',
        mensaje: `Faltante de ${formatearMoneda(Math.abs(diferencia))}.`,
        requiereJustificacion: true,
    };
}

/**
 * Formatea una fecha MySQL para mostrarla en español.
 *
 * @param {string|null} fecha Fecha en formato MySQL.
 * @returns {string} Fecha formateada o texto de respaldo.
 */
export function formatearFechaCaja(fecha) {
    if (!fecha) {
        return 'Sin registrar';
    }
    const valor = new Date(String(fecha).replace(' ', 'T'));
    if (Number.isNaN(valor.getTime())) {
        return String(fecha);
    }
    return valor.toLocaleString('es-MX', { dateStyle: 'medium', timeStyle: 'short' });
}
