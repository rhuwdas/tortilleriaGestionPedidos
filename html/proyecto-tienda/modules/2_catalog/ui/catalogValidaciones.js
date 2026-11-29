/**
 * modules/2_catalog/ui/catalogValidaciones.js
 *
 * Funciones puras del catálogo (HU3). No dependen del DOM.
 * Se extraen de catalog.js para poder probar el filtrado y el formato
 * de precios de forma aislada.
 */

/**
 * Formatea un precio como moneda mexicana.
 *
 * @param {number|string} precio Precio a formatear.
 * @returns {string} Precio con formato de moneda, por ejemplo "$12.50".
 */
export function formatearPrecio(precio) {
    return new Intl.NumberFormat('es-MX', {
        style: 'currency',
        currency: 'MXN',
        minimumFractionDigits: 2,
    }).format(Number(precio));
}

/**
 * Indica si un producto está disponible.
 * El backend puede devolver 1, "1", 0 o "0".
 *
 * @param {Object} producto Producto del catálogo.
 * @returns {boolean} true si está disponible.
 */
export function esProductoDisponible(producto) {
    return Number(producto?.disponible) === 1;
}

/**
 * Normaliza el texto de búsqueda: elimina espacios exteriores y pasa a minúsculas.
 *
 * @param {string} valor Texto a normalizar.
 * @returns {string} Texto normalizado.
 */
export function normalizarTextoBusqueda(valor) {
    return String(valor ?? '').trim().toLowerCase();
}

    /**
     * Filtra productos por texto, unidad y disponibilidad.
     * Reproduce la lógica de Catalogo.filtrarYRenderizar().
     *
     * @param {Array} productos Lista completa de productos.
     * @param {Object} [criterios] Criterios de filtrado.
     * @param {string} [criterios.busqueda] Texto a buscar en el nombre.
     * @param {string} [criterios.unidad] Unidad exacta a filtrar.
     * @param {boolean} [criterios.soloDisponible] Si solo se muestran disponibles.
     * @returns {Array} Productos que cumplen todos los criterios.
     */
export function filtrarProductos(productos = [], criterios = {}) {
    const {
        busqueda = '',
        unidad = '',
        soloDisponible = false,
    } = criterios;

    const texto = normalizarTextoBusqueda(busqueda);

    return productos.filter((producto) => {
        const coincideTexto = texto === ''
            || String(producto?.nombre ?? '').toLowerCase().includes(texto);
        const coincideUnidad = unidad === '' || producto?.unidad === unidad;
        const coincideDisponible = !soloDisponible || esProductoDisponible(producto);

        return coincideTexto && coincideUnidad && coincideDisponible;
    });
}
