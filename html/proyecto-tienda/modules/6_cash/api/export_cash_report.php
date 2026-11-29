<?php
/**
 * Exporta en PDF el reporte de un turno de caja cerrado (HU12).
 *
 * Uso: GET export_cash_report.php?id_corte=123
 * Si no se indica el folio, se exporta el último turno cerrado del empleado.
 * Un turno con descuadre solo se exporta si tiene justificación registrada.
 */

if (session_status() === PHP_SESSION_NONE) {
	session_start();
}

require_once __DIR__ . '/CashModel.php';
require_once __DIR__ . '/ReporteCajaPdf.php';

function responderErrorReporte(string $mensaje, int $codigo): never
{
	http_response_code($codigo);
	header('Content-Type: text/plain; charset=UTF-8');
	header('Cache-Control: no-store, no-cache, must-revalidate');
	echo $mensaje;
	exit;
}

function formatearFechaReporte(?string $fecha): string
{
	if ($fecha === null || trim($fecha) === '') {
		return 'Sin registrar';
	}

	$marcaTiempo = strtotime($fecha);
	return $marcaTiempo === false ? $fecha : date('d/m/Y H:i', $marcaTiempo);
}

function formatearMontoReporte(float|int|string|null $monto): string
{
	return '$' . number_format((float)$monto, 2, '.', ',');
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
	responderErrorReporte('Método no permitido.', 405);
}

if (
	($_SESSION['tipo_usuario'] ?? '') !== 'empleado'
	|| !in_array($_SESSION['rol'] ?? '', ['Vendedor', 'Cajero'], true)
	|| (int)($_SESSION['id_empleado'] ?? 0) <= 0
) {
	responderErrorReporte('No tienes permiso para exportar el reporte de caja.', 403);
}

$idCorte = filter_input(INPUT_GET, 'id_corte', FILTER_VALIDATE_INT);
$idCorte = $idCorte === false || $idCorte === null || $idCorte <= 0 ? null : $idCorte;

try {
	$modeloCaja = new CashModel();
	$idEmpleado = (int)$_SESSION['id_empleado'];
	$corte = $modeloCaja->obtenerCorteCerrado($idEmpleado, $idCorte);

	if ($corte === null) {
		responderErrorReporte('No se encontró un turno de caja cerrado para exportar.', 404);
	}

	$justificacion = trim((string)($corte['justificacion'] ?? ''));
	$diferencia = round((float)$corte['diferencia'], 2);
	if (abs($diferencia) >= 0.005 && $justificacion === '') {
		responderErrorReporte(
			'El descuadre de caja requiere una justificación antes de exportar el reporte.',
			422
		);
	}

	$pdf = new ReporteCajaPdf('Reporte de cierre de caja');
	$pdf->agregarTitulo('Tortillería Don Maíz');
	$pdf->agregarSubtitulo('Reporte de cierre de caja');
	$pdf->agregarTexto('Folio del corte: #' . $corte['id_corte']);
	$pdf->agregarTexto('Cajero: ' . trim((string)($corte['cajero'] ?? '')));
	$pdf->agregarTexto('Generado el ' . date('d/m/Y H:i'));
	$pdf->agregarSeparador();

	$pdf->agregarCampo('Apertura del turno', formatearFechaReporte($corte['fecha_apertura']));
	$pdf->agregarCampo('Cierre del turno', formatearFechaReporte($corte['fecha_cierre']));
	$pdf->agregarSeparador();

	$pdf->agregarCampo('Monto inicial', formatearMontoReporte($corte['monto_inicial']));
	$pdf->agregarCampo('Ventas de mostrador', formatearMontoReporte($corte['ventas_mostrador']));
	$pdf->agregarCampo('Cobros de repartidores', formatearMontoReporte($corte['cobros_repartidor']));
	$pdf->agregarCampo(
		'Total de ventas en efectivo',
		formatearMontoReporte($corte['total_ventas'])
	);
	$pdf->agregarCampo('Monto esperado en caja', formatearMontoReporte($corte['monto_esperado']), true);
	$pdf->agregarCampo('Efectivo contado', formatearMontoReporte($corte['efectivo_contado']), true);
	$pdf->agregarSeparador();

	$tipoDiferencia = abs($diferencia) < 0.005
		? 'Caja cuadrada'
		: ($diferencia > 0 ? 'Sobrante' : 'Faltante');
	$pdf->agregarCampo($tipoDiferencia, formatearMontoReporte(abs($diferencia)), true);
	$pdf->agregarEspacio(6);

	if ($justificacion !== '') {
		$pdf->agregarTexto('Justificación del descuadre:', 10, true, 3);
		$pdf->agregarTexto($justificacion);
	} else {
		$pdf->agregarTexto('Sin observaciones registradas.');
	}

	$pdf->agregarSeparador(14, 6);
	$pdf->agregarTexto(
		'Documento generado automáticamente por el sistema de gestión de la tortillería.',
		8
	);
	$contenidoPdf = $pdf->generar();

	header('Content-Type: application/pdf');
	header(
		'Content-Disposition: attachment; filename="reporte-cierre-caja-'
		. (int)$corte['id_corte'] . '.pdf"'
	);
	header('Content-Length: ' . strlen($contenidoPdf));
	header('Cache-Control: no-store, no-cache, must-revalidate');
	echo $contenidoPdf;
	exit;
} catch (Throwable $error) {
	error_log('export_cash_report.php: ' . $error->getMessage());
	responderErrorReporte('No fue posible generar el reporte de cierre de caja.', 500);
}
