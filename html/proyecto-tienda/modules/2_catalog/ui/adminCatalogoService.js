/**
 * modules/2_catalog/ui/adminCatalogoService.js
 *
 * Cliente de servicios para el panel de administración de productos (HU13).
 * Usa ApiManager para todas las peticiones a manage_product.php y get_catalog.php.
 */

const ENDPOINT_ADMIN_PRODUCTOS = '/modules/2_catalog/api/manage_product.php';
const ENDPOINT_CATALOGO_PUBLICO = '/modules/2_catalog/api/get_catalog.php';

/**
 * Resuelve la instancia del cliente ApiManager disponible en navegador o pruebas.
 *
 * @param {Object|null} clienteApi Instancia inyectada opcionalmente.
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
 * Crea una instancia del servicio de administración de catálogo.
 * Permite inyectar un cliente HTTP simulado en pruebas unitarias (Vitest).
 *
 * @param {Object|null} clienteApi Cliente compatible con ApiManager.
 * @returns {Object}
 */
export function crearAdminCatalogoService(clienteApi = null) {
    return {
        /** Ruta relativa del endpoint (ApiManager agrega URL_BASE = /proyecto-tienda). */
        _url: ENDPOINT_ADMIN_PRODUCTOS,
        _urlCatalogoPublico: ENDPOINT_CATALOGO_PUBLICO,

        /**
         * Obtiene todos los productos (activos e inactivos) para el panel de admin.
         * @returns {Promise<{exito: boolean, productos: Array}>}
         */
        listar() {
            return resolverClienteApi(clienteApi).publicar(this._url, { accion: 'listar' });
        },

        /**
         * Consulta el catálogo público web vigente (solo productos visibles) para
         * corroborar el reflejo automático de los cambios.
         * @returns {Promise<{exito: boolean, productos: Array, unidades: Array}>}
         */
        obtenerCatalogoPublico() {
            return resolverClienteApi(clienteApi).obtener(this._urlCatalogoPublico);
        },

        /**
         * Crea un producto nuevo (JSON o FormData cuando incluye fotografía).
         * @param {string} nombre
         * @param {number} precioKilo
         * @param {string} unidad
         * @param {File|null} [foto]
         * @returns {Promise<{exito: boolean, mensaje: string, producto: Object}>}
         */
        crear(nombre, precioKilo, unidad, foto = null) {
            if (foto) {
                const formulario = new FormData();
                formulario.append('accion', 'crear');
                formulario.append('nombre', nombre);
                formulario.append('precio_kilo', String(precioKilo));
                formulario.append('unidad', unidad);
                formulario.append('foto', foto);
                return resolverClienteApi(clienteApi).publicarFormulario(this._url, formulario);
            }

            return resolverClienteApi(clienteApi).publicar(this._url, {
                accion: 'crear',
                nombre,
                precio_kilo: precioKilo,
                unidad,
            });
        },

        /**
         * Edita un producto existente (JSON o FormData cuando incluye fotografía).
         * @param {number} idProducto
         * @param {string} nombre
         * @param {number} precioKilo
         * @param {string} unidad
         * @param {File|null} [foto]
         * @returns {Promise<{exito: boolean, mensaje: string, producto: Object}>}
         */
        editar(idProducto, nombre, precioKilo, unidad, foto = null) {
            if (foto) {
                const formulario = new FormData();
                formulario.append('accion', 'editar');
                formulario.append('id_producto', String(idProducto));
                formulario.append('nombre', nombre);
                formulario.append('precio_kilo', String(precioKilo));
                formulario.append('unidad', unidad);
                formulario.append('foto', foto);
                return resolverClienteApi(clienteApi).publicarFormulario(this._url, formulario);
            }

            return resolverClienteApi(clienteApi).publicar(this._url, {
                accion: 'editar',
                id_producto: idProducto,
                nombre,
                precio_kilo: precioKilo,
                unidad,
            });
        },

        /**
         * Desactiva un producto (baja lógica).
         * @param {number} idProducto
         * @returns {Promise<{exito: boolean, mensaje: string, producto: Object}>}
         */
        desactivar(idProducto) {
            return resolverClienteApi(clienteApi).publicar(this._url, {
                accion: 'desactivar',
                id_producto: idProducto,
            });
        },

        /**
         * Activa un producto previamente desactivado.
         * @param {number} idProducto
         * @returns {Promise<{exito: boolean, mensaje: string, producto: Object}>}
         */
        activar(idProducto) {
            return resolverClienteApi(clienteApi).publicar(this._url, {
                accion: 'activar',
                id_producto: idProducto,
            });
        },
    };
}

export const AdminCatalogoService = crearAdminCatalogoService();

if (typeof window !== 'undefined') {
    window.AdminCatalogoService = AdminCatalogoService;
}
