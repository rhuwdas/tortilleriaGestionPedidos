<?php
/**
 * modules/7_reports/ui/reportes.php
 *
 * Vista de consulta de pedidos y reportes (HU15). Solo Administrador.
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
    <title>Consulta de Pedidos y Reportes — Tortillería</title>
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

        .contenido-admin { max-width: 1200px; margin: 0 auto; padding: 32px 20px 56px; }
        .encabezado-seccion { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 24px; padding-bottom: 18px; border-bottom: 1px solid var(--borde); }
        .encabezado-seccion h1 { margin: 0; font-size: 1.75rem; font-weight: 800; }
        .sobrelinea { margin: 0 0 5px; color: var(--terracota); font-size: 0.72rem; font-weight: 800; letter-spacing: .05em; }

        /* Filtros */
        .panel-filtros { background: #fff; border: 1px solid var(--borde); border-radius: 6px; padding: 20px 24px; margin-bottom: 24px; }
        .panel-filtros h2 { margin: 0 0 16px; font-size: 1rem; font-weight: 700; }
        .fila-filtros { display: flex; gap: 12px; flex-wrap: wrap; align-items: flex-end; }
        .grupo-filtro { display: flex; flex-direction: column; gap: 4px; min-width: 160px; }
        .grupo-filtro label { font-size: 0.8rem; font-weight: 700; color: #4a5a51; }
        .grupo-filtro input, .grupo-filtro select { padding: 9px 12px; border: 1px solid #b9c6bd; border-radius: 5px; font-size: 0.9rem; }
        .grupo-filtro input:focus, .grupo-filtro select:focus { outline: 2px solid #7aa88d; outline-offset: -2px; }

        /* Tarjetas de totales */
        .grid-totales { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%,180px), 1fr)); gap: 12px; margin-bottom: 24px; }
        .tarjeta-total { padding: 16px 18px; background: #fff; border: 1px solid var(--borde); border-radius: 6px; }
        .tarjeta-total span { display: block; color: #64736c; font-size: 0.78rem; font-weight: 700; margin-bottom: 6px; }
        .tarjeta-total strong { font-size: 1.5rem; }
        .tarjeta-total.monto strong { color: var(--verde); }
        .tarjeta-total.retraso { border-color: #fca5a5; }
        .tarjeta-total.retraso strong { color: #dc2626; }

        /* Tabla */
        .tabla-wrapper { background: #fff; border: 1px solid var(--borde); border-radius: 6px; overflow-x: auto; }
        .tabla-reportes { width: 100%; border-collapse: collapse; min-width: 700px; }
        .tabla-reportes thead th { background: var(--tinta); color: #fff; padding: 11px 14px; font-size: 0.8rem; font-weight: 700; text-align: left; white-space: nowrap; }
        .tabla-reportes tbody tr { border-bottom: 1px solid #eef0ee; }
        .tabla-reportes tbody tr:last-child { border-bottom: none; }
        .tabla-reportes tbody tr:hover { background: #f8faf8; }
        .tabla-reportes td { padding: 10px 14px; font-size: 0.88rem; vertical-align: middle; }
        .fila-retraso { background: #fff7f7 !important; }
        .fila-retraso td:first-child { border-left: 3px solid #dc2626; }

        .insignia { display: inline-block; padding: 2px 8px; border-radius: 4px; font-size: 0.72rem; font-weight: 700; }
        .insignia-pendiente { background: #fff3cd; color: #7a5a00; }
        .insignia-proceso { background: #dbeafe; color: #1d4ed8; }
        .insignia-ruta { background: #e0f2fe; color: #0369a1; }
        .insignia-entregado { background: #dcfce7; color: #166534; }
        .insignia-cancelado { background: #fee2e2; color: #991b1b; }

        .tabla-vacia { text-align: center; padding: 48px 20px; color: #64736c; }
        .tabla-vacia i { font-size: 2.5rem; display: block; margin-bottom: 12px; opacity: .5; }

        /* Acciones */
        .barra-acciones { display: flex; justify-content: flex-end; gap: 10px; margin-bottom: 14px; flex-wrap: wrap; }
        .btn-primario { padding: 10px 18px; background: var(--terracota); color: #fff; border: 0; border-radius: 5px; font-weight: 700; font-size: 0.9rem; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; }
        .btn-primario:hover { background: #8b3c26; }
        .btn-secundario { padding: 10px 18px; background: var(--verde); color: #fff; border: 0; border-radius: 5px; font-weight: 700; font-size: 0.9rem; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; }
        .btn-secundario:hover { background: #1f573d; }

        #alerta-reportes { position: sticky; top: 0; z-index: 1050; }
        .atajos-periodo { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 14px; }
        .btn-periodo { padding: 5px 12px; border: 1px solid #b9c6bd; background: #fff; color: var(--tinta); border-radius: 4px; font-size: 0.82rem; font-weight: 700; cursor: pointer; }
        .btn-periodo:hover, .btn-periodo.activo { background: var(--terracota); color: #fff; border-color: var(--terracota); }
        .seccion-productos { margin-top: 24px; background: #fff; border: 1px solid var(--borde); border-radius: 6px; padding: 18px 20px; }
        .seccion-productos h2 { margin: 0 0 12px; font-size: 1rem; font-weight: 800; color: var(--tinta); }

        @media print {
            .barra-admin, .panel-filtros, .barra-acciones, .nav-admin { display: none !important; }
            .contenido-admin { padding: 0; }
            .tabla-wrapper { border: none; overflow: visible; }
        }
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
        <a href="/proyecto-tienda/?ruta=/admin-usuarios" class="btn btn-sm btn-outline-light">
            <i class="bi bi-people me-1"></i>Usuarios
        </a>
        <a href="/proyecto-tienda/?ruta=/reportes" class="btn btn-sm btn-light fw-bold">
            <i class="bi bi-bar-chart-line me-1"></i>Reportes
        </a>
        <a href="/proyecto-tienda/?ruta=/logout" class="btn btn-sm btn-outline-light">
            <i class="bi bi-box-arrow-right me-1"></i>Salir
        </a>
    </nav>
</header>

<div id="alerta-reportes"></div>

<main class="contenido-admin">
    <header class="encabezado-seccion">
        <div>
            <p class="sobrelinea">ADMINISTRACIÓN</p>
            <h1>Consulta de Pedidos y Reportes</h1>
        </div>
    </header>

    <!-- Filtros -->
    <section class="panel-filtros" aria-label="Filtros del reporte">
        <h2><i class="bi bi-funnel me-2"></i>Filtros</h2>
        <div class="atajos-periodo" role="group" aria-label="Rango rápido de fechas">
            <button type="button" class="btn-periodo" data-periodo="dia">Hoy (Día)</button>
            <button type="button" class="btn-periodo" data-periodo="semana">Última semana</button>
            <button type="button" class="btn-periodo" data-periodo="mes">Último mes</button>
            <button type="button" class="btn-periodo activo" data-periodo="todo">Todo el historial</button>
        </div>
        <div class="fila-filtros">
            <div class="grupo-filtro">
                <label for="filtro-fecha-inicio">Desde</label>
                <input type="date" id="filtro-fecha-inicio">
            </div>
            <div class="grupo-filtro">
                <label for="filtro-fecha-fin">Hasta</label>
                <input type="date" id="filtro-fecha-fin">
            </div>
            <div class="grupo-filtro">
                <label for="filtro-canal">Tipo de pedido</label>
                <select id="filtro-canal">
                    <option value="">Todos</option>
                    <option value="Web">Web</option>
                    <option value="Mostrador">Mostrador</option>
                </select>
            </div>
            <div class="grupo-filtro">
                <label for="filtro-estado">Estado</label>
                <select id="filtro-estado">
                    <option value="">Todos</option>
                    <option value="Pendiente">Pendiente</option>
                    <option value="En Proceso">En Proceso</option>
                    <option value="En Ruta">En Ruta</option>
                    <option value="Entregado">Entregado</option>
                    <option value="Cancelado">Cancelado</option>
                </select>
            </div>
            <div class="grupo-filtro" style="min-width:auto">
                <label>&nbsp;</label>
                <button type="button" id="btn-filtrar" class="btn-primario">
                    <i class="bi bi-search"></i>Consultar
                </button>
            </div>
        </div>
    </section>

    <!-- Tarjetas de totales -->
    <div class="grid-totales" id="grid-totales" aria-live="polite">
        <article class="tarjeta-total">
            <span>Total de pedidos</span>
            <strong id="total-pedidos">—</strong>
        </article>
        <article class="tarjeta-total monto">
            <span>Monto total</span>
            <strong id="total-monto">—</strong>
        </article>
        <article class="tarjeta-total">
            <span>Entregas realizadas</span>
            <strong id="total-entregas">—</strong>
        </article>
        <article class="tarjeta-total">
            <span>Cancelaciones</span>
            <strong id="total-cancelaciones">—</strong>
        </article>
        <article class="tarjeta-total retraso">
            <span>Alertas (retraso / no entregado)</span>
            <strong id="total-alertas">—</strong>
        </article>
    </div>

    <!-- Acciones -->
    <div class="barra-acciones">
        <button type="button" id="btn-imprimir" class="btn-secundario">
            <i class="bi bi-printer"></i>Imprimir reporte
        </button>
        <button type="button" id="btn-pdf" class="btn-primario">
            <i class="bi bi-file-earmark-pdf"></i>Exportar PDF
        </button>
    </div>

    <!-- Tabla historial -->
    <div class="tabla-wrapper">
        <table class="tabla-reportes" id="tabla-historial" aria-label="Historial de pedidos">
            <thead>
                <tr>
                    <th scope="col">#</th>
                    <th scope="col">Fecha</th>
                    <th scope="col">Cliente</th>
                    <th scope="col">Canal</th>
                    <th scope="col">Estado</th>
                    <th scope="col">Total</th>
                    <th scope="col">Alerta</th>
                </tr>
            </thead>
            <tbody id="cuerpo-tabla-reportes">
                <tr>
                    <td colspan="7" class="tabla-vacia">
                        <i class="bi bi-bar-chart" aria-hidden="true"></i>
                        Aplica filtros y pulsa Consultar.
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <!-- Productos más vendidos -->
    <section class="seccion-productos" aria-label="Productos más vendidos">
        <h2><i class="bi bi-trophy me-2"></i>Productos más vendidos en el período</h2>
        <div class="tabla-wrapper">
            <table class="tabla-reportes" id="tabla-productos-top" aria-label="Productos más vendidos">
                <thead>
                    <tr>
                        <th scope="col">Producto</th>
                        <th scope="col">Unidad</th>
                        <th scope="col">Cantidad vendida</th>
                        <th scope="col">Monto generado</th>
                    </tr>
                </thead>
                <tbody id="cuerpo-tabla-productos">
                    <tr>
                        <td colspan="4" class="tabla-vacia">Sin datos de productos para el período.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</main>

<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
    integrity="sha384-YvpcrYf0tY3lHB60NNkmXc4s9bIOgUxi8T/jzmik7mCFaI21f7a9JZn3g5dmA=="
    crossorigin="anonymous"
></script>
<script src="/proyecto-tienda/core/ApiManager.js" defer></script>
<script type="module" src="/proyecto-tienda/modules/7_reports/ui/reporteServices.js"></script>
<script src="/proyecto-tienda/modules/7_reports/ui/reportesui.js" defer></script>
</body>
</html>
