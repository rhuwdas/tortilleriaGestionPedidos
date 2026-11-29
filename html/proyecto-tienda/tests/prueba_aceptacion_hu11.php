<?php
/**
 * Pruebas de aceptación de confirmación de entrega, cobro y no entrega (HU11).
 *
 * Valida:
 *  - El pedido aparece en la ruta con su monto por cobrar.
 *  - Al confirmar la entrega se registra fecha/hora y sale de pendientes.
 *  - El cobro en efectivo se acumula al total diario de caja.
 *  - Un monto mayor al pendiente se rechaza sin alterar el pedido.
 *  - El flujo "No entregado" exige un motivo válido y no genera cobro.
 */

require_once __DIR__ . '/../core/Database.php';

$pdo = Database::obtenerInstancia()->obtenerConexion();
$baseUrl = 'http://localhost/proyecto-tienda';
$sufijo = time() . random_int(100, 999);
$contrasena = 'ClaveHU11Segura2026!';
$cookies = sys_get_temp_dir() . "/hu11_repartidor_{$sufijo}.txt";
$idEmpleado = null;
$idRepartidor = null;
$idCliente = null;
$idDireccion = null;
$idPedidoCobro = null;
$idPedidoAlterno = null;
$exitos = 0;
$totalPruebas = 7;

/** @return array{0: int, 1: mixed, 2: string} */
function peticionJsonHu11(string $url, string $metodo = 'GET', ?array $cuerpo = null, ?string $cookies = null): array
{
	$manejador = curl_init($url);
	curl_setopt_array($manejador, [
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_CUSTOMREQUEST => $metodo,
		CURLOPT_HTTPHEADER => [
			'Content-Type: application/json',
			'Accept: application/json',
			'X-Requested-With: XMLHttpRequest',
		],
	]);
	if ($cuerpo !== null) {
		curl_setopt($manejador, CURLOPT_POSTFIELDS, json_encode($cuerpo));
	}
	if ($cookies !== null) {
		curl_setopt($manejador, CURLOPT_COOKIEJAR, $cookies);
		curl_setopt($manejador, CURLOPT_COOKIEFILE, $cookies);
	}
	$respuesta = (string)curl_exec($manejador);
	$codigo = (int)curl_getinfo($manejador, CURLINFO_HTTP_CODE);
	curl_close($manejador);
	return [$codigo, json_decode($respuesta, true), $respuesta];
}

/** @return array<string, mixed>|false */
function consultarPedidoHu11(PDO $pdo, int $idPedido): array|false
{
	$consulta = $pdo->prepare(
		'SELECT estado, fecha_entrega, fecha_cancelacion, motivo_rechazo
		   FROM pedido
		  WHERE id_pedido = :id_pedido'
	);
	$consulta->execute([':id_pedido' => $idPedido]);
	return $consulta->fetch();
}

/** @return array<int, int> */
function idsRutaHu11(array $respuesta): array
{
	return array_map(
		static fn(array $entrega): int => (int)$entrega['id_pedido'],
		$respuesta['entregas'] ?? []
	);
}

