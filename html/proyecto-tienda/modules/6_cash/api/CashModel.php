<?php
/** Modelo transaccional de cobro de pedidos (HU9). */

require_once __DIR__ . '/../../../core/Database.php';

class EfectivoInsuficienteException extends RuntimeException
{
	public float $total;
	public float $efectivoRecibido;

	public function __construct(float $total, float $efectivoRecibido)
	{
		$this->total = $total;
		$this->efectivoRecibido = $efectivoRecibido;
		parent::__construct('El efectivo recibido es insuficiente.');
	}
}

class PedidoYaCobradoException extends RuntimeException
{
}

/** Ya existe un turno de caja abierto para el empleado. */
class CorteCajaAbiertoException extends RuntimeException
{
}

/** No existe un turno de caja abierto para el empleado. */
class CorteCajaNoAbiertoException extends RuntimeException
{
}

/** El monto inicial o el efectivo contado no es válido. */
class MontoCajaInvalidoException extends InvalidArgumentException
{
}

/** El descuadre de caja requiere una justificación obligatoria. */
class JustificacionDescuadreException extends InvalidArgumentException
{
}

class CashModel
{
	private PDO $conexionBaseDatos;

	public function __construct()
	{
		$this->conexionBaseDatos = Database::obtenerInstancia()->obtenerConexion();
	}

	/** @return array<string, mixed>|null */
	public function obtenerPedidoParaCobro(int $idPedido): ?array
	{
		$sentencia = $this->conexionBaseDatos->prepare(
			"SELECT p.id_pedido,
					p.estado,
					p.canal,
					p.tipo_entrega,
					p.fecha_pedido,
					p.fecha_hora_entrega_solicitada,
					c.nombre AS nombre_cliente,
					c.apellidos AS apellidos_cliente,
					c.telefono,
					d.calle,
					d.colonia,
					d.municipio,
					COALESCE((SELECT SUM(dp.cantidad * dp.precio_unitario)
								FROM detalle_pedido dp WHERE dp.id_pedido = p.id_pedido), 0) AS total,
					EXISTS(SELECT 1 FROM pago pa WHERE pa.id_pedido = p.id_pedido) AS pagado
			   FROM pedido p
			   INNER JOIN cliente c ON c.id_cliente = p.id_cliente
			   LEFT JOIN direccion d ON d.id_direccion = p.id_direccion
			  WHERE p.id_pedido = :id_pedido
			  LIMIT 1"
		);
		$sentencia->execute([':id_pedido' => $idPedido]);
		$pedido = $sentencia->fetch(PDO::FETCH_ASSOC);
		if ($pedido === false) {
			return null;
		}

		$pedido['detalles'] = $this->obtenerDetallesPedido($idPedido);
		$pedido['total'] = (float)$pedido['total'];
		$pedido['pagado'] = (bool)$pedido['pagado'];
		return $pedido;
	}

