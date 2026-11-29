<?php
/**
 * modules/2_catalog/api/ProductModel.php
 *
 * Modelo del catálogo de productos (HU3).
 * Encapsula todas las consultas SQL relacionadas con la obtención de productos.
 * Todas las consultas usan PDO con prepared statements (AGENTS.md).
 *
 * Tabla real en BD: producto
 *   - id_producto  INT PK
 *   - nombre       VARCHAR(100)
 *   - precio_kilo  DECIMAL(10,2)
 *   - unidad       VARCHAR(30)
 *   - disponible   TINYINT(1)
 *
 * Vista disponible: vista_catalogo_web (solo productos con disponible = 1)
 */
class ProductModel
{
    /** @var PDO Instancia de conexión PDO */
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::obtenerInstancia()->obtenerConexion();
    }

    /**
     * Devuelve el listado de productos con filtros opcionales.
     *
     * @param array $filtros {
     *   @type bool   $soloDisponible true para devolver solo productos disponibles.
     *   @type string $busqueda       Texto libre para buscar en nombre.
     * }
     * @return array Listado de productos como arrays asociativos.
     */
    public function obtenerTodos(array $filtros = []): array
    {
        $condiciones = [];
        $parametros  = [];

        // Filtro de disponibilidad
        if (!empty($filtros['soloDisponible'])) {
            $condiciones[] = 'p.disponible = 1';
        }

        // Filtro de búsqueda por nombre
        if (!empty($filtros['busqueda'])) {
            $condiciones[] = 'p.nombre LIKE :busqueda';
            $parametros[':busqueda'] = '%' . trim($filtros['busqueda']) . '%';
        }

        $clausulaWhere = count($condiciones) > 0
            ? 'WHERE ' . implode(' AND ', $condiciones)
            : '';

        $sql = "SELECT
                    p.id_producto   AS id,
                    p.nombre,
                    p.precio_kilo,
                    p.unidad,
                    p.imagen_url,
                    p.disponible
                FROM producto p
                {$clausulaWhere}
                ORDER BY p.nombre ASC";

        $sentencia = $this->pdo->prepare($sql);

        foreach ($parametros as $clave => $valor) {
            $sentencia->bindValue($clave, $valor, PDO::PARAM_STR);
        }

        $sentencia->execute();
        return $sentencia->fetchAll();
    }

    /**
     * Devuelve solo los productos disponibles (disponible = 1).
     * Usa la vista vista_catalogo_web de la BD.
     *
     * @return array Listado de productos disponibles.
     */
    public function obtenerDisponibles(): array
    {
        $sentencia = $this->pdo->prepare(
            'SELECT id_producto AS id, producto AS nombre, precio_kilo, unidad, disponible
               FROM vista_catalogo_web
              ORDER BY producto ASC'
        );
        $sentencia->execute();
        return $sentencia->fetchAll();
    }

    /**
     * Devuelve la lista de unidades distintas para el filtro del catálogo.
     *
     * @return array Lista de strings con las unidades (ej. "kilo", "pieza").
     */
    public function obtenerUnidades(): array
    {
        $sentencia = $this->pdo->prepare(
            'SELECT DISTINCT unidad
               FROM producto
              WHERE unidad IS NOT NULL
              ORDER BY unidad ASC'
        );
        $sentencia->execute();
        return $sentencia->fetchAll(PDO::FETCH_COLUMN, 0);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Métodos de administración (HU13)
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Devuelve todos los productos (activos e inactivos) para el panel de administración.
     *
     * @return array<int, array<string, mixed>>
     */
    public function obtenerTodosAdmin(): array
    {
        $sentencia = $this->pdo->prepare(
            'SELECT id_producto AS id, nombre, precio_kilo, unidad, imagen_url, disponible
               FROM producto
              ORDER BY nombre ASC'
        );
        $sentencia->execute();
        return $sentencia->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Devuelve un producto por su ID (activo o inactivo).
     *
     * @param int $idProducto
     * @return array<string, mixed>|null
     */
    public function obtenerPorId(int $idProducto): ?array
    {
        $sentencia = $this->pdo->prepare(
            'SELECT id_producto AS id, nombre, precio_kilo, unidad, imagen_url, disponible
               FROM producto
              WHERE id_producto = :id_producto
              LIMIT 1'
        );
        $sentencia->execute([':id_producto' => $idProducto]);
        $fila = $sentencia->fetch(PDO::FETCH_ASSOC);
        return $fila === false ? null : $fila;
    }

    /**
     * Crea un producto nuevo.
     *
     * @param string      $nombre     Nombre del producto.
     * @param float       $precioKilo Precio por unidad (> 0).
     * @param string      $unidad     Unidad de medida (ej. "kilo", "pieza").
     * @param string|null $imagenUrl  Ruta relativa opcional de la fotografía.
     * @return int                    ID del producto creado.
     * @throws InvalidArgumentException si el precio es <= 0.
     */
    public function crearProducto(
        string $nombre,
        float $precioKilo,
        string $unidad,
        ?string $imagenUrl = null
    ): int {
        $nombre = trim($nombre);
        $unidad = trim($unidad);
        $imagenUrl = $imagenUrl !== null ? trim($imagenUrl) : null;
        if ($imagenUrl === '') {
            $imagenUrl = null;
        }

        if ($nombre === '') {
            throw new InvalidArgumentException('El nombre del producto es obligatorio.');
        }
        if ($precioKilo <= 0.0) {
            throw new InvalidArgumentException('El precio debe ser un monto mayor a cero');
        }

        $sentencia = $this->pdo->prepare(
            "INSERT INTO producto (nombre, precio_kilo, unidad, imagen_url, disponible)
             VALUES (:nombre, :precio_kilo, :unidad, :imagen_url, 1)"
        );
        $sentencia->execute([
            ':nombre'      => $nombre,
            ':precio_kilo' => number_format($precioKilo, 2, '.', ''),
            ':unidad'      => $unidad,
            ':imagen_url'  => $imagenUrl,
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Edita nombre, precio, unidad y opcionalmente fotografía de un producto existente.
     *
     * @param int         $idProducto
     * @param string      $nombre
     * @param float       $precioKilo Precio por unidad (> 0).
     * @param string      $unidad
     * @param string|null $imagenUrl  Si es distinto de null actualiza la fotografía.
     * @return bool       true si se modificó al menos una fila.
     * @throws InvalidArgumentException si el precio es <= 0 o el nombre está vacío.
     */
    public function editarProducto(
        int $idProducto,
        string $nombre,
        float $precioKilo,
        string $unidad,
        ?string $imagenUrl = null
    ): bool {
        $nombre = trim($nombre);
        $unidad = trim($unidad);

        if ($nombre === '') {
            throw new InvalidArgumentException('El nombre del producto es obligatorio.');
        }
        if ($precioKilo <= 0.0) {
            throw new InvalidArgumentException('El precio debe ser un monto mayor a cero');
        }

        if ($imagenUrl !== null) {
            $imagenUrlLimpia = trim($imagenUrl) !== '' ? trim($imagenUrl) : null;
            $sentencia = $this->pdo->prepare(
                'UPDATE producto
                    SET nombre      = :nombre,
                        precio_kilo = :precio_kilo,
                        unidad      = :unidad,
                        imagen_url  = :imagen_url
                  WHERE id_producto = :id_producto'
            );
            $sentencia->execute([
                ':nombre'      => $nombre,
                ':precio_kilo' => number_format($precioKilo, 2, '.', ''),
                ':unidad'      => $unidad,
                ':imagen_url'  => $imagenUrlLimpia,
                ':id_producto' => $idProducto,
            ]);
            return $sentencia->rowCount() > 0;
        }

        $sentencia = $this->pdo->prepare(
            'UPDATE producto
                SET nombre      = :nombre,
                    precio_kilo = :precio_kilo,
                    unidad      = :unidad
              WHERE id_producto = :id_producto'
        );
        $sentencia->execute([
            ':nombre'      => $nombre,
            ':precio_kilo' => number_format($precioKilo, 2, '.', ''),
            ':unidad'      => $unidad,
            ':id_producto' => $idProducto,
        ]);
        return $sentencia->rowCount() > 0;
    }

    /**
     * Desactiva un producto (baja lógica: disponible = 0).
     * El producto se oculta del catálogo público pero se conserva en la BD.
     *
     * @param int $idProducto
     * @return bool true si se modificó al menos una fila.
     */
    public function desactivarProducto(int $idProducto): bool
    {
        $sentencia = $this->pdo->prepare(
            'UPDATE producto SET disponible = 0 WHERE id_producto = :id_producto'
        );
        $sentencia->execute([':id_producto' => $idProducto]);
        return $sentencia->rowCount() > 0;
    }

    /**
     * Activa un producto previamente desactivado (disponible = 1).
     *
     * @param int $idProducto
     * @return bool true si se modificó al menos una fila.
     */
    public function activarProducto(int $idProducto): bool
    {
        $sentencia = $this->pdo->prepare(
            'UPDATE producto SET disponible = 1 WHERE id_producto = :id_producto'
        );
        $sentencia->execute([':id_producto' => $idProducto]);
        return $sentencia->rowCount() > 0;
    }
}
