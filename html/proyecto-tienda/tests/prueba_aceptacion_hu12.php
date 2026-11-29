<?php
/**
 * Pruebas de aceptación de apertura, cierre y reporte de caja (HU12).
 *
 * Valida:
 *  - La apertura exige y registra el monto inicial.
 *  - No se permite un segundo turno simultáneo.
 *  - El monto esperado suma ventas de mostrador y cobros de repartidores en efectivo.
 *  - Un descuadre exige justificación antes de cerrar.
 *  - El cierre guarda el efectivo contado, la diferencia y la justificación.
 *  - El reporte de cierre se exporta como PDF y solo para turnos cerrados.
 *  - Un descuadre sin justificación no se puede exportar.
 *  - Una caja cuadrada cierra y exporta sin justificación.
 */

require_once __DIR__ . '/../core/Database.php';

$pdo = Database::obtenerInstancia()->obtenerConexion();
$baseUrl = 'http://localhost/proyecto-tienda';
$sufijo = time() . random_int(100, 999);
$contrasena = 'ClaveHU12Segura2026!';
$cookies = sys_get_temp_dir() . "/hu12_cajero_{$sufijo}.txt";
$idEmpleado = null;
$idCliente = null;
$idPedido = null;
$idVenta = null;
$idCorte = null;
$idCorteAbierto = null;
$idCorteSinJustificacion = null;
$exitos = 0;
$totalPruebas = 11;

/** @return array{0: int, 1: mixed, 2: string} */
function peticionJsonHu12(string $url, array $cuerpo, string $cookies): array
{
	$manejador = curl_init($url);
	curl_setopt_array($manejador, [
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_CUSTOMREQUEST => 'POST',
		CURLOPT_HTTPHEADER => [
			'Content-Type: application/json',
			'Accept: application/json',
			'X-Requested-With: XMLHttpRequest',
		],
		CURLOPT_POSTFIELDS => json_encode($cuerpo),
		CURLOPT_COOKIEJAR => $cookies,
		CURLOPT_COOKIEFILE => $cookies,
	]);
	$respuesta = (string)curl_exec($manejador);
	$codigo = (int)curl_getinfo($manejador, CURLINFO_HTTP_CODE);
	curl_close($manejador);
	return [$codigo, json_decode($respuesta, true), $respuesta];
}

/** @return array{0: int, 1: string, 2: string, 3: array<int, string>} */
function peticionGetHu12(string $url, string $cookies): array
{
	$manejador = curl_init($url);
	$cabeceras = [];
	curl_setopt_array($manejador, [
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_CUSTOMREQUEST => 'GET',
		CURLOPT_COOKIEFILE => $cookies,
		CURLOPT_COOKIEJAR => $cookies,
		CURLOPT_HEADERFUNCTION => static function ($manejador, string $linea) use (&$cabeceras): int {
			$cabeceras[] = trim($linea);
			return strlen($linea);
		},
	]);
	$respuesta = (string)curl_exec($manejador);
	$codigo = (int)curl_getinfo($manejador, CURLINFO_HTTP_CODE);
	$tipoContenido = (string)curl_getinfo($manejador, CURLINFO_CONTENT_TYPE);
	curl_close($manejador);
	return [$codigo, $respuesta, $tipoContenido, $cabeceras];
}

/** @return array<string, mixed>|false */
function consultarCorteHu12(PDO $pdo, int $idCorte): array|false
{
	$consulta = $pdo->prepare('SELECT * FROM corte_caja WHERE id_corte = :id_corte');
	$consulta->execute([':id_corte' => $idCorte]);
	return $consulta->fetch();
}