	/** Registra venta, partidas y pago como una sola operación atómica. */
	public function cobrarPedido(int $idPedido, int $idEmpleado, float $efectivoRecibido): array
	{
		$this->conexionBaseDatos->beginTransaction();

		try {
			$sentenciaPedido = $this->conexionBaseDatos->prepare(
				'SELECT id_pedido, id_cliente, estado
				   FROM pedido
				  WHERE id_pedido = :id_pedido
				  FOR UPDATE'
			);
			$sentenciaPedido->execute([':id_pedido' => $idPedido]);
			$pedido = $sentenciaPedido->fetch(PDO::FETCH_ASSOC);
			if ($pedido === false) {
				throw new InvalidArgumentException('El pedido no existe.');
			}
			if (!in_array($pedido['estado'], ['Pendiente', 'En Proceso'], true)) {
				throw new InvalidArgumentException('El pedido no está disponible para cobro.');
			}

			$sentenciaPagoExistente = $this->conexionBaseDatos->prepare(
				'SELECT id_pago FROM pago WHERE id_pedido = :id_pedido LIMIT 1 FOR UPDATE'
			);
			$sentenciaPagoExistente->execute([':id_pedido' => $idPedido]);
			if ($sentenciaPagoExistente->fetchColumn()) {
				throw new PedidoYaCobradoException('El pedido ya tiene un pago registrado y no se puede volver a cobrar.');
			}

			$detalles = $this->obtenerDetallesPedido($idPedido);
			if ($detalles === []) {
				throw new InvalidArgumentException('El pedido no contiene productos para cobrar.');
			}

			$total = round(array_reduce(
				$detalles,
				static fn(float $acumulado, array $detalle): float => $acumulado + ((float)$detalle['cantidad'] * (float)$detalle['precio_unitario']),
				0.0
			), 2);
			$efectivoRecibido = round($efectivoRecibido, 2);
			if ($efectivoRecibido < $total) {
				throw new EfectivoInsuficienteException($total, $efectivoRecibido);
			}

			$sentenciaVenta = $this->conexionBaseDatos->prepare(
				'INSERT INTO venta (monto_total, id_cliente, id_empleado)
				 VALUES (:monto_total, :id_cliente, :id_empleado)'
			);
			$sentenciaVenta->execute([
				':monto_total' => number_format($total, 2, '.', ''),
				':id_cliente' => (int)$pedido['id_cliente'],
				':id_empleado' => $idEmpleado,
			]);
			$idVenta = (int)$this->conexionBaseDatos->lastInsertId();

			$sentenciaDetalleVenta = $this->conexionBaseDatos->prepare(
				'INSERT INTO detalle_venta (id_venta, id_producto, cantidad, precio_unitario)
				 VALUES (:id_venta, :id_producto, :cantidad, :precio_unitario)'
			);
			foreach ($detalles as $detalle) {
				$sentenciaDetalleVenta->execute([
					':id_venta' => $idVenta,
					':id_producto' => (int)$detalle['id_producto'],
					':cantidad' => $detalle['cantidad'],
					':precio_unitario' => $detalle['precio_unitario'],
				]);
			}

			$sentenciaPago = $this->conexionBaseDatos->prepare(
				"INSERT INTO pago (metodo_pago, monto, id_venta, id_pedido)
				 VALUES ('Efectivo', :monto, :id_venta, :id_pedido)"
			);
			$sentenciaPago->execute([
				':monto' => number_format($total, 2, '.', ''),
				':id_venta' => $idVenta,
				':id_pedido' => $idPedido,
			]);

			$sentenciaActualizarPedido = $this->conexionBaseDatos->prepare(
				"UPDATE pedido
					SET estado = 'En Proceso',
						fecha_aceptacion = COALESCE(fecha_aceptacion, NOW()),
						id_empleado_atiende = COALESCE(id_empleado_atiende, :id_empleado)
				  WHERE id_pedido = :id_pedido"
			);
			$sentenciaActualizarPedido->execute([
				':id_empleado' => $idEmpleado,
				':id_pedido' => $idPedido,
			]);

			$sentenciaFechaVenta = $this->conexionBaseDatos->prepare(
				'SELECT fecha_venta FROM venta WHERE id_venta = :id_venta'
			);
			$sentenciaFechaVenta->execute([':id_venta' => $idVenta]);
			$fechaVenta = $sentenciaFechaVenta->fetchColumn();
			$this->conexionBaseDatos->commit();

			return [
				'id_venta' => $idVenta,
				'id_pedido' => $idPedido,
				'total' => $total,
				'efectivo_recibido' => $efectivoRecibido,
				'cambio' => round($efectivoRecibido - $total, 2),
				'fecha_venta' => $fechaVenta,
				'detalles' => $detalles,
			];
		} catch (Throwable $error) {
			if ($this->conexionBaseDatos->inTransaction()) {
				$this->conexionBaseDatos->rollBack();
			}
			throw $error;
		}
	}

