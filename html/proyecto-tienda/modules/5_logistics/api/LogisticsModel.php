<?php
/** Consultas y confirmación de entregas asignadas (HU10). */

require_once __DIR__ . '/../../../core/Database.php';

/** La entrega no existe, no pertenece al repartidor o ya fue confirmada. */
class EntregaNoDisponibleException extends RuntimeException
{
}

/** El monto cobrado no cumple las reglas del cobro de una entrega. */
class CobroEntregaInvalidoException extends InvalidArgumentException
{
}

class LogisticsModel
{
	/** Motivos válidos para reportar una entrega no realizada. */
	public const MOTIVOS_NO_ENTREGA = [
		'Cliente ausente',
		'Dirección incorrecta',
		'Cliente rechazó el pedido',
		'Zona de difícil acceso',
	];

	private PDO $conexionBaseDatos;

	public function __construct()
	{
		$this->conexionBaseDatos = Database::obtenerInstancia()->obtenerConexion();
	}

	/** @return array<int, array<string, mixed>> */
	public function obtenerEntregasAsignadas(int $idRepartidor): array
	{
		$sentencia = $this->conexionBaseDatos->prepare(
			"SELECT p.id_pedido,
					p.estado,
					p.fecha_hora_entrega_solicitada,
					c.nombre AS nombre_cliente,
					c.apellidos AS apellidos_cliente,
					c.telefono,
					d.calle,
					d.colonia,
					d.municipio,
					d.codigo_postal,
					d.referencia,
					geo.latitud,
					geo.longitud,
					COALESCE((SELECT SUM(dp.cantidad * dp.precio_unitario)
								FROM detalle_pedido dp WHERE dp.id_pedido = p.id_pedido), 0) AS total_pedido,
					COALESCE((SELECT SUM(pa.monto) FROM pago pa WHERE pa.id_pedido = p.id_pedido), 0) AS total_pagado
			   FROM pedido p
			   INNER JOIN cliente c ON c.id_cliente = p.id_cliente
			   INNER JOIN direccion d ON d.id_direccion = p.id_direccion
			   LEFT JOIN direccion_geolocalizacion geo ON geo.id_direccion = d.id_direccion
			  WHERE p.id_repartidor = :id_repartidor
				AND p.tipo_entrega = 'Domicilio'
				AND p.estado IN ('Pendiente', 'En Proceso', 'En Ruta')
			  ORDER BY p.fecha_hora_entrega_solicitada IS NULL,
						p.fecha_hora_entrega_solicitada ASC,
						p.id_pedido ASC"
		);
		$sentencia->execute([':id_repartidor' => $idRepartidor]);
		$entregas = $sentencia->fetchAll(PDO::FETCH_ASSOC);
		if ($entregas === []) {
			return [];
		}

		$idsPedidos = array_map(static fn(array $pedido): int => (int)$pedido['id_pedido'], $entregas);
		$marcadores = implode(',', array_fill(0, count($idsPedidos), '?'));
		$sentenciaDetalles = $this->conexionBaseDatos->prepare(
			"SELECT dp.id_pedido, dp.id_producto, pr.nombre AS producto, pr.unidad,
					dp.cantidad, dp.precio_unitario,
					(dp.cantidad * dp.precio_unitario) AS subtotal
			   FROM detalle_pedido dp
			   INNER JOIN producto pr ON pr.id_producto = dp.id_producto
			  WHERE dp.id_pedido IN ({$marcadores})
			  ORDER BY dp.id_pedido, pr.nombre"
		);
		$sentenciaDetalles->execute($idsPedidos);

		$detallesPorPedido = [];
		foreach ($sentenciaDetalles->fetchAll(PDO::FETCH_ASSOC) as $detalle) {
			$detallesPorPedido[(int)$detalle['id_pedido']][] = $detalle;
		}

		foreach ($entregas as &$entrega) {
			$entrega['detalles'] = $detallesPorPedido[(int)$entrega['id_pedido']] ?? [];
			$entrega['total_pedido'] = (float)$entrega['total_pedido'];
			$entrega['total_pagado'] = (float)$entrega['total_pagado'];
			$entrega['monto_cobrar'] = max(0, round($entrega['total_pedido'] - $entrega['total_pagado'], 2));
		}
		unset($entrega);

		return $entregas;
	}

	public function confirmarEntrega(int $idPedido, int $idRepartidor): bool
	{
		$sentencia = $this->conexionBaseDatos->prepare(
			"UPDATE pedido
				SET estado = 'Entregado', fecha_entrega = NOW()
			  WHERE id_pedido = :id_pedido
				AND id_repartidor = :id_repartidor
				AND tipo_entrega = 'Domicilio'
				AND estado IN ('Pendiente', 'En Proceso', 'En Ruta')"
		);
		$sentencia->execute([
			':id_pedido' => $idPedido,
			':id_repartidor' => $idRepartidor,
		]);
		return $sentencia->rowCount() === 1;
	}

