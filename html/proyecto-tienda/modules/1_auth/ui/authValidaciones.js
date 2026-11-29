/**
 * Verifica que ambos campos tengan contenido.
 * No depende del DOM.
 */
export function verificarCampos(correo, contrasena) {
    return correo.trim() !== '' && contrasena !== '';
}


// Eliminar caracteres que no sean números
export function filtrarCodigo(codigo) {
    return codigo.replace(/\D/g, '');
}
