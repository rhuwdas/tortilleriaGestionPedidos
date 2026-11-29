<?php
/**
 * modules/7_reports/api/get_reports.php
 *
 * Endpoint para consulta de pedidos y reportes (HU15). Solo Administrador.
 *
 * Parámetros GET:
 *  - fecha_inicio   YYYY-MM-DD (opcional)
 *  - fecha_fin      YYYY-MM-DD (opcional)
 *  - canal          'Web' | 'Mostrador' | '' (opcional)
 *  - estado         'Pendiente' | 'En Proceso' | 'En Ruta' | 'Entregado' | 'Cancelado' | '' (opcional)
 *  - accion         'historial' (default) | 'productos'
 *
 * Respuesta JSON:
 *  {
 *    "exito": true,
 *    "historial": [...],
 *    "totales": { ventas_totales, entregas_realizadas, cancelaciones, monto_total },
 *    "productos": [...],  // solo cuando accion = 'productos'
 *  }
 *
 * Mensaje cuando no hay datos:
 *  "No se encontraron registros de ventas para las fechas seleccionadas"
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/../../../core/Database.php';
require_once __DIR__ . '/ReportModel.php';

function responderReportes(bool $exito, string $mensaje, array $datos = [], int $codigo = 200): never
{
    http_response_code($codigo);
    echo json_encode(array_merge(['exito' => $exito, 'mensaje' => $mensaje], $datos), JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    responderReportes(false, 'Método no permitido.', [], 405);
}

if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest') {
    responderReportes(false, 'Acceso no permitido.', [], 403);
}

if (
    ($_SESSION['tipo_usuario'] ?? '') !== 'empleado'
    || strtolower((string)($_SESSION['rol'] ?? '')) !== 'administrador'
) {
    responderReportes(false, 'No tienes permiso para consultar reportes.', [], 403);
}

// ─── Parámetros ───────────────────────────────────────────────────────────────

$fechaInicio = trim((string)($_GET['fecha_inicio'] ?? ''));
$fechaFin    = trim((string)($_GET['fecha_fin']    ?? ''));
$canal       = trim((string)($_GET['canal']        ?? ''));
$estado      = trim((string)($_GET['estado']       ?? ''));
$accion      = trim((string)($_GET['accion']       ?? 'historial'));

// Validar fechas
$validarFecha = static function (string $fecha): bool {
    if ($fecha === '') return true;
    $dt = DateTime::createFromFormat('Y-m-d', $fecha);
    return $dt !== false && $dt->format('Y-m-d') === $fecha;
};

if (!$validarFecha($fechaInicio) || !$validarFecha($fechaFin)) {
    responderReportes(false, 'El formato de fecha debe ser YYYY-MM-DD.', [], 400);
}

// Canales válidos
$canalesValidos = ['', 'Web', 'Mostrador'];
if (!in_array($canal, $canalesValidos, true)) {
    responderReportes(false, 'El canal indicado no es válido.', [], 400);
}

// Estados válidos
$estadosValidos = ['', 'Pendiente', 'En Proceso', 'En Ruta', 'Entregado', 'Cancelado'];
if (!in_array($estado, $estadosValidos, true)) {
    responderReportes(false, 'El estado indicado no es válido.', [], 400);
}

// ─── Lógica ───────────────────────────────────────────────────────────────────

try {
    if ($fechaInicio !== '' && $fechaFin !== '' && $fechaInicio > $fechaFin) {
        responderReportes(false, 'La fecha inicial no puede ser posterior a la final.', [], 400);
    }

    $modelo    = new ReportModel();
    $historial = $modelo->obtenerHistorial(
        $fechaInicio ?: null,
        $fechaFin    ?: null,
        $canal,
        $estado
    );
    $totales = $modelo->calcularTotalesDesdeHistorial($historial);

    if ($historial === []) {
        responderReportes(false, 'No se encontraron registros de ventas para las fechas seleccionadas', [
            'historial' => [],
            'totales'   => $totales,
            'productos' => [],
        ]);
    }

    $respuesta = [
        'historial' => $historial,
        'totales'   => $totales,
    ];

    if ($accion === 'productos') {
        $respuesta['productos'] = $modelo->obtenerProductosMasVendidos(
            $fechaInicio ?: null,
            $fechaFin    ?: null,
            10,
            $canal,
            $estado
        );
    }

    responderReportes(true, 'Reporte generado.', $respuesta);
} catch (Throwable $error) {
    error_log('get_reports.php: ' . $error->getMessage());
    responderReportes(false, 'No fue posible generar el reporte.', [], 500);
}