	/**
	 * Confirma la entrega y registra el cobro en efectivo en una sola transacción.
	 * El pago se guarda con la fecha del día para que se acumule al corte de caja.
	 *
	 * @return array{id_pedido:int, fecha_entrega:string, monto_cobrado:float, monto_pendiente:float}
	 */
	public function confirmarEntregaYCobro(int $idPedido, int $idRepartidor, float $montoCobrado): array
	{
		$montoCobrado = round($montoCobrado, 2);
		if ($montoCobrado < 0) {
			throw new CobroEntregaInvalidoException('El monto cobrado no es válido.');
		}

		$this->conexionBaseDatos->beginTransaction();

		try {
			$sentenciaPedido = $this->conexionBaseDatos->prepare(
				"SELECT p.id_pedido,
						p.estado,
						p.id_repartidor,
						p.tipo_entrega,
						COALESCE((SELECT SUM(dp.cantidad * dp.precio_unitario)
									FROM detalle_pedido dp
								   WHERE dp.id_pedido = p.id_pedido), 0) AS total_pedido,
						COALESCE((SELECT SUM(pa.monto)
									FROM pago pa
								   WHERE pa.id_pedido = p.id_pedido), 0) AS total_pagado
				   FROM pedido p
				  WHERE p.id_pedido = :id_pedido
				  FOR UPDATE"
			);
			$sentenciaPedido->execute([':id_pedido' => $idPedido]);
			$pedido = $sentenciaPedido->fetch(PDO::FETCH_ASSOC);

			if (
				$pedido === false
				|| (int)$pedido['id_repartidor'] !== $idRepartidor
				|| $pedido['tipo_entrega'] !== 'Domicilio'
				|| !in_array($pedido['estado'], ['Pendiente', 'En Proceso', 'En Ruta'], true)
			) {
				throw new EntregaNoDisponibleException('La entrega no está asignada a tu ruta o ya fue confirmada.');
			}

			$totalPedido = round((float)$pedido['total_pedido'], 2);
			$totalPagado = round((float)$pedido['total_pagado'], 2);
			$montoPendiente = max(0, round($totalPedido - $totalPagado, 2));

			if ($montoCobrado > $montoPendiente) {
				throw new CobroEntregaInvalidoException(
					'El monto cobrado no puede superar el monto pendiente de $'
					. number_format($montoPendiente, 2) . '.'
				);
			}

			$sentenciaActualizar = $this->conexionBaseDatos->prepare(
				"UPDATE pedido
					SET estado = 'Entregado', fecha_entrega = NOW()
				  WHERE id_pedido = :id_pedido
					AND estado IN ('Pendiente', 'En Proceso', 'En Ruta')"
			);
			$sentenciaActualizar->execute([':id_pedido' => $idPedido]);
			if ($sentenciaActualizar->rowCount() !== 1) {
				throw new EntregaNoDisponibleException('La entrega ya fue confirmada.');
			}

			if ($montoCobrado > 0) {
				$sentenciaPago = $this->conexionBaseDatos->prepare(
					"INSERT INTO pago (fecha_pago, metodo_pago, monto, id_pedido)
					 VALUES (NOW(), 'Efectivo', :monto, :id_pedido)"
				);
				$sentenciaPago->execute([
					':monto' => number_format($montoCobrado, 2, '.', ''),
					':id_pedido' => $idPedido,
				]);
			}

			$sentenciaFecha = $this->conexionBaseDatos->prepare(
				'SELECT fecha_entrega FROM pedido WHERE id_pedido = :id_pedido'
			);
			$sentenciaFecha->execute([':id_pedido' => $idPedido]);
			$fechaEntrega = (string)$sentenciaFecha->fetchColumn();

			$this->conexionBaseDatos->commit();

			return [
				'id_pedido' => $idPedido,
				'fecha_entrega' => $fechaEntrega,
				'monto_cobrado' => $montoCobrado,
				'monto_pendiente' => max(0, round($montoPendiente - $montoCobrado, 2)),
			];
		} catch (Throwable $error) {
			if ($this->conexionBaseDatos->inTransaction()) {
				$this->conexionBaseDatos->rollBack();
			}
			throw $error;
		}
	}

	/**
	 * Marca una entrega como no realizada (pedido cancelado) con su motivo.
	 * El pedido deja de aparecer en la ruta del repartidor.
	 */
	public function marcarEntregaNoRealizada(int $idPedido, int $idRepartidor, string $motivo): bool
	{
		$sentencia = $this->conexionBaseDatos->prepare(
			"UPDATE pedido
				SET estado = 'Cancelado',
					motivo_rechazo = :motivo,
					fecha_cancelacion = NOW()
			  WHERE id_pedido = :id_pedido
				AND id_repartidor = :id_repartidor
				AND tipo_entrega = 'Domicilio'
				AND estado IN ('Pendiente', 'En Proceso', 'En Ruta')"
		);
		$sentencia->execute([
			':motivo' => $motivo,
			':id_pedido' => $idPedido,
			':id_repartidor' => $idRepartidor,
		]);
		return $sentencia->rowCount() === 1;
	}
}
