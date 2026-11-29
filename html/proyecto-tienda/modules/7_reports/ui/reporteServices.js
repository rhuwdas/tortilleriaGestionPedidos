/**
 * modules/7_reports/ui/reporteServices.js
 *
 * Cliente de servicios de consulta de pedidos y reportes (HU15).
 * Usa ApiManager con ruta relativa al proyecto (ApiManager agrega /proyecto-tienda).
 */

const ENDPOINT_REPORTES = '/modules/7_reports/api/get_reports.php';
const URL_EXPORTAR_PDF = '/proyecto-tienda/modules/7_reports/api/export_report_pdf.php';

/**
 * Resuelve la instancia de ApiManager disponible en navegador o pruebas.
 *
 * @param {Object|null} clienteApi
 * @returns {Object}
 */
function resolverClienteApi(clienteApi = null) {
    if (clienteApi) {
        return clienteApi;
    }
    if (typeof ApiManager !== 'undefined') {
        return ApiManager;
    }
    if (typeof globalThis !== 'undefined' && globalThis.ApiManager) {
        return globalThis.ApiManager;
    }
    throw new Error('ApiManager no está disponible.');
}

/**
 * Construye el objeto de parámetros limpios para las consultas de reportes.
 *
 * @param {Object} filtros
 * @param {Object} extras
 * @returns {Object}
 */
function construirParametrosReporte(filtros = {}, extras = {}) {
    const params = { ...extras };
    if (filtros.fechaInicio) params.fecha_inicio = filtros.fechaInicio;
    if (filtros.fechaFin)    params.fecha_fin    = filtros.fechaFin;
    if (filtros.canal)       params.canal        = filtros.canal;
    if (filtros.estado)      params.estado       = filtros.estado;
    return params;
}

/**
 * Crea una instancia del servicio de reportes.
 * Permite inyectar un cliente HTTP simulado en pruebas unitarias (Vitest).
 *
 * @param {Object|null} clienteApi
 * @returns {Object}
 */
export function crearReporteService(clienteApi = null) {
    return {
        _url: ENDPOINT_REPORTES,

        /**
         * Consulta el historial con filtros y los totales del período.
         * @param {Object} filtros { fechaInicio, fechaFin, canal, estado }
         * @returns {Promise}
         */
        obtenerReporte(filtros = {}) {
            const params = construirParametrosReporte(filtros);
            return resolverClienteApi(clienteApi).obtener(this._url, params);
        },

        /**
         * Consulta historial, totales y productos más vendidos del período.
         * @param {Object} filtros
         * @returns {Promise}
         */
        obtenerReporteCompleto(filtros = {}) {
            const params = construirParametrosReporte(filtros, { accion: 'productos' });
            return resolverClienteApi(clienteApi).obtener(this._url, params);
        },

        /**
         * Construye la URL de descarga del reporte ejecutivo en PDF.
         * @param {Object} filtros
         * @returns {string}
         */
        obtenerUrlPdf(filtros = {}) {
            const params = construirParametrosReporte(filtros);
            const query = new URLSearchParams(params).toString();
            return query ? `${URL_EXPORTAR_PDF}?${query}` : URL_EXPORTAR_PDF;
        },
    };
}

export const ReporteService = crearReporteService();

if (typeof window !== 'undefined') {
    window.ReporteService = ReporteService;
}
