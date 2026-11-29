<?php
/**
 * Prueba de aceptación HU13 — Administrar Productos y Precios.
 *
 * Valida:
 *  - Un administrador puede crear un producto.
 *  - El precio debe ser mayor a $0.00; si no, mensaje exacto:
 *    "El precio debe ser un monto mayor a cero".
 *  - El administrador puede editar el nombre y el precio de un producto.
 *  - La desactivación (baja lógica) oculta el producto del catálogo público
 *    (get_catalog.php) pero el registro permanece en la BD (listar admin).
 *  - Los cambios se reflejan de inmediato en el catálogo público.
 *  - Un Vendedor no puede administrar el catálogo (403).
 *
 * Requisitos: contenedor Docker encendido, BD operativa.
 */

require_once __DIR__ . '/../core/Database.php';

$pdo = Database::obtenerInstancia()->obtenerConexion();
$baseUrl = 'http://localhost/proyecto-tienda';
$sufijo = time() . random_int(100, 999);
$contrasena = 'ClaveHU13Segura2026!';
$cookiesAdmin = sys_get_temp_dir() . "/hu13_admin_{$sufijo}.txt";
$cookiesVendedor = sys_get_temp_dir() . "/hu13_vendedor_{$sufijo}.txt";
$idAdmin = null;
$idVendedor = null;
$idProducto = null;
$exitos = 0;
$totalPruebas = 10;

function peticionPost(string $url, array $cuerpo, string $cookies): array
{
    $m = curl_init($url);
    curl_setopt_array($m, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'X-Requested-With: XMLHttpRequest',
        ],
        CURLOPT_POSTFIELDS => json_encode($cuerpo),
        CURLOPT_COOKIEJAR => $cookies,
        CURLOPT_COOKIEFILE => $cookies,
    ]);
    $respuesta = (string)curl_exec($m);
    $codigo = (int)curl_getinfo($m, CURLINFO_HTTP_CODE);
    curl_close($m);
    return [$codigo, json_decode($respuesta, true), $respuesta];
}

function peticionGet(string $url, string $cookies): array
{
    $m = curl_init($url);
    curl_setopt_array($m, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['X-Requested-With: XMLHttpRequest'],
        CURLOPT_COOKIEJAR => $cookies,
        CURLOPT_COOKIEFILE => $cookies,
    ]);
    $respuesta = (string)curl_exec($m);
    $codigo = (int)curl_getinfo($m, CURLINFO_HTTP_CODE);
    curl_close($m);
    return [$codigo, json_decode($respuesta, true), $respuesta];
}

function productoEnCatalogoPublico(string $cookies, int $idProducto): bool
{
    [$codigo, $respuesta] = peticionGet(
        'http://localhost/proyecto-tienda/modules/2_catalog/api/get_catalog.php',
        $cookies
    );
    if ($codigo !== 200 || empty($respuesta['exito'])) {
        return false;
    }
    foreach ($respuesta['productos'] as $p) {
        if ((int)$p['id'] === $idProducto) {
            return true;
        }
    }
    return false;
}

