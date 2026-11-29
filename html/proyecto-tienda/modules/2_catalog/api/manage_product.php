<?php
/**
 * modules/2_catalog/api/manage_product.php
 *
 * Endpoint POST para administrar el catálogo de productos (HU13).
 * Solo accesible por usuarios con rol Administrador.
 *
 * Acciones (POST JSON):
 *  - crear:      crea un producto nuevo.
 *  - editar:     modifica nombre, precio y unidad de un producto existente.
 *  - desactivar: baja lógica (disponible = 0), oculta del catálogo público.
 *  - activar:    reactiva un producto desactivado (disponible = 1).
 *  - listar:     devuelve todos los productos (activos e inactivos) para el panel.
 *
 * Validaciones:
 *  - precio debe ser estrictamente mayor a 0.00
 *    → mensaje exacto: "El precio debe ser un monto mayor a cero"
 *  - nombre obligatorio y no vacío.
 *
 * Respuesta JSON:
 *  { "exito": true|false, "mensaje": "...", "producto"?: {...}, "productos"?: [...] }
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/../../../core/Database.php';
require_once __DIR__ . '/ProductModel.php';

// ─── Función auxiliar ─────────────────────────────────────────────────────────

function responderProducto(bool $exito, string $mensaje, array $extras = [], int $codigo = 200): never
{
    http_response_code($codigo);
    echo json_encode(array_merge(['exito' => $exito, 'mensaje' => $mensaje], $extras), JSON_UNESCAPED_UNICODE);
    exit;
}

// ─── Validaciones de acceso ───────────────────────────────────────────────────

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responderProducto(false, 'Método no permitido.', [], 405);
}

if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest') {
    responderProducto(false, 'Acceso no permitido.', [], 403);
}

if (
    ($_SESSION['tipo_usuario'] ?? '') !== 'empleado'
    || strtolower((string)($_SESSION['rol'] ?? '')) !== 'administrador'
) {
    responderProducto(false, 'No tienes permiso para administrar el catálogo.', [], 403);
}

// ─── Lectura de datos (JSON o multipart/form-data para carga de foto) ─────────

$tipoContenido = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
$esMultipart = str_contains($tipoContenido, 'multipart/form-data');

if ($esMultipart) {
    $datos = $_POST;
} else {
    $datos = json_decode(file_get_contents('php://input'), true);
}

if (!is_array($datos)) {
    responderProducto(false, 'El cuerpo de la solicitud no es válido.', [], 400);
}

/**
 * Procesa y guarda una fotografía subida en $_FILES['foto'] si existe.
 *
 * @return string|null Ruta relativa pública o null si no se subió archivo.
 */
