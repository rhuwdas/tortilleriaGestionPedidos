/**
 * modules/5_logistics/ui/deliveryValidaciones.js
 *
 * Funciones puras de la interfaz de entregas (HU10). No dependen del DOM.
 * Se extraen de deliveryUI.js para probar formatos y normalización.
 */

/**
 * Deja solo dígitos y el signo + en un teléfono, para usarlo en un enlace tel:.
 *
 * @param {string} telefono Teléfono original.
 * @returns {string} Teléfono normalizado.
 */
export function normalizarTelefono(telefono) {
    return String(telefono ?? '').replace(/[^\d+]/g, '');
}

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
 * Formatea una fecha de entrega en español.
 *
 * @param {string|null} fecha Fecha en formato MySQL.
 * @returns {string} Fecha formateada o texto de respaldo.
 */
export function formatearFechaEntrega(fecha) {
    if (!fecha) {
        return 'Horario no especificado';
    }

    const valor = new Date(String(fecha).replace(' ', 'T'));

    if (Number.isNaN(valor.getTime())) {
        return String(fecha);
    }

    return valor.toLocaleString('es-MX', {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
}
