<?php
/**
 * modules/7_reports/api/ReportModel.php
 *
 * Modelo de reportes y consulta global de pedidos (HU15). Solo Administrador.
 *
 * Funcionalidades:
 *  - Historial de pedidos con filtros: rango de fechas, canal (Web/Mostrador), estado.
 *  - Indicadores visuales de alerta: retraso (> 2 h) o pedido marcado como no entregado.
 *  - Totales: ventas totales, entregas realizadas, cancelaciones, alertas y monto total.
 *  - Productos más vendidos en el período filtrado.
 */

require_once __DIR__ . '/../../../core/Database.php';

class ReportModel
{
    private PDO $pdo;

    // Umbral de retraso en horas para marcar una entrega como tardía.
    private const HORAS_RETRASO = 2;

    public function __construct()
    {
        $this->pdo = Database::obtenerInstancia()->obtenerConexion();
    }

    /**
     * Devuelve el historial de pedidos filtrado.
     *
     * @param string|null $fechaInicio  'YYYY-MM-DD' o null.
     * @param string|null $fechaFin     'YYYY-MM-DD' o null.
     * @param string      $canal        '' | 'Web' | 'Mostrador'.
     * @param string      $estado       '' | 'Pendiente' | 'En Proceso' | 'En Ruta' | 'Entregado' | 'Cancelado'.
     * @return array<int, array<string, mixed>>
     */
    public function obtenerHistorial(
        ?string $fechaInicio = null,
        ?string $fechaFin    = null,
        string  $canal       = '',
        string  $estado      = ''
    ): array {
        $condiciones = [];
        $parametros  = [];

        if ($fechaInicio !== null && $fechaInicio !== '') {
            $condiciones[] = 'p.fecha_pedido >= :fecha_inicio';
            $parametros[':fecha_inicio'] = $fechaInicio . ' 00:00:00';
        }
        if ($fechaFin !== null && $fechaFin !== '') {
            $condiciones[] = 'p.fecha_pedido <= :fecha_fin';
            $parametros[':fecha_fin'] = $fechaFin . ' 23:59:59';
        }
        if ($canal !== '') {
            $condiciones[] = 'p.canal = :canal';
            $parametros[':canal'] = $canal;
        }
        if ($estado !== '') {
            $condiciones[] = 'p.estado = :estado';
            $parametros[':estado'] = $estado;
        }

        $where = $condiciones !== [] ? 'WHERE ' . implode(' AND ', $condiciones) : '';

        $sql = "SELECT
                    p.id_pedido,
                    p.fecha_pedido,
                    p.estado,
                    p.canal,
                    p.tipo_entrega,
                    p.fecha_entrega,
                    p.motivo_rechazo,
                    CONCAT(c.nombre, ' ', c.apellidos) AS cliente,
                    COALESCE(SUM(dp.cantidad * dp.precio_unitario), 0) AS total,
                    CASE
                        WHEN p.estado = 'Entregado'
                             AND p.fecha_entrega IS NOT NULL
                             AND TIMESTAMPDIFF(HOUR, p.fecha_pedido, p.fecha_entrega) > :horas_retraso
                        THEN 1
                        WHEN p.estado NOT IN ('Entregado', 'Cancelado')
                             AND TIMESTAMPDIFF(HOUR, p.fecha_pedido, NOW()) > :horas_retraso2
                        THEN 1
                        ELSE 0
                    END AS con_retraso,
                    CASE
                        WHEN p.estado = 'Cancelado'
                             AND p.motivo_rechazo IS NOT NULL
                             AND TRIM(p.motivo_rechazo) <> ''
                        THEN 1
                        ELSE 0
                    END AS no_entregado
                FROM pedido p
                INNER JOIN cliente c ON c.id_cliente = p.id_cliente
                LEFT JOIN detalle_pedido dp ON dp.id_pedido = p.id_pedido
                {$where}
                GROUP BY p.id_pedido
                ORDER BY p.fecha_pedido DESC
                LIMIT 500";

        $parametros[':horas_retraso']  = self::HORAS_RETRASO;
        $parametros[':horas_retraso2'] = self::HORAS_RETRASO;

        $sentencia = $this->pdo->prepare($sql);
        $sentencia->execute($parametros);
        $filas = $sentencia->fetchAll(PDO::FETCH_ASSOC);

        foreach ($filas as &$fila) {
            $fila['total']        = round((float)$fila['total'], 2);
            $fila['con_retraso']  = (bool)(int)$fila['con_retraso'];
            $fila['no_entregado'] = (bool)(int)$fila['no_entregado'];
            $fila['tiene_alerta'] = $fila['con_retraso'] || $fila['no_entregado'];
        }
        unset($fila);

        return $filas;
    }

