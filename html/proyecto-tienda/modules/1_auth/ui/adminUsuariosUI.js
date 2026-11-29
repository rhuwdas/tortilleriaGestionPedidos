/**
 * modules/1_auth/ui/adminUsuariosUI.js
 *
 * Lógica de UI del panel de administración de usuarios y roles (HU14).
 *
 * Funcionalidades:
 *  - Tabla de personal con búsqueda en tiempo real por nombre/rol.
 *  - Modal de alta/edición con selector de rol y validación de usuario duplicado.
 *  - Baja lógica (inhabilitar) con confirmación; mensaje de bitácora informado.
 *  - Reactiva usuarios inhabilitados.
 *
 * Restricciones:
 *  - Vanilla JS, sin frameworks. Cargado con defer.
 */
const AdminUsuariosUI = (() => {

    const MENSAJE_USUARIO_DUPLICADO = 'El nombre de usuario ya está asignado a otro empleado';
    const PERMISOS_POR_ROL = {
        administrador: 'Catálogo, Usuarios, Reportes',
        vendedor: 'POS, Caja, Cierre de caja',
        cajero: 'POS, Caja, Cierre de caja',
        repartidor: 'Logística y entregas',
    };

    const cuerpoTabla           = document.getElementById('cuerpo-tabla-usuarios');
    const cuerpoTablaBitacora   = document.getElementById('cuerpo-tabla-bitacora');
    const alertaAdmin           = document.getElementById('alerta-admin');
    const campoBusqueda         = document.getElementById('campo-busqueda');
    const btnNuevo              = document.getElementById('btn-nuevo-usuario');

    const modalUsuario          = document.getElementById('modal-usuario');
    const tituloModal           = document.getElementById('modal-usuario-titulo');
    const formulario            = document.getElementById('formulario-usuario');
    const campoId               = document.getElementById('campo-id-empleado');
    const campoNombre           = document.getElementById('campo-nombre');
    const campoApellidos        = document.getElementById('campo-apellidos');
    const campoUsuario          = document.getElementById('campo-usuario');
    const campoEmail            = document.getElementById('campo-email');
    const campoContrasena       = document.getElementById('campo-contrasena');
    const grupoContrasena       = document.getElementById('grupo-contrasena');
    const campoRol              = document.getElementById('campo-rol');
    const errorNombre           = document.getElementById('error-nombre');
    const errorApellidos        = document.getElementById('error-apellidos');
    const errorUsuario          = document.getElementById('error-usuario');
    const errorEmail            = document.getElementById('error-email');
    const errorContrasena       = document.getElementById('error-contrasena');
    const errorRol              = document.getElementById('error-rol');
    const btnGuardar            = document.getElementById('btn-guardar-usuario');

    const modalInhabilitar      = document.getElementById('modal-inhabilitar');
    const nombreAInhabilitar    = document.getElementById('nombre-a-inhabilitar');
    const btnConfirmarInhabilitar = document.getElementById('btn-confirmar-inhabilitar');

    let instanciaModalUsuario    = null;
    let instanciaModalInhabilitar = null;
    let idEmpleadoAInhabilitar   = null;
    let rolesDisponibles         = [];
    let debounceTimer            = null;

    // ─── Utilidades ──────────────────────────────────────────────────────────

    const escaparHtml = (texto) => {
        const div = document.createElement('div');
        div.textContent = String(texto ?? '');
        return div.innerHTML;
    };

    const mostrarAlerta = (mensaje, tipo = 'danger') => {
        alertaAdmin.innerHTML = `
            <div class="alert alert-${tipo} alert-dismissible fade show m-0 rounded-0" role="alert">
                ${escaparHtml(mensaje)}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
            </div>`;
        setTimeout(() => { alertaAdmin.innerHTML = ''; }, 5000);
    };

    const mostrarError = (nodo, msg) => {
        nodo.textContent = msg;
        nodo.classList.add('visible');
    };

    const limpiarError = (nodo) => {
        nodo.textContent = '';
        nodo.classList.remove('visible');
    };

    const limpiarErrores = () => {
        [errorNombre, errorApellidos, errorUsuario, errorEmail, errorContrasena, errorRol]
            .forEach(limpiarError);
    };

    // ─── Roles ────────────────────────────────────────────────────────────────

    const cargarRoles = async () => {
        try {
            const respuesta = await AdminUsuariosService.roles();
            if (respuesta && respuesta.exito) {
                rolesDisponibles = respuesta.roles;
                campoRol.innerHTML = '<option value="">Selecciona un rol…</option>'
                    + rolesDisponibles.map((r) =>
                        `<option value="${r.id_rol}">${escaparHtml(r.rol)}</option>`
                    ).join('');
            }
        } catch (_) { /* silencioso */ }
    };

    // ─── Renderizado ─────────────────────────────────────────────────────────

    const construirFila = (u) => {
        const activo = Number(u.activo) === 1;
        const insignia = activo
            ? '<span class="insignia-activo"><i class="bi bi-check-circle me-1"></i>Activo</span>'
            : '<span class="insignia-inactivo"><i class="bi bi-x-circle me-1"></i>Inhabilitado</span>';

        const botonEstado = activo
            ? `<button class="btn-inhabilitar" data-accion="inhabilitar"
                   data-id="${u.id_empleado}" data-nombre="${escaparHtml(u.nombre + ' ' + u.apellidos)}">
                   <i class="bi bi-person-x me-1"></i>Inhabilitar
               </button>`
            : `<button class="btn-habilitar" data-accion="habilitar" data-id="${u.id_empleado}">
                   <i class="bi bi-person-check me-1"></i>Habilitar
               </button>`;

        const permisos = PERMISOS_POR_ROL[String(u.rol || '').toLowerCase()] || 'Acceso básico';

        return `
        <tr data-id="${u.id_empleado}">
            <td class="fw-bold">${escaparHtml(u.nombre + ' ' + u.apellidos)}</td>
            <td>${escaparHtml(u.usuario)}</td>
            <td>${escaparHtml(u.email)}</td>
            <td>
                <span class="insignia-rol">${escaparHtml(u.rol)}</span>
                <span class="permisos-rol">${escaparHtml(permisos)}</span>
            </td>
            <td>${insignia}</td>
            <td>
                <div class="acciones-fila">
                    <button class="btn-editar" data-accion="editar" data-id="${u.id_empleado}">
                        <i class="bi bi-pencil me-1"></i>Editar
                    </button>
                    ${botonEstado}
                </div>
            </td>
        </tr>`;
    };

    const renderizarBitacora = (registros) => {
        if (!cuerpoTablaBitacora) return;
        if (!registros || registros.length === 0) {
            cuerpoTablaBitacora.innerHTML = '<tr><td colspan="4" class="tabla-vacia">Sin eventos registrados todavía.</td></tr>';
            return;
        }
        cuerpoTablaBitacora.innerHTML = registros.map((r) => `
            <tr>
                <td>${escaparHtml(r.fecha)}</td>
                <td>${escaparHtml((r.administrador || '').trim() || 'Administrador')}</td>
                <td><span class="insignia-rol">${escaparHtml(r.accion)}</span></td>
                <td>${escaparHtml(r.detalle)}</td>
            </tr>`).join('');
    };

    const cargarBitacora = async () => {
        if (!cuerpoTablaBitacora) return;
        try {
            const respuesta = await AdminUsuariosService.bitacora();
            if (respuesta && respuesta.exito) {
                renderizarBitacora(respuesta.bitacora);
            }
        } catch (_) { /* silencioso */ }
    };

    const renderizarTabla = (usuarios) => {
        if (!usuarios || usuarios.length === 0) {
            cuerpoTabla.innerHTML = `
                <tr>
                    <td colspan="6" class="tabla-vacia">
                        <i class="bi bi-people" aria-hidden="true"></i>
                        No se encontraron usuarios con ese criterio.
                    </td>
                </tr>`;
            return;
        }
        cuerpoTabla.innerHTML = usuarios.map(construirFila).join('');
    };

    const cargarUsuarios = async (busqueda = '') => {
        try {
            const respuesta = await AdminUsuariosService.listar(busqueda);
            if (respuesta && respuesta.exito) {
                renderizarTabla(respuesta.usuarios);
            } else {
                mostrarAlerta((respuesta && respuesta.mensaje) || 'Error al cargar usuarios.');
            }
        } catch (error) {
            mostrarAlerta('Error de conexión al cargar usuarios.');
        }
    };

    // ─── Modal crear / editar ─────────────────────────────────────────────────

    const abrirModalNuevo = () => {
        campoId.value = '';
        [campoNombre, campoApellidos, campoUsuario, campoEmail, campoContrasena].forEach((c) => { c.value = ''; });
        campoRol.value = '';
        grupoContrasena.style.display = '';
        campoContrasena.required = true;
        limpiarErrores();
        tituloModal.textContent = 'Crear nuevo usuario';
        btnGuardar.innerHTML = '<i class="bi bi-person-plus me-1"></i>Crear usuario';
        instanciaModalUsuario.show();
        campoNombre.focus();
    };

    const abrirModalEditar = async (idEmpleado) => {
        try {
            const respuesta = await AdminUsuariosService.listar('');
            if (!respuesta.exito) {
                mostrarAlerta('No fue posible cargar el usuario.');
                return;
            }
            const usuario = respuesta.usuarios.find((u) => Number(u.id_empleado) === Number(idEmpleado));
            if (!usuario) {
                mostrarAlerta('El usuario no existe.');
                return;
            }

            campoId.value = usuario.id_empleado;
            campoNombre.value = usuario.nombre;
            campoApellidos.value = usuario.apellidos;
            campoUsuario.value = usuario.usuario;
            campoEmail.value = usuario.email;
            campoContrasena.value = '';
            campoRol.value = usuario.id_rol;
            grupoContrasena.style.display = 'none';
            campoContrasena.required = false;
            limpiarErrores();
            tituloModal.textContent = `Editar: ${usuario.nombre} ${usuario.apellidos}`;
            btnGuardar.innerHTML = '<i class="bi bi-floppy me-1"></i>Guardar cambios';
            instanciaModalUsuario.show();
        } catch (_) {
            mostrarAlerta('Error de conexión.');
        }
    };

    const validarFormulario = () => {
        let valido = true;
        limpiarErrores();

        if (campoNombre.value.trim() === '') {
            mostrarError(errorNombre, 'El nombre es obligatorio.'); valido = false;
        }
        if (campoApellidos.value.trim() === '') {
            mostrarError(errorApellidos, 'Los apellidos son obligatorios.'); valido = false;
        }
        if (campoUsuario.value.trim() === '') {
            mostrarError(errorUsuario, 'El nombre de usuario es obligatorio.'); valido = false;
        }
        if (campoEmail.value.trim() === '') {
            mostrarError(errorEmail, 'El correo electrónico es obligatorio.'); valido = false;
        }
        if (!campoId.value && campoContrasena.value.length < 8) {
            mostrarError(errorContrasena, 'La contraseña debe tener al menos 8 caracteres.'); valido = false;
        }
        if (!campoRol.value) {
            mostrarError(errorRol, 'Selecciona un rol.'); valido = false;
        }
        return valido;
    };

    const guardarUsuario = async (evento) => {
        evento.preventDefault();
        if (!validarFormulario()) return;

        btnGuardar.disabled = true;
        try {
            const idEmpleado = campoId.value ? Number(campoId.value) : null;
            const datosEnvio = {
                nombre: campoNombre.value.trim(),
                apellidos: campoApellidos.value.trim(),
                usuario: campoUsuario.value.trim(),
                email: campoEmail.value.trim(),
                id_rol: Number(campoRol.value),
            };
            if (!idEmpleado) {
                datosEnvio.contrasena = campoContrasena.value;
            }
            if (idEmpleado) {
                datosEnvio.id_empleado = idEmpleado;
            }

            const respuesta = idEmpleado
                ? await AdminUsuariosService.editar(datosEnvio)
                : await AdminUsuariosService.crear(datosEnvio);

            if (respuesta && respuesta.exito) {
                instanciaModalUsuario.hide();
                mostrarAlerta(respuesta.mensaje, 'success');
                await cargarUsuarios(campoBusqueda.value.trim());
                await cargarBitacora();
            } else {
                const mensaje = (respuesta && respuesta.mensaje) || 'No fue posible guardar.';
                if (mensaje === MENSAJE_USUARIO_DUPLICADO || mensaje.includes('usuario ya está')) {
                    mostrarError(errorUsuario, MENSAJE_USUARIO_DUPLICADO);
                } else {
                    mostrarAlerta(mensaje);
                }
            }
        } catch (error) {
            const mensaje = error.message || 'Error de conexión.';
            if (mensaje === MENSAJE_USUARIO_DUPLICADO || mensaje.includes('usuario ya está')) {
                mostrarError(errorUsuario, MENSAJE_USUARIO_DUPLICADO);
            } else {
                mostrarAlerta(mensaje);
            }
        } finally {
            btnGuardar.disabled = false;
        }
    };

    // ─── Inhabilitar / habilitar ──────────────────────────────────────────────

    const confirmarInhabilitar = async () => {
        if (!idEmpleadoAInhabilitar) return;
        btnConfirmarInhabilitar.disabled = true;
        try {
            const respuesta = await AdminUsuariosService.inhabilitar(idEmpleadoAInhabilitar);
            if (respuesta && respuesta.exito) {
                instanciaModalInhabilitar.hide();
                mostrarAlerta(respuesta.mensaje, 'warning');
                await cargarUsuarios(campoBusqueda.value.trim());
                await cargarBitacora();
            } else {
                mostrarAlerta((respuesta && respuesta.mensaje) || 'No fue posible inhabilitar.');
            }
        } catch (error) {
            mostrarAlerta(error.message || 'Error de conexión.');
        } finally {
            btnConfirmarInhabilitar.disabled = false;
            idEmpleadoAInhabilitar = null;
        }
    };

    const habilitarUsuario = async (idEmpleado) => {
        try {
            const respuesta = await AdminUsuariosService.habilitar(idEmpleado);
            if (respuesta && respuesta.exito) {
                mostrarAlerta(respuesta.mensaje, 'success');
                await cargarUsuarios(campoBusqueda.value.trim());
                await cargarBitacora();
            } else {
                mostrarAlerta((respuesta && respuesta.mensaje) || 'No fue posible habilitar.');
            }
        } catch (error) {
            mostrarAlerta(error.message || 'Error de conexión.');
        }
    };

    // ─── Eventos ──────────────────────────────────────────────────────────────

    const registrarEventos = () => {
        btnNuevo.addEventListener('click', abrirModalNuevo);
        formulario.addEventListener('submit', guardarUsuario);
        btnConfirmarInhabilitar.addEventListener('click', confirmarInhabilitar);

        campoBusqueda.addEventListener('input', () => {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(() => {
                cargarUsuarios(campoBusqueda.value.trim());
            }, 320);
        });

        cuerpoTabla.addEventListener('click', (evento) => {
            const boton = evento.target.closest('button[data-accion]');
            if (!boton) return;
            const accion = boton.dataset.accion;
            const id = Number(boton.dataset.id);
            if (accion === 'editar') {
                abrirModalEditar(id);
            } else if (accion === 'inhabilitar') {
                idEmpleadoAInhabilitar = id;
                nombreAInhabilitar.textContent = boton.dataset.nombre || '';
                instanciaModalInhabilitar.show();
            } else if (accion === 'habilitar') {
                habilitarUsuario(id);
            }
        });
    };

    // ─── Inicialización ───────────────────────────────────────────────────────

    const inicializar = () => {
        if (modalUsuario) {
            instanciaModalUsuario = new bootstrap.Modal(modalUsuario);
        }
        if (modalInhabilitar) {
            instanciaModalInhabilitar = new bootstrap.Modal(modalInhabilitar);
        }
        registrarEventos();
        cargarRoles();
        cargarUsuarios();
        cargarBitacora();
    };

    document.addEventListener('DOMContentLoaded', inicializar);
    return { cargarUsuarios };
})();