try {
    // ── Datos base: rol Administrador y rol Vendedor ────────────────────────
    $idRolAdmin = (int)$pdo
        ->query("SELECT id_rol FROM rol WHERE LOWER(rol) = 'administrador' LIMIT 1")
        ->fetchColumn();
    if ($idRolAdmin <= 0) {
        throw new RuntimeException('Falta el rol Administrador.');
    }
    $idRolVendedor = (int)$pdo
        ->query("SELECT id_rol FROM rol WHERE LOWER(rol) = 'vendedor' LIMIT 1")
        ->fetchColumn();

    $stmt = $pdo->prepare(
        'INSERT INTO empleado (nombre, apellidos, id_rol, usuario, password_hash, email, activo)
         VALUES (:nombre, :apellidos, :id_rol, :usuario, :password_hash, :email, 1)'
    );
    $stmt->execute([
        ':nombre' => 'Admin', ':apellidos' => 'HU13',
        ':id_rol' => $idRolAdmin, ':usuario' => "admin13{$sufijo}",
        ':password_hash' => password_hash($contrasena, PASSWORD_DEFAULT),
        ':email' => "admin13.{$sufijo}@example.com",
    ]);
    $idAdmin = (int)$pdo->lastInsertId();

    if ($idRolVendedor > 0) {
        $stmt->execute([
            ':nombre' => 'Vendedor', ':apellidos' => 'HU13',
            ':id_rol' => $idRolVendedor, ':usuario' => "vend13{$sufijo}",
            ':password_hash' => password_hash($contrasena, PASSWORD_DEFAULT),
            ':email' => "vend13.{$sufijo}@example.com",
        ]);
        $idVendedor = (int)$pdo->lastInsertId();
    }

    $url = $baseUrl . '/modules/2_catalog/api/manage_product.php';

    // Login admin
    [$c1, $r1, $raw1] = peticionPost(
        $baseUrl . '/modules/1_auth/api/login.php',
        ['correo' => "admin13.{$sufijo}@example.com", 'contrasena' => $contrasena],
        $cookiesAdmin
    );
    if ($c1 !== 200 || empty($r1['exito'])) {
        throw new RuntimeException("Login admin falló: {$raw1}");
    }

    // Login vendedor (opcional; se usa para la prueba de 403)
    if ($idVendedor > 0) {
        peticionPost(
            $baseUrl . '/modules/1_auth/api/login.php',
            ['correo' => "vend13.{$sufijo}@example.com", 'contrasena' => $contrasena],
            $cookiesVendedor
        );
    }

    // [PRUEBA 1] Crear un producto
    echo "[PRUEBA 1] Crear producto con precio válido...\n";
    [$codigo, $respuesta] = peticionPost($url, [
        'accion' => 'crear',
        'nombre' => "Producto HU13 {$sufijo}",
        'precio_kilo' => 25.50,
        'unidad' => 'kilo',
    ], $cookiesAdmin);
    $idProducto = (int)($respuesta['producto']['id'] ?? 0);
    if ($codigo === 201 && !empty($respuesta['exito']) && $idProducto > 0
        && abs((float)$respuesta['producto']['precio_kilo'] - 25.50) < 0.01
    ) {
        $exitos++;
        echo "  -> ÉXITO (id {$idProducto})\n";
    } else {
        echo "  -> FALLO (HTTP {$codigo})\n";
    }

    // [PRUEBA 2] Precio cero → mensaje exacto
    echo "[PRUEBA 2] Precio 0 rechazado con mensaje exacto...\n";
    [$codigo, $respuesta] = peticionPost($url, [
        'accion' => 'crear',
        'nombre' => "Producto Invalido {$sufijo}",
        'precio_kilo' => 0,
        'unidad' => 'kilo',
    ], $cookiesAdmin);
    if ($codigo === 422
        && empty($respuesta['exito'])
        && ($respuesta['mensaje'] ?? '') === 'El precio debe ser un monto mayor a cero'
    ) {
        $exitos++;
        echo "  -> ÉXITO\n";
    } else {
        echo "  -> FALLO (HTTP {$codigo}, mensaje: " . ($respuesta['mensaje'] ?? '—') . ")\n";
    }

    // [PRUEBA 3] Precio negativo → mensaje exacto
    echo "[PRUEBA 3] Precio negativo rechazado con mensaje exacto...\n";
    [$codigo, $respuesta] = peticionPost($url, [
        'accion' => 'crear',
        'nombre' => "Producto Negativo {$sufijo}",
        'precio_kilo' => -10,
        'unidad' => 'kilo',
    ], $cookiesAdmin);
    if ($codigo === 422
        && empty($respuesta['exito'])
        && ($respuesta['mensaje'] ?? '') === 'El precio debe ser un monto mayor a cero'
    ) {
        $exitos++;
        echo "  -> ÉXITO\n";
    } else {
        echo "  -> FALLO (HTTP {$codigo})\n";
    }

    // [PRUEBA 4] Editar precio y nombre
    echo "[PRUEBA 4] Editar nombre y precio del producto...\n";
    [$codigo, $respuesta] = peticionPost($url, [
        'accion' => 'editar',
        'id_producto' => $idProducto,
        'nombre' => "Producto HU13 Editado {$sufijo}",
        'precio_kilo' => 30.00,
        'unidad' => 'kilo',
    ], $cookiesAdmin);
    if ($codigo === 200 && !empty($respuesta['exito'])
        && abs((float)($respuesta['producto']['precio_kilo'] ?? 0) - 30.00) < 0.01
    ) {
        $exitos++;
        echo "  -> ÉXITO\n";
    } else {
        echo "  -> FALLO (HTTP {$codigo})\n";
    }

    // [PRUEBA 5] Edición con precio inválido rechazada
    echo "[PRUEBA 5] Editar con precio inválido rechazado...\n";
    [$codigo, $respuesta] = peticionPost($url, [
        'accion' => 'editar',
        'id_producto' => $idProducto,
        'nombre' => "Producto HU13 Editado {$sufijo}",
        'precio_kilo' => -5,
        'unidad' => 'kilo',
    ], $cookiesAdmin);
    $precioPersistido = (float)$pdo
        ->query("SELECT precio_kilo FROM producto WHERE id_producto = {$idProducto}")
        ->fetchColumn();
    if ($codigo === 422 && empty($respuesta['exito'])
        && abs($precioPersistido - 30.00) < 0.01
    ) {
        $exitos++;
        echo "  -> ÉXITO\n";
    } else {
        echo "  -> FALLO (HTTP {$codigo})\n";
    }

    // [PRUEBA 6] Reflejo instantáneo en el catálogo público
    echo "[PRUEBA 6] El producto editado aparece en el catálogo público...\n";
    if (productoEnCatalogoPublico($cookiesAdmin, $idProducto)) {
        $exitos++;
        echo "  -> ÉXITO\n";
    } else {
        echo "  -> FALLO\n";
    }

    // [PRUEBA 7] Desactivar (baja lógica)
    echo "[PRUEBA 7] Desactivar oculta el producto del catálogo público...\n";
    [$codigo, $respuesta] = peticionPost($url, [
        'accion' => 'desactivar',
        'id_producto' => $idProducto,
    ], $cookiesAdmin);
    $ocultoEnPublico = !productoEnCatalogoPublico($cookiesAdmin, $idProducto);
    $registroExiste = $pdo
        ->query("SELECT COUNT(*) FROM producto WHERE id_producto = {$idProducto}")
        ->fetchColumn() > 0;
    $sigeEnAdmin = false;
    [$codigoListar, $respuestaListar] = peticionPost($url, ['accion' => 'listar'], $cookiesAdmin);
    if (!empty($respuestaListar['exito'])) {
        foreach ($respuestaListar['productos'] as $p) {
            if ((int)$p['id'] === $idProducto) {
                $sigeEnAdmin = true;
                break;
            }
        }
    }
    if ($codigo === 200 && !empty($respuesta['exito'])
        && $ocultoEnPublico && $registroExiste && $sigeEnAdmin
    ) {
        $exitos++;
        echo "  -> ÉXITO (oculto en público, conservado en BD y en panel admin)\n";
    } else {
        echo "  -> FALLO (HTTP {$codigo})\n";
    }

    // [PRUEBA 8] Vendedor no puede administrar el catálogo
    echo "[PRUEBA 8] Un Vendedor recibe 403 al administrar el catálogo...\n";
    if ($idVendedor > 0) {
        [$codigo, $respuesta] = peticionPost($url, [
            'accion' => 'crear',
            'nombre' => "Producto Vendedor {$sufijo}",
            'precio_kilo' => 10,
            'unidad' => 'kilo',
        ], $cookiesVendedor);
        if ($codigo === 403 && empty($respuesta['exito'])) {
            $exitos++;
            echo "  -> ÉXITO\n";
        } else {
            echo "  -> FALLO (HTTP {$codigo})\n";
        }
    } else {
        echo "  -> OMITIDO (no hay rol Vendedor)\n";
        $totalPruebas--;
    }

    // [PRUEBA 9] La vista /admin-catalogo es exclusiva del Administrador
    echo "[PRUEBA 9] La ruta /admin-catalogo es exclusiva del Administrador...\n";
    // GET como admin (debe 200)
    $m = curl_init($baseUrl . '/?ruta=/admin-catalogo');
    curl_setopt_array($m, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEJAR => $cookiesAdmin,
        CURLOPT_COOKIEFILE => $cookiesAdmin,
    ]);
    curl_exec($m);
    $codigoAdmin = (int)curl_getinfo($m, CURLINFO_HTTP_CODE);
    curl_close($m);

    $codigoVendedor = 403;
    if ($idVendedor > 0) {
        $m = curl_init($baseUrl . '/?ruta=/admin-catalogo');
        curl_setopt_array($m, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_COOKIEJAR => $cookiesVendedor,
            CURLOPT_COOKIEFILE => $cookiesVendedor,
        ]);
        curl_exec($m);
        $codigoVendedor = (int)curl_getinfo($m, CURLINFO_HTTP_CODE);
        curl_close($m);
    }

    if ($codigoAdmin === 200 && $codigoVendedor === 403) {
        $exitos++;
        echo "  -> ÉXITO (admin: {$codigoAdmin}, vendedor: {$codigoVendedor})\n";
    } else {
        echo "  -> FALLO (admin: {$codigoAdmin}, vendedor: {$codigoVendedor})\n";
    }

    // [PRUEBA 10] Reactivar y actualizar fotografía se refleja al instante en catálogo público
    echo "[PRUEBA 10] Reactivar y modificar fotografía se refleja en catálogo público...\n";
    $imagenPrueba = "/proyecto-tienda/modules/2_catalog/uploads/test_{$sufijo}.png";
    [$codigoActivar, $respActivar] = peticionPost($url, [
        'accion' => 'activar',
        'id_producto' => $idProducto,
    ], $cookiesAdmin);
    [$codigoFoto, $respFoto] = peticionPost($url, [
        'accion' => 'editar',
        'id_producto' => $idProducto,
        'nombre' => "Producto HU13 Foto {$sufijo}",
        'precio_kilo' => 32.50,
        'unidad' => 'kilo',
        'imagen_url' => $imagenPrueba,
    ], $cookiesAdmin);
    [, $respPublico] = peticionGet($baseUrl . '/modules/2_catalog/api/get_catalog.php', $cookiesAdmin);
    $reflejoFotoOk = false;
    foreach ($respPublico['productos'] ?? [] as $p) {
        if ((int)$p['id'] === $idProducto
            && ($p['imagen_url'] ?? '') === $imagenPrueba
            && abs((float)$p['precio_kilo'] - 32.50) < 0.01
        ) {
            $reflejoFotoOk = true;
            break;
        }
    }
    if ($codigoActivar === 200 && !empty($respActivar['exito'])
        && $codigoFoto === 200 && !empty($respFoto['exito'])
        && $reflejoFotoOk
    ) {
        $exitos++;
        echo "  -> ÉXITO\n";
    } else {
        echo "  -> FALLO (activar: {$codigoActivar}, foto: {$codigoFoto})\n";
    }
} catch (Throwable $error) {
    echo "\nERROR GENERAL: {$error->getMessage()}\n";
} finally {
    // Limpieza
    if ($idProducto !== null && $idProducto > 0) {
        $pdo->prepare('DELETE FROM detalle_pedido WHERE id_producto = :id')
            ->execute([':id' => $idProducto]);
        $pdo->prepare('DELETE FROM detalle_venta WHERE id_producto = :id')
            ->execute([':id' => $idProducto]);
        $pdo->prepare('DELETE FROM producto WHERE id_producto = :id')
            ->execute([':id' => $idProducto]);
    }
    foreach ([$idAdmin, $idVendedor] as $idEmp) {
        if ($idEmp !== null && $idEmp > 0) {
            $pdo->prepare('DELETE FROM empleado WHERE id_empleado = :id')
                ->execute([':id' => $idEmp]);
        }
    }
    foreach ([$cookiesAdmin, $cookiesVendedor] as $c) {
        if (file_exists($c)) {
            unlink($c);
        }
    }
}

echo "\nRESULTADO HU13: {$exitos}/{$totalPruebas} pruebas exitosas\n";
exit($exitos === $totalPruebas ? 0 : 1);
