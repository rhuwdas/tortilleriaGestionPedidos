-- Migración HU12: apertura y cierre de caja.
-- Ejecutar una sola vez sobre una base de datos ya instalada.
-- Guarda el turno de cada cajero con el monto inicial, las ventas en efectivo
-- del turno, el efectivo contado y la diferencia calculada al cerrar.
--
-- Las ventas de mostrador se identifican por pago.id_venta y los cobros de
-- repartidor por pago.id_pedido sin venta asociada. Solo se consideran pagos
-- en efectivo realizados entre la apertura y el cierre del turno.

CREATE TABLE IF NOT EXISTS `corte_caja` (
  `id_corte` int NOT NULL AUTO_INCREMENT,
  `id_empleado` int NOT NULL,
  `fecha_apertura` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `monto_inicial` decimal(12,2) NOT NULL DEFAULT '0.00',
  `fecha_cierre` datetime DEFAULT NULL,
  `efectivo_contado` decimal(12,2) DEFAULT NULL,
  `ventas_mostrador` decimal(12,2) NOT NULL DEFAULT '0.00',
  `cobros_repartidor` decimal(12,2) NOT NULL DEFAULT '0.00',
  `monto_esperado` decimal(12,2) NOT NULL DEFAULT '0.00',
  `diferencia` decimal(12,2) DEFAULT NULL,
  `justificacion` text COLLATE utf8mb4_unicode_ci,
  `estado` enum('Abierta','Cerrada') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Abierta',
  PRIMARY KEY (`id_corte`),
  KEY `idx_corte_empleado_estado` (`id_empleado`,`estado`),
  CONSTRAINT `fk_corte_caja_empleado` FOREIGN KEY (`id_empleado`)
    REFERENCES `empleado` (`id_empleado`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