	/**
	 * Devuelve el turno de caja abierto del empleado, si existe.
	 *
	 * @return array<string, mixed>|null
	 */
	public function obtenerCorteAbierto(int $idEmpleado): ?array
	{
		$sentencia = $this->conexionBaseDatos->prepare(
			"SELECT id_corte, id_empleado, fecha_apertura, monto_inicial, fecha_cierre,
					efectivo_contado, ventas_mostrador, cobros_repartidor, monto_esperado,
					diferencia, justificacion, estado
			   FROM corte_caja
			  WHERE id_empleado = :id_empleado
				AND estado = 'Abierta'
			  ORDER BY id_corte DESC
			  LIMIT 1"
		);
		$sentencia->execute([':id_empleado' => $idEmpleado]);
		$corte = $sentencia->fetch(PDO::FETCH_ASSOC);
		return $corte === false ? null : $this->normalizarCorte($corte);
	}

	/**
	 * Devuelve un turno cerrado del empleado; si no se indica folio, el más reciente.
	 *
	 * @return array<string, mixed>|null
	 */
	public function obtenerCorteCerrado(int $idEmpleado, ?int $idCorte = null): ?array
	{
		$sql = "SELECT cc.id_corte, cc.id_empleado, cc.fecha_apertura, cc.monto_inicial,
					   cc.fecha_cierre, cc.efectivo_contado, cc.ventas_mostrador,
					   cc.cobros_repartidor, cc.monto_esperado, cc.diferencia,
					   cc.justificacion, cc.estado,
					   CONCAT(e.nombre, ' ', e.apellidos) AS cajero
				  FROM corte_caja cc
				  INNER JOIN empleado e ON e.id_empleado = cc.id_empleado
				 WHERE cc.id_empleado = :id_empleado
				   AND cc.estado = 'Cerrada'";
		$parametros = [':id_empleado' => $idEmpleado];

		if ($idCorte !== null && $idCorte > 0) {
			$sql .= ' AND cc.id_corte = :id_corte';
			$parametros[':id_corte'] = $idCorte;
		}

		$sql .= ' ORDER BY cc.id_corte DESC LIMIT 1';
		$sentencia = $this->conexionBaseDatos->prepare($sql);
		$sentencia->execute($parametros);
		$corte = $sentencia->fetch(PDO::FETCH_ASSOC);
		if ($corte === false) {
			return null;
		}

		$corte = $this->normalizarCorte($corte);
		$corte['total_ventas'] = round($corte['ventas_mostrador'] + $corte['cobros_repartidor'], 2);
		return $corte;
	}

	/**
	 * Abre un turno de caja con el monto inicial indicado.
	 *
	 * @return array{abierta: bool, corte: array<string, mixed>|null}
	 */
	public function abrirCorte(int $idEmpleado, float $montoInicial): array
	{
		if ($idEmpleado <= 0) {
			throw new MontoCajaInvalidoException('El empleado de caja no es válido.');
		}
		$montoInicial = round($montoInicial, 2);
		if (!is_finite($montoInicial) || $montoInicial < 0) {
			throw new MontoCajaInvalidoException('El monto inicial debe ser un número mayor o igual a cero.');
		}

		$this->conexionBaseDatos->beginTransaction();

		try {
			$sentenciaAbierto = $this->conexionBaseDatos->prepare(
				"SELECT id_corte
				   FROM corte_caja
				  WHERE id_empleado = :id_empleado
					AND estado = 'Abierta'
				  FOR UPDATE"
			);
			$sentenciaAbierto->execute([':id_empleado' => $idEmpleado]);
			if ($sentenciaAbierto->fetchColumn() !== false) {
				throw new CorteCajaAbiertoException('Ya tienes un turno de caja abierto. Ciérralo antes de abrir otro.');
			}

			$sentenciaInsertar = $this->conexionBaseDatos->prepare(
				"INSERT INTO corte_caja (id_empleado, monto_inicial, estado)
				 VALUES (:id_empleado, :monto_inicial, 'Abierta')"
			);
			$sentenciaInsertar->execute([
				':id_empleado' => $idEmpleado,
				':monto_inicial' => number_format($montoInicial, 2, '.', ''),
			]);

			$this->conexionBaseDatos->commit();
		} catch (Throwable $error) {
			if ($this->conexionBaseDatos->inTransaction()) {
				$this->conexionBaseDatos->rollBack();
			}
			throw $error;
		}

		return $this->obtenerResumenCorte($idEmpleado);
	}

