/**
 * modules/1_auth/ui/adminUsuariosService.js
 *
 * Cliente de servicios del panel de administración de usuarios (HU14).
 * Usa ApiManager con ruta relativa al proyecto (ApiManager agrega /proyecto-tienda).
 */

const ENDPOINT_ADMIN_USUARIOS = '/modules/1_auth/api/manage_users.php';

/**
 * Resuelve la instancia de ApiManager en navegador o pruebas.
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
 * Crea una instancia del servicio de administración de usuarios y roles.
 * Permite inyectar un cliente HTTP simulado en pruebas unitarias (Vitest).
 *
 * @param {Object|null} clienteApi
 * @returns {Object}
 */
export function crearAdminUsuariosService(clienteApi = null) {
    return {
        _url: ENDPOINT_ADMIN_USUARIOS,

        listar(busqueda = '') {
            return resolverClienteApi(clienteApi).publicar(this._url, { accion: 'listar', busqueda });
        },

        roles() {
            return resolverClienteApi(clienteApi).publicar(this._url, { accion: 'roles' });
        },

        bitacora() {
            return resolverClienteApi(clienteApi).publicar(this._url, { accion: 'bitacora' });
        },

        crear(datos) {
            return resolverClienteApi(clienteApi).publicar(this._url, { accion: 'crear', ...datos });
        },

        editar(datos) {
            return resolverClienteApi(clienteApi).publicar(this._url, { accion: 'editar', ...datos });
        },

        inhabilitar(idEmpleado) {
            return resolverClienteApi(clienteApi).publicar(this._url, {
                accion: 'inhabilitar',
                id_empleado: idEmpleado,
            });
        },

        habilitar(idEmpleado) {
            return resolverClienteApi(clienteApi).publicar(this._url, {
                accion: 'habilitar',
                id_empleado: idEmpleado,
            });
        },
    };
}

export const AdminUsuariosService = crearAdminUsuariosService();

if (typeof window !== 'undefined') {
    window.AdminUsuariosService = AdminUsuariosService;
}