function guardarFotoProducto(): ?string
{
    if (empty($_FILES['foto']) || ($_FILES['foto']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    $archivo = $_FILES['foto'];
    if (($archivo['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        throw new InvalidArgumentException('No fue posible subir la fotografía del producto.');
    }

    if (($archivo['size'] ?? 0) > 3 * 1024 * 1024) {
        throw new InvalidArgumentException('La fotografía no debe superar los 3 MB.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($archivo['tmp_name']);
    $extensiones = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    if (!isset($extensiones[$mime])) {
        throw new InvalidArgumentException('Formato de imagen no permitido. Usa JPG, PNG o WEBP.');
    }

    $directorio = __DIR__ . '/../uploads';
    if (!is_dir($directorio) && !mkdir($directorio, 0775, true)) {
        throw new RuntimeException('No se pudo preparar la carpeta de imágenes.');
    }

    $nombreArchivo = 'prod_' . bin2hex(random_bytes(8)) . '.' . $extensiones[$mime];
    $rutaDestino = $directorio . '/' . $nombreArchivo;

    if (!move_uploaded_file($archivo['tmp_name'], $rutaDestino)) {
        throw new RuntimeException('No se pudo guardar la fotografía en el servidor.');
    }

    return '/proyecto-tienda/modules/2_catalog/uploads/' . $nombreArchivo;
}

$accion = trim((string)($datos['accion'] ?? ''));

if (!in_array($accion, ['crear', 'editar', 'desactivar', 'activar', 'listar'], true)) {
    responderProducto(false, 'La acción solicitada no es válida.', [], 422);
}

// ─── Lógica por acción ────────────────────────────────────────────────────────

try {
    $modelo = new ProductModel();

    // ── listar ────────────────────────────────────────────────────────────────
    if ($accion === 'listar') {
        responderProducto(true, 'Productos obtenidos.', [
            'productos' => $modelo->obtenerTodosAdmin(),
        ]);
    }

    // ── desactivar ────────────────────────────────────────────────────────────
    if ($accion === 'desactivar') {
        $idProducto = filter_var($datos['id_producto'] ?? null, FILTER_VALIDATE_INT);
        if ($idProducto === false || $idProducto === null || $idProducto <= 0) {
            responderProducto(false, 'El ID del producto no es válido.', [], 422);
        }
        $producto = $modelo->obtenerPorId($idProducto);
        if ($producto === null) {
            responderProducto(false, 'El producto no existe.', [], 404);
        }
        $modelo->desactivarProducto($idProducto);
        responderProducto(true, 'Producto desactivado correctamente.', [
            'producto' => $modelo->obtenerPorId($idProducto),
        ]);
    }

    // ── activar ───────────────────────────────────────────────────────────────
    if ($accion === 'activar') {
        $idProducto = filter_var($datos['id_producto'] ?? null, FILTER_VALIDATE_INT);
        if ($idProducto === false || $idProducto === null || $idProducto <= 0) {
            responderProducto(false, 'El ID del producto no es válido.', [], 422);
        }
        $producto = $modelo->obtenerPorId($idProducto);
        if ($producto === null) {
            responderProducto(false, 'El producto no existe.', [], 404);
        }
        $modelo->activarProducto($idProducto);
        responderProducto(true, 'Producto activado correctamente.', [
            'producto' => $modelo->obtenerPorId($idProducto),
        ]);
    }

    // ── crear / editar ────────────────────────────────────────────────────────
    $nombre = trim((string)($datos['nombre'] ?? ''));
    $unidad = trim((string)($datos['unidad'] ?? ''));
    $precio = $datos['precio_kilo'] ?? null;

    if ($nombre === '') {
        responderProducto(false, 'El nombre del producto es obligatorio.', [], 422);
    }

    if (!is_numeric($precio) || !is_finite((float)$precio)) {
        responderProducto(false, 'El precio debe ser un monto mayor a cero', [], 422);
    }

    $precioFloat = (float)$precio;
    if ($precioFloat <= 0.0) {
        responderProducto(false, 'El precio debe ser un monto mayor a cero', [], 422);
    }

    $imagenUrl = guardarFotoProducto();
    if ($imagenUrl === null && array_key_exists('imagen_url', $datos)) {
        $imagenUrl = $datos['imagen_url'] !== null ? trim((string)$datos['imagen_url']) : null;
    }

    if ($accion === 'crear') {
        $idNuevo = $modelo->crearProducto($nombre, $precioFloat, $unidad, $imagenUrl);
        http_response_code(201);
        responderProducto(true, 'Producto creado correctamente.', [
            'producto' => $modelo->obtenerPorId($idNuevo),
        ], 201);
    }

    // accion === 'editar'
    $idProducto = filter_var($datos['id_producto'] ?? null, FILTER_VALIDATE_INT);
    if ($idProducto === false || $idProducto === null || $idProducto <= 0) {
        responderProducto(false, 'El ID del producto no es válido.', [], 422);
    }
    if ($modelo->obtenerPorId($idProducto) === null) {
        responderProducto(false, 'El producto no existe.', [], 404);
    }
    $modelo->editarProducto($idProducto, $nombre, $precioFloat, $unidad, $imagenUrl);
    responderProducto(true, 'Producto actualizado correctamente.', [
        'producto' => $modelo->obtenerPorId($idProducto),
    ]);
} catch (InvalidArgumentException $error) {
    responderProducto(false, $error->getMessage(), [], 422);
} catch (Throwable $error) {
    error_log('manage_product.php: ' . $error->getMessage());
    responderProducto(false, 'Error interno del servidor.', [], 500);
}