	/**
	 * Calcula el resumen del turno abierto: ventas en efectivo de mostrador,
	 * cobros de repartidores y monto esperado en caja.
	 *
	 * @return array{abierta: bool, corte: array<string, mixed>|null}
	 */
	public function obtenerResumenCorte(int $idEmpleado): array
	{
		$corte = $this->obtenerCorteAbierto($idEmpleado);
		if ($corte === null) {
			return ['abierta' => false, 'corte' => null];
		}
		return ['abierta' => true, 'corte' => $this->calcularResumenCorte($corte)];
	}

	/**
	 * Cierra el turno abierto con el efectivo contado y devuelve el resumen final.
	 *
	 * @return array{abierta: bool, corte: array<string, mixed>}
	 */
	public function cerrarCorte(int $idEmpleado, float $efectivoContado, ?string $justificacion = null): array
	{
		$efectivoContado = round($efectivoContado, 2);
		if (!is_finite($efectivoContado) || $efectivoContado < 0) {
			throw new MontoCajaInvalidoException('El efectivo contado debe ser un número mayor o igual a cero.');
		}
		$justificacion = $justificacion !== null ? trim($justificacion) : null;
		if ($justificacion === '') {
			$justificacion = null;
		}

		$this->conexionBaseDatos->beginTransaction();

		try {
			$sentenciaCorte = $this->conexionBaseDatos->prepare(
				"SELECT id_corte, id_empleado, fecha_apertura, monto_inicial, fecha_cierre,
						efectivo_contado, ventas_mostrador, cobros_repartidor, monto_esperado,
						diferencia, justificacion, estado
				   FROM corte_caja
				  WHERE id_empleado = :id_empleado
					AND estado = 'Abierta'
				  ORDER BY id_corte DESC
				  LIMIT 1
				  FOR UPDATE"
			);
			$sentenciaCorte->execute([':id_empleado' => $idEmpleado]);
			$filaCorte = $sentenciaCorte->fetch(PDO::FETCH_ASSOC);
			if ($filaCorte === false) {
				throw new CorteCajaNoAbiertoException('No tienes un turno de caja abierto.');
			}

			$corte = $this->calcularResumenCorte($this->normalizarCorte($filaCorte));
			$diferencia = round($efectivoContado - $corte['monto_esperado'], 2);
			if (abs($diferencia) >= 0.005 && $justificacion === null) {
				throw new JustificacionDescuadreException('Ingresa una justificación para el descuadre de caja.');
			}

			$sentenciaActualizar = $this->conexionBaseDatos->prepare(
				"UPDATE corte_caja
					SET fecha_cierre = NOW(),
						efectivo_contado = :efectivo_contado,
						ventas_mostrador = :ventas_mostrador,
						cobros_repartidor = :cobros_repartidor,
						monto_esperado = :monto_esperado,
						diferencia = :diferencia,
						justificacion = :justificacion,
						estado = 'Cerrada'
				  WHERE id_corte = :id_corte"
			);
			$sentenciaActualizar->execute([
				':efectivo_contado' => number_format($efectivoContado, 2, '.', ''),
				':ventas_mostrador' => number_format($corte['ventas_mostrador'], 2, '.', ''),
				':cobros_repartidor' => number_format($corte['cobros_repartidor'], 2, '.', ''),
				':monto_esperado' => number_format($corte['monto_esperado'], 2, '.', ''),
				':diferencia' => number_format($diferencia, 2, '.', ''),
				':justificacion' => $justificacion,
				':id_corte' => $corte['id_corte'],
			]);

			$sentenciaCerrado = $this->conexionBaseDatos->prepare(
				"SELECT id_corte, id_empleado, fecha_apertura, monto_inicial, fecha_cierre,
						efectivo_contado, ventas_mostrador, cobros_repartidor, monto_esperado,
						diferencia, justificacion, estado
				   FROM corte_caja
				  WHERE id_corte = :id_corte"
			);
			$sentenciaCerrado->execute([':id_corte' => $corte['id_corte']]);
			$corteCerrado = $this->normalizarCorte($sentenciaCerrado->fetch(PDO::FETCH_ASSOC));

			$this->conexionBaseDatos->commit();
			return ['abierta' => false, 'corte' => $corteCerrado];
		} catch (Throwable $error) {
			if ($this->conexionBaseDatos->inTransaction()) {
				$this->conexionBaseDatos->rollBack();
			}
			throw $error;
		}
	}

