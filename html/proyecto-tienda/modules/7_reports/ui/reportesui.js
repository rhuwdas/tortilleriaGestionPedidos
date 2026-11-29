/**
 * modules/7_reports/ui/reportesui.js
 *
 * Lógica de la vista de consulta de pedidos y reportes (HU15).
 *
 * Funcionalidades:
 *  - Aplicar filtros por rango de fechas (día, semana, mes o personalizado), canal y estado.
 *  - Renderizar totales (ventas, monto, entregas, cancelaciones y alertas) y productos más vendidos.
 *  - Resaltar filas con retraso o marcadas como no entregadas (indicador visual de alerta).
 *  - Flujo alterno: mensaje exacto cuando no hay registros en el período.
 *  - Exportación: impresión del reporte y descarga real en formato PDF (export_report_pdf.php).
 */
const ReportesUI = (() => {

    const MENSAJE_SIN_REGISTROS = 'No se encontraron registros de ventas para las fechas seleccionadas';

    // ─── Referencias al DOM ──────────────────────────────────────────────────

    const alerta              = document.getElementById('alerta-reportes');
    const filtroInicio        = document.getElementById('filtro-fecha-inicio');
    const filtroFin           = document.getElementById('filtro-fecha-fin');
    const filtroCanal         = document.getElementById('filtro-canal');
    const filtroEstado        = document.getElementById('filtro-estado');
    const btnFiltrar          = document.getElementById('btn-filtrar');
    const btnImprimir         = document.getElementById('btn-imprimir');
    const btnPdf              = document.getElementById('btn-pdf');
    const botonesPeriodo      = document.querySelectorAll('button[data-periodo]');
    const totalPedidos        = document.getElementById('total-pedidos');
    const totalMonto          = document.getElementById('total-monto');
    const totalEntregas       = document.getElementById('total-entregas');
    const totalCancel         = document.getElementById('total-cancelaciones');
    const totalAlertas        = document.getElementById('total-alertas');
    const cuerpoTabla         = document.getElementById('cuerpo-tabla-reportes');
    const cuerpoProductos     = document.getElementById('cuerpo-tabla-productos');

    let ultimoReporte = null;
    let ultimosFiltros = {};

    // ─── Utilidades ──────────────────────────────────────────────────────────

    const escaparHtml = (t) => {
        const div = document.createElement('div');
        div.textContent = String(t ?? '');
        return div.innerHTML;
    };

    const formatearMoneda = (monto) =>
        new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(Number(monto || 0));

    const formatearFecha = (fechaMysql) => {
        if (!fechaMysql) return '—';
        const d = new Date(String(fechaMysql).replace(' ', 'T'));
        if (Number.isNaN(d.getTime())) return String(fechaMysql);
        return d.toLocaleString('es-MX', { dateStyle: 'short', timeStyle: 'short' });
    };

    const formatearFechaIso = (fecha) => {
        const anio = fecha.getFullYear();
        const mes = String(fecha.getMonth() + 1).padStart(2, '0');
        const dia = String(fecha.getDate()).padStart(2, '0');
        return `${anio}-${mes}-${dia}`;
    };

    const mostrarAlerta = (mensaje, tipo = 'info') => {
        alerta.innerHTML = `
            <div class="alert alert-${tipo === 'error' ? 'danger' : tipo} alert-dismissible fade show m-0 rounded-0" role="alert">
                ${escaparHtml(mensaje)}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
            </div>`;
        setTimeout(() => { alerta.innerHTML = ''; }, 5000);
    };

    const claseInsignia = (estado) => {
        switch (estado) {
            case 'Pendiente':   return 'insignia-pendiente';
            case 'En Proceso':  return 'insignia-proceso';
            case 'En Ruta':     return 'insignia-ruta';
            case 'Entregado':   return 'insignia-entregado';
            case 'Cancelado':   return 'insignia-cancelado';
            default:            return 'insignia-pendiente';
        }
    };

    // ─── Renderizado ─────────────────────────────────────────────────────────

    const construirFila = (pedido) => {
        const tieneAlerta = Boolean(pedido.con_retraso || pedido.no_entregado || pedido.tiene_alerta);
        const claseAlerta = tieneAlerta ? 'fila-retraso' : '';

        let badgeAlerta = '<span class="insignia insignia-entregado"><i class="bi bi-check me-1"></i>OK</span>';
        if (pedido.no_entregado) {
            const motivo = pedido.motivo_rechazo ? `: ${escaparHtml(pedido.motivo_rechazo)}` : '';
            badgeAlerta = `<span class="insignia insignia-cancelado"><i class="bi bi-x-octagon-fill me-1"></i>No entregado${motivo}</span>`;
        } else if (pedido.con_retraso) {
            badgeAlerta = '<span class="insignia insignia-cancelado"><i class="bi bi-exclamation-triangle-fill me-1"></i>Retraso</span>';
        }

        return `
        <tr class="${claseAlerta}">
            <td class="fw-bold">#${pedido.id_pedido}</td>
            <td>${formatearFecha(pedido.fecha_pedido)}</td>
            <td>${escaparHtml(pedido.cliente)}</td>
            <td>${escaparHtml(pedido.canal ?? '—')}</td>
            <td><span class="insignia ${claseInsignia(pedido.estado)}">${escaparHtml(pedido.estado)}</span></td>
            <td class="fw-bold">${formatearMoneda(pedido.total)}</td>
            <td>${badgeAlerta}</td>
        </tr>`;
    };

    const renderizarHistorial = (historial) => {
        if (!historial || historial.length === 0) {
            cuerpoTabla.innerHTML = `
                <tr>
                    <td colspan="7" class="tabla-vacia">
                        <i class="bi bi-inbox" aria-hidden="true"></i>
                        ${escaparHtml(MENSAJE_SIN_REGISTROS)}
                    </td>
                </tr>`;
            return;
        }
        cuerpoTabla.innerHTML = historial.map(construirFila).join('');
    };

    const renderizarProductos = (productos) => {
        if (!cuerpoProductos) return;
        if (!productos || productos.length === 0) {
            cuerpoProductos.innerHTML = `
                <tr>
                    <td colspan="4" class="tabla-vacia">Sin datos de productos para el período seleccionado.</td>
                </tr>`;
            return;
        }
        cuerpoProductos.innerHTML = productos.map((prod) => `
            <tr>
                <td class="fw-bold">${escaparHtml(prod.nombre)}</td>
                <td>${escaparHtml(prod.unidad ?? '—')}</td>
                <td>${Number(prod.cantidad_total ?? 0).toFixed(2)}</td>
                <td class="fw-bold">${formatearMoneda(prod.monto_total ?? 0)}</td>
            </tr>`).join('');
    };

    const renderizarTotales = (totales) => {
        totalPedidos.textContent  = totales.ventas_totales ?? 0;
        totalMonto.textContent    = formatearMoneda(totales.monto_total ?? 0);
        totalEntregas.textContent = totales.entregas_realizadas ?? 0;
        totalCancel.textContent   = totales.cancelaciones ?? 0;
        if (totalAlertas) {
            totalAlertas.textContent = totales.pedidos_con_alerta ?? 0;
        }
    };

    // ─── Atajos de período (día, semana, mes, todo) ──────────────────────────

    const aplicarPeriodoRapido = (periodo) => {
        const hoy = new Date();
        if (periodo === 'dia') {
            const fecha = formatearFechaIso(hoy);
            filtroInicio.value = fecha;
            filtroFin.value = fecha;
        } else if (periodo === 'semana') {
            const inicio = new Date(hoy);
            inicio.setDate(hoy.getDate() - 6);
            filtroInicio.value = formatearFechaIso(inicio);
            filtroFin.value = formatearFechaIso(hoy);
        } else if (periodo === 'mes') {
            const inicio = new Date(hoy);
            inicio.setDate(hoy.getDate() - 29);
            filtroInicio.value = formatearFechaIso(inicio);
            filtroFin.value = formatearFechaIso(hoy);
        } else {
            filtroInicio.value = '';
            filtroFin.value = '';
        }

        botonesPeriodo.forEach((b) => {
            b.classList.toggle('activo', b.dataset.periodo === periodo);
        });

        aplicarFiltros();
    };

    // ─── Consulta ────────────────────────────────────────────────────────────

    const aplicarFiltros = async () => {
        const filtros = {
            fechaInicio: filtroInicio.value,
            fechaFin:    filtroFin.value,
            canal:       filtroCanal.value,
            estado:      filtroEstado.value,
        };

        if (filtros.fechaInicio && filtros.fechaFin && filtros.fechaInicio > filtros.fechaFin) {
            mostrarAlerta('La fecha inicial no puede ser posterior a la final.', 'error');
            return;
        }

        ultimosFiltros = filtros;
        btnFiltrar.disabled = true;
        try {
            const respuesta = await ReporteService.obtenerReporteCompleto(filtros);

            if (respuesta && respuesta.exito) {
                ultimoReporte = respuesta;
                renderizarHistorial(respuesta.historial);
                renderizarTotales(respuesta.totales);
                renderizarProductos(respuesta.productos ?? []);
                if ((respuesta.historial ?? []).length === 0) {
                    mostrarAlerta(MENSAJE_SIN_REGISTROS, 'warning');
                }
            } else {
                ultimoReporte = null;
                renderizarHistorial([]);
                renderizarProductos([]);
                renderizarTotales({
                    ventas_totales: 0,
                    entregas_realizadas: 0,
                    cancelaciones: 0,
                    pedidos_con_alerta: 0,
                    monto_total: 0,
                });
                mostrarAlerta(
                    (respuesta && respuesta.mensaje) || MENSAJE_SIN_REGISTROS,
                    'warning'
                );
            }
        } catch (error) {
            mostrarAlerta(error.message || 'Error de conexión al generar el reporte.', 'error');
        } finally {
            btnFiltrar.disabled = false;
        }
    };

    // ─── Exportación ────────────────────────────────────────────────────────

    const imprimirReporte = () => {
        if (!ultimoReporte || (ultimoReporte.historial ?? []).length === 0) {
            mostrarAlerta(MENSAJE_SIN_REGISTROS, 'warning');
            return;
        }
        window.print();
    };

    const exportarPdf = () => {
        if (!ultimoReporte || (ultimoReporte.historial ?? []).length === 0) {
            mostrarAlerta(MENSAJE_SIN_REGISTROS, 'warning');
            return;
        }
        window.location.href = ReporteService.obtenerUrlPdf(ultimosFiltros);
    };

    // ─── Eventos ─────────────────────────────────────────────────────────────

    const registrarEventos = () => {
        btnFiltrar.addEventListener('click', aplicarFiltros);
        btnImprimir.addEventListener('click', imprimirReporte);
        btnPdf.addEventListener('click', exportarPdf);

        botonesPeriodo.forEach((boton) => {
            boton.addEventListener('click', () => aplicarPeriodoRapido(boton.dataset.periodo));
        });

        [filtroInicio, filtroFin].forEach((c) => {
            c.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') aplicarFiltros();
            });
        });
    };

    // ─── Inicialización ─────────────────────────────────────────────────────

    const inicializar = () => {
        registrarEventos();
        aplicarFiltros();
    };

    document.addEventListener('DOMContentLoaded', inicializar);
    return { aplicarFiltros };
})();
