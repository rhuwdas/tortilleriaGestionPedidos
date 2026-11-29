<?php
/**
 * modules/7_reports/api/export_report_pdf.php
 *
 * Exporta en formato PDF el reporte ejecutivo de pedidos, totales y productos más vendidos (HU15).
 * Acceso restringido exclusivamente al rol Administrador.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../../core/Database.php';
require_once __DIR__ . '/ReportModel.php';
require_once __DIR__ . '/ReporteEjecutivoPdf.php';

function responderErrorPdfReporte(string $mensaje, int $codigo): never
{
    http_response_code($codigo);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo $mensaje;
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    responderErrorPdfReporte('Método no permitido.', 405);
}

if (
    ($_SESSION['tipo_usuario'] ?? '') !== 'empleado'
    || strtolower((string)($_SESSION['rol'] ?? '')) !== 'administrador'
) {
    responderErrorPdfReporte('No tienes permiso para exportar reportes.', 403);
}

$fechaInicio = trim((string)($_GET['fecha_inicio'] ?? ''));
$fechaFin    = trim((string)($_GET['fecha_fin']    ?? ''));
$canal       = trim((string)($_GET['canal']        ?? ''));
$estado      = trim((string)($_GET['estado']       ?? ''));

$validarFecha = static function (string $fecha): bool {
    if ($fecha === '') return true;
    $dt = DateTime::createFromFormat('Y-m-d', $fecha);
    return $dt !== false && $dt->format('Y-m-d') === $fecha;
};

if (!$validarFecha($fechaInicio) || !$validarFecha($fechaFin)) {
    responderErrorPdfReporte('El formato de fecha debe ser YYYY-MM-DD.', 400);
}
if ($fechaInicio !== '' && $fechaFin !== '' && $fechaInicio > $fechaFin) {
    responderErrorPdfReporte('La fecha inicial no puede ser posterior a la final.', 400);
}
if (!in_array($canal, ['', 'Web', 'Mostrador'], true)) {
    responderErrorPdfReporte('El canal indicado no es válido.', 400);
}
if (!in_array($estado, ['', 'Pendiente', 'En Proceso', 'En Ruta', 'Entregado', 'Cancelado'], true)) {
    responderErrorPdfReporte('El estado indicado no es válido.', 400);
}

try {
    $modelo    = new ReportModel();
    $historial = $modelo->obtenerHistorial($fechaInicio ?: null, $fechaFin ?: null, $canal, $estado);

    if ($historial === []) {
        responderErrorPdfReporte('No se encontraron registros de ventas para las fechas seleccionadas', 404);
    }

    $totales   = $modelo->calcularTotalesDesdeHistorial($historial);
    $productos = $modelo->obtenerProductosMasVendidos($fechaInicio ?: null, $fechaFin ?: null, 10, $canal, $estado);

    $pdf = new ReporteEjecutivoPdf('Reporte de pedidos y ventas');
    $pdf->agregarTitulo('Tortillería Don Maíz');
    $pdf->agregarSubtitulo('Reporte ejecutivo de pedidos y ventas');
    $pdf->agregarTexto('Generado el: ' . date('d/m/Y H:i'));
    $pdf->agregarTexto(
        'Periodo: ' . ($fechaInicio !== '' ? $fechaInicio : 'Inicio')
        . ' a ' . ($fechaFin !== '' ? $fechaFin : 'Hoy')
        . ' | Canal: ' . ($canal !== '' ? $canal : 'Todos')
        . ' | Estado: ' . ($estado !== '' ? $estado : 'Todos')
    );
    $pdf->agregarSeparador();

    $pdf->agregarTexto('Resumen general', 11, true, 6);
    $pdf->agregarCampo('Total de pedidos', (string)$totales['ventas_totales']);
    $pdf->agregarCampo('Monto total', '$' . number_format((float)$totales['monto_total'], 2, '.', ','), true);
    $pdf->agregarCampo('Entregas realizadas', (string)$totales['entregas_realizadas']);
    $pdf->agregarCampo('Cancelaciones', (string)$totales['cancelaciones']);
    $pdf->agregarCampo('Pedidos con alerta (retraso / no entregado)', (string)$totales['pedidos_con_alerta']);
    $pdf->agregarSeparador();

    if ($productos !== []) {
        $pdf->agregarTexto('Productos más vendidos', 11, true, 6);
        foreach ($productos as $prod) {
            $etiqueta = sprintf(
                '%s (%s %s)',
                $prod['nombre'],
                number_format((float)$prod['cantidad_total'], 2, '.', ','),
                $prod['unidad']
            );
            $valor = '$' . number_format((float)$prod['monto_total'], 2, '.', ',');
            $pdf->agregarCampo($etiqueta, $valor);
        }
        $pdf->agregarSeparador();
    }

    $pdf->agregarTexto('Detalle de pedidos', 11, true, 6);
    foreach (array_slice($historial, 0, 100) as $p) {
        $etiquetaAlerta = '';
        if (!empty($p['no_entregado'])) {
            $etiquetaAlerta = ' [NO ENTREGADO]';
        } elseif (!empty($p['con_retraso'])) {
            $etiquetaAlerta = ' [RETRASO]';
        }
        $linea = sprintf(
            '#%d | %s | %s | %s | %s%s',
            (int)$p['id_pedido'],
            substr((string)$p['fecha_pedido'], 0, 16),
            (string)$p['cliente'],
            (string)$p['canal'],
            (string)$p['estado'],
            $etiquetaAlerta
        );
        $pdf->agregarCampo($linea, '$' . number_format((float)$p['total'], 2, '.', ','));
    }

    $contenidoPdf = $pdf->generar();
    $nombreArchivo = 'reporte-pedidos-' . date('Ymd-His') . '.pdf';

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
    header('Content-Length: ' . strlen($contenidoPdf));
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo $contenidoPdf;
    exit;
} catch (Throwable $error) {
    error_log('export_report_pdf.php: ' . $error->getMessage());
    responderErrorPdfReporte('No fue posible generar el reporte en PDF.', 500);
}