try {
	$idRol = (int)$pdo->query("SELECT id_rol FROM rol WHERE rol = 'Cajero' LIMIT 1")->fetchColumn();
	if ($idRol <= 0) {
		throw new RuntimeException('Falta el rol Cajero.');
	}

	$pdo->prepare(
		'INSERT INTO empleado (nombre, apellidos, id_rol, usuario, password_hash, email, activo)
		 VALUES (:nombre, :apellidos, :id_rol, :usuario, :password_hash, :email, 1)'
	)->execute([
		':nombre' => 'Cajero HU12',
		':apellidos' => 'Prueba',
		':id_rol' => $idRol,
		':usuario' => "hu12{$sufijo}",
		':password_hash' => password_hash($contrasena, PASSWORD_DEFAULT),
		':email' => "hu12.{$sufijo}@example.com",
	]);
	$idEmpleado = (int)$pdo->lastInsertId();

	$pdo->prepare(
		"INSERT INTO cliente (nombre, apellidos, telefono, activo)
		 VALUES ('Cliente HU12', 'Prueba', '555-1200-3400', 1)"
	)->execute();
	$idCliente = (int)$pdo->lastInsertId();

	$pdo->prepare(
		"INSERT INTO pedido (estado, id_cliente, id_empleado, canal, fecha_hora_entrega_solicitada, tipo_entrega)
		 VALUES ('Entregado', :id_cliente, :id_empleado, 'Mostrador', NOW(), 'Domicilio')"
	)->execute([':id_cliente' => $idCliente, ':id_empleado' => $idEmpleado]);
	$idPedido = (int)$pdo->lastInsertId();

	$pdo->prepare(
		'INSERT INTO venta (monto_total, id_cliente, id_empleado)
		 VALUES (100, :id_cliente, :id_empleado)'
	)->execute([':id_cliente' => $idCliente, ':id_empleado' => $idEmpleado]);
	$idVenta = (int)$pdo->lastInsertId();

	[$codigoLogin, $respuestaLogin, $crudoLogin] = peticionJsonHu12(
		$baseUrl . '/modules/1_auth/api/login.php',
		['correo' => "hu12.{$sufijo}@example.com", 'contrasena' => $contrasena],
		$cookies
	);
	if ($codigoLogin !== 200 || empty($respuestaLogin['exito'])) {
		throw new RuntimeException("No inició sesión el cajero: {$crudoLogin}");
	}

	$urlCaja = $baseUrl . '/modules/6_cash/api/close_cash_register.php';
	$urlReporte = $baseUrl . '/modules/6_cash/api/export_cash_report.php';

	echo "[PRUEBA 1] La vista de cierre de caja está disponible para el cajero...\n";
	[$codigoVista, $htmlVista] = peticionGetHu12($baseUrl . '/?ruta=/cierre-caja', $cookies);
	if ($codigoVista === 200 && str_contains($htmlVista, 'Apertura y cierre de caja')) {
		$exitos++;
		echo "  -> ÉXITO\n";
	} else {
		echo "  -> FALLO (HTTP {$codigoVista})\n";
	}

	echo "[PRUEBA 2] Sin turno abierto el resumen indica caja cerrada...\n";
	[$codigoResumenInicial, $respuestaResumenInicial] = peticionJsonHu12(
		$urlCaja,
		['accion' => 'resumen'],
		$cookies
	);
	if (
		$codigoResumenInicial === 200
		&& ($respuestaResumenInicial['caja']['abierta'] ?? null) === false
	) {
		$exitos++;
		echo "  -> ÉXITO\n";
	} else {
		echo "  -> FALLO (HTTP {$codigoResumenInicial})\n";
	}

	echo "[PRUEBA 3] Abre el turno con el monto inicial...\n";
	[$codigoAbrir, $respuestaAbrir] = peticionJsonHu12(
		$urlCaja,
		['accion' => 'abrir', 'monto_inicial' => 500],
		$cookies
	);
	$cajaAbierta = $respuestaAbrir['caja']['corte'] ?? [];
	$idCorte = (int)($cajaAbierta['id_corte'] ?? 0);
	if (
		$codigoAbrir === 200
		&& ($respuestaAbrir['caja']['abierta'] ?? null) === true
		&& abs((float)($cajaAbierta['monto_inicial'] ?? 0) - 500) < 0.01
		&& abs((float)($cajaAbierta['monto_esperado'] ?? 0) - 500) < 0.01
		&& $idCorte > 0
	) {
		$exitos++;
		echo "  -> ÉXITO (corte {$idCorte})\n";
	} else {
		echo "  -> FALLO (HTTP {$codigoAbrir})\n";
	}

	echo "[PRUEBA 4] No permite abrir un segundo turno simultáneo...\n";
	[$codigoDobleApertura] = peticionJsonHu12(
		$urlCaja,
		['accion' => 'abrir', 'monto_inicial' => 100],
		$cookies
	);
	if ($codigoDobleApertura === 409) {
		$exitos++;
		echo "  -> ÉXITO\n";
	} else {
		echo "  -> FALLO (HTTP {$codigoDobleApertura})\n";
	}

	echo "[PRUEBA 5] Suma ventas de mostrador y cobros de repartidores en efectivo...\n";
	$pdo->prepare(
		"INSERT INTO pago (fecha_pago, metodo_pago, monto, id_venta, id_pedido)
		 VALUES (NOW(), 'Efectivo', 100, :id_venta, NULL)"
	)->execute([':id_venta' => $idVenta]);
	$pdo->prepare(
		"INSERT INTO pago (fecha_pago, metodo_pago, monto, id_venta, id_pedido)
		 VALUES (NOW(), 'Efectivo', 40, NULL, :id_pedido)"
	)->execute([':id_pedido' => $idPedido]);
	$pdo->prepare(
		"INSERT INTO pago (fecha_pago, metodo_pago, monto, id_venta, id_pedido)
		 VALUES (NOW(), 'Tarjeta de débito', 50, :id_venta, NULL)"
	)->execute([':id_venta' => $idVenta]);

	[$codigoResumen, $respuestaResumen] = peticionJsonHu12(
		$urlCaja,
		['accion' => 'resumen'],
		$cookies
	);
	$corteResumen = $respuestaResumen['caja']['corte'] ?? [];
	if (
		$codigoResumen === 200
		&& abs((float)($corteResumen['ventas_mostrador'] ?? 0) - 100) < 0.01
		&& abs((float)($corteResumen['cobros_repartidor'] ?? 0) - 40) < 0.01
		&& abs((float)($corteResumen['total_ventas'] ?? 0) - 140) < 0.01
		&& abs((float)($corteResumen['monto_esperado'] ?? 0) - 640) < 0.01
	) {
		$exitos++;
		echo "  -> ÉXITO (mostrador: {$corteResumen['ventas_mostrador']}, repartidores: {$corteResumen['cobros_repartidor']}, esperado: {$corteResumen['monto_esperado']})\n";
	} else {
		echo "  -> FALLO (HTTP {$codigoResumen})\n";
	}

	echo "[PRUEBA 6] Un descuadre sin justificación no permite cerrar...\n";
	[$codigoSinJustificacion, $respuestaSinJustificacion] = peticionJsonHu12(
		$urlCaja,
		['accion' => 'cerrar', 'efectivo_contado' => 630],
		$cookies
	);
	$corteAbiertoTrasIntento = consultarCorteHu12($pdo, $idCorte);
	if (
		$codigoSinJustificacion === 422
		&& empty($respuestaSinJustificacion['exito'])
		&& $corteAbiertoTrasIntento !== false
		&& $corteAbiertoTrasIntento['estado'] === 'Abierta'
		&& $corteAbiertoTrasIntento['fecha_cierre'] === null
		&& $corteAbiertoTrasIntento['justificacion'] === null
	) {
		$exitos++;
		echo "  -> ÉXITO ({$respuestaSinJustificacion['mensaje']})\n";
	} else {
		echo "  -> FALLO (HTTP {$codigoSinJustificacion})\n";
	}

	echo "[PRUEBA 7] Con justificación cierra y guarda el faltante...\n";
	$justificacion = 'Faltante por cambio entregado de mas.';
	[$codigoCierre, $respuestaCierre] = peticionJsonHu12(
		$urlCaja,
		['accion' => 'cerrar', 'efectivo_contado' => 630, 'justificacion' => $justificacion],
		$cookies
	);
	$corteCerrado = consultarCorteHu12($pdo, $idCorte);
	if (
		$codigoCierre === 200
		&& ($respuestaCierre['caja']['abierta'] ?? null) === false
		&& $corteCerrado !== false
		&& $corteCerrado['estado'] === 'Cerrada'
		&& abs((float)$corteCerrado['diferencia'] + 10) < 0.01
		&& $corteCerrado['justificacion'] === $justificacion
		&& $corteCerrado['fecha_cierre'] !== null
	) {
		$exitos++;
		echo "  -> ÉXITO (diferencia: {$corteCerrado['diferencia']})\n";
	} else {
		echo "  -> FALLO (HTTP {$codigoCierre})\n";
	}

	echo "[PRUEBA 8] Exporta el reporte de cierre en PDF...\n";
	[$codigoReporte, $pdf, $tipoContenido, $cabecerasReporte] = peticionGetHu12(
		$urlReporte . '?id_corte=' . $idCorte,
		$cookies
	);
	$tieneDescarga = false;
	foreach ($cabecerasReporte as $cabecera) {
		if (
			stripos($cabecera, 'Content-Disposition: attachment') === 0
			&& str_contains($cabecera, "reporte-cierre-caja-{$idCorte}.pdf")
		) {
			$tieneDescarga = true;
			break;
		}
	}
	if (
		$codigoReporte === 200
		&& str_contains($tipoContenido, 'application/pdf')
		&& str_starts_with($pdf, '%PDF-1.4')
		&& str_ends_with(trim($pdf), '%%EOF')
		&& str_contains($pdf, 'Reporte de cierre de caja')
		&& str_contains($pdf, 'Efectivo contado')
		&& str_contains($pdf, '$630.00')
		&& str_contains($pdf, $justificacion)
		&& $tieneDescarga
	) {
		$exitos++;
		echo "  -> ÉXITO (" . strlen($pdf) . " bytes)\n";
	} else {
		echo "  -> FALLO (HTTP {$codigoReporte}, tipo: {$tipoContenido})\n";
	}

	echo "[PRUEBA 9] No exporta un turno que sigue abierto...\n";
	// Espera para que los pagos anteriores queden fuera del nuevo turno.
	sleep(1);
	[$codigoNuevaApertura, $respuestaNuevaApertura] = peticionJsonHu12(
		$urlCaja,
		['accion' => 'abrir', 'monto_inicial' => 100],
		$cookies
	);
	$idCorteAbierto = (int)($respuestaNuevaApertura['caja']['corte']['id_corte'] ?? 0);
	[$codigoReporteAbierto, $cuerpoReporteAbierto] = peticionGetHu12(
		$urlReporte . '?id_corte=' . $idCorteAbierto,
		$cookies
	);
	if (
		$codigoNuevaApertura === 200
		&& $idCorteAbierto > 0
		&& $codigoReporteAbierto === 404
		&& str_contains($cuerpoReporteAbierto, 'No se encontró')
	) {
		$exitos++;
		echo "  -> ÉXITO\n";
	} else {
		echo "  -> FALLO (apertura: {$codigoNuevaApertura}, reporte: {$codigoReporteAbierto})\n";
	}

	echo "[PRUEBA 10] Un descuadre cerrado sin justificación no se exporta...\n";
	$pdo->prepare(
		"INSERT INTO corte_caja
			(id_empleado, fecha_apertura, monto_inicial, fecha_cierre, efectivo_contado,
			 ventas_mostrador, cobros_repartidor, monto_esperado, diferencia, justificacion, estado)
		 VALUES
			(:id_empleado, NOW() - INTERVAL 2 HOUR, 100, NOW() - INTERVAL 1 HOUR, 90,
			 0, 0, 100, -10, NULL, 'Cerrada')"
	)->execute([':id_empleado' => $idEmpleado]);
	$idCorteSinJustificacion = (int)$pdo->lastInsertId();
	[$codigoReporteSinJustificacion, $cuerpoReporteSinJustificacion] = peticionGetHu12(
		$urlReporte . '?id_corte=' . $idCorteSinJustificacion,
		$cookies
	);
	if (
		$codigoReporteSinJustificacion === 422
		&& str_contains($cuerpoReporteSinJustificacion, 'justificación')
	) {
		$exitos++;
		echo "  -> ÉXITO\n";
	} else {
		echo "  -> FALLO (HTTP {$codigoReporteSinJustificacion})\n";
	}

	echo "[PRUEBA 11] Una caja cuadrada cierra y exporta sin justificación...\n";
	[$codigoCierreCuadrado, $respuestaCierreCuadrado] = peticionJsonHu12(
		$urlCaja,
		['accion' => 'cerrar', 'efectivo_contado' => 100],
		$cookies
	);
	$corteCuadrado = consultarCorteHu12($pdo, $idCorteAbierto);
	[$codigoReporteCuadrado, $pdfCuadrado] = peticionGetHu12(
		$urlReporte . '?id_corte=' . $idCorteAbierto,
		$cookies
	);
	if (
		$codigoCierreCuadrado === 200
		&& $corteCuadrado !== false
		&& abs((float)$corteCuadrado['diferencia']) < 0.01
		&& $corteCuadrado['justificacion'] === null
		&& $codigoReporteCuadrado === 200
		&& str_contains($pdfCuadrado, 'Caja cuadrada')
		&& str_contains($pdfCuadrado, 'Sin observaciones registradas.')
	) {
		$exitos++;
		echo "  -> ÉXITO\n";
	} else {
		echo "  -> FALLO (cierre: {$codigoCierreCuadrado}, reporte: {$codigoReporteCuadrado})\n";
	}
} catch (Throwable $error) {
	echo "\nERROR GENERAL: {$error->getMessage()}\n";
} finally {
	if ($idEmpleado !== null) {
		$pdo->prepare('DELETE FROM corte_caja WHERE id_empleado = :id_empleado')
			->execute([':id_empleado' => $idEmpleado]);
	}
	if ($idPedido !== null) {
		$pdo->prepare('DELETE FROM pago WHERE id_pedido = :id_pedido')
			->execute([':id_pedido' => $idPedido]);
		$pdo->prepare('DELETE FROM detalle_pedido WHERE id_pedido = :id_pedido')
			->execute([':id_pedido' => $idPedido]);
		$pdo->prepare('DELETE FROM pedido WHERE id_pedido = :id_pedido')
			->execute([':id_pedido' => $idPedido]);
	}
	if ($idVenta !== null) {
		$pdo->prepare('DELETE FROM pago WHERE id_venta = :id_venta')
			->execute([':id_venta' => $idVenta]);
		$pdo->prepare('DELETE FROM detalle_venta WHERE id_venta = :id_venta')
			->execute([':id_venta' => $idVenta]);
		$pdo->prepare('DELETE FROM venta WHERE id_venta = :id_venta')
			->execute([':id_venta' => $idVenta]);
	}
	if ($idCliente !== null) {
		$pdo->prepare('DELETE FROM cliente WHERE id_cliente = :id_cliente')
			->execute([':id_cliente' => $idCliente]);
	}
	if ($idEmpleado !== null) {
		$pdo->prepare('DELETE FROM empleado WHERE id_empleado = :id_empleado')
			->execute([':id_empleado' => $idEmpleado]);
	}
	if (file_exists($cookies)) {
		unlink($cookies);
	}
}

echo "\nRESULTADO HU12: {$exitos}/{$totalPruebas} pruebas exitosas\n";
exit($exitos === $totalPruebas ? 0 : 1);
