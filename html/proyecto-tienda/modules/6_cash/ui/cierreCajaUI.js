/** Interfaz de apertura y cierre de caja (HU12). */
(() => {
	const contenedor = document.getElementById('cierre-caja');
	if (!contenedor) return;

	const alerta = document.getElementById('alerta-cierre');
	const estadoTurno = document.getElementById('estado-turno');
	const panelApertura = document.getElementById('panel-apertura');
	const formularioApertura = document.getElementById('formulario-apertura');
	const montoInicial = document.getElementById('monto-inicial');
	const errorApertura = document.getElementById('error-apertura');
	const botonAbrir = document.getElementById('boton-abrir-caja');

	const panelCierre = document.getElementById('panel-cierre');
	const panelCerrado = document.getElementById('panel-cerrado');
	const aperturaCierre = document.getElementById('apertura-cierre');
	const ventasMostrador = document.getElementById('ventas-mostrador');
	const cobrosRepartidor = document.getElementById('cobros-repartidor');
	const totalVentas = document.getElementById('total-ventas');
	const montoInicialResumen = document.getElementById('monto-inicial-resumen');
	const montoEsperado = document.getElementById('monto-esperado');
	const formularioCierre = document.getElementById('formulario-cierre');
	const efectivoContado = document.getElementById('efectivo-contado');
	const errorCierre = document.getElementById('error-cierre');
	const resultadoDiferencia = document.getElementById('resultado-diferencia');
	const observacionesCierre = document.getElementById('observaciones-cierre');
	const etiquetaObservaciones = document.getElementById('etiqueta-observaciones');
	const marcaObservaciones = document.getElementById('marca-observaciones');
	const errorJustificacion = document.getElementById('error-justificacion');
	const botonCerrar = document.getElementById('boton-cerrar-caja');

	const cierreFinal = document.getElementById('cierre-final');
	const finalVentasMostrador = document.getElementById('final-ventas-mostrador');
	const finalCobrosRepartidor = document.getElementById('final-cobros-repartidor');
	const finalTotalVentas = document.getElementById('final-total-ventas');
	const finalMontoInicial = document.getElementById('final-monto-inicial');
	const finalMontoEsperado = document.getElementById('final-monto-esperado');
	const finalEfectivoContado = document.getElementById('final-efectivo-contado');
	const mensajeDiferenciaFinal = document.getElementById('mensaje-diferencia-final');
	const justificacionFinal = document.getElementById('justificacion-final');
	const botonReportePdf = document.getElementById('boton-reporte-pdf');

	let cajaActual = null;

	const moneda = (monto) => `$${Number(monto).toFixed(2)}`;

	const fecha = (valor) => {
		if (!valor) return 'Sin registrar';
		const fechaValor = new Date(String(valor).replace(' ', 'T'));
		if (Number.isNaN(fechaValor.getTime())) return String(valor);
		return fechaValor.toLocaleString('es-MX', { dateStyle: 'medium', timeStyle: 'short' });
	};

	const mostrarAlerta = (mensaje, tipo = 'danger') => {
		alerta.textContent = mensaje;
		alerta.className = `alert alert-${tipo}`;
	};

	const mostrarError = (nodo, mensaje) => {
		nodo.textContent = mensaje;
		nodo.classList.remove('d-none');
	};

	const limpiarError = (nodo) => {
		nodo.textContent = '';
		nodo.classList.add('d-none');
	};

	/** Compara el efectivo contado contra el monto esperado. */
	const calcularDiferencia = (esperado, contado) => {
		const montoEsperadoNum = Number(esperado);
		const contadoNum = Number(contado);
		const entradaVacia = contado === '' || contado === null || contado === undefined;

		if (
			!Number.isFinite(montoEsperadoNum)
			|| !Number.isFinite(contadoNum)
			|| contadoNum < 0
			|| entradaVacia
		) {
			return { valido: false, diferencia: 0, tipo: 'invalido', mensaje: '', requiereJustificacion: false };
		}

		const diferencia = Math.round((contadoNum - montoEsperadoNum) * 100) / 100;
		if (Math.abs(diferencia) < 0.005) {
			return { valido: true, diferencia: 0, tipo: 'cuadrada', mensaje: 'La caja está cuadrada.', requiereJustificacion: false };
		}
		if (diferencia > 0) {
			return { valido: true, diferencia, tipo: 'sobrante', mensaje: `Sobrante de ${moneda(diferencia)}.`, requiereJustificacion: true };
		}
		return { valido: true, diferencia, tipo: 'faltante', mensaje: `Faltante de ${moneda(Math.abs(diferencia))}.`, requiereJustificacion: true };
	};

	const pintarDiferencia = (resultado) => {
		const etiqueta = resultadoDiferencia.querySelector('span');
		const valor = resultadoDiferencia.querySelector('strong');
		resultadoDiferencia.classList.remove('cuadrada', 'sobrante', 'faltante');

		const requiereJustificacion = resultado.valido && resultado.requiereJustificacion;
		etiquetaObservaciones.textContent = requiereJustificacion ? 'Justificación del descuadre' : 'Observaciones';
		marcaObservaciones.textContent = requiereJustificacion ? '(obligatoria)' : '(opcional)';
		marcaObservaciones.className = requiereJustificacion ? 'texto-obligatorio' : 'texto-opcional';
		observacionesCierre.placeholder = requiereJustificacion
			? 'Describe el motivo del sobrante o faltante'
			: 'Notas generales del turno';

		if (!resultado.valido) {
			etiqueta.textContent = 'Diferencia';
			valor.textContent = '—';
			return;
		}

		resultadoDiferencia.classList.add(resultado.tipo);
		etiqueta.textContent = resultado.tipo === 'sobrante'
			? 'Sobrante'
			: resultado.tipo === 'faltante'
				? 'Faltante'
				: 'Diferencia';
		valor.textContent = resultado.tipo === 'cuadrada'
			? moneda(0)
			: moneda(Math.abs(resultado.diferencia));
	};

	const actualizarDiferencia = () => {
		if (!cajaActual) return;
		limpiarError(errorCierre);
		limpiarError(errorJustificacion);
		pintarDiferencia(calcularDiferencia(cajaActual.corte.monto_esperado, efectivoContado.value));
	};

	const pintarAbierta = (caja) => {
		cajaActual = caja;
		panelApertura.classList.add('d-none');
		panelCerrado.classList.add('d-none');
		panelCierre.classList.remove('d-none');
		estadoTurno.textContent = 'Turno abierto';
		estadoTurno.className = 'estado-turno abierto';
		aperturaCierre.textContent = `Abierto el ${fecha(caja.corte.fecha_apertura)}`;
		ventasMostrador.textContent = moneda(caja.corte.ventas_mostrador);
		cobrosRepartidor.textContent = moneda(caja.corte.cobros_repartidor);
		totalVentas.textContent = moneda(caja.corte.total_ventas);
		montoInicialResumen.textContent = moneda(caja.corte.monto_inicial);
		montoEsperado.textContent = moneda(caja.corte.monto_esperado);
		efectivoContado.value = '';
		observacionesCierre.value = '';
		limpiarError(errorCierre);
		limpiarError(errorJustificacion);
		pintarDiferencia(calcularDiferencia(caja.corte.monto_esperado, ''));
	};

	const pintarCerrada = (caja) => {
		cajaActual = null;
		panelApertura.classList.add('d-none');
		panelCierre.classList.add('d-none');
		panelCerrado.classList.remove('d-none');
		estadoTurno.textContent = 'Turno cerrado';
		estadoTurno.className = 'estado-turno cerrado';
		cierreFinal.textContent = `Cerrado el ${fecha(caja.corte.fecha_cierre)}`;
		finalVentasMostrador.textContent = moneda(caja.corte.ventas_mostrador);
		finalCobrosRepartidor.textContent = moneda(caja.corte.cobros_repartidor);
		finalTotalVentas.textContent = moneda(caja.corte.total_ventas);
		finalMontoInicial.textContent = moneda(caja.corte.monto_inicial);
		finalMontoEsperado.textContent = moneda(caja.corte.monto_esperado);
		finalEfectivoContado.textContent = moneda(caja.corte.efectivo_contado);

		const resultado = calcularDiferencia(caja.corte.monto_esperado, caja.corte.efectivo_contado);
		mensajeDiferenciaFinal.className = `resultado-diferencia ${resultado.tipo}`;
		mensajeDiferenciaFinal.textContent = resultado.mensaje;

		botonReportePdf.href = CierreCajaService.obtenerUrlReporte(caja.corte.id_corte);
		botonReportePdf.classList.remove('d-none');

		if (caja.corte.justificacion) {
			justificacionFinal.textContent = `Justificación: ${caja.corte.justificacion}`;
			justificacionFinal.classList.remove('d-none');
		} else {
			justificacionFinal.textContent = '';
			justificacionFinal.classList.add('d-none');
		}
	};

	const pintarSinTurno = () => {
		cajaActual = null;
		panelCierre.classList.add('d-none');
		panelCerrado.classList.add('d-none');
		panelApertura.classList.remove('d-none');
		estadoTurno.textContent = 'Sin turno abierto';
		estadoTurno.className = 'estado-turno';
		montoInicial.value = '';
		observacionesCierre.value = '';
		botonReportePdf.href = '#';
		limpiarError(errorApertura);
		limpiarError(errorJustificacion);
	};

	const cargarResumen = async () => {
		try {
			const respuesta = await CierreCajaService.obtenerResumen();
			const caja = respuesta.caja;
			if (caja && caja.abierta) {
				pintarAbierta(caja);
			} else {
				pintarSinTurno();
			}
		} catch (error) {
			mostrarAlerta(error.message);
		}
	};

	formularioApertura.addEventListener('submit', async (evento) => {
		evento.preventDefault();
		const valor = montoInicial.value.trim();
		const monto = Number(valor);
		if (valor === '' || !Number.isFinite(monto) || monto < 0) {
			mostrarError(errorApertura, 'Ingresa un monto inicial válido.');
			montoInicial.focus();
			return;
		}

		limpiarError(errorApertura);
		botonAbrir.disabled = true;
		try {
			const respuesta = await CierreCajaService.abrirCaja(monto);
			pintarAbierta(respuesta.caja);
			mostrarAlerta(respuesta.mensaje, 'success');
		} catch (error) {
			mostrarError(errorApertura, error.message);
		} finally {
			botonAbrir.disabled = false;
		}
	});

	formularioCierre.addEventListener('submit', async (evento) => {
		evento.preventDefault();
		if (!cajaActual) return;

		const valor = efectivoContado.value.trim();
		const resultado = calcularDiferencia(cajaActual.corte.monto_esperado, valor);
		if (!resultado.valido) {
			mostrarError(errorCierre, 'Ingresa el efectivo contado.');
			efectivoContado.focus();
			return;
		}

		const justificacion = observacionesCierre.value.trim();
		if (resultado.requiereJustificacion && justificacion === '') {
			mostrarError(errorJustificacion, 'Ingresa una justificación para el descuadre de caja.');
			observacionesCierre.focus();
			return;
		}

		limpiarError(errorCierre);
		limpiarError(errorJustificacion);
		botonCerrar.disabled = true;
		try {
			const respuesta = await CierreCajaService.cerrarCaja(
				Number(valor),
				justificacion || null
			);
			pintarCerrada(respuesta.caja);
			mostrarAlerta(respuesta.mensaje, 'success');
		} catch (error) {
			mostrarError(errorCierre, error.message);
		} finally {
			botonCerrar.disabled = false;
		}
	});

	efectivoContado.addEventListener('input', actualizarDiferencia);
	observacionesCierre.addEventListener('input', () => limpiarError(errorJustificacion));
	cargarResumen();
})();
