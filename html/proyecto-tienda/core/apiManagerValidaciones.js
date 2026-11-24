/**
 * core/apiManagerValidaciones.js
 *
 * Funciones puras extraídas de core/ApiManager.js para poder probarlas
 * sin depender del DOM ni de una petición HTTP real.
 *
 * La lógica de `fetch` permanece en ApiManager.js; aquí solo se concentran
 * la construcción de URLs, la serialización de parámetros y la clasificación
 * de respuestas y errores.
 */

/** Ruta base de la API en el servidor. */
export const URL_BASE_API = '/proyecto-tienda';

/**
 * Construye el query string de una petición GET.
 *
 * @param {Object} [params] Parámetros a serializar.
 * @returns {string} Query string con "?" inicial, o cadena vacía.
 */
export function construirQueryString(params = {}) {
    const parametros = params ?? {};

    if (Object.keys(parametros).length === 0) {
        return '';
    }

    return `?${new URLSearchParams(parametros).toString()}`;
}

/**
 * Construye la URL completa de un endpoint.
 *
 * @param {string} endpoint Ruta relativa del endpoint.
 * @param {Object} [params] Parámetros opcionales para query string.
 * @param {string} [urlBase] Ruta base de la API.
 * @returns {string} URL completa.
 */
export function construirUrl(endpoint, params = {}, urlBase = URL_BASE_API) {
    return `${urlBase}${endpoint}${construirQueryString(params)}`;
}

/**
 * Extrae el mensaje de error de una respuesta JSON del backend.
 * Si no hay mensaje explícito, devuelve un texto genérico con el estado HTTP.
 *
 * @param {Object|null} datos Cuerpo JSON de la respuesta.
 * @param {number} estadoHttp Código de estado HTTP.
 * @returns {string} Mensaje de error legible.
 */
export function extraerMensajeError(datos, estadoHttp) {
    return datos?.mensaje ?? datos?.error ?? `Error HTTP ${estadoHttp}`;
}

/**
 * Procesa una respuesta tipo Fetch: intenta deserializar JSON y lanza un
 * error si el estado HTTP no es correcto.
 *
 * No depende del DOM; recibe cualquier objeto con `ok`, `status` y `json()`.
 *
 * @param {{ok: boolean, status: number, json: Function}} respuesta Respuesta simulada o real.
 * @returns {Promise<*>} Datos deserializados.
 * @throws {Error} Si la respuesta HTTP representa un error.
 */
export async function procesarRespuesta(respuesta) {
    let datos;

    try {
        datos = await respuesta.json();
    } catch {
        datos = null;
    }

    if (!respuesta.ok) {
        throw new Error(extraerMensajeError(datos, respuesta.status));
    }

    return datos;
}
