/**
 * modules/5_logistics/ui/mapRoutesValidaciones.js
 *
 * Funciones puras para construir enlaces de navegación (HU10).
 * No dependen del DOM.
 */

/**
 * Determina el destino del mapa: coordenadas si existen, o la dirección
 * completa como respaldo.
 *
 * @param {Object} entrega Datos de la entrega.
 * @returns {string} Destino para Google Maps.
 */
export function crearDestino(entrega = {}) {
    const tieneLatitud = entrega.latitud !== null && entrega.latitud !== undefined;
    const tieneLongitud = entrega.longitud !== null && entrega.longitud !== undefined;

    if (tieneLatitud && tieneLongitud) {
        return `${entrega.latitud},${entrega.longitud}`;
    }

    return entrega.direccion_completa ?? '';
}

/**
 * Construye un enlace de indicaciones de Google Maps para una entrega.
 *
 * @param {Object} entrega Datos de la entrega.
 * @returns {string} URL de Google Maps.
 */
export function crearEnlaceMapa(entrega = {}) {
    const url = new URL('https://www.google.com/maps/dir/');
    url.searchParams.set('api', '1');
    url.searchParams.set('destination', crearDestino(entrega));

    return url.toString();
}
