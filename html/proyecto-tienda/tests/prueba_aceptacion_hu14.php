<?php
/**
 * Pruebas de aceptación HU14 — Administrar Usuarios y Roles.
 *
 * Valida:
 *  1. El administrador crea un empleado con rol Vendedor y contraseña cifrada (password_hash).
 *  2. El administrador crea un empleado con rol Repartidor y queda vinculado para iniciar sesión.
 *  3. Nombre de usuario duplicado al crear es rechazado (409) con mensaje exacto:
 *     "El nombre de usuario ya está asignado a otro empleado".
 *  4. Editar usuario y cambiar rol actualiza datos y registra en bitácora.
 *  5. Nombre de usuario duplicado al editar es rechazado (409) con mensaje exacto.
 *  6. Búsqueda por nombre y búsqueda por rol filtran correctamente.
 *  7. Baja lógica (inhabilitar) bloquea el login (403) conservando el registro en BD y registrando en bitácora.
 *  8. Habilitar nuevamente permite el inicio de sesión y registra en bitácora.
 *  9. Control de acceso por rol: Vendedor/Repartidor reciben 403 en /admin-usuarios y manage_users.php.
 * 10. Control de acceso de módulos: Repartidor accede a /logistica y no a /pos; Vendedor accede a /pos y no a /logistica.
 * 11. Acción bitacora devuelve los eventos registrados por el administrador.
 */

require_once __DIR__ . '/../core/Database.php';

$pdo = Database::obtenerInstancia()->obtenerConexion();
$baseUrl = 'http://localhost/proyecto-tienda';
$sufijo = time() . random_int(100, 999);
$contrasena = 'ClaveHU14Segura2026!';
$cookiesAdmin = sys_get_temp_dir() . "/hu14_admin_{$sufijo}.txt";
$cookiesVendedor = sys_get_temp_dir() . "/hu14_vend_{$sufijo}.txt";
$cookiesRepartidor = sys_get_temp_dir() . "/hu14_rep_{$sufijo}.txt";
$idAdmin = null;
$idVendedor = null;
$idRepartidorEmp = null;
$exitos = 0;
$totalPruebas = 11;

function postJsonHu14(string $url, array $cuerpo, string $cookies): array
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

function getHttpHu14(string $url, string $cookies): int
{
    $m = curl_init($url);
    curl_setopt_array($m, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_COOKIEJAR => $cookies,
        CURLOPT_COOKIEFILE => $cookies,
    ]);
    curl_exec($m);
    $codigo = (int)curl_getinfo($m, CURLINFO_HTTP_CODE);
    curl_close($m);
    return $codigo;
}

