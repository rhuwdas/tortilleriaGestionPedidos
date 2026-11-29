<?php
/**
 * modules/2_catalog/ui/admin_catalogo.php
 *
 * Vista de administración del catálogo de productos (HU13).
 * Accesible exclusivamente por el rol Administrador.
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
    <title>Administrar Productos y Precios — Tortillería</title>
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

        .tabla-wrapper { background: #fff; border: 1px solid var(--borde); border-radius: 6px; overflow: hidden; }
        .tabla-admin { width: 100%; border-collapse: collapse; }
        .tabla-admin thead th { background: var(--tinta); color: #fff; padding: 12px 14px; font-size: 0.82rem; font-weight: 700; text-align: left; white-space: nowrap; }
        .tabla-admin tbody tr { border-bottom: 1px solid #eef0ee; }
        .tabla-admin tbody tr:last-child { border-bottom: none; }
        .tabla-admin tbody tr:hover { background: #f8faf8; }
        .tabla-admin td { padding: 12px 14px; vertical-align: middle; font-size: 0.9rem; }

        .insignia-activo { display: inline-block; padding: 3px 9px; border-radius: 4px; font-size: 0.75rem; font-weight: 700; background: #dcfce7; color: #166534; }
        .insignia-inactivo { display: inline-block; padding: 3px 9px; border-radius: 4px; font-size: 0.75rem; font-weight: 700; background: #fee2e2; color: #991b1b; }

        .acciones-fila { display: flex; gap: 6px; }
        .btn-editar { padding: 5px 10px; border: 1px solid var(--verde); border-radius: 4px; background: #fff; color: var(--verde); font-size: 0.8rem; font-weight: 700; cursor: pointer; }
        .btn-editar:hover { background: var(--verde); color: #fff; }
        .btn-desactivar { padding: 5px 10px; border: 1px solid #dc2626; border-radius: 4px; background: #fff; color: #dc2626; font-size: 0.8rem; font-weight: 700; cursor: pointer; }
        .btn-desactivar:hover { background: #dc2626; color: #fff; }
        .btn-activar { padding: 5px 10px; border: 1px solid var(--terracota); border-radius: 4px; background: #fff; color: var(--terracota); font-size: 0.8rem; font-weight: 700; cursor: pointer; }
        .btn-activar:hover { background: var(--terracota); color: #fff; }

        .btn-primario { padding: 10px 18px; background: var(--terracota); color: #fff; border: 0; border-radius: 5px; font-weight: 700; font-size: 0.9rem; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; }
        .btn-primario:hover { background: #8b3c26; }

        .tabla-vacia { text-align: center; padding: 48px 20px; color: #64736c; }
        .tabla-vacia i { font-size: 2.5rem; display: block; margin-bottom: 12px; opacity: .5; }

        .modal-titulo-hu13 { font-weight: 800; color: var(--tinta); }
        .error-campo { color: #dc2626; font-size: 0.84rem; font-weight: 700; margin-top: 5px; display: none; }
        .error-campo.visible { display: block; }

        #alerta-admin { position: sticky; top: 0; z-index: 1050; }

        .preview-imagen { width: 100%; max-height: 160px; object-fit: contain; border-radius: 4px; border: 1px solid var(--borde); display: none; margin-top: 8px; }
        .preview-imagen.visible { display: block; }
        .miniatura-producto { width: 48px; height: 48px; object-fit: cover; border-radius: 5px; border: 1px solid var(--borde); background: #f8f5f0; }

        .panel-reflejo { margin-top: 28px; background: #fff; border: 1px solid var(--borde); border-radius: 6px; padding: 20px; }
        .panel-reflejo-cabecera { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 14px; }
        .panel-reflejo-cabecera h2 { margin: 0; font-size: 1.05rem; font-weight: 800; color: var(--tinta); }
        .insignia-sincronizado { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 4px; font-size: 0.78rem; font-weight: 700; background: #dcfce7; color: #166534; }
        .grid-reflejo { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 12px; }
        .tarjeta-reflejo { border: 1px solid var(--borde); border-radius: 6px; overflow: hidden; background: #fcfdfb; }
        .tarjeta-reflejo img { width: 100%; height: 110px; object-fit: cover; background: #f5e6d3; display: block; }
        .tarjeta-reflejo-cuerpo { padding: 10px 12px; }
        .tarjeta-reflejo-nombre { font-weight: 700; font-size: 0.88rem; margin: 0 0 4px; }
        .tarjeta-reflejo-precio { color: var(--terracota); font-weight: 800; font-size: 0.92rem; }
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
        <a href="/proyecto-tienda/?ruta=/admin-catalogo" class="btn btn-sm btn-light fw-bold">
            <i class="bi bi-box-seam me-1"></i>Productos
        </a>
        <a href="/proyecto-tienda/?ruta=/admin-usuarios" class="btn btn-sm btn-outline-light">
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
            <p class="sobrelinea">CATÁLOGO</p>
            <h1>Administrar Productos y Precios</h1>
        </div>
        <button id="btn-nuevo-producto" class="btn-primario" type="button">
            <i class="bi bi-plus-lg"></i>Agregar nuevo producto
        </button>
    </header>

    <div class="tabla-wrapper">
        <table class="tabla-admin" id="tabla-productos" aria-label="Listado de productos">
            <thead>
                <tr>
                    <th scope="col">Foto</th>
                    <th scope="col">Producto</th>
                    <th scope="col">Precio</th>
                    <th scope="col">Unidad</th>
                    <th scope="col">Estado</th>
                    <th scope="col">Acciones</th>
                </tr>
            </thead>
            <tbody id="cuerpo-tabla">
                <tr>
                    <td colspan="6" class="tabla-vacia">
                        <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
                        Cargando productos…
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <section class="panel-reflejo" aria-label="Vista previa del catálogo público">
        <div class="panel-reflejo-cabecera">
            <div>
                <h2><i class="bi bi-globe me-2"></i>Reflejo automático en el catálogo público web</h2>
                <p class="text-muted mb-0" style="font-size:.83rem">Solo se muestran productos visibles para los clientes. Se actualiza al instante tras cada cambio.</p>
            </div>
            <span id="badge-reflejo-publico" class="insignia-sincronizado">
                <i class="bi bi-check2-circle"></i>Sincronizado
            </span>
        </div>
        <div id="grid-reflejo-publico" class="grid-reflejo">
            <p class="text-muted mb-0">Cargando catálogo público…</p>
        </div>
    </section>
</main>

<!-- Modal crear / editar producto -->
<div class="modal fade" id="modal-producto" tabindex="-1" aria-labelledby="modal-producto-titulo" aria-modal="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title modal-titulo-hu13" id="modal-producto-titulo">Agregar producto</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <form id="formulario-producto" novalidate>
                <div class="modal-body">
                    <input type="hidden" id="campo-id-producto" value="">

                    <div class="mb-3">
                        <label for="campo-nombre" class="form-label fw-bold">Nombre del producto <span class="text-danger">*</span></label>
                        <input
                            type="text"
                            id="campo-nombre"
                            class="form-control"
                            maxlength="100"
                            placeholder="Ej. Tortilla Blanca"
                            required
                            autocomplete="off"
                        >
                        <p id="error-nombre" class="error-campo" role="alert"></p>
                    </div>

                    <div class="mb-3">
                        <label for="campo-precio" class="form-label fw-bold">Precio <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text">$</span>
                            <input
                                type="number"
                                id="campo-precio"
                                class="form-control"
                                min="0.01"
                                step="0.01"
                                inputmode="decimal"
                                placeholder="0.00"
                                required
                            >
                        </div>
                        <p id="error-precio" class="error-campo" role="alert"></p>
                    </div>

                    <div class="mb-3">
                        <label for="campo-unidad" class="form-label fw-bold">Unidad de medida</label>
                        <input
                            type="text"
                            id="campo-unidad"
                            class="form-control"
                            maxlength="30"
                            placeholder="Ej. kilo, pieza, docena"
                            autocomplete="off"
                        >
                    </div>

                    <div class="mb-1">
                        <label for="campo-foto" class="form-label fw-bold">Foto del producto</label>
                        <input type="file" id="campo-foto" class="form-control" accept="image/*">
                        <img id="preview-foto" class="preview-imagen" alt="Previsualización de la foto del producto">
                        <p class="text-muted mt-1" style="font-size:.8rem">Opcional. Formatos: JPG, PNG, WEBP.</p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" id="btn-guardar-producto" class="btn-primario">
                        <i class="bi bi-floppy me-1"></i>Guardar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal confirmar desactivación -->
<div class="modal fade" id="modal-desactivar" tabindex="-1" aria-labelledby="modal-desactivar-titulo" aria-modal="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title modal-titulo-hu13 fs-6" id="modal-desactivar-titulo">Desactivar producto</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="mb-1">¿Desactivar <strong id="nombre-a-desactivar"></strong>?</p>
                <p class="text-muted" style="font-size:.85rem">El producto se ocultará del catálogo web. Su historial de ventas se conserva.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" id="btn-confirmar-desactivar" class="btn btn-sm" style="background:#dc2626;color:#fff;font-weight:700;border:0;padding:6px 14px;border-radius:4px;">
                    <i class="bi bi-eye-slash me-1"></i>Desactivar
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
<script type="module" src="/proyecto-tienda/modules/2_catalog/ui/adminCatalogoService.js"></script>
<script src="/proyecto-tienda/modules/2_catalog/ui/adminCatalogoUI.js" defer></script>
</body>
</html>
