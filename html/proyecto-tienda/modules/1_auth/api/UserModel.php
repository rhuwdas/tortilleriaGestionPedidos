<?php
/**
 * modules/1_auth/api/UserModel.php
 *
 * Modelo de administración de usuarios (HU14).
 *
 * Operaciones:
 *  - Listar, buscar, crear y editar empleados.
 *  - Baja lógica (inhabilitar): activo = 0, bloquea el login sin borrar datos.
 *  - Bitácora de auditoría: registra en la tabla `bitacora` cada acción relevante.
 *
 * Tabla `empleado`:
 *   id_empleado, nombre, apellidos, id_rol, usuario, password_hash, email, activo, ultimo_login
 *
 * Tabla `rol`:
 *   id_rol, rol
 *
 * Tabla `bitacora` (se crea con IF NOT EXISTS para ser idempotente):
 *   id_bitacora, fecha, id_empleado_admin, accion, detalle
 */

require_once __DIR__ . '/../../../core/Database.php';

/** Nombre de usuario duplicado. */
class UsuarioDuplicadoException extends RuntimeException {}

/** No existe el empleado solicitado. */
class EmpleadoNoEncontradoException extends RuntimeException {}

class UserModel
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::obtenerInstancia()->obtenerConexion();
        $this->crearTablaBitacoraIfNotExists();
    }

    // ─── Bitácora ─────────────────────────────────────────────────────────────

    /**
     * Crea la tabla bitacora si no existe.
     * Se ejecuta en cada instancia para garantizar que siempre esté disponible.
     */
    private function crearTablaBitacoraIfNotExists(): void
    {
        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS bitacora (
                id_bitacora       INT          NOT NULL AUTO_INCREMENT,
                fecha             DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                id_empleado_admin INT          NOT NULL,
                accion            VARCHAR(50)  NOT NULL,
                detalle           VARCHAR(500) NOT NULL,
                PRIMARY KEY (id_bitacora),
                KEY idx_bitacora_admin (id_empleado_admin),
                KEY idx_bitacora_fecha (fecha)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    /**
     * Registra una acción en la bitácora de auditoría.
     *
     * @param int    $idAdmin  ID del Administrador que ejecutó la acción.
     * @param string $accion   Nombre corto de la acción (ej. 'crear_usuario').
     * @param string $detalle  Descripción legible (ej. 'Usuario vendedor01 creado').
     */
    public function registrarBitacora(int $idAdmin, string $accion, string $detalle): void
    {
        try {
            $sentencia = $this->pdo->prepare(
                "INSERT INTO bitacora (id_empleado_admin, accion, detalle)
                 VALUES (:id_empleado_admin, :accion, :detalle)"
            );
            $sentencia->execute([
                ':id_empleado_admin' => $idAdmin,
                ':accion'            => $accion,
                ':detalle'           => substr($detalle, 0, 500),
            ]);
        } catch (Throwable $error) {
            error_log('UserModel::registrarBitacora: ' . $error->getMessage());
        }
    }

    /**
     * Devuelve los registros más recientes de la bitácora de auditoría.
     *
     * @param int $limite Cantidad máxima de registros.
     * @return array<int, array<string, mixed>>
     */
    public function listarBitacora(int $limite = 30): array
    {
        $sentencia = $this->pdo->prepare(
            "SELECT b.id_bitacora,
                    b.fecha,
                    b.id_empleado_admin,
                    CONCAT(COALESCE(e.nombre, 'Admin'), ' ', COALESCE(e.apellidos, '')) AS administrador,
                    b.accion,
                    b.detalle
               FROM bitacora b
               LEFT JOIN empleado e ON e.id_empleado = b.id_empleado_admin
              ORDER BY b.id_bitacora DESC
              LIMIT :limite"
        );
        $sentencia->bindValue(':limite', max(1, min(100, $limite)), PDO::PARAM_INT);
        $sentencia->execute();
        return $sentencia->fetchAll(PDO::FETCH_ASSOC);
    }

    // ─── Consultas ────────────────────────────────────────────────────────────

    /**
     * Devuelve todos los empleados con su rol. Excluye clientes.
     * Permite buscar por nombre o rol.
     *
     * @param string $busqueda Texto libre; filtra por nombre completo o nombre de rol.
     * @return array<int, array<string, mixed>>
     */
    public function listarEmpleados(string $busqueda = ''): array
    {
        $busqueda = trim($busqueda);
        $sql = "SELECT e.id_empleado,
                       e.nombre,
                       e.apellidos,
                       e.usuario,
                       e.email,
                       e.activo,
                       e.ultimo_login,
                       r.id_rol,
                       r.rol
                  FROM empleado e
                  INNER JOIN rol r ON r.id_rol = e.id_rol";

        $parametros = [];
        if ($busqueda !== '') {
            $sql .= " WHERE (CONCAT(e.nombre, ' ', e.apellidos) LIKE :busqueda
                           OR LOWER(r.rol) LIKE :busqueda_rol)";
            $parametros[':busqueda']     = '%' . $busqueda . '%';
            $parametros[':busqueda_rol'] = '%' . strtolower($busqueda) . '%';
        }

        $sql .= " ORDER BY e.activo DESC, e.nombre ASC, e.apellidos ASC";

        $sentencia = $this->pdo->prepare($sql);
        $sentencia->execute($parametros);
        return $sentencia->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Devuelve un empleado por ID.
     *
     * @return array<string, mixed>|null
     */
    public function obtenerEmpleadoPorId(int $idEmpleado): ?array
    {
        $sentencia = $this->pdo->prepare(
            "SELECT e.id_empleado, e.nombre, e.apellidos, e.usuario, e.email,
                    e.activo, e.ultimo_login, r.id_rol, r.rol
               FROM empleado e
               INNER JOIN rol r ON r.id_rol = e.id_rol
              WHERE e.id_empleado = :id_empleado
              LIMIT 1"
        );
        $sentencia->execute([':id_empleado' => $idEmpleado]);
        $fila = $sentencia->fetch(PDO::FETCH_ASSOC);
        return $fila === false ? null : $fila;
    }

    /**
     * Devuelve todos los roles disponibles.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarRoles(): array
    {
        $sentencia = $this->pdo->prepare('SELECT id_rol, rol FROM rol ORDER BY rol ASC');
        $sentencia->execute();
        return $sentencia->fetchAll(PDO::FETCH_ASSOC);
    }

    // ─── Escritura ────────────────────────────────────────────────────────────

    /**
     * Crea un empleado nuevo.
     *
     * @param string $nombre
     * @param string $apellidos
     * @param int    $idRol
     * @param string $usuario    Nombre de usuario único.
     * @param string $email      Correo único.
     * @param string $contrasena Contraseña en texto plano; se hashea con bcrypt.
     * @return int               ID del empleado creado.
     * @throws UsuarioDuplicadoException si el nombre de usuario ya está en uso.
     */
    public function crearEmpleado(
        string $nombre,
        string $apellidos,
        int $idRol,
        string $usuario,
        string $email,
        string $contrasena
    ): int {
        $this->validarCamposObligatorios($nombre, $apellidos, $usuario, $email, $contrasena);

        $this->pdo->beginTransaction();
        try {
            $this->verificarUsuarioUnico($usuario, 0);
            $this->verificarEmailUnico($email, 0);

            $sentencia = $this->pdo->prepare(
                "INSERT INTO empleado (nombre, apellidos, id_rol, usuario, password_hash, email, activo)
                 VALUES (:nombre, :apellidos, :id_rol, :usuario, :password_hash, :email, 1)"
            );
            $sentencia->execute([
                ':nombre'        => trim($nombre),
                ':apellidos'     => trim($apellidos),
                ':id_rol'        => $idRol,
                ':usuario'       => trim($usuario),
                ':password_hash' => password_hash($contrasena, PASSWORD_DEFAULT),
                ':email'         => trim($email),
            ]);
            $idNuevo = (int)$this->pdo->lastInsertId();
            $this->sincronizarVinculoRepartidor($idNuevo, trim($nombre), trim($apellidos), $idRol);
            $this->pdo->commit();
            return $idNuevo;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    /**
     * Edita nombre, apellidos, rol, usuario y email de un empleado.
     * No cambia la contraseña (usar cambiarContrasena para eso).
     *
     * @throws UsuarioDuplicadoException si el nuevo nombre de usuario ya está en uso por otro.
     * @throws EmpleadoNoEncontradoException si el empleado no existe.
     */
    public function editarEmpleado(
        int $idEmpleado,
        string $nombre,
        string $apellidos,
        int $idRol,
        string $usuario,
        string $email
    ): void {
        $nombre    = trim($nombre);
        $apellidos = trim($apellidos);
        $usuario   = trim($usuario);
        $email     = trim($email);

        if ($nombre === '' || $apellidos === '' || $usuario === '' || $email === '') {
            throw new InvalidArgumentException('Todos los campos son obligatorios.');
        }

        $this->pdo->beginTransaction();
        try {
            $existente = $this->obtenerEmpleadoPorId($idEmpleado);
            if ($existente === null) {
                throw new EmpleadoNoEncontradoException("El empleado #{$idEmpleado} no existe.");
            }

            $this->verificarUsuarioUnico($usuario, $idEmpleado);
            $this->verificarEmailUnico($email, $idEmpleado);

            $sentencia = $this->pdo->prepare(
                "UPDATE empleado
                    SET nombre    = :nombre,
                        apellidos = :apellidos,
                        id_rol    = :id_rol,
                        usuario   = :usuario,
                        email     = :email
                  WHERE id_empleado = :id_empleado"
            );
            $sentencia->execute([
                ':nombre'      => $nombre,
                ':apellidos'   => $apellidos,
                ':id_rol'      => $idRol,
                ':usuario'     => $usuario,
                ':email'       => $email,
                ':id_empleado' => $idEmpleado,
            ]);
            $this->sincronizarVinculoRepartidor($idEmpleado, $nombre, $apellidos, $idRol);
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    /**
     * Inhabilita un empleado (baja lógica: activo = 0).
     * El empleado no puede iniciar sesión pero sus registros se conservan.
     *
     * @throws EmpleadoNoEncontradoException
     */
    public function inhabilitarEmpleado(int $idEmpleado): void
    {
        $existente = $this->obtenerEmpleadoPorId($idEmpleado);
        if ($existente === null) {
            throw new EmpleadoNoEncontradoException("El empleado #{$idEmpleado} no existe.");
        }
        $this->pdo->prepare(
            'UPDATE empleado SET activo = 0 WHERE id_empleado = :id_empleado'
        )->execute([':id_empleado' => $idEmpleado]);
    }

    /**
     * Habilita un empleado previamente inhabilitado (activo = 1).
     *
     * @throws EmpleadoNoEncontradoException
     */
    public function habilitarEmpleado(int $idEmpleado): void
    {
        $existente = $this->obtenerEmpleadoPorId($idEmpleado);
        if ($existente === null) {
            throw new EmpleadoNoEncontradoException("El empleado #{$idEmpleado} no existe.");
        }
        $this->pdo->prepare(
            'UPDATE empleado SET activo = 1 WHERE id_empleado = :id_empleado'
        )->execute([':id_empleado' => $idEmpleado]);
    }

    // ─── Validaciones privadas ────────────────────────────────────────────────

    /**
     * Lanza UsuarioDuplicadoException si el usuario ya existe para otro empleado.
     */
    private function verificarUsuarioUnico(string $usuario, int $idExcluir): void
    {
        $sentencia = $this->pdo->prepare(
            "SELECT id_empleado FROM empleado
              WHERE LOWER(TRIM(usuario)) = LOWER(TRIM(:usuario))
                AND id_empleado <> :id_excluir
              LIMIT 1"
        );
        $sentencia->execute([
            ':usuario'    => $usuario,
            ':id_excluir' => $idExcluir,
        ]);
        if ($sentencia->fetchColumn() !== false) {
            throw new UsuarioDuplicadoException(
                'El nombre de usuario ya está asignado a otro empleado'
            );
        }
    }

    /**
     * Lanza InvalidArgumentException si el correo ya está en uso por otro empleado.
     */
    private function verificarEmailUnico(string $email, int $idExcluir): void
    {
        $sentencia = $this->pdo->prepare(
            "SELECT id_empleado FROM empleado
              WHERE LOWER(TRIM(email)) = LOWER(TRIM(:email))
                AND id_empleado <> :id_excluir
              LIMIT 1"
        );
        $sentencia->execute([
            ':email'      => $email,
            ':id_excluir' => $idExcluir,
        ]);
        if ($sentencia->fetchColumn() !== false) {
            throw new InvalidArgumentException(
                'El correo electrónico ya está asignado a otro empleado.'
            );
        }
    }

    /**
     * Si el rol asignado es Repartidor, garantiza que exista el registro vinculado
     * en la tabla `repartidor` para que pueda autenticarse y consultar su ruta.
     */
    private function sincronizarVinculoRepartidor(
        int $idEmpleado,
        string $nombre,
        string $apellidos,
        int $idRol
    ): void {
        $consultaRol = $this->pdo->prepare('SELECT LOWER(rol) FROM rol WHERE id_rol = :id_rol LIMIT 1');
        $consultaRol->execute([':id_rol' => $idRol]);
        $nombreRol = (string)$consultaRol->fetchColumn();

        if ($nombreRol !== 'repartidor') {
            return;
        }

        $consultaExistente = $this->pdo->prepare(
            'SELECT id_repartidor FROM repartidor WHERE id_empleado = :id_empleado LIMIT 1'
        );
        $consultaExistente->execute([':id_empleado' => $idEmpleado]);
        $idRepartidor = $consultaExistente->fetchColumn();

        if ($idRepartidor === false) {
            $this->pdo->prepare(
                "INSERT INTO repartidor (id_empleado, nombre, apellidos, estado)
                 VALUES (:id_empleado, :nombre, :apellidos, 'Disponible')"
            )->execute([
                ':id_empleado' => $idEmpleado,
                ':nombre'      => $nombre,
                ':apellidos'   => $apellidos,
            ]);
        } else {
            $this->pdo->prepare(
                'UPDATE repartidor SET nombre = :nombre, apellidos = :apellidos WHERE id_repartidor = :id_repartidor'
            )->execute([
                ':nombre'        => $nombre,
                ':apellidos'     => $apellidos,
                ':id_repartidor' => (int)$idRepartidor,
            ]);
        }
    }

    private function validarCamposObligatorios(
        string $nombre,
        string $apellidos,
        string $usuario,
        string $email,
        string $contrasena
    ): void {
        if (
            trim($nombre) === ''    ||
            trim($apellidos) === '' ||
            trim($usuario) === ''   ||
            trim($email) === ''     ||
            $contrasena === ''
        ) {
            throw new InvalidArgumentException('Todos los campos son obligatorios.');
        }
    }
}
