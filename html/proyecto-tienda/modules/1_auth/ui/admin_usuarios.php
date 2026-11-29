<?php
/**
 * modules/1_auth/ui/admin_usuarios.php
 *
 * Vista de administración de usuarios y roles (HU14). Solo Administrador.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (
    ($_SESSION['tipo_usuario'] ?? '') !== 'empleado'
    || strtolower((string)($_SESSION['rol'] ?? '')) !== 'administrador'
) {
    http_response_code(403);
    exit('Acceso reservado para administradores.');
}

$nombreUsuario = htmlspecialchars(
    $_SESSION['nombre_usuario'] ?? $_SESSION['nombre'] ?? 'Administrador',
    ENT_QUOTES,
    'UTF-8'
);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Administrar Usuarios y Roles — Tortillería</title>
    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH"
        crossorigin="anonymous"
    >
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        :root {
            --terracota: #a64c32;
            --verde: #276749;
            --tinta: #24342f;
            --fondo: #f3f5f2;
            --borde: #d7dfd9;
        }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--fondo); color: var(--tinta); font-family: Arial, sans-serif; }

        .barra-admin { background: var(--tinta); color: #fff; padding: 14px 24px; display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
        .marca-admin { display: flex; align-items: center; gap: 10px; color: #fff; text-decoration: none; font-weight: 700; font-size: 1.05rem; }
        .marca-admin i { color: #e7a25b; font-size: 1.3rem; }
        .nav-admin { display: flex; align-items: center; gap: 10px; font-size: 0.88rem; }

        .contenido-admin { max-width: 1100px; margin: 0 auto; padding: 32px 20px 56px; }

        .encabezado-seccion { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 24px; padding-bottom: 18px; border-bottom: 1px solid var(--borde); }
        .encabezado-seccion h1 { margin: 0; font-size: 1.75rem; font-weight: 800; }
        .sobrelinea { margin: 0 0 5px; color: var(--terracota); font-size: 0.72rem; font-weight: 800; letter-spacing: .05em; }

        .barra-busqueda { display: flex; gap: 8px; margin-bottom: 18px; flex-wrap: wrap; }
        .campo-busqueda { flex: 1; min-width: 240px; padding: 10px 14px; border: 1px solid #b9c6bd; border-radius: 5px; font-size: 0.95rem; }
        .campo-busqueda:focus { outline: 2px solid #7aa88d; outline-offset: -2px; }

        .tabla-wrapper { background: #fff; border: 1px solid var(--borde); border-radius: 6px; overflow: hidden; }
        .tabla-admin { width: 100%; border-collapse: collapse; }
        .tabla-admin thead th { background: var(--tinta); color: #fff; padding: 12px 14px; font-size: 0.82rem; font-weight: 700; text-align: left; white-space: nowrap; }
        .tabla-admin tbody tr { border-bottom: 1px solid #eef0ee; }
        .tabla-admin tbody tr:last-child { border-bottom: none; }
        .tabla-admin tbody tr:hover { background: #f8faf8; }
        .tabla-admin td { padding: 12px 14px; vertical-align: middle; font-size: 0.9rem; }

        .insignia-activo { display: inline-block; padding: 3px 9px; border-radius: 4px; font-size: 0.75rem; font-weight: 700; background: #dcfce7; color: #166534; }
        .insignia-inactivo { display: inline-block; padding: 3px 9px; border-radius: 4px; font-size: 0.75rem; font-weight: 700; background: #fee2e2; color: #991b1b; }
        .insignia-rol { display: inline-block; padding: 3px 9px; border-radius: 4px; font-size: 0.75rem; font-weight: 700; background: #eef2ef; color: #4a5a51; }

        .acciones-fila { display: flex; gap: 6px; }
        .btn-editar { padding: 5px 10px; border: 1px solid var(--verde); border-radius: 4px; background: #fff; color: var(--verde); font-size: 0.8rem; font-weight: 700; cursor: pointer; }
        .btn-editar:hover { background: var(--verde); color: #fff; }
        .btn-inhabilitar { padding: 5px 10px; border: 1px solid #dc2626; border-radius: 4px; background: #fff; color: #dc2626; font-size: 0.8rem; font-weight: 700; cursor: pointer; }
        .btn-inhabilitar:hover { background: #dc2626; color: #fff; }
        .btn-habilitar { padding: 5px 10px; border: 1px solid var(--terracota); border-radius: 4px; background: #fff; color: var(--terracota); font-size: 0.8rem; font-weight: 700; cursor: pointer; }
        .btn-habilitar:hover { background: var(--terracota); color: #fff; }

        .btn-primario { padding: 10px 18px; background: var(--terracota); color: #fff; border: 0; border-radius: 5px; font-weight: 700; font-size: 0.9rem; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; }
        .btn-primario:hover { background: #8b3c26; }

        .tabla-vacia { text-align: center; padding: 48px 20px; color: #64736c; }
        .tabla-vacia i { font-size: 2.5rem; display: block; margin-bottom: 12px; opacity: .5; }

        .modal-titulo-hu14 { font-weight: 800; color: var(--tinta); }
        .error-campo { color: #dc2626; font-size: 0.84rem; font-weight: 700; margin-top: 5px; display: none; }
        .error-campo.visible { display: block; }

        #alerta-admin { position: sticky; top: 0; z-index: 1050; }
        .panel-bitacora { margin-top: 28px; background: #fff; border: 1px solid var(--borde); border-radius: 6px; padding: 20px; }
        .panel-bitacora h2 { margin: 0 0 12px; font-size: 1.05rem; font-weight: 800; color: var(--tinta); }
        .permisos-rol { font-size: 0.78rem; color: #54665d; display: block; margin-top: 3px; }
    </style>
</head>
<body>

<header class="barra-admin">
    <a class="marca-admin" href="/proyecto-tienda/?ruta=/admin-catalogo">
        <i class="bi bi-grid-fill" aria-hidden="true"></i>
        Tortillería Don Maíz
    </a>
    <nav class="nav-admin">
        <span><i class="bi bi-person-circle me-1"></i><?= $nombreUsuario ?> · Administrador</span>
        <a href="/proyecto-tienda/?ruta=/admin-catalogo" class="btn btn-sm btn-outline-light">
            <i class="bi bi-box-seam me-1"></i>Productos
        </a>
        <a href="/proyecto-tienda/?ruta=/admin-usuarios" class="btn btn-sm btn-light fw-bold">
            <i class="bi bi-people me-1"></i>Usuarios
        </a>
        <a href="/proyecto-tienda/?ruta=/reportes" class="btn btn-sm btn-outline-light">
            <i class="bi bi-bar-chart-line me-1"></i>Reportes
        </a>
        <a href="/proyecto-tienda/?ruta=/logout" class="btn btn-sm btn-outline-light">
            <i class="bi bi-box-arrow-right me-1"></i>Salir
        </a>
    </nav>
</header>

<div id="alerta-admin"></div>

<main class="contenido-admin">
    <header class="encabezado-seccion">
        <div>
            <p class="sobrelinea">PERSONAL</p>
            <h1>Administrar Usuarios y Roles</h1>
        </div>
        <button id="btn-nuevo-usuario" class="btn-primario" type="button">
            <i class="bi bi-person-plus"></i>Crear nuevo usuario
        </button>
    </header>

    <div class="barra-busqueda">
        <input
            type="search"
            id="campo-busqueda"
            class="campo-busqueda"
            placeholder="Buscar por nombre o rol… (ej. vendedor, repartidor)"
            aria-label="Buscar por nombre o rol"
        >
    </div>

    <div class="tabla-wrapper">
        <table class="tabla-admin" id="tabla-usuarios" aria-label="Listado de personal">
            <thead>
                <tr>
                    <th scope="col">Nombre</th>
                    <th scope="col">Usuario</th>
                    <th scope="col">Correo</th>
                    <th scope="col">Rol</th>
                    <th scope="col">Estado</th>
                    <th scope="col">Acciones</th>
                </tr>
            </thead>
            <tbody id="cuerpo-tabla-usuarios">
                <tr>
                    <td colspan="6" class="tabla-vacia">
                        <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
                        Cargando usuarios…
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <section class="panel-bitacora" aria-label="Bitácora de auditoría">
        <h2><i class="bi bi-journal-text me-2"></i>Bitácora de auditoría de personal</h2>
        <div class="tabla-wrapper">
            <table class="tabla-admin" id="tabla-bitacora" aria-label="Registros de bitácora">
                <thead>
                    <tr>
                        <th scope="col">Fecha</th>
                        <th scope="col">Administrador</th>
                        <th scope="col">Acción</th>
                        <th scope="col">Detalle</th>
                    </tr>
                </thead>
                <tbody id="cuerpo-tabla-bitacora">
                    <tr>
                        <td colspan="4" class="tabla-vacia">Sin eventos registrados todavía.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</main>

<!-- Modal crear / editar usuario -->
<div class="modal fade" id="modal-usuario" tabindex="-1" aria-labelledby="modal-usuario-titulo" aria-modal="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title modal-titulo-hu14" id="modal-usuario-titulo">Crear nuevo usuario</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <form id="formulario-usuario" novalidate>
                <div class="modal-body">
                    <input type="hidden" id="campo-id-empleado" value="">

                    <div class="mb-3">
                        <label for="campo-nombre" class="form-label fw-bold">Nombre <span class="text-danger">*</span></label>
                        <input type="text" id="campo-nombre" class="form-control" maxlength="100" required autocomplete="off">
                        <p id="error-nombre" class="error-campo" role="alert"></p>
                    </div>

                    <div class="mb-3">
                        <label for="campo-apellidos" class="form-label fw-bold">Apellidos <span class="text-danger">*</span></label>
                        <input type="text" id="campo-apellidos" class="form-control" maxlength="100" required autocomplete="off">
                        <p id="error-apellidos" class="error-campo" role="alert"></p>
                    </div>

                    <div class="mb-3">
                        <label for="campo-usuario" class="form-label fw-bold">Nombre de usuario <span class="text-danger">*</span></label>
                        <input type="text" id="campo-usuario" class="form-control" maxlength="50" required autocomplete="off">
                        <p id="error-usuario" class="error-campo" role="alert"></p>
                    </div>

                    <div class="mb-3">
                        <label for="campo-email" class="form-label fw-bold">Correo electrónico <span class="text-danger">*</span></label>
                        <input type="email" id="campo-email" class="form-control" maxlength="120" required autocomplete="off">
                        <p id="error-email" class="error-campo" role="alert"></p>
                    </div>

                    <div class="mb-3" id="grupo-contrasena">
                        <label for="campo-contrasena" class="form-label fw-bold">Contraseña <span class="text-danger">*</span></label>
                        <input type="password" id="campo-contrasena" class="form-control" minlength="8" required autocomplete="new-password">
                        <p id="error-contrasena" class="error-campo" role="alert"></p>
                        <p class="text-muted mt-1" style="font-size:.8rem">Mínimo 8 caracteres. Se guarda cifrada.</p>
                    </div>

                    <div class="mb-3">
                        <label for="campo-rol" class="form-label fw-bold">Rol asignado <span class="text-danger">*</span></label>
                        <select id="campo-rol" class="form-select" required>
                            <option value="">Selecciona un rol…</option>
                        </select>
                        <p id="error-rol" class="error-campo" role="alert"></p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" id="btn-guardar-usuario" class="btn-primario">
                        <i class="bi bi-floppy me-1"></i>Guardar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal confirmar inhabilitación -->
<div class="modal fade" id="modal-inhabilitar" tabindex="-1" aria-labelledby="modal-inhabilitar-titulo" aria-modal="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title modal-titulo-hu14 fs-6" id="modal-inhabilitar-titulo">Inhabilitar usuario</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="mb-1">¿Inhabilitar a <strong id="nombre-a-inhabilitar"></strong>?</p>
                <p class="text-muted" style="font-size:.85rem">El usuario no podrá iniciar sesión, pero su historial operativo se conserva y la acción queda en la bitácora.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" id="btn-confirmar-inhabilitar" class="btn btn-sm" style="background:#dc2626;color:#fff;font-weight:700;border:0;padding:6px 14px;border-radius:4px;">
                    <i class="bi bi-person-x me-1"></i>Inhabilitar
                </button>
            </div>
        </div>
    </div>
</div>

<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
    integrity="sha384-YvpcrYf0tY3lHB60NNkmXc4s9bIOgUxi8T/jzmik7mCFaI21f7a9JZn3g5dmA=="
    crossorigin="anonymous"
></script>
<script src="/proyecto-tienda/core/ApiManager.js" defer></script>
<script type="module" src="/proyecto-tienda/modules/1_auth/ui/adminUsuariosService.js"></script>
<script src="/proyecto-tienda/modules/1_auth/ui/adminUsuariosUI.js" defer></script>
</body>
</html>
