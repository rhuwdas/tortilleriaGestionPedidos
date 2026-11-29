<?php
/**
 * modules/1_auth/api/manage_users.php
 *
 * Endpoint POST para administrar usuarios y roles (HU14). Solo Administrador.
 *
 * Acciones (POST JSON):
 *  - listar:       devuelve todos los empleados (con rol), con búsqueda opcional (campo "busqueda").
 *  - roles:        devuelve los roles disponibles.
 *  - crear:        registra un empleado nuevo (rol, contraseña cifrada).
 *  - editar:       modifica nombre, apellidos, rol, usuario y email.
 *  - inhabilitar:  baja lógica (activo = 0); el login queda bloqueado.
 *  - habilitar:    reactiva un empleado (activo = 1).
 *
 * Cada acción relevante se registra en la bitácora de auditoría.
 * Mensaje exacto requerido: "El nombre de usuario ya está asignado a otro empleado".
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/../../../core/Database.php';
require_once __DIR__ . '/UserModel.php';

function responderUsuarios(bool $exito, string $mensaje, array $datos = [], int $codigo = 200): never
{
    http_response_code($codigo);
    echo json_encode(array_merge(['exito' => $exito, 'mensaje' => $mensaje], $datos), JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responderUsuarios(false, 'Método no permitido.', [], 405);
}

if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest') {
    responderUsuarios(false, 'Acceso no permitido.', [], 403);
}

if (
    ($_SESSION['tipo_usuario'] ?? '') !== 'empleado'
    || strtolower((string)($_SESSION['rol'] ?? '')) !== 'administrador'
) {
    responderUsuarios(false, 'No tienes permiso para administrar usuarios.', [], 403);
}

$datos = json_decode(file_get_contents('php://input'), true);
if (!is_array($datos)) {
    responderUsuarios(false, 'El cuerpo de la solicitud no es válido.', [], 400);
}

$accion = trim((string)($datos['accion'] ?? ''));

if (!in_array($accion, ['listar', 'roles', 'bitacora', 'crear', 'editar', 'inhabilitar', 'habilitar'], true)) {
    responderUsuarios(false, 'La acción solicitada no es válida.', [], 422);
}

try {
    $modelo    = new UserModel();
    $idAdmin   = (int)($_SESSION['id_empleado'] ?? $_SESSION['id_usuario'] ?? 0);

    // ─── listar ──────────────────────────────────────────────────────────────
    if ($accion === 'listar') {
        $busqueda = trim((string)($datos['busqueda'] ?? ''));
        responderUsuarios(true, 'Usuarios obtenidos.', [
            'usuarios' => $modelo->listarEmpleados($busqueda),
        ]);
    }

    // ─── roles ────────────────────────────────────────────────────────────────
    if ($accion === 'roles') {
        responderUsuarios(true, 'Roles obtenidos.', [
            'roles' => $modelo->listarRoles(),
        ]);
    }

    // ─── bitacora ─────────────────────────────────────────────────────────────
    if ($accion === 'bitacora') {
        responderUsuarios(true, 'Bitácora obtenida.', [
            'bitacora' => $modelo->listarBitacora(30),
        ]);
    }

    // ─── crear ───────────────────────────────────────────────────────────────
    if ($accion === 'crear') {
        $idRol     = filter_var($datos['id_rol'] ?? null, FILTER_VALIDATE_INT);
        $nombre    = trim((string)($datos['nombre'] ?? ''));
        $apellidos = trim((string)($datos['apellidos'] ?? ''));
        $usuario   = trim((string)($datos['usuario'] ?? ''));
        $email     = trim((string)($datos['email'] ?? ''));
        $contrasena = (string)($datos['contrasena'] ?? '');

        if ($idRol === false || $idRol === null || $idRol <= 0) {
            responderUsuarios(false, 'Selecciona un rol válido.', [], 422);
        }
        if (
            $nombre === '' || $apellidos === '' || $usuario === ''
            || $email === '' || $contrasena === ''
        ) {
            responderUsuarios(false, 'Todos los campos son obligatorios.', [], 422);
        }
        if (strlen($contrasena) < 8) {
            responderUsuarios(false, 'La contraseña debe tener al menos 8 caracteres.', [], 422);
        }

        $idNuevo = $modelo->crearEmpleado($nombre, $apellidos, $idRol, $usuario, $email, $contrasena);

        $rolNombre = '';
        foreach ($modelo->listarRoles() as $rol) {
            if ((int)$rol['id_rol'] === $idRol) {
                $rolNombre = $rol['rol'];
                break;
            }
        }
        $modelo->registrarBitacora(
            $idAdmin,
            'crear_usuario',
            "Usuario '{$usuario}' creado con rol {$rolNombre} (id {$idNuevo})"
        );

        http_response_code(201);
        responderUsuarios(true, 'Usuario creado correctamente.', [
            'usuario' => $modelo->obtenerEmpleadoPorId($idNuevo),
        ], 201);
    }

    // ─── editar ───────────────────────────────────────────────────────────────
    if ($accion === 'editar') {
        $idEmpleado = filter_var($datos['id_empleado'] ?? null, FILTER_VALIDATE_INT);
        $idRol      = filter_var($datos['id_rol'] ?? null, FILTER_VALIDATE_INT);
        $nombre     = trim((string)($datos['nombre'] ?? ''));
        $apellidos  = trim((string)($datos['apellidos'] ?? ''));
        $usuario    = trim((string)($datos['usuario'] ?? ''));
        $email      = trim((string)($datos['email'] ?? ''));

        if ($idEmpleado === false || $idEmpleado === null || $idEmpleado <= 0) {
            responderUsuarios(false, 'El empleado no es válido.', [], 422);
        }
        if ($idRol === false || $idRol === null || $idRol <= 0) {
            responderUsuarios(false, 'Selecciona un rol válido.', [], 422);
        }
        if ($nombre === '' || $apellidos === '' || $usuario === '' || $email === '') {
            responderUsuarios(false, 'Todos los campos son obligatorios.', [], 422);
        }

        $modelo->editarEmpleado($idEmpleado, $nombre, $apellidos, $idRol, $usuario, $email);

        $rolNombre = '';
        foreach ($modelo->listarRoles() as $rol) {
            if ((int)$rol['id_rol'] === $idRol) {
                $rolNombre = $rol['rol'];
                break;
            }
        }
        $modelo->registrarBitacora(
            $idAdmin,
            'editar_usuario',
            "Usuario '{$usuario}' (id {$idEmpleado}) editado; rol asignado: {$rolNombre}"
        );

        responderUsuarios(true, 'Usuario actualizado correctamente.', [
            'usuario' => $modelo->obtenerEmpleadoPorId($idEmpleado),
        ]);
    }

    // ─── inhabilitar ──────────────────────────────────────────────────────────
    if ($accion === 'inhabilitar') {
        $idEmpleado = filter_var($datos['id_empleado'] ?? null, FILTER_VALIDATE_INT);
        if ($idEmpleado === false || $idEmpleado === null || $idEmpleado <= 0) {
            responderUsuarios(false, 'El empleado no es válido.', [], 422);
        }

        $empleado = $modelo->obtenerEmpleadoPorId($idEmpleado);
        if ($empleado === null) {
            responderUsuarios(false, 'El empleado no existe.', [], 404);
        }
        if (strtolower((string)$empleado['rol']) === 'administrador') {
            $adminsActivos = 0;
            foreach ($modelo->listarEmpleados('administrador') as $e) {
                if ((int)$e['activo'] === 1) {
                    $adminsActivos++;
                }
            }
            if ($adminsActivos <= 1) {
                responderUsuarios(false, 'No puedes inhabilitar al único administrador activo.', [], 422);
            }
        }

        $modelo->inhabilitarEmpleado($idEmpleado);
        $modelo->registrarBitacora(
            $idAdmin,
            'inhabilitar_usuario',
            "Usuario '{$empleado['usuario']}' (id {$idEmpleado}) inhabilitado; su login queda bloqueado"
        );

        responderUsuarios(true, 'Usuario inhabilitado. Ya no puede iniciar sesión.', [
            'usuario' => $modelo->obtenerEmpleadoPorId($idEmpleado),
        ]);
    }

    // ─── habilitar ────────────────────────────────────────────────────────────
    if ($accion === 'habilitar') {
        $idEmpleado = filter_var($datos['id_empleado'] ?? null, FILTER_VALIDATE_INT);
        if ($idEmpleado === false || $idEmpleado === null || $idEmpleado <= 0) {
            responderUsuarios(false, 'El empleado no es válido.', [], 422);
        }

        $empleado = $modelo->obtenerEmpleadoPorId($idEmpleado);
        if ($empleado === null) {
            responderUsuarios(false, 'El empleado no existe.', [], 404);
        }

        $modelo->habilitarEmpleado($idEmpleado);
        $modelo->registrarBitacora(
            $idAdmin,
            'habilitar_usuario',
            "Usuario '{$empleado['usuario']}' (id {$idEmpleado}) habilitado"
        );

        responderUsuarios(true, 'Usuario habilitado.', [
            'usuario' => $modelo->obtenerEmpleadoPorId($idEmpleado),
        ]);
    }
} catch (UsuarioDuplicadoException $error) {
    responderUsuarios(false, $error->getMessage(), [], 409);
} catch (EmpleadoNoEncontradoException $error) {
    responderUsuarios(false, $error->getMessage(), [], 404);
} catch (InvalidArgumentException $error) {
    responderUsuarios(false, $error->getMessage(), [], 422);
} catch (Throwable $error) {
    error_log('manage_users.php: ' . $error->getMessage());
    responderUsuarios(false, 'No fue posible administrar el usuario.', [], 500);
}
