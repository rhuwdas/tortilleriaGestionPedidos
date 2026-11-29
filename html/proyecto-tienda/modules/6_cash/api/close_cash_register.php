<?php
/**
 * Abre, consulta y cierra el turno de caja del empleado autenticado (HU12).
 *
 * Acciones (POST JSON):
 *  - resumen: devuelve el turno abierto con ventas de mostrador, cobros de
 *             repartidor y monto esperado en caja.
 *  - abrir:   registra el monto inicial del turno.
 *  - cerrar:  registra el efectivo contado, calcula la diferencia y cierra.
 */

if (session_status() === PHP_SESSION_NONE) {
	session_start();
}

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/CashModel.php';

function responderCorteCaja(bool $exito, string $mensaje, array $datos = [], int $codigo = 200): never
{
	http_response_code($codigo);
	echo json_encode(array_merge(['exito' => $exito, 'mensaje' => $mensaje], $datos), JSON_UNESCAPED_UNICODE);
	exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	responderCorteCaja(false, 'Método no permitido.', [], 405);
}
if (
	($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest'
	|| ($_SESSION['tipo_usuario'] ?? '') !== 'empleado'
	|| !in_array($_SESSION['rol'] ?? '', ['Vendedor', 'Cajero'], true)
	|| (int)($_SESSION['id_empleado'] ?? 0) <= 0
) {
	responderCorteCaja(false, 'No tienes permiso para operar la caja.', [], 403);
}

$datos = json_decode(file_get_contents('php://input'), true);
if (!is_array($datos)) {
	$datos = [];
}
$accion = $datos['accion'] ?? 'resumen';
if (!in_array($accion, ['resumen', 'abrir', 'cerrar'], true)) {
	responderCorteCaja(false, 'La acción solicitada no es válida.', [], 422);
}

try {
	$modeloCaja = new CashModel();
	$idEmpleado = (int)$_SESSION['id_empleado'];

	if ($accion === 'resumen') {
		responderCorteCaja(true, 'Resumen de caja consultado.', [
			'caja' => $modeloCaja->obtenerResumenCorte($idEmpleado),
		]);
	}

	if ($accion === 'abrir') {
		$montoInicial = $datos['monto_inicial'] ?? null;
		if (!is_numeric($montoInicial) || !is_finite((float)$montoInicial) || (float)$montoInicial < 0) {
			responderCorteCaja(false, 'El monto inicial debe ser un número mayor o igual a cero.', [], 422);
		}
		responderCorteCaja(true, 'Turno de caja abierto correctamente.', [
			'caja' => $modeloCaja->abrirCorte($idEmpleado, (float)$montoInicial),
		]);
	}

	$efectivoContado = $datos['efectivo_contado'] ?? null;
	if (!is_numeric($efectivoContado) || !is_finite((float)$efectivoContado) || (float)$efectivoContado < 0) {
		responderCorteCaja(false, 'El efectivo contado debe ser un número mayor o igual a cero.', [], 422);
	}
	$justificacion = $datos['justificacion'] ?? null;
	if ($justificacion !== null && !is_string($justificacion)) {
		responderCorteCaja(false, 'La justificación debe ser texto.', [], 422);
	}

	responderCorteCaja(true, 'Turno de caja cerrado correctamente.', [
		'caja' => $modeloCaja->cerrarCorte($idEmpleado, (float)$efectivoContado, $justificacion),
	]);
} catch (CorteCajaAbiertoException | CorteCajaNoAbiertoException $error) {
	responderCorteCaja(false, $error->getMessage(), [], 409);
} catch (MontoCajaInvalidoException | JustificacionDescuadreException $error) {
	responderCorteCaja(false, $error->getMessage(), [], 422);
} catch (Throwable $error) {
	error_log('close_cash_register.php: ' . $error->getMessage());
	responderCorteCaja(false, 'No fue posible operar el corte de caja.', [], 500);
}