try {
	$idRol = (int)$pdo->query("SELECT id_rol FROM rol WHERE rol = 'Repartidor' LIMIT 1")->fetchColumn();
	$idProducto = (int)$pdo->query('SELECT id_producto FROM producto WHERE disponible = 1 ORDER BY id_producto LIMIT 1')->fetchColumn();
	if ($idRol <= 0 || $idProducto <= 0) {
		throw new RuntimeException('Falta el rol Repartidor o no hay productos disponibles. Ejecuta primero la migración HU10.');
	}

	$pdo->prepare(
		'INSERT INTO empleado (nombre, apellidos, id_rol, usuario, password_hash, email, activo)
		 VALUES (:nombre, :apellidos, :id_rol, :usuario, :password_hash, :email, 1)'
	)->execute([
		':nombre' => 'Repartidor HU11',
		':apellidos' => 'Prueba',
		':id_rol' => $idRol,
		':usuario' => "hu11{$sufijo}",
		':password_hash' => password_hash($contrasena, PASSWORD_DEFAULT),
		':email' => "hu11.{$sufijo}@example.com",
	]);
	$idEmpleado = (int)$pdo->lastInsertId();

	$pdo->prepare(
		"INSERT INTO repartidor (id_empleado, nombre, apellidos, telefono, estado)
		 VALUES (:id_empleado, 'Repartidor HU11', 'Prueba', '55-8111-2233', 'Disponible')"
	)->execute([':id_empleado' => $idEmpleado]);
	$idRepartidor = (int)$pdo->lastInsertId();

	$pdo->prepare(
		"INSERT INTO cliente (nombre, apellidos, telefono, activo)
		 VALUES ('Cliente HU11', 'Prueba', '55-7333-4455', 1)"
	)->execute();
	$idCliente = (int)$pdo->lastInsertId();

	$pdo->prepare(
		'INSERT INTO direccion (id_cliente, calle, colonia, municipio, codigo_postal, referencia)
		 VALUES (:id_cliente, :calle, :colonia, :municipio, :codigo_postal, :referencia)'
	)->execute([
		':id_cliente' => $idCliente,
		':calle' => 'Calle Entrega HU11 123',
		':colonia' => 'Centro',
		':municipio' => 'Oaxaca',
		':codigo_postal' => '68000',
		':referencia' => 'Puerta de prueba HU11',
	]);
	$idDireccion = (int)$pdo->lastInsertId();

	$crearPedido = static function (PDO $pdo, int $idCliente, int $idEmpleado, int $idRepartidor, int $idDireccion, int $idProducto): int {
		$pdo->prepare(
			"INSERT INTO pedido (estado, id_cliente, id_empleado, id_repartidor, id_direccion, canal,
			                    fecha_hora_entrega_solicitada, tipo_entrega)
			 VALUES ('En Ruta', :id_cliente, :id_empleado, :id_repartidor, :id_direccion, 'Mostrador', NOW(), 'Domicilio')"
		)->execute([
			':id_cliente' => $idCliente,
			':id_empleado' => $idEmpleado,
			':id_repartidor' => $idRepartidor,
			':id_direccion' => $idDireccion,
		]);
		$idPedido = (int)$pdo->lastInsertId();
		$pdo->prepare(
			'INSERT INTO detalle_pedido (id_pedido, id_producto, cantidad, precio_unitario)
			 SELECT :id_pedido, id_producto, 2, precio_kilo FROM producto WHERE id_producto = :id_producto'
		)->execute([':id_pedido' => $idPedido, ':id_producto' => $idProducto]);
		return $idPedido;
	};

	$idPedidoCobro = $crearPedido($pdo, $idCliente, $idEmpleado, $idRepartidor, $idDireccion, (int)$idProducto);
	$idPedidoAlterno = $crearPedido($pdo, $idCliente, $idEmpleado, $idRepartidor, $idDireccion, (int)$idProducto);

	$consultaTotal = $pdo->prepare(
		'SELECT COALESCE(SUM(cantidad * precio_unitario), 0)
		   FROM detalle_pedido
		  WHERE id_pedido = :id_pedido'
	);
	$consultaTotal->execute([':id_pedido' => $idPedidoCobro]);
	$totalPedido = round((float)$consultaTotal->fetchColumn(), 2);

	[$codigoLogin, $respuestaLogin, $crudoLogin] = peticionJsonHu11(
		$baseUrl . '/modules/1_auth/api/login.php',
		'POST',
		['correo' => "hu11.{$sufijo}@example.com", 'contrasena' => $contrasena],
		$cookies
	);
	if ($codigoLogin !== 200 || empty($respuestaLogin['exito'])) {
		throw new RuntimeException("No inició sesión el repartidor: {$crudoLogin}");
	}

	echo "[PRUEBA 1] La ruta muestra el pedido con su monto por cobrar...\n";
	[$codigoRuta, $respuestaRuta] = peticionJsonHu11(
		$baseUrl . '/modules/5_logistics/api/get_delivery_route.php',
		'GET',
		null,
		$cookies
	);
	$entregaCobro = null;
	foreach (($respuestaRuta['entregas'] ?? []) as $entrega) {
		if ((int)$entrega['id_pedido'] === $idPedidoCobro) {
			$entregaCobro = $entrega;
			break;
		}
	}
	if (
		$codigoRuta === 200
		&& $entregaCobro !== null
		&& abs((float)$entregaCobro['monto_cobrar'] - $totalPedido) < 0.01
	) {
		$exitos++;
		echo "  -> ÉXITO (monto por cobrar: {$entregaCobro['monto_cobrar']})\n";
	} else {
		echo "  -> FALLO (HTTP {$codigoRuta})\n";
	}

	$sumaDiariaAntes = (float)$pdo->query(
		'SELECT COALESCE(SUM(monto), 0) FROM pago WHERE DATE(fecha_pago) = CURDATE()'
	)->fetchColumn();

	echo "[PRUEBA 2] Confirma la entrega y registra fecha/hora...\n";
	[$codigoConfirmacion, $respuestaConfirmacion] = peticionJsonHu11(
		$baseUrl . '/modules/5_logistics/api/confirm_delivery.php',
		'POST',
		['id_pedido' => $idPedidoCobro, 'monto_cobrado' => $totalPedido],
		$cookies
	);
	$pedidoCobrado = consultarPedidoHu11($pdo, $idPedidoCobro);
	if (
		$codigoConfirmacion === 200
		&& !empty($respuestaConfirmacion['exito'])
		&& $pedidoCobrado !== false
		&& $pedidoCobrado['estado'] === 'Entregado'
		&& $pedidoCobrado['fecha_entrega'] !== null
	) {
		$exitos++;
		echo "  -> ÉXITO (fecha: {$pedidoCobrado['fecha_entrega']})\n";
	} else {
		echo "  -> FALLO (HTTP {$codigoConfirmacion})\n";
	}

	echo "[PRUEBA 3] El pedido entregado sale de la lista de pendientes...\n";
	[$codigoRutaFinal, $respuestaRutaFinal] = peticionJsonHu11(
		$baseUrl . '/modules/5_logistics/api/get_delivery_route.php',
		'GET',
		null,
		$cookies
	);
	$idsFinales = idsRutaHu11($respuestaRutaFinal);
	if (
		$codigoRutaFinal === 200
		&& !in_array($idPedidoCobro, $idsFinales, true)
		&& in_array($idPedidoAlterno, $idsFinales, true)
	) {
		$exitos++;
		echo "  -> ÉXITO\n";
	} else {
		echo "  -> FALLO (HTTP {$codigoRutaFinal})\n";
	}

	echo "[PRUEBA 4] El cobro queda registrado en efectivo con la fecha del día...\n";
	$consultaPago = $pdo->prepare(
		"SELECT metodo_pago, monto, fecha_pago, id_venta
		   FROM pago
		  WHERE id_pedido = :id_pedido
		  ORDER BY id_pago DESC
		  LIMIT 1"
	);
	$consultaPago->execute([':id_pedido' => $idPedidoCobro]);
	$pago = $consultaPago->fetch();
	if (
		$pago !== false
		&& $pago['metodo_pago'] === 'Efectivo'
		&& abs((float)$pago['monto'] - $totalPedido) < 0.01
		&& $pago['id_venta'] === null
		&& str_starts_with((string)$pago['fecha_pago'], date('Y-m-d'))
	) {
		$exitos++;
		echo "  -> ÉXITO (pago: {$pago['monto']}, fecha: {$pago['fecha_pago']})\n";
	} else {
		echo "  -> FALLO (pago no encontrado o incorrecto)\n";
	}

	echo "[PRUEBA 5] El cobro se acumula al total diario de caja...\n";
	$sumaDiariaDespues = (float)$pdo->query(
		'SELECT COALESCE(SUM(monto), 0) FROM pago WHERE DATE(fecha_pago) = CURDATE()'
	)->fetchColumn();
	if (abs(($sumaDiariaDespues - $sumaDiariaAntes) - $totalPedido) < 0.01) {
		$exitos++;
		echo "  -> ÉXITO (incremento: " . number_format($sumaDiariaDespues - $sumaDiariaAntes, 2) . ")\n";
	} else {
		echo "  -> FALLO (incremento: " . number_format($sumaDiariaDespues - $sumaDiariaAntes, 2) . ")\n";
	}

	echo "[PRUEBA 6] Rechaza un cobro mayor al pendiente sin alterar el pedido...\n";
	[$codigoExceso, $respuestaExceso] = peticionJsonHu11(
		$baseUrl . '/modules/5_logistics/api/confirm_delivery.php',
		'POST',
		['id_pedido' => $idPedidoAlterno, 'monto_cobrado' => $totalPedido + 10],
		$cookies
	);
	$pedidoExceso = consultarPedidoHu11($pdo, $idPedidoAlterno);
	$pagosExceso = (int)$pdo->query("SELECT COUNT(*) FROM pago WHERE id_pedido = {$idPedidoAlterno}")->fetchColumn();
	if (
		$codigoExceso === 422
		&& empty($respuestaExceso['exito'])
		&& $pedidoExceso !== false
		&& $pedidoExceso['estado'] === 'En Ruta'
		&& $pedidoExceso['fecha_entrega'] === null
		&& $pagosExceso === 0
	) {
		$exitos++;
		echo "  -> ÉXITO ({$respuestaExceso['mensaje']})\n";
	} else {
		echo "  -> FALLO (HTTP {$codigoExceso})\n";
	}

	echo "[PRUEBA 7] El flujo No entregado exige motivo, cancela y no genera cobro...\n";
	[$codigoSinMotivo] = peticionJsonHu11(
		$baseUrl . '/modules/5_logistics/api/confirm_delivery.php',
		'POST',
		['id_pedido' => $idPedidoAlterno, 'accion' => 'no_entregado'],
		$cookies
	);
	[$codigoNoEntrega] = peticionJsonHu11(
		$baseUrl . '/modules/5_logistics/api/confirm_delivery.php',
		'POST',
		['id_pedido' => $idPedidoAlterno, 'accion' => 'no_entregado', 'motivo' => 'Cliente ausente'],
		$cookies
	);
	$pedidoNoEntrega = consultarPedidoHu11($pdo, $idPedidoAlterno);
	[$codigoRutaNoEntrega, $respuestaRutaNoEntrega] = peticionJsonHu11(
		$baseUrl . '/modules/5_logistics/api/get_delivery_route.php',
		'GET',
		null,
		$cookies
	);
	$pagosNoEntrega = (int)$pdo->query("SELECT COUNT(*) FROM pago WHERE id_pedido = {$idPedidoAlterno}")->fetchColumn();
	if (
		$codigoSinMotivo === 422
		&& $codigoNoEntrega === 200
		&& $pedidoNoEntrega !== false
		&& $pedidoNoEntrega['estado'] === 'Cancelado'
		&& $pedidoNoEntrega['motivo_rechazo'] === 'Cliente ausente'
		&& $pedidoNoEntrega['fecha_cancelacion'] !== null
		&& $pagosNoEntrega === 0
		&& $codigoRutaNoEntrega === 200
		&& !in_array($idPedidoAlterno, idsRutaHu11($respuestaRutaNoEntrega), true)
	) {
		$exitos++;
		echo "  -> ÉXITO\n";
	} else {
		echo "  -> FALLO (sin motivo: {$codigoSinMotivo}, no entrega: {$codigoNoEntrega})\n";
	}
} catch (Throwable $error) {
	echo "\nERROR GENERAL: {$error->getMessage()}\n";
} finally {
	foreach (array_filter([$idPedidoCobro, $idPedidoAlterno]) as $idPedidoLimpiar) {
		$pdo->prepare('DELETE FROM pago WHERE id_pedido = :id_pedido')->execute([':id_pedido' => $idPedidoLimpiar]);
		$pdo->prepare('DELETE FROM detalle_pedido WHERE id_pedido = :id_pedido')->execute([':id_pedido' => $idPedidoLimpiar]);
		$pdo->prepare('DELETE FROM pedido WHERE id_pedido = :id_pedido')->execute([':id_pedido' => $idPedidoLimpiar]);
	}
	if ($idDireccion !== null) {
		$pdo->prepare('DELETE FROM direccion_geolocalizacion WHERE id_direccion = :id_direccion')->execute([':id_direccion' => $idDireccion]);
		$pdo->prepare('DELETE FROM direccion WHERE id_direccion = :id_direccion')->execute([':id_direccion' => $idDireccion]);
	}
	if ($idCliente !== null) {
		$pdo->prepare('DELETE FROM cliente WHERE id_cliente = :id_cliente')->execute([':id_cliente' => $idCliente]);
	}
	if ($idRepartidor !== null) {
		$pdo->prepare('DELETE FROM repartidor WHERE id_repartidor = :id_repartidor')->execute([':id_repartidor' => $idRepartidor]);
	}
	if ($idEmpleado !== null) {
		$pdo->prepare('DELETE FROM empleado WHERE id_empleado = :id_empleado')->execute([':id_empleado' => $idEmpleado]);
	}
	if (file_exists($cookies)) {
		unlink($cookies);
	}
}

echo "\nRESULTADO HU11: {$exitos}/{$totalPruebas} pruebas exitosas\n";
exit($exitos === $totalPruebas ? 0 : 1);
