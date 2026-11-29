<?php
/** Vista de apertura y cierre de caja para Vendedor y Cajero (HU12). */

if (session_status() === PHP_SESSION_NONE) {
	session_start();
}

if (
	($_SESSION['tipo_usuario'] ?? '') !== 'empleado'
	|| !in_array($_SESSION['rol'] ?? '', ['Vendedor', 'Cajero'], true)
	|| (int)($_SESSION['id_empleado'] ?? 0) <= 0
) {
	http_response_code(403);
	exit('Acceso reservado para personal de ventas.');
}

$nombreUsuario = htmlspecialchars(
	$_SESSION['nombre_usuario'] ?? $_SESSION['nombre'] ?? 'Personal de ventas',
	ENT_QUOTES,
	'UTF-8'
);
$rolUsuario = htmlspecialchars($_SESSION['rol'], ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="es">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Apertura y Cierre de Caja — Tortillería</title>
	<link
		rel="stylesheet"
		href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
		integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH"
		crossorigin="anonymous"
	>
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
	<link rel="stylesheet" href="/proyecto-tienda/modules/6_cash/ui/cierreCaja.css">
	<script src="/proyecto-tienda/core/ApiManager.js" defer></script>
	<script src="/proyecto-tienda/modules/6_cash/ui/cierreCajaService.js" defer></script>
	<script src="/proyecto-tienda/modules/6_cash/ui/cierreCajaUI.js" defer></script>
</head>
<body>
	<header class="barra-caja">
		<div class="container-fluid contenido-caja d-flex align-items-center justify-content-between flex-wrap gap-3">
			<a class="marca-caja" href="/proyecto-tienda/?ruta=/pos">
				<i class="bi bi-cash-stack" aria-hidden="true"></i>
				<span>Tortillería Don Maíz</span>
			</a>
			<div class="usuario-caja">
				<span><i class="bi bi-person-circle me-1" aria-hidden="true"></i><?= $nombreUsuario ?> · <?= $rolUsuario ?></span>
				<a href="/proyecto-tienda/?ruta=/pos" class="btn btn-sm btn-outline-light">
					<i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Volver al POS
				</a>
				<a href="/proyecto-tienda/?ruta=/logout" class="btn btn-sm btn-outline-light">
					<i class="bi bi-box-arrow-right me-1" aria-hidden="true"></i>Salir
				</a>
			</div>
		</div>
	</header>

	<main id="cierre-caja" class="container contenido-cierre">
		<header class="encabezado-caja">
			<div>
				<p class="sobrelinea-caja">CONTROL DE EFECTIVO</p>
				<h1>Apertura y cierre de caja</h1>
			</div>
			<p id="estado-turno" class="estado-turno" aria-live="polite">Consultando turno…</p>
		</header>

		<div id="alerta-cierre" class="alert d-none" role="alert" aria-live="polite"></div>

		<section id="panel-apertura" class="panel-caja d-none" aria-labelledby="titulo-apertura">
			<h2 id="titulo-apertura">Apertura de caja</h2>
			<p class="texto-ayuda">Registra el monto inicial en efectivo para comenzar el turno.</p>
			<form id="formulario-apertura" novalidate>
				<label for="monto-inicial" class="form-label">Monto inicial</label>
				<div class="grupo-monto">
					<span aria-hidden="true">$</span>
					<input
						id="monto-inicial"
						type="number"
						min="0"
						step="0.01"
						inputmode="decimal"
						class="form-control"
						placeholder="0.00"
						required
					>
				</div>
				<p id="error-apertura" class="error-campo d-none" role="alert" aria-live="polite"></p>
				<button type="submit" id="boton-abrir-caja" class="btn boton-primario-caja">
					<i class="bi bi-unlock me-1" aria-hidden="true"></i>Iniciar turno
				</button>
			</form>
		</section>

		<section id="panel-cierre" class="d-none" aria-labelledby="titulo-cierre">
			<div class="panel-caja">
				<div class="resumen-encabezado">
					<div>
						<h2 id="titulo-cierre">Cierre de caja</h2>
						<p id="apertura-cierre" class="texto-ayuda"></p>
					</div>
					<span class="insignia-abierta">Turno abierto</span>
				</div>

				<div class="grid-resumen">
					<article class="tarjeta-resumen">
						<span>Ventas de mostrador</span>
						<strong id="ventas-mostrador">$0.00</strong>
					</article>
					<article class="tarjeta-resumen">
						<span>Cobros de repartidores</span>
						<strong id="cobros-repartidor">$0.00</strong>
					</article>
					<article class="tarjeta-resumen">
						<span>Total de ventas en efectivo</span>
						<strong id="total-ventas">$0.00</strong>
					</article>
					<article class="tarjeta-resumen">
						<span>Monto inicial</span>
						<strong id="monto-inicial-resumen">$0.00</strong>
					</article>
					<article class="tarjeta-resumen destacada">
						<span>Monto esperado en caja</span>
						<strong id="monto-esperado">$0.00</strong>
					</article>
				</div>

				<form id="formulario-cierre" class="formulario-cierre" novalidate>
					<div>
						<label for="efectivo-contado" class="form-label">Efectivo contado</label>
						<div class="grupo-monto">
							<span aria-hidden="true">$</span>
							<input
								id="efectivo-contado"
								type="number"
								min="0"
								step="0.01"
								inputmode="decimal"
								class="form-control"
								placeholder="0.00"
								required
							>
						</div>
						<p id="error-cierre" class="error-campo d-none" role="alert" aria-live="polite"></p>
					</div>

					<div id="resultado-diferencia" class="resultado-diferencia" aria-live="polite">
						<span>Diferencia</span>
						<strong>—</strong>
					</div>

					<div>
						<label for="observaciones-cierre" class="form-label">
							<span id="etiqueta-observaciones">Observaciones</span>
							<span id="marca-observaciones" class="texto-opcional">(opcional)</span>
						</label>
						<textarea
							id="observaciones-cierre"
							class="form-control"
							rows="3"
							maxlength="500"
							placeholder="Notas generales del turno"
						></textarea>
						<p id="error-justificacion" class="error-campo d-none" role="alert" aria-live="polite"></p>
					</div>

					<button type="submit" id="boton-cerrar-caja" class="btn boton-primario-caja">
						<i class="bi bi-lock me-1" aria-hidden="true"></i>Cerrar turno
					</button>
				</form>
			</div>
		</section>

		<section id="panel-cerrado" class="panel-caja d-none" aria-labelledby="titulo-cerrado">
			<div class="resumen-encabezado">
				<div>
					<h2 id="titulo-cerrado">Turno cerrado</h2>
					<p id="cierre-final" class="texto-ayuda"></p>
				</div>
				<span class="insignia-cerrada">Cerrado</span>
			</div>

			<div class="grid-resumen">
				<article class="tarjeta-resumen">
					<span>Ventas de mostrador</span>
					<strong id="final-ventas-mostrador">$0.00</strong>
				</article>
				<article class="tarjeta-resumen">
					<span>Cobros de repartidores</span>
					<strong id="final-cobros-repartidor">$0.00</strong>
				</article>
				<article class="tarjeta-resumen">
					<span>Total de ventas en efectivo</span>
					<strong id="final-total-ventas">$0.00</strong>
				</article>
				<article class="tarjeta-resumen">
					<span>Monto inicial</span>
					<strong id="final-monto-inicial">$0.00</strong>
				</article>
				<article class="tarjeta-resumen">
					<span>Monto esperado en caja</span>
					<strong id="final-monto-esperado">$0.00</strong>
				</article>
				<article class="tarjeta-resumen destacada">
					<span>Efectivo contado</span>
					<strong id="final-efectivo-contado">$0.00</strong>
				</article>
			</div>

			<p id="mensaje-diferencia-final" class="resultado-diferencia"></p>
			<p id="justificacion-final" class="justificacion-final d-none"></p>

			<div class="acciones-cierre">
				<a id="boton-reporte-pdf" class="btn boton-primario-caja" href="#">
					<i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Descargar reporte PDF
				</a>
				<p class="texto-ayuda">Incluye ventas, monto esperado, diferencia y justificación.</p>
			</div>
		</section>
	</main>
</body>
</html>
