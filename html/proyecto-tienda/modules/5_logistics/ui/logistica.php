<?php
/** Vista móvil de entregas asignadas al repartidor autenticado (HU10). */

if (session_status() === PHP_SESSION_NONE) {
	session_start();
}

if (
	empty($_SESSION['id_usuario'])
	|| ($_SESSION['tipo_usuario'] ?? '') !== 'empleado'
	|| ($_SESSION['rol'] ?? '') !== 'Repartidor'
	|| (int)($_SESSION['id_repartidor'] ?? 0) <= 0
) {
	http_response_code(403);
	exit('Acceso exclusivo para repartidores con cuenta vinculada.');
}

$nombreRepartidor = htmlspecialchars(
	$_SESSION['nombre_usuario'] ?? $_SESSION['nombre'] ?? 'Repartidor',
	ENT_QUOTES,
	'UTF-8'
);
?>
<!DOCTYPE html>
<html lang="es">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Ruta de Entrega — Tortillería</title>
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
	<link rel="stylesheet" href="/proyecto-tienda/modules/5_logistics/ui/logistica.css">
	<script src="/proyecto-tienda/core/ApiManager.js" defer></script>
	<script src="/proyecto-tienda/modules/5_logistics/ui/mapRoutes.js" defer></script>
	<script src="/proyecto-tienda/modules/5_logistics/ui/deliveryUI.js" defer></script>
</head>
<body>
	<header class="barra-repartidor">
		<a class="marca-repartidor" href="/proyecto-tienda/?ruta=/logistica">
			<i class="bi bi-bicycle" aria-hidden="true"></i>
			<span>Tortillería Don Maíz</span>
		</a>
		<div class="cuenta-repartidor">
			<span><i class="bi bi-person-circle me-1" aria-hidden="true"></i><?= $nombreRepartidor ?></span>
			<a href="/proyecto-tienda/?ruta=/logout" aria-label="Cerrar sesión" title="Cerrar sesión">
				<i class="bi bi-box-arrow-right" aria-hidden="true"></i>
			</a>
		</div>
	</header>

	<main class="contenido-ruta">
		<section class="encabezado-ruta" aria-labelledby="titulo-ruta">
			<div>
				<p class="sobrelinea-ruta">ENTREGAS ASIGNADAS</p>
				<h1 id="titulo-ruta">Ruta de Entrega</h1>
				<p id="estado-ruta" class="estado-ruta" aria-live="polite">Cargando entregas…</p>
			</div>
			<button id="actualizar-ruta" class="boton-actualizar" type="button" aria-label="Actualizar ruta" title="Actualizar ruta">
				<i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
			</button>
		</section>

		<div id="alerta-ruta" class="alerta-ruta d-none" role="alert" aria-live="polite"></div>
		<section id="lista-entregas" class="lista-entregas" aria-label="Entregas asignadas">
			<p class="cargando-ruta">Cargando entregas…</p>
		</section>
	</main>

	<dialog id="dialogo-no-entrega" class="dialogo-no-entrega" aria-labelledby="titulo-no-entrega">
		<form id="formulario-no-entrega" novalidate>
			<h2 id="titulo-no-entrega">Reportar entrega no realizada</h2>
			<p id="pedido-no-entrega" class="pedido-no-entrega"></p>
			<label for="motivo-no-entrega" class="etiqueta-no-entrega">Motivo de la no entrega</label>
			<select id="motivo-no-entrega" class="selector-no-entrega" required>
				<option value="">Selecciona un motivo</option>
				<option value="Cliente ausente">Cliente ausente</option>
				<option value="Dirección incorrecta">Dirección incorrecta</option>
				<option value="Cliente rechazó el pedido">Cliente rechazó el pedido</option>
				<option value="Zona de difícil acceso">Zona de difícil acceso</option>
			</select>
			<p id="error-no-entrega" class="error-no-entrega d-none" role="alert" aria-live="polite"></p>
			<div class="acciones-no-entrega">
				<button type="button" id="cancelar-no-entrega" class="boton-secundario-no-entrega">Cancelar</button>
				<button type="submit" class="boton-confirmar-no-entrega">
					<i class="bi bi-x-circle" aria-hidden="true"></i> Confirmar no entrega
				</button>
			</div>
		</form>
	</dialog>
</body>
</html>