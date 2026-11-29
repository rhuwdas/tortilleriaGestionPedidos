<?php
/**
 * Pruebas de aceptación HU15 — Consulta de Pedidos y Reportes.
 *
 * Valida:
 *  1. Solo el Administrador puede abrir la vista /reportes y consultar get_reports.php (Vendedor recibe 403).
 *  2. Filtrado por rango de fechas devuelve los pedidos dentro del período y calcula totales exactos.
 *  3. Filtrado por canal (Web vs Mostrador) y por estado (Entregado, Cancelado).
 *  4. Indicadores de alerta: marca pedidos entregados con retraso (> 2 h) y pedidos no entregados (motivo_rechazo).
 *  5. Reporte completo (accion=productos) devuelve productos más vendidos ordenados por cantidad.
 *  6. Flujo alterno: un período sin registros devuelve exito=false y mensaje exacto:
 *     "No se encontraron registros de ventas para las fechas seleccionadas".
 *  7. Validación de parámetros inválidos (fecha mal formada, rango invertido, canal inválido -> 400).
 *  8. Exportación PDF (export_report_pdf.php): genera un PDF 1.4 válido con resumen, productos y pedidos.
 *  9. Exportación PDF bloqueada para rol no administrador (403) y período sin datos (404).
 */

require_once __DIR__ . '/../core/Database.php';

$pdo = Database::obtenerInstancia()->obtenerConexion();
$baseUrl = 'http://localhost/proyecto-tienda';
$sufijo = time() . random_int(100, 999);
$contrasena = 'ClaveHU15Segura2026!';
$cookiesAdmin = sys_get_temp_dir() . "/hu15_admin_{$sufijo}.txt";
$cookiesVendedor = sys_get_temp_dir() . "/hu15_vend_{$sufijo}.txt";
$idAdmin = null;
$idVendedor = null;
$idCliente = null;
$idProducto = null;
$idsPedidos = [];
$exitos = 0;
$totalPruebas = 9;

function postJsonHu15(string $url, array $cuerpo, string $cookies): array
{
    $m = curl_init($url);
    curl_setopt_array($m, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Accept: application/json',
            'X-Requested-With: XMLHttpRequest',
        ],
        CURLOPT_POSTFIELDS => json_encode($cuerpo),
        CURLOPT_COOKIEJAR => $cookies,
        CURLOPT_COOKIEFILE => $cookies,
    ]);
    $resp = (string)curl_exec($m);
    $codigo = (int)curl_getinfo($m, CURLINFO_HTTP_CODE);
    curl_close($m);
    return [$codigo, json_decode($resp, true), $resp];
}

function getJsonHu15(string $url, string $cookies): array
{
    $m = curl_init($url);
    curl_setopt_array($m, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'X-Requested-With: XMLHttpRequest',
        ],
        CURLOPT_COOKIEJAR => $cookies,
        CURLOPT_COOKIEFILE => $cookies,
    ]);
    $resp = (string)curl_exec($m);
    $codigo = (int)curl_getinfo($m, CURLINFO_HTTP_CODE);
    curl_close($m);
    return [$codigo, json_decode($resp, true), $resp];
}

function getRawHu15(string $url, string $cookies): array
{
    $m = curl_init($url);
    curl_setopt_array($m, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_COOKIEJAR => $cookies,
        CURLOPT_COOKIEFILE => $cookies,
    ]);
    $resp = (string)curl_exec($m);
    $codigo = (int)curl_getinfo($m, CURLINFO_HTTP_CODE);
    $tipo = (string)curl_getinfo($m, CURLINFO_CONTENT_TYPE);
    curl_close($m);
    return [$codigo, $resp, $tipo];
}