	/**
	 * Suma los pagos en efectivo del turno y calcula el monto esperado.
	 *
	 * @param array<string, mixed> $corte Corte normalizado.
	 * @return array<string, mixed>
	 */
	private function calcularResumenCorte(array $corte): array
	{
		$sentencia = $this->conexionBaseDatos->prepare(
			"SELECT COALESCE(SUM(CASE WHEN pa.id_venta IS NOT NULL THEN pa.monto ELSE 0 END), 0) AS ventas_mostrador,
					COALESCE(SUM(CASE WHEN pa.id_venta IS NULL AND pa.id_pedido IS NOT NULL THEN pa.monto ELSE 0 END), 0) AS cobros_repartidor
			   FROM pago pa
			  WHERE pa.metodo_pago = 'Efectivo'
				AND pa.fecha_pago >= :fecha_apertura
				AND pa.fecha_pago <= NOW()"
		);
		$sentencia->execute([':fecha_apertura' => $corte['fecha_apertura']]);
		$totales = $sentencia->fetch(PDO::FETCH_ASSOC) ?: [];

		$ventasMostrador = round((float)($totales['ventas_mostrador'] ?? 0), 2);
		$cobrosRepartidor = round((float)($totales['cobros_repartidor'] ?? 0), 2);
		$totalVentas = round($ventasMostrador + $cobrosRepartidor, 2);

		$corte['ventas_mostrador'] = $ventasMostrador;
		$corte['cobros_repartidor'] = $cobrosRepartidor;
		$corte['total_ventas'] = $totalVentas;
		$corte['monto_esperado'] = round((float)$corte['monto_inicial'] + $totalVentas, 2);
		return $corte;
	}

	/**
	 * Convierte los campos numéricos de un corte a float.
	 *
	 * @param array<string, mixed> $corte
	 * @return array<string, mixed>
	 */
	private function normalizarCorte(array $corte): array
	{
		$corte['id_corte'] = (int)$corte['id_corte'];
		$corte['id_empleado'] = (int)$corte['id_empleado'];
		foreach (['monto_inicial', 'efectivo_contado', 'ventas_mostrador', 'cobros_repartidor', 'monto_esperado', 'diferencia'] as $campo) {
			$corte[$campo] = $corte[$campo] === null ? null : round((float)$corte[$campo], 2);
		}
		return $corte;
	}

	/** @return array<int, array<string, mixed>> */
	private function obtenerDetallesPedido(int $idPedido): array
	{
		$sentencia = $this->conexionBaseDatos->prepare(
			'SELECT dp.id_producto, pr.nombre, pr.unidad, dp.cantidad, dp.precio_unitario,
					(dp.cantidad * dp.precio_unitario) AS subtotal
			   FROM detalle_pedido dp
			   INNER JOIN producto pr ON pr.id_producto = dp.id_producto
			  WHERE dp.id_pedido = :id_pedido
			  ORDER BY dp.detalle_pedido'
		);
		$sentencia->execute([':id_pedido' => $idPedido]);
		return $sentencia->fetchAll(PDO::FETCH_ASSOC);
	}
}
