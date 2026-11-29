/** Cliente de servicios para apertura y cierre de caja (HU12). */
const CierreCajaService = {
	obtenerResumen() {
		return ApiManager.publicar('/modules/6_cash/api/close_cash_register.php', {
			accion: 'resumen',
		});
	},

	abrirCaja(montoInicial) {
		return ApiManager.publicar('/modules/6_cash/api/close_cash_register.php', {
			accion: 'abrir',
			monto_inicial: montoInicial,
		});
	},

	cerrarCaja(efectivoContado, justificacion = null) {
		return ApiManager.publicar('/modules/6_cash/api/close_cash_register.php', {
			accion: 'cerrar',
			efectivo_contado: efectivoContado,
			justificacion,
		});
	},

	obtenerUrlReporte(idCorte) {
		return `/proyecto-tienda/modules/6_cash/api/export_cash_report.php?id_corte=${encodeURIComponent(idCorte)}`;
	},
};
