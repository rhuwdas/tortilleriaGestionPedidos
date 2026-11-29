<?php
/** Confirma una entrega o reporta su no realización (HU10 y HU11). */

if (session_status() === PHP_SESSION_NONE) {
	session_start();
}

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/LogisticsModel.php';

function responderConfirmacionEntrega(bool $exito, string $mensaje, int $codigo = 200, array $datos = []): never
{
	http_response_code($codigo);
	echo json_encode(array_merge(['exito' => $exito, 'mensaje' => $mensaje], $datos), JSON_UNESCAPED_UNICODE);
	exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	responderConfirmacionEntrega(false, 'Método no permitido.', 405);
}
if (
	($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest'
	|| empty($_SESSION['id_usuario'])
	|| ($_SESSION['tipo_usuario'] ?? '') !== 'empleado'
	|| ($_SESSION['rol'] ?? '') !== 'Repartidor'
	|| (int)($_SESSION['id_repartidor'] ?? 0) <= 0
) {
	responderConfirmacionEntrega(false, 'No tienes permiso para confirmar esta entrega.', 403);
}

$datos = json_decode(file_get_contents('php://input'), true);
$idPedido = filter_var($datos['id_pedido'] ?? null, FILTER_VALIDATE_INT);
if (!$idPedido || $idPedido <= 0) {
	responderConfirmacionEntrega(false, 'Identificador de pedido inválido.', 422);
}

$accion = $datos['accion'] ?? 'entregado';
if (!in_array($accion, ['entregado', 'no_entregado'], true)) {
	responderConfirmacionEntrega(false, 'La acción solicitada no es válida.', 422);
}

if ($accion === 'no_entregado') {
	$motivoEntrada = $datos['motivo'] ?? '';
	if (!is_string($motivoEntrada)) {
		responderConfirmacionEntrega(false, 'El motivo debe ser texto.', 422);
	}
	$motivo = trim($motivoEntrada);
	if (!in_array($motivo, LogisticsModel::MOTIVOS_NO_ENTREGA, true)) {
		responderConfirmacionEntrega(false, 'Selecciona un motivo válido de la lista.', 422);
	}

	try {
		$modeloLogistica = new LogisticsModel();
		if (!$modeloLogistica->marcarEntregaNoRealizada((int)$idPedido, (int)$_SESSION['id_repartidor'], $motivo)) {
			responderConfirmacionEntrega(false, 'La entrega no está asignada a tu ruta o ya fue confirmada.', 409);
		}
		responderConfirmacionEntrega(true, 'Entrega marcada como no realizada. El pedido fue cancelado.', 200, [
			'motivo' => $motivo,
		]);
	} catch (Throwable $error) {
		error_log('confirm_delivery.php no_entregado: ' . $error->getMessage());
		responderConfirmacionEntrega(false, 'No fue posible reportar la no entrega.', 500);
	}
}

$montoEntrada = $datos['monto_cobrado'] ?? 0;
if (!is_numeric($montoEntrada) || !is_finite((float)$montoEntrada) || (float)$montoEntrada < 0) {
	responderConfirmacionEntrega(false, 'El monto cobrado no es válido.', 422);
}

try {
	$modeloLogistica = new LogisticsModel();
	$resultado = $modeloLogistica->confirmarEntregaYCobro(
		(int)$idPedido,
		(int)$_SESSION['id_repartidor'],
		(float)$montoEntrada
	);
	$mensaje = $resultado['monto_cobrado'] > 0
		? 'Entrega confirmada. Cobro de $' . number_format($resultado['monto_cobrado'], 2) . ' registrado en el corte del día.'
		: 'Entrega confirmada.';
	responderConfirmacionEntrega(true, $mensaje, 200, [
		'fecha_entrega' => $resultado['fecha_entrega'],
		'monto_cobrado' => $resultado['monto_cobrado'],
	]);
} catch (EntregaNoDisponibleException $error) {
	responderConfirmacionEntrega(false, $error->getMessage(), 409);
} catch (CobroEntregaInvalidoException $error) {
	responderConfirmacionEntrega(false, $error->getMessage(), 422);
} catch (Throwable $error) {
	error_log('confirm_delivery.php: ' . $error->getMessage());
	responderConfirmacionEntrega(false, 'No fue posible confirmar la entrega.', 500);
}