    /**
     * Calcula los totales a partir del historial filtrado.
     *
     * @param array<int, array<string, mixed>> $historial
     * @return array{ventas_totales: int, entregas_realizadas: int, cancelaciones: int, pedidos_con_alerta: int, monto_total: float}
     */
    public function calcularTotalesDesdeHistorial(array $historial): array
    {
        $ventasTotales      = count($historial);
        $entregasRealizadas = 0;
        $cancelaciones      = 0;
        $pedidosConAlerta   = 0;
        $montoTotal         = 0.0;

        foreach ($historial as $pedido) {
            if (($pedido['estado'] ?? '') === 'Entregado') {
                $entregasRealizadas++;
            }
            if (($pedido['estado'] ?? '') === 'Cancelado') {
                $cancelaciones++;
            }
            if (!empty($pedido['con_retraso']) || !empty($pedido['no_entregado'])) {
                $pedidosConAlerta++;
            }
            $montoTotal += (float)($pedido['total'] ?? 0);
        }

        return [
            'ventas_totales'      => $ventasTotales,
            'entregas_realizadas' => $entregasRealizadas,
            'cancelaciones'       => $cancelaciones,
            'pedidos_con_alerta'  => $pedidosConAlerta,
            'monto_total'         => round($montoTotal, 2),
        ];
    }

    /**
     * Devuelve los totales del período filtrado:
     * ventas totales, entregas realizadas, cancelaciones, alertas y monto total.
     *
     * @return array{ventas_totales: int, entregas_realizadas: int, cancelaciones: int, pedidos_con_alerta: int, monto_total: float}
     */
    public function obtenerTotales(
        ?string $fechaInicio = null,
        ?string $fechaFin    = null,
        string  $canal       = '',
        string  $estado      = ''
    ): array {
        $historial = $this->obtenerHistorial($fechaInicio, $fechaFin, $canal, $estado);
        return $this->calcularTotalesDesdeHistorial($historial);
    }

    /**
     * Devuelve los productos más vendidos (por cantidad) en el período filtrado.
     *
     * @param string|null $fechaInicio
     * @param string|null $fechaFin
     * @param int         $limite Máximo de productos a devolver.
     * @param string      $canal
     * @param string      $estado
     * @return array<int, array<string, mixed>>
     */
    public function obtenerProductosMasVendidos(
        ?string $fechaInicio = null,
        ?string $fechaFin    = null,
        int     $limite      = 10,
        string  $canal       = '',
        string  $estado      = ''
    ): array {
        $condiciones = [];
        $parametros  = [];

        if ($fechaInicio !== null && $fechaInicio !== '') {
            $condiciones[] = 'p.fecha_pedido >= :fecha_inicio';
            $parametros[':fecha_inicio'] = $fechaInicio . ' 00:00:00';
        }
        if ($fechaFin !== null && $fechaFin !== '') {
            $condiciones[] = 'p.fecha_pedido <= :fecha_fin';
            $parametros[':fecha_fin'] = $fechaFin . ' 23:59:59';
        }
        if ($canal !== '') {
            $condiciones[] = 'p.canal = :canal';
            $parametros[':canal'] = $canal;
        }
        if ($estado !== '') {
            $condiciones[] = 'p.estado = :estado';
            $parametros[':estado'] = $estado;
        } else {
            $condiciones[] = "p.estado <> 'Cancelado'";
        }

        $where = $condiciones !== [] ? 'WHERE ' . implode(' AND ', $condiciones) : '';

        $sql = "SELECT
                    pr.id_producto,
                    pr.nombre,
                    pr.unidad,
                    SUM(dp.cantidad) AS cantidad_total,
                    SUM(dp.cantidad * dp.precio_unitario) AS monto_total
                FROM detalle_pedido dp
                INNER JOIN pedido p ON p.id_pedido = dp.id_pedido
                INNER JOIN producto pr ON pr.id_producto = dp.id_producto
                {$where}
                GROUP BY pr.id_producto, pr.nombre, pr.unidad
                ORDER BY cantidad_total DESC
                LIMIT :limite";

        $sentencia = $this->pdo->prepare($sql);
        foreach ($parametros as $clave => $valor) {
            $sentencia->bindValue($clave, $valor, PDO::PARAM_STR);
        }
        $sentencia->bindValue(':limite', max(1, $limite), PDO::PARAM_INT);
        $sentencia->execute();
        $filas = $sentencia->fetchAll(PDO::FETCH_ASSOC);

        foreach ($filas as &$fila) {
            $fila['cantidad_total'] = round((float)$fila['cantidad_total'], 2);
            $fila['monto_total']    = round((float)$fila['monto_total'], 2);
        }
        unset($fila);

        return $filas;
    }
}