try {
    $roles = [];
    foreach ($pdo->query('SELECT id_rol, rol FROM rol')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $roles[strtolower($r['rol'])] = (int)$r['id_rol'];
    }
    foreach (['administrador', 'vendedor', 'cajero', 'repartidor'] as $requerido) {
        if (!isset($roles[$requerido])) {
            throw new RuntimeException("Falta el rol {$requerido}.");
        }
    }

    // Crear administrador temporal
    $pdo->prepare(
        'INSERT INTO empleado (nombre, apellidos, id_rol, usuario, password_hash, email, activo)
         VALUES (:nombre, :apellidos, :id_rol, :usuario, :password_hash, :email, 1)'
    )->execute([
        ':nombre' => 'Admin',
        ':apellidos' => 'HU14',
        ':id_rol' => $roles['administrador'],
        ':usuario' => "admin14{$sufijo}",
        ':password_hash' => password_hash($contrasena, PASSWORD_DEFAULT),
        ':email' => "admin14.{$sufijo}@example.com",
    ]);
    $idAdmin = (int)$pdo->lastInsertId();

    // Iniciar sesión como administrador
    [$cLogin, $rLogin, $rawLogin] = postJsonHu14(
        $baseUrl . '/modules/1_auth/api/login.php',
        ['correo' => "admin14.{$sufijo}@example.com", 'contrasena' => $contrasena],
        $cookiesAdmin
    );
    if ($cLogin !== 200 || empty($rLogin['exito'])) {
        throw new RuntimeException("Login admin falló: {$rawLogin}");
    }

    $url = $baseUrl . '/modules/1_auth/api/manage_users.php';

    // [PRUEBA 1] Crear empleado Vendedor con contraseña cifrada
    echo "[PRUEBA 1] Crear empleado Vendedor con password_hash...\n";
    [$codigo, $resp] = postJsonHu14($url, [
        'accion' => 'crear',
        'nombre' => "Maria{$sufijo}",
        'apellidos' => 'Lopez',
        'usuario' => "vend14_{$sufijo}",
        'email' => "vend14.{$sufijo}@example.com",
        'contrasena' => $contrasena,
        'id_rol' => $roles['vendedor'],
    ], $cookiesAdmin);
    $idVendedor = (int)($resp['usuario']['id_empleado'] ?? 0);
    $hashGuardado = $idVendedor > 0
        ? (string)$pdo->query("SELECT password_hash FROM empleado WHERE id_empleado = {$idVendedor}")->fetchColumn()
        : '';
    if (
        $codigo === 201
        && !empty($resp['exito'])
        && $idVendedor > 0
        && $hashGuardado !== ''
        && $hashGuardado !== $contrasena
        && password_verify($contrasena, $hashGuardado)
    ) {
        $exitos++;
        echo "  -> ÉXITO (id {$idVendedor}, hash verificado)\n";
    } else {
        echo "  -> FALLO (HTTP {$codigo})\n";
    }

    // [PRUEBA 2] Crear empleado Repartidor con vínculo automático
    echo "[PRUEBA 2] Crear empleado Repartidor y verificar inicio de sesión...\n";
    [$codigo, $resp] = postJsonHu14($url, [
        'accion' => 'crear',
        'nombre' => "Pedro{$sufijo}",
        'apellidos' => 'Rutas',
        'usuario' => "rep14_{$sufijo}",
        'email' => "rep14.{$sufijo}@example.com",
        'contrasena' => $contrasena,
        'id_rol' => $roles['repartidor'],
    ], $cookiesAdmin);
    $idRepartidorEmp = (int)($resp['usuario']['id_empleado'] ?? 0);
    [$cLoginRep, $rLoginRep] = postJsonHu14(
        $baseUrl . '/modules/1_auth/api/login.php',
        ['correo' => "rep14_{$sufijo}", 'contrasena' => $contrasena],
        $cookiesRepartidor
    );
    if ($codigo === 201 && $idRepartidorEmp > 0 && $cLoginRep === 200 && !empty($rLoginRep['exito'])) {
        $exitos++;
        echo "  -> ÉXITO (id {$idRepartidorEmp}, login repartidor OK)\n";
    } else {
        echo "  -> FALLO (crear: {$codigo}, login rep: {$cLoginRep})\n";
    }

    // [PRUEBA 3] Usuario duplicado al crear -> mensaje exacto (409)
    echo "[PRUEBA 3] Usuario duplicado al crear rechazado con mensaje exacto...\n";
    [$codigo, $resp] = postJsonHu14($url, [
        'accion' => 'crear',
        'nombre' => 'Duplicado',
        'apellidos' => 'Test',
        'usuario' => "vend14_{$sufijo}",
        'email' => "otro14.{$sufijo}@example.com",
        'contrasena' => $contrasena,
        'id_rol' => $roles['cajero'],
    ], $cookiesAdmin);
    if (
        $codigo === 409
        && empty($resp['exito'])
        && ($resp['mensaje'] ?? '') === 'El nombre de usuario ya está asignado a otro empleado'
    ) {
        $exitos++;
        echo "  -> ÉXITO\n";
    } else {
        echo "  -> FALLO (HTTP {$codigo}, mensaje: " . ($resp['mensaje'] ?? '—') . ")\n";
    }

    // [PRUEBA 4] Editar empleado y cambiar rol a Cajero
    echo "[PRUEBA 4] Editar empleado y cambiar rol a Cajero...\n";
    [$codigo, $resp] = postJsonHu14($url, [
        'accion' => 'editar',
        'id_empleado' => $idVendedor,
        'nombre' => "MariaEditada{$sufijo}",
        'apellidos' => 'Lopez',
        'usuario' => "vend14_{$sufijo}",
        'email' => "vend14.{$sufijo}@example.com",
        'id_rol' => $roles['cajero'],
    ], $cookiesAdmin);
    if (
        $codigo === 200
        && !empty($resp['exito'])
        && ($resp['usuario']['rol'] ?? '') === 'Cajero'
    ) {
        $exitos++;
        echo "  -> ÉXITO\n";
    } else {
        echo "  -> FALLO (HTTP {$codigo})\n";
    }

    // [PRUEBA 5] Usuario duplicado al editar -> mensaje exacto (409)
    echo "[PRUEBA 5] Usuario duplicado al editar rechazado con mensaje exacto...\n";
    [$codigo, $resp] = postJsonHu14($url, [
        'accion' => 'editar',
        'id_empleado' => $idVendedor,
        'nombre' => "MariaEditada{$sufijo}",
        'apellidos' => 'Lopez',
        'usuario' => "rep14_{$sufijo}",
        'email' => "vend14.{$sufijo}@example.com",
        'id_rol' => $roles['cajero'],
    ], $cookiesAdmin);
    if (
        $codigo === 409
        && empty($resp['exito'])
        && ($resp['mensaje'] ?? '') === 'El nombre de usuario ya está asignado a otro empleado'
    ) {
        $exitos++;
        echo "  -> ÉXITO\n";
    } else {
        echo "  -> FALLO (HTTP {$codigo})\n";
    }

    // [PRUEBA 6] Búsqueda por nombre y por rol
    echo "[PRUEBA 6] Filtro de búsqueda por nombre y por rol...\n";
    [$cBusNombre, $rBusNombre] = postJsonHu14($url, [
        'accion' => 'listar',
        'busqueda' => "MariaEditada{$sufijo}",
    ], $cookiesAdmin);
    [$cBusRol, $rBusRol] = postJsonHu14($url, [
        'accion' => 'listar',
        'busqueda' => 'repartidor',
    ], $cookiesAdmin);
    $encontroPorNombre = false;
    foreach ($rBusNombre['usuarios'] ?? [] as $u) {
        if ((int)$u['id_empleado'] === $idVendedor) {
            $encontroPorNombre = true;
            break;
        }
    }
    $todosRepartidores = count($rBusRol['usuarios'] ?? []) > 0;
    foreach ($rBusRol['usuarios'] ?? [] as $u) {
        if (strtolower((string)$u['rol']) !== 'repartidor' && !str_contains(strtolower($u['nombre'] . ' ' . $u['apellidos']), 'repartidor')) {
            $todosRepartidores = false;
            break;
        }
    }
    if ($cBusNombre === 200 && $encontroPorNombre && $cBusRol === 200 && $todosRepartidores) {
        $exitos++;
        echo "  -> ÉXITO\n";
    } else {
        echo "  -> FALLO\n";
    }

    // [PRUEBA 7] Baja lógica (inhabilitar) bloquea login pero conserva registro en BD
    echo "[PRUEBA 7] Inhabilitar bloquea login conservando datos en BD...\n";
    [$codigo, $resp] = postJsonHu14($url, [
        'accion' => 'inhabilitar',
        'id_empleado' => $idVendedor,
    ], $cookiesAdmin);
    [$cLoginBloq, $rLoginBloq] = postJsonHu14(
        $baseUrl . '/modules/1_auth/api/login.php',
        ['correo' => "vend14_{$sufijo}", 'contrasena' => $contrasena],
        $cookiesVendedor
    );
    $existeEnBd = (int)$pdo->query("SELECT COUNT(*) FROM empleado WHERE id_empleado = {$idVendedor} AND activo = 0")->fetchColumn() === 1;
    if ($codigo === 200 && !empty($resp['exito']) && $cLoginBloq === 403 && empty($rLoginBloq['exito']) && $existeEnBd) {
        $exitos++;
        echo "  -> ÉXITO\n";
    } else {
        echo "  -> FALLO (inhabilitar: {$codigo}, login: {$cLoginBloq})\n";
    }

    // [PRUEBA 8] Rehabilitar vuelve a permitir inicio de sesión
    echo "[PRUEBA 8] Habilitar nuevamente permite iniciar sesión...\n";
    [$codigo, $resp] = postJsonHu14($url, [
        'accion' => 'habilitar',
        'id_empleado' => $idVendedor,
    ], $cookiesAdmin);
    [$cLoginOk, $rLoginOk] = postJsonHu14(
        $baseUrl . '/modules/1_auth/api/login.php',
        ['correo' => "vend14_{$sufijo}", 'contrasena' => $contrasena],
        $cookiesVendedor
    );
    if ($codigo === 200 && !empty($resp['exito']) && $cLoginOk === 200 && !empty($rLoginOk['exito'])) {
        $exitos++;
        echo "  -> ÉXITO\n";
    } else {
        echo "  -> FALLO (habilitar: {$codigo}, login: {$cLoginOk})\n";
    }

    // [PRUEBA 9] Control de acceso: solo Administrador accede a /admin-usuarios y manage_users.php
    echo "[PRUEBA 9] Acceso exclusivo del Administrador a gestión de usuarios...\n";
    $vistaAdmin = getHttpHu14($baseUrl . '/?ruta=/admin-usuarios', $cookiesAdmin);
    $vistaCajero = getHttpHu14($baseUrl . '/?ruta=/admin-usuarios', $cookiesVendedor);
    $vistaRep = getHttpHu14($baseUrl . '/?ruta=/admin-usuarios', $cookiesRepartidor);
    [$apiCajero] = postJsonHu14($url, ['accion' => 'listar'], $cookiesVendedor);
    [$apiRep] = postJsonHu14($url, ['accion' => 'listar'], $cookiesRepartidor);
    if ($vistaAdmin === 200 && $vistaCajero === 403 && $vistaRep === 403 && $apiCajero === 403 && $apiRep === 403) {
        $exitos++;
        echo "  -> ÉXITO\n";
    } else {
        echo "  -> FALLO (admin:{$vistaAdmin}, cajero:{$vistaCajero}/{$apiCajero}, rep:{$vistaRep}/{$apiRep})\n";
    }

    // [PRUEBA 10] Permisos restringidos por módulo según rol asignado
    echo "[PRUEBA 10] Restricción de módulos según rol asignado...\n";
    $cajeroPos = getHttpHu14($baseUrl . '/?ruta=/pos', $cookiesVendedor);
    $cajeroLog = getHttpHu14($baseUrl . '/?ruta=/logistica', $cookiesVendedor);
    $repLog = getHttpHu14($baseUrl . '/?ruta=/logistica', $cookiesRepartidor);
    $repPos = getHttpHu14($baseUrl . '/?ruta=/pos', $cookiesRepartidor);
    if ($cajeroPos === 200 && $cajeroLog === 403 && $repLog === 200 && $repPos === 403) {
        $exitos++;
        echo "  -> ÉXITO\n";
    } else {
        echo "  -> FALLO (cajero pos:{$cajeroPos} log:{$cajeroLog}, rep log:{$repLog} pos:{$repPos})\n";
    }

    // [PRUEBA 11] Bitácora de auditoría registra crear, editar, inhabilitar y habilitar
    echo "[PRUEBA 11] Bitácora de auditoría registra los cambios relevantes...\n";
    [$cBit, $rBit] = postJsonHu14($url, ['accion' => 'bitacora'], $cookiesAdmin);
    $accionesEnBitacora = [];
    foreach ($rBit['bitacora'] ?? [] as $item) {
        if ((int)$item['id_empleado_admin'] === $idAdmin) {
            $accionesEnBitacora[$item['accion']] = true;
        }
    }
    if (
        $cBit === 200
        && !empty($rBit['exito'])
        && isset($accionesEnBitacora['crear_usuario'], $accionesEnBitacora['editar_usuario'], $accionesEnBitacora['inhabilitar_usuario'], $accionesEnBitacora['habilitar_usuario'])
    ) {
        $exitos++;
        echo "  -> ÉXITO (4 tipos de acción auditados)\n";
    } else {
        echo "  -> FALLO (acciones: " . implode(',', array_keys($accionesEnBitacora)) . ")\n";
    }
} catch (Throwable $error) {
    echo "\nERROR GENERAL: {$error->getMessage()}\n";
} finally {
    if ($idAdmin !== null) {
        $pdo->prepare('DELETE FROM bitacora WHERE id_empleado_admin = :id')->execute([':id' => $idAdmin]);
    }
    if ($idRepartidorEmp !== null && $idRepartidorEmp > 0) {
        $pdo->prepare('DELETE FROM repartidor WHERE id_empleado = :id')->execute([':id' => $idRepartidorEmp]);
    }
    foreach ([$idVendedor, $idRepartidorEmp, $idAdmin] as $idEmp) {
        if ($idEmp !== null && $idEmp > 0) {
            $pdo->prepare('DELETE FROM empleado WHERE id_empleado = :id')->execute([':id' => $idEmp]);
        }
    }
    foreach ([$cookiesAdmin, $cookiesVendedor, $cookiesRepartidor] as $c) {
        if (file_exists($c)) {
            unlink($c);
        }
    }
}

echo "\nRESULTADO HU14: {$exitos}/{$totalPruebas} pruebas exitosas\n";
exit($exitos === $totalPruebas ? 0 : 1);
