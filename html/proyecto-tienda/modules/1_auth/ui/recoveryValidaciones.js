
/**
 * Validaciones independientes del DOM para HU2.
 */

// Verificar que el correo tenga contenido
export function verificarCorreo(correo) {
    return correo.trim().length > 0;
}

// Eliminar caracteres que no sean números
export function filtrarCodigo(codigo) {
    return codigo.replace(/\D/g, '');
}

// Verificar que el código tenga exactamente 6 dígitos
export function verificarCodigo(codigo) {
    return /^\d{6}$/.test(codigo);
}

// Verificar longitud mínima de contraseña
export function verificarLongitud(contrasena) {
    return contrasena.length >= 8;
}

// Verificar que contenga una mayúscula
export function verificarMayuscula(contrasena) {
    return /[A-Z]/.test(contrasena);
}

// Verificar que contenga un número
export function verificarNumero(contrasena) {
    return /[0-9]/.test(contrasena);
}

// Comparar contraseñas
export function verificarCoincidencia(contrasena, confirmacion) {
    return confirmacion.length > 0 && contrasena === confirmacion;
}

// Verificar todos los requisitos de la contraseña
export function validarNuevaContrasena(contrasena, confirmacion) {
    return (
        verificarLongitud(contrasena) &&
        verificarMayuscula(contrasena) &&
        verificarNumero(contrasena) &&
        verificarCoincidencia(contrasena, confirmacion)
    );
}