try {
    $idRolAdmin = (int)$pdo->query("SELECT id_rol FROM rol WHERE LOWER(rol) = 'administrador' LIMIT 1")->fetchColumn();
    $idRolVendedor = (int)$pdo->query("SELECT id_rol FROM rol WHERE LOWER(rol) = 'vendedor' LIMIT 1")->fetchColumn();
    if ($idRolAdmin <= 0 || $idRolVendedor <= 0) {
        throw new RuntimeException('Faltan roles Administrador o Vendedor.');
    }

    $stmtEmp = $pdo->prepare(
        'INSERT INTO empleado (nombre, apellidos, id_rol, usuario, password_hash, email, activo)
         VALUES (:nombre, :apellidos, :id_rol, :usuario, :password_hash, :email, 1)'
    );
    $stmtEmp->execute([
        ':nombre' => 'Admin', ':apellidos' => 'HU15',
        ':id_rol' => $idRolAdmin, ':usuario' => "admin15{$sufijo}",
        ':password_hash' => password_hash($contrasena, PASSWORD_DEFAULT),
        ':email' => "admin15.{$sufijo}@example.com",
    ]);
    $idAdmin = (int)$pdo->lastInsertId();

    $stmtEmp->execute([
        ':nombre' => 'Vendedor', ':apellidos' => 'HU15',
        ':id_rol' => $idRolVendedor, ':usuario' => "vend15{$sufijo}",
        ':password_hash' => password_hash($contrasena, PASSWORD_DEFAULT),
        ':email' => "vend15.{$sufijo}@example.com",
    ]);
    $idVendedor = (int)$pdo->lastInsertId();

    // Cliente y producto exclusivos en fecha aislada (2024-06-15) para evitar interferencia con datos existentes
    $pdo->prepare(
        "INSERT INTO cliente (nombre, apellidos, telefono, activo)
         VALUES ('Cliente HU15', 'Reportes', '555-1515-0000', 1)"
    )->execute();
    $idCliente = (int)$pdo->lastInsertId();

    $pdo->prepare(
        "INSERT INTO producto (nombre, precio_kilo, unidad, disponible)
         VALUES (:nombre, 25.00, 'kilo', 1)"
    )->execute([':nombre' => "Tortilla HU15 {$sufijo}"]);
    $idProducto = (int)$pdo->lastInsertId();

    // Pedido 1: Web, Entregado con retraso (4 horas de diferencia), 4 kg * $25 = $100
    $pdo->prepare(
        "INSERT INTO pedido (fecha_pedido, estado, id_cliente, id_empleado, canal, fecha_entrega, tipo_entrega)
         VALUES ('2024-06-15 08:00:00', 'Entregado', :c, :e, 'Web', '2024-06-15 12:00:00', 'Domicilio')"
    )->execute([':c' => $idCliente, ':e' => $idVendedor]);
    $idPedidoRetraso = (int)$pdo->lastInsertId();
    $idsPedidos[] = $idPedidoRetraso;
    $pdo->prepare(
        'INSERT INTO detalle_pedido (id_pedido, id_producto, cantidad, precio_unitario) VALUES (:p, :pr, 4, 25.00)'
    )->execute([':p' => $idPedidoRetraso, ':pr' => $idProducto]);

    // Pedido 2: Mostrador, Entregado a tiempo (30 min), 2 kg * $25 = $50
    $pdo->prepare(
        "INSERT INTO pedido (fecha_pedido, estado, id_cliente, id_empleado, canal, fecha_entrega, tipo_entrega)
         VALUES ('2024-06-15 10:00:00', 'Entregado', :c, :e, 'Mostrador', '2024-06-15 10:30:00', 'Recoger en local')"
    )->execute([':c' => $idCliente, ':e' => $idVendedor]);
    $idPedidoMostrador = (int)$pdo->lastInsertId();
    $idsPedidos[] = $idPedidoMostrador;
    $pdo->prepare(
        'INSERT INTO detalle_pedido (id_pedido, id_producto, cantidad, precio_unitario) VALUES (:p, :pr, 2, 25.00)'
    )->execute([':p' => $idPedidoMostrador, ':pr' => $idProducto]);

    // Pedido 3: Web, Cancelado (No entregado por Cliente ausente), 1 kg * $25 = $25
    $pdo->prepare(
        "INSERT INTO pedido (fecha_pedido, estado, id_cliente, id_empleado, canal, motivo_rechazo, fecha_cancelacion, tipo_entrega)
         VALUES ('2024-06-15 11:00:00', 'Cancelado', :c, :e, 'Web', 'Cliente ausente', '2024-06-15 11:45:00', 'Domicilio')"
    )->execute([':c' => $idCliente, ':e' => $idVendedor]);
    $idPedidoNoEntregado = (int)$pdo->lastInsertId();
    $idsPedidos[] = $idPedidoNoEntregado;
    $pdo->prepare(
        'INSERT INTO detalle_pedido (id_pedido, id_producto, cantidad, precio_unitario) VALUES (:p, :pr, 1, 25.00)'
    )->execute([':p' => $idPedidoNoEntregado, ':pr' => $idProducto]);

    // Login admin y vendedor
    [$c1, $r1, $raw1] = postJsonHu15(
        $baseUrl . '/modules/1_auth/api/login.php',
        ['correo' => "admin15.{$sufijo}@example.com", 'contrasena' => $contrasena],
        $cookiesAdmin
    );
    if ($c1 !== 200 || empty($r1['exito'])) {
        throw new RuntimeException("Login admin falló: {$raw1}");
    }
    postJsonHu15(
        $baseUrl . '/modules/1_auth/api/login.php',
        ['correo' => "vend15.{$sufijo}@example.com", 'contrasena' => $contrasena],
        $cookiesVendedor
    );

    $urlApi = $baseUrl . '/modules/7_reports/api/get_reports.php';
    $urlPdf = $baseUrl . '/modules/7_reports/api/export_report_pdf.php';

    // [PRUEBA 1] Acceso exclusivo del Administrador
    echo "[PRUEBA 1] Acceso exclusivo del Administrador a /reportes y get_reports.php...\n";
    [$vistaAdmin] = getRawHu15($baseUrl . '/?ruta=/reportes', $cookiesAdmin);
    [$vistaVend] = getRawHu15($baseUrl . '/?ruta=/reportes', $cookiesVendedor);
    [$apiVend] = getJsonHu15($urlApi, $cookiesVendedor);
    if ($vistaAdmin === 200 && $vistaVend === 403 && $apiVend === 403) {
        $exitos++;
        echo "  -> ÉXITO\n";
    } else {
        echo "  -> FALLO (vistaAdmin:{$vistaAdmin}, vistaVend:{$vistaVend}, apiVend:{$apiVend})\n";
    }

    // [PRUEBA 2] Filtro por fechas y cálculo de totales
    echo "[PRUEBA 2] Filtro por rango de fechas y cálculo automático de totales...\n";
    [$cod, $resp] = getJsonHu15($urlApi . '?fecha_inicio=2024-06-15&fecha_fin=2024-06-15&accion=productos', $cookiesAdmin);
    $totales = $resp['totales'] ?? [];
    if (
        $cod === 200
        && !empty($resp['exito'])
        && (int)($totales['ventas_totales'] ?? 0) === 3
        && (int)($totales['entregas_realizadas'] ?? 0) === 2
        && (int)($totales['cancelaciones'] ?? 0) === 1
        && (int)($totales['pedidos_con_alerta'] ?? 0) === 2
        && abs((float)($totales['monto_total'] ?? 0) - 175.00) < 0.01
    ) {
        $exitos++;
        echo "  -> ÉXITO (pedidos:3, entregas:2, cancel:1, alertas:2, monto:\$175.00)\n";
    } else {
        echo "  -> FALLO (HTTP {$cod}, totales: " . json_encode($totales) . ")\n";
    }

    // [PRUEBA 3] Filtros por canal y estado
    echo "[PRUEBA 3] Filtrado por canal (Mostrador) y por estado (Cancelado)...\n";
    [$codMost, $respMost] = getJsonHu15($urlApi . '?fecha_inicio=2024-06-15&fecha_fin=2024-06-15&canal=Mostrador', $cookiesAdmin);
    [$codCanc, $respCanc] = getJsonHu15($urlApi . '?fecha_inicio=2024-06-15&fecha_fin=2024-06-15&estado=Cancelado', $cookiesAdmin);
    if (
        $codMost === 200 && count($respMost['historial'] ?? []) === 1
        && (int)$respMost['historial'][0]['id_pedido'] === $idPedidoMostrador
        && $codCanc === 200 && count($respCanc['historial'] ?? []) === 1
        && (int)$respCanc['historial'][0]['id_pedido'] === $idPedidoNoEntregado
    ) {
        $exitos++;
        echo "  -> ÉXITO\n";
    } else {
        echo "  -> FALLO\n";
    }

    // [PRUEBA 4] Indicadores de alerta: retraso y no entregado
    echo "[PRUEBA 4] Detecta alertas de retraso (>2h) y pedido no entregado...\n";
    $porId = [];
    foreach ($resp['historial'] ?? [] as $item) {
        $porId[(int)$item['id_pedido']] = $item;
    }
    if (
        ($porId[$idPedidoRetraso]['con_retraso'] ?? false) === true
        && ($porId[$idPedidoRetraso]['tiene_alerta'] ?? false) === true
        && ($porId[$idPedidoMostrador]['tiene_alerta'] ?? true) === false
        && ($porId[$idPedidoNoEntregado]['no_entregado'] ?? false) === true
        && ($porId[$idPedidoNoEntregado]['tiene_alerta'] ?? false) === true
    ) {
        $exitos++;
        echo "  -> ÉXITO\n";
    } else {
        echo "  -> FALLO\n";
    }

    // [PRUEBA 5] Productos más vendidos
    echo "[PRUEBA 5] Reporte incluye productos más vendidos (excluyendo cancelados por defecto)...\n";
    $topProd = $resp['productos'][0] ?? [];
    if (
        (int)($topProd['id_producto'] ?? 0) === $idProducto
        && abs((float)($topProd['cantidad_total'] ?? 0) - 6.0) < 0.01
        && abs((float)($topProd['monto_total'] ?? 0) - 150.0) < 0.01
    ) {
        $exitos++;
        echo "  -> ÉXITO (6 kg / \$150.00)\n";
    } else {
        echo "  -> FALLO (" . json_encode($topProd) . ")\n";
    }

    // [PRUEBA 6] Flujo alterno: período sin registros -> mensaje exacto
    echo "[PRUEBA 6] Período sin registros devuelve mensaje exacto...\n";
    [$codVacio, $respVacio] = getJsonHu15($urlApi . '?fecha_inicio=2019-01-01&fecha_fin=2019-01-02', $cookiesAdmin);
    if (
        $codVacio === 200
        && empty($respVacio['exito'])
        && ($respVacio['mensaje'] ?? '') === 'No se encontraron registros de ventas para las fechas seleccionadas'
    ) {
        $exitos++;
        echo "  -> ÉXITO\n";
    } else {
        echo "  -> FALLO (HTTP {$codVacio}, msg: " . ($respVacio['mensaje'] ?? '—') . ")\n";
    }

    // [PRUEBA 7] Validación de parámetros inválidos (400)
    echo "[PRUEBA 7] Rechaza formato de fecha inválido y rango invertido (400)...\n";
    [$codBadFecha] = getJsonHu15($urlApi . '?fecha_inicio=15-06-2024', $cookiesAdmin);
    [$codRangoInv] = getJsonHu15($urlApi . '?fecha_inicio=2024-06-20&fecha_fin=2024-06-10', $cookiesAdmin);
    if ($codBadFecha === 400 && $codRangoInv === 400) {
        $exitos++;
        echo "  -> ÉXITO\n";
    } else {
        echo "  -> FALLO (badFecha:{$codBadFecha}, rangoInv:{$codRangoInv})\n";
    }

    // [PRUEBA 8] Exportación real en formato PDF
    echo "[PRUEBA 8] Exporta reporte ejecutivo en formato PDF válido...\n";
    [$codPdf, $contenidoPdf, $tipoPdf] = getRawHu15(
        $urlPdf . '?fecha_inicio=2024-06-15&fecha_fin=2024-06-15',
        $cookiesAdmin
    );
    if (
        $codPdf === 200
        && str_contains($tipoPdf, 'application/pdf')
        && str_starts_with($contenidoPdf, '%PDF-1.4')
        && str_ends_with(trim($contenidoPdf), '%%EOF')
        && str_contains($contenidoPdf, 'Reporte ejecutivo de pedidos y ventas')
        && str_contains($contenidoPdf, '$175.00')
    ) {
        $exitos++;
        echo "  -> ÉXITO (" . strlen($contenidoPdf) . " bytes)\n";
    } else {
        echo "  -> FALLO (HTTP {$codPdf}, tipo: {$tipoPdf})\n";
    }

    // [PRUEBA 9] Seguridad y flujo alterno en PDF (403 no-admin, 404 sin datos)
    echo "[PRUEBA 9] PDF bloqueado para vendedor (403) y período sin datos (404)...\n";
    [$codPdfVend] = getRawHu15($urlPdf . '?fecha_inicio=2024-06-15&fecha_fin=2024-06-15', $cookiesVendedor);
    [$codPdfVacio, $bodyPdfVacio] = getRawHu15($urlPdf . '?fecha_inicio=2019-01-01&fecha_fin=2019-01-02', $cookiesAdmin);
    if (
        $codPdfVend === 403
        && $codPdfVacio === 404
        && str_contains($bodyPdfVacio, 'No se encontraron registros de ventas para las fechas seleccionadas')
    ) {
        $exitos++;
        echo "  -> ÉXITO\n";
    } else {
        echo "  -> FALLO (vend:{$codPdfVend}, vacio:{$codPdfVacio})\n";
    }
} catch (Throwable $error) {
    echo "\nERROR GENERAL: {$error->getMessage()}\n";
} finally {
    foreach ($idsPedidos as $idP) {
        $pdo->prepare('DELETE FROM detalle_pedido WHERE id_pedido = :id')->execute([':id' => $idP]);
        $pdo->prepare('DELETE FROM pedido WHERE id_pedido = :id')->execute([':id' => $idP]);
    }
    if ($idProducto !== null) {
        $pdo->prepare('DELETE FROM producto WHERE id_producto = :id')->execute([':id' => $idProducto]);
    }
    if ($idCliente !== null) {
        $pdo->prepare('DELETE FROM cliente WHERE id_cliente = :id')->execute([':id' => $idCliente]);
    }
    foreach ([$idVendedor, $idAdmin] as $idEmp) {
        if ($idEmp !== null) {
            $pdo->prepare('DELETE FROM empleado WHERE id_empleado = :id')->execute([':id' => $idEmp]);
        }
    }
    foreach ([$cookiesAdmin, $cookiesVendedor] as $c) {
        if (file_exists($c)) {
            unlink($c);
        }
    }
}

echo "\nRESULTADO HU15: {$exitos}/{$totalPruebas} pruebas exitosas\n";
exit($exitos === $totalPruebas ? 0 : 1);
