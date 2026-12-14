<?php
/**
 * Reportes y rendimiento (solo Administrador).
 * Todos los indicadores se calculan con los filtros aplicados (ver ReporteModel).
 */
$f = $filtros;
$r = $resumen;

// Texto del período
if ($f['desde'] && $f['hasta']) {
    $dias = (int)((strtotime($f['hasta']) - strtotime($f['desde'])) / 86400) + 1;
    $textoPeriodo = fecha_corta($f['desde']) . ' al ' . fecha_corta($f['hasta']) . " ({$dias} " . ($dias === 1 ? 'día' : 'días') . ')';
} elseif ($f['desde']) {
    $textoPeriodo = 'Desde el ' . fecha_corta($f['desde']);
} elseif ($f['hasta']) {
    $textoPeriodo = 'Hasta el ' . fecha_corta($f['hasta']);
} else {
    $textoPeriodo = 'Todo el historial';
}

// Variación de tickets creados vs período anterior
$variacion = null;
if ($creadosAnterior !== null) {
    $variacion = $creadosAnterior > 0 ? (int)round(($r['total'] - $creadosAnterior) / $creadosAnterior * 100) : null;
}

/** Estado de un porcentaje de cumplimiento: [clase, icono, etiqueta] */
$estadoCumplimiento = static function (?float $pct, int $meta): array {
    if ($pct === null) return ['text-muted', 'bi-dash-circle', 'Sin datos'];
    if ($pct >= $meta) return ['text-success', 'bi-check-circle-fill', 'Cumple meta'];
    if ($pct >= $meta - 15) return ['text-warning-emphasis', 'bi-exclamation-circle-fill', 'Bajo la meta'];
    return ['text-danger', 'bi-x-circle-fill', 'Crítico'];
};
$metaSla = $metaSla ?? 90;
$metaOla = $metaOla ?? 90;
[$claseSla, $iconoSla, $textoSla] = $estadoCumplimiento($r['sla_cumplimiento'], $metaSla);
[$claseOla, $iconoOla, $textoOla] = $estadoCumplimiento($r['ola_cumplimiento'], $metaOla);

$maxArea      = max(1, ...array_column($porArea, 'total') ?: [1]);
$maxPrioridad = max(1, ...array_column($porPrioridad, 'total') ?: [1]);
?>
<?= $this->extend('layout/principal') ?>
<?php
$this->setVar('menuActivo', 'reportes');
$this->setVar('topbar', [
        'pageTitle'    => 'Reportes y Rendimiento',
        // Abre el diálogo de impresión del navegador -> "Guardar como PDF" (usa los estilos @media print)
        'topbarButton' => '
            <button type="button" class="btn btn-primary fw-semibold" onclick="window.print()" title="Guardar el reporte como PDF">
                <i class="bi bi-file-earmark-pdf me-1"></i> Exportar a PDF
            </button>',
    ]);
?>

<?= $this->section('titulo') ?>Reportes - HelpDesk TI<?= $this->endSection() ?>

<?= $this->section('estilos') ?>
<style>
    .kpi-valor { font-size: 2rem; font-weight: 700; line-height: 1.1; }

    .kpi-titulo { font-size: .75rem; letter-spacing: .03em; }

    /* Barras de una sola serie: un solo tono, extremo redondeado, valor en texto neutro */
    .barra-pista { height: 8px; background: #e9ecef; border-radius: 4px; }

    .barra-valor { height: 8px; background: #0d6efd; border-radius: 4px; min-width: 2px; }

    .barra-fila:hover .barra-valor { background: #0a58ca; }

    .solo-impresion { display: none; }
    .auditoria-impresion { display: none; }

    /* ── Impresión / Guardar como PDF (A4 horizontal) ── */
    @media print {
        @page { size: A4 landscape; margin: 12mm; }
        body { background: #fff !important; }

        /* Barras, badges y colores de prioridad se imprimen aunque "Gráficos de fondo" esté desactivado */
        * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }

        .sidebar, .topbar, .no-imprimir, .pagination, .alert-dismissible,
        #debug-bar, #debug-icon, #toolbarContainer { display: none !important; }
        .main-content { margin-left: 0; }
        .content { padding: 0; }
        .solo-impresion { display: block; }
        a { text-decoration: none; color: inherit; }

        /* Grilla fija en papel: el ancho A4 activaría 2 columnas; se fuerzan 4 indicadores y 2 tarjetas por fila */
        .row > .col-xl-3 { flex: 0 0 25%; max-width: 25%; }
        .row > .col-lg-6 { flex: 0 0 50%; max-width: 50%; }
        .row.g-4 { --bs-gutter-x: .75rem; --bs-gutter-y: .75rem; }

        /* Alturas naturales: "h-100" + salto de página hacía que el contenido se saliera de su recuadro */
        .h-100 { height: auto !important; }
        .card { box-shadow: none !important; border: 1px solid #dee2e6 !important; }
        .card-body.p-4 { padding: 1rem !important; }
        .kpi-valor { font-size: 1.6rem; }

        /* Cortes de página: cada fila de tarjetas va completa y los títulos no quedan solos al final */
        .row, .card { break-inside: avoid; page-break-inside: avoid; }
        h5 { break-after: avoid; page-break-after: avoid; }
        .mb-5 { margin-bottom: 1.25rem !important; }

        /* Tablas largas (técnicos, auditoría): pueden continuar en la página siguiente, sin cortar filas.
           Se imprimen como sección (título + tabla) sin recuadro: así un salto de página nunca deja un
           recuadro vacío al final de una hoja. */
        .card:has(table) { break-inside: auto; page-break-inside: auto; border: none !important; }
        .card:has(table) > .card-body { padding: 0 !important; }
        .card:has(table) h5 { border-bottom: 2px solid #212529; padding-bottom: .35rem; }
        tr { break-inside: avoid; page-break-inside: avoid; }
        thead { display: table-header-group; }

        /* Auditoría: en papel se imprime la lista completa, no solo la página visible */
        .auditoria-pantalla { display: none; }
        .auditoria-impresion { display: table-row-group; }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('contenido') ?>

    <div class="content">

        <!-- Encabezado visible solo al imprimir / PDF -->
        <div class="solo-impresion mb-3">
            <h3 class="fw-bold mb-0">HelpDesk TI — Reporte de Rendimiento</h3>
            <div class="text-muted small">Período: <?= esc($textoPeriodo) ?> · Generado el <?= esc(fecha_texto(date('Y-m-d H:i:s'))) ?> por <?= esc(nombre_con_rol($nombre, $rol)) ?></div>
        </div>

        <!-- Filtros -->
        <form id="filtrosReporte" method="get" action="<?= current_url() ?>" class="card border-0 shadow-sm mb-4 no-imprimir">
            <div class="card-body">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-4">
                        <label class="form-label small fw-semibold text-muted mb-1">Período (fecha de creación)</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text">Desde</span>
                            <input type="date" name="desde" id="repDesde" value="<?= esc($f['desde']) ?>" class="form-control">
                            <span class="input-group-text">Hasta</span>
                            <input type="date" name="hasta" id="repHasta" value="<?= esc($f['hasta']) ?>" class="form-control">
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-4">
                        <label class="form-label small fw-semibold text-muted mb-1">Área</label>
                        <select name="id_area" class="form-select form-select-sm">
                            <option value="">Todas</option>
                            <?php
                                $areasPorEmpresa = [];
                                foreach ($areas as $a) {
                                    $grupo = $a['empresa_nombre'] ?? 'HelpDesk TI';
                                    $areasPorEmpresa[$grupo][] = $a;
                                }
                            ?>
                            <?php foreach ($areasPorEmpresa as $grupo => $lista): ?>
                            <optgroup label="<?= esc($grupo) ?>">
                                <?php foreach ($lista as $a): ?>
                                    <option value="<?= esc($a['id_area']) ?>" <?= $f['id_area'] === (int)$a['id_area'] ? 'selected' : '' ?>><?= esc($a['nombre']) ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-4">
                        <label class="form-label small fw-semibold text-muted mb-1">Empresa</label>
                        <select name="id_empresa" class="form-select form-select-sm">
                            <option value="">Todas</option>
                            <?php foreach (($empresas ?? []) as $emp): ?>
                                <option value="<?= (int)$emp['id_empresa'] ?>" <?= (int)($f['id_empresa'] ?? 0) === (int)$emp['id_empresa'] ? 'selected' : '' ?>><?= esc($emp['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-4">
                        <label class="form-label small fw-semibold text-muted mb-1">Técnico</label>
                        <select name="id_tecnico" class="form-select form-select-sm">
                            <option value="">Todos</option>
                            <?php foreach ($tecnicos as $tec): ?>
                                <option value="<?= esc($tec['id_usuario']) ?>" <?= $f['id_tecnico'] === (int)$tec['id_usuario'] ? 'selected' : '' ?>>
                                    <?= esc($tec['nombre_completo']) ?><?= $tec['estado'] !== 'activo' ? ' (inactivo)' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-4">
                        <label class="form-label small fw-semibold text-muted mb-1">Prioridad</label>
                        <select name="id_prioridad" class="form-select form-select-sm">
                            <option value="">Todas</option>
                            <?php foreach ($prioridades as $p): ?>
                                <option value="<?= esc($p['id_prioridad']) ?>" <?= $f['id_prioridad'] === (int)$p['id_prioridad'] ? 'selected' : '' ?>><?= esc($p['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-lg-2 d-flex gap-2">
                        <a href="<?= current_url() ?>" class="btn btn-light btn-sm fw-semibold flex-fill" title="Volver al mes actual sin filtros"><i class="bi bi-x-circle me-1"></i> Limpiar</a>
                        <button type="submit" class="btn btn-primary btn-sm fw-semibold flex-fill"><i class="bi bi-funnel-fill me-1"></i> Aplicar</button>
                    </div>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-1 mt-2 small">
                    <span class="text-muted me-1">Rápido:</span>
                    <?php foreach (['hoy' => 'Hoy', '7' => 'Últimos 7 días', '30' => 'Últimos 30 días', 'mes' => 'Este mes', 'mes_anterior' => 'Mes anterior', 'anio' => 'Este año', 'todo' => 'Todo el historial'] as $clave => $texto): ?>
                        <button type="button" class="btn btn-link btn-sm p-0 me-2 text-decoration-none rango-reporte" data-rango="<?= $clave ?>"><?= $texto ?></button>
                    <?php endforeach; ?>
                </div>
            </div>
        </form>

        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
            <div class="text-muted small">
                <i class="bi bi-calendar-range me-1"></i> Período: <strong class="text-dark"><?= esc($textoPeriodo) ?></strong>
                · <?= $r['total'] ?> ticket(s) en el período
            </div>
        </div>

        <!-- Métricas generales -->
        <h5 class="fw-bold mb-3">Métricas Generales</h5>
        <div class="row g-4 mb-4">
            <div class="col-md-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="kpi-titulo text-muted text-uppercase fw-bold mb-2">Tickets Creados</div>
                        <div class="kpi-valor"><?= $r['total'] ?></div>
                        <div class="small text-muted mt-1">
                            <?php if ($creadosAnterior === null): ?>
                                Sin período de comparación
                            <?php elseif ($variacion === null): ?>
                                Período anterior: <?= $creadosAnterior ?> tickets
                            <?php else: ?>
                                <i class="bi <?= $variacion > 0 ? 'bi-arrow-up' : ($variacion < 0 ? 'bi-arrow-down' : 'bi-dash') ?>"></i>
                                <?= abs($variacion) ?>% vs período anterior (<?= $creadosAnterior ?>)
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="kpi-titulo text-muted text-uppercase fw-bold mb-2">Tasa de Resolución</div>
                        <div class="kpi-valor"><?= $r['tasa_resolucion'] !== null ? $r['tasa_resolucion'] . '%' : '—' ?></div>
                        <div class="small text-muted mt-1"><?= $r['resueltos'] + $r['cerrados'] ?> resueltos o cerrados de <?= $r['total'] ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="kpi-titulo text-muted text-uppercase fw-bold mb-2">Cumplimiento SLA</div>
                        <div class="kpi-valor"><?= $r['sla_cumplimiento'] !== null ? $r['sla_cumplimiento'] . '%' : '—' ?></div>
                        <div class="small mt-1 <?= $claseSla ?>">
                            <i class="bi <?= $iconoSla ?>"></i> <?= $textoSla ?> <span class="text-muted">(meta <?= $metaSla ?>%)</span>
                        </div>
                        <div class="small text-muted"><?= $r['sla_incumplidos'] ?> incumplido(s) de <?= $r['sla_evaluados'] ?> evaluados</div>
                    </div>
                </div>
            </div>
            <div class="col-md-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="kpi-titulo text-muted text-uppercase fw-bold mb-2">Tickets Abiertos</div>
                        <div class="kpi-valor"><?= $r['pendientes'] + $r['en_proceso'] ?></div>
                        <div class="small text-muted mt-1"><?= $r['pendientes'] ?> pendientes · <?= $r['en_proceso'] ?> en proceso · <?= $r['resueltos'] ?> por confirmar</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Indicadores OLA -->
        <h5 class="fw-bold mb-3">Indicadores OLA (Atención por Nivel)</h5>
        <div class="row g-4 mb-5">
            <div class="col-md-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body d-flex align-items-center gap-3">
                        <div class="bg-primary bg-opacity-10 p-3 rounded"><i class="bi bi-stopwatch fs-4 text-primary"></i></div>
                        <div>
                            <div class="kpi-titulo text-muted text-uppercase fw-bold mb-1">Tiempo Medio de Asignación</div>
                            <h3 class="fw-bold mb-0"><?= $r['min_asignacion'] !== null ? formato_minutos($r['min_asignacion']) : '—' ?></h3>
                            <div class="small text-muted">Desde la creación hasta tener técnico</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body d-flex align-items-center gap-3">
                        <div class="bg-success bg-opacity-10 p-3 rounded"><i class="bi bi-check-circle fs-4 text-success"></i></div>
                        <div>
                            <div class="kpi-titulo text-muted text-uppercase fw-bold mb-1">Tiempo Total de Resolución</div>
                            <h3 class="fw-bold mb-0"><?= $r['min_resolucion'] !== null ? formato_minutos($r['min_resolucion']) : '—' ?></h3>
                            <div class="small text-muted">Promedio desde que se crea el ticket hasta su solución</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body d-flex align-items-center gap-3">
                        <div class="bg-info bg-opacity-10 p-3 rounded"><i class="bi bi-diagram-3 fs-4 text-info"></i></div>
                        <div>
                            <div class="kpi-titulo text-muted text-uppercase fw-bold mb-1">Cumplimiento OLA (Atenciones)</div>
                            <h3 class="fw-bold mb-0"><?= $r['ola_cumplimiento'] !== null ? $r['ola_cumplimiento'] . '%' : '—' ?></h3>
                            <div class="small <?= $claseOla ?>"><i class="bi <?= $iconoOla ?>"></i> <?= $textoOla ?> <span class="text-muted">(meta <?= $metaOla ?>%)</span></div>
                            <div class="small text-muted"><?= $r['ola_incumplidos'] ?> fuera de plazo de <?= $r['ola_evaluados'] ?> atenciones evaluadas</div>
                            <div class="small text-muted" title="Las atenciones sin OLA configurado no se evalúan ni generan una brecha inventada.">
                                <?= (int)$r['ola_sin_configurar'] ?> atención(es) con OLA pendiente <i class="bi bi-info-circle"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body d-flex align-items-center gap-3">
                        <div class="bg-warning bg-opacity-10 p-3 rounded"><i class="bi bi-arrow-left-right fs-4 text-warning"></i></div>
                        <div>
                            <div class="kpi-titulo text-muted text-uppercase fw-bold mb-1">Tickets Escalados</div>
                            <h3 class="fw-bold mb-0"><?= $r['escalados'] ?></h3>
                            <div class="small text-muted">Subieron de nivel por escalamiento</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Distribución -->
        <div class="row g-4 mb-4">
            <div class="col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <h5 class="fw-bold mb-4">Tickets por Área Afectada</h5>
                        <?php foreach ($porArea as $a): ?>
                            <?php $pct = $r['total'] ? round($a['total'] / $r['total'] * 100) : 0; ?>
                            <div class="barra-fila mb-3" title="<?= esc($a['nombre']) ?>: <?= $a['total'] ?> ticket(s) · <?= $pct ?>% del total">
                                <div class="d-flex justify-content-between small mb-1">
                                    <span><?= esc($a['nombre']) ?></span>
                                    <span class="fw-semibold"><?= $a['total'] ?> <span class="text-muted fw-normal">(<?= $pct ?>%)</span></span>
                                </div>
                                <div class="barra-pista"><div class="barra-valor" style="width: <?= round($a['total'] / $maxArea * 100) ?>%"></div></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <h5 class="fw-bold mb-4">Tickets por Prioridad</h5>
                        <?php foreach ($porPrioridad as $p): ?>
                            <?php $pct = $r['total'] ? round($p['total'] / $r['total'] * 100) : 0; ?>
                            <div class="barra-fila mb-3" title="Prioridad <?= esc($p['nombre']) ?> (SLA <?= formato_minutos((int)$p['sla']) ?>): <?= $p['total'] ?> ticket(s) · <?= $pct ?>% del total">
                                <div class="d-flex justify-content-between small mb-1">
                                    <span><?= badge_prioridad($p['nombre']) ?> <span class="text-muted">SLA <?= formato_minutos((int)$p['sla']) ?></span></span>
                                    <span class="fw-semibold"><?= $p['total'] ?> <span class="text-muted fw-normal">(<?= $pct ?>%)</span></span>
                                </div>
                                <div class="barra-pista"><div class="barra-valor" style="width: <?= round($p['total'] / $maxPrioridad * 100) ?>%"></div></div>
                            </div>
                        <?php endforeach; ?>
                        <div class="small text-muted border-top pt-2 mt-2">
                            Estado actual: <?= $r['pendientes'] ?> pendientes · <?= $r['en_proceso'] ?> en proceso · <?= $r['resueltos'] ?> resueltos · <?= $r['cerrados'] ?> cerrados
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Desempeño de técnicos -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <h5 class="fw-bold mb-3">Desempeño de Técnicos</h5>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="text-muted small">
                            <tr>
                                <th>Técnico</th>
                                <th class="text-center">Asignados</th>
                                <th class="text-center">En proceso</th>
                                <th class="text-center">Resueltos</th>
                                <th class="text-center">SLA cumplido</th>
                                <th class="text-center">Tiempo de trabajo del técnico</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($tecnicosDesempeno)): ?>
                                <?php foreach ($tecnicosDesempeno as $tec): ?>
                                    <?php [$cls, $ico, $txt] = $estadoCumplimiento($tec['sla'] !== null ? (float)$tec['sla'] : null, $metaSla); ?>
                                    <tr>
                                        <td class="fw-semibold"><?= esc($tec['nombre']) ?></td>
                                        <td class="text-center"><?= $tec['asignados'] ?></td>
                                        <td class="text-center"><?= $tec['en_proceso'] ?></td>
                                        <td class="text-center"><?= $tec['resueltos'] ?></td>
                                        <td class="text-center <?= $cls ?>" title="<?= $txt ?>">
                                            <i class="bi <?= $ico ?>"></i> <?= $tec['sla'] !== null ? $tec['sla'] . '%' : 'Sin datos' ?>
                                        </td>
                                        <td class="text-center"><?= $tec['min_resolucion'] !== null ? formato_minutos($tec['min_resolucion']) : '—' ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="6" class="text-center text-muted py-3">No hay técnicos para mostrar.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <div class="small text-muted mt-2"><strong>Tiempo de trabajo del técnico:</strong> promedio desde que se le asigna el ticket hasta que registra la solución. (El <em>tiempo total de resolución</em> de arriba cuenta desde la creación del ticket, incluyendo la espera de asignación.)</div>
            </div>
        </div>

        <!-- Cumplimiento por empresa -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <h5 class="fw-bold mb-1">Cumplimiento por empresa</h5>
                <p class="small text-muted mb-3">
                    SLA de resolución por contrato. Un ticket sin resolver cuyo plazo ya venció cuenta como incumplido.
                </p>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="text-muted small">
                            <tr>
                                <th>Empresa</th>
                                <th class="text-center">Tickets</th>
                                <th class="text-center">Dentro de SLA</th>
                                <th class="text-center">Fuera de SLA</th>
                                <th class="text-center">Cumplimiento</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($porEmpresa)): ?>
                                <?php foreach ($porEmpresa as $pe): ?>
                                <tr>
                                    <td class="fw-semibold"><?= esc($pe['nombre']) ?></td>
                                    <td class="text-center"><?= (int)$pe['total'] ?></td>
                                    <td class="text-center"><?= (int)$pe['sla_ok'] ?></td>
                                    <td class="text-center"><?= (int)$pe['sla_mal'] ?></td>
                                    <td class="text-center">
                                        <?php if ($pe['cumplimiento'] === null): ?>
                                            <span class="text-muted">—</span>
                                        <?php else: ?>
                                            <span class="badge <?= (int)$pe['cumplimiento'] >= (int)($metaSla ?? 90) ? 'bg-success' : 'bg-danger' ?>">
                                                <?= (int)$pe['cumplimiento'] ?>%
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="5" class="text-center text-muted py-3">No hay empresas configuradas.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- SLA por política y ciclo de vida -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <h5 class="fw-bold mb-1">Cumplimiento SLA por Política</h5>
                <p class="small text-muted mb-3">
                    La respuesta se mide hasta la primera asignación y la resolución hasta que el técnico registra la solución.
                    Un ticket sin asignar o sin resolver cuyo plazo ya venció cuenta como incumplido.
                </p>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="text-muted small">
                            <tr>
                                <th>Política</th>
                                <th>Área</th>
                                <th class="text-center">Tickets</th>
                                <th class="text-center">Respuesta</th>
                                <th class="text-center">Resolución</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($slaPoliticas)): ?>
                                <?php foreach ($slaPoliticas as $sp): ?>
                                    <?php
                                        [$clsResp, $icoResp, $txtResp] = $estadoCumplimiento($sp['resp_pct'] !== null ? (float)$sp['resp_pct'] : null, $metaSla);
                                        [$clsRes, $icoRes, $txtRes]   = $estadoCumplimiento($sp['res_pct'] !== null ? (float)$sp['res_pct'] : null, $metaSla);
                                    ?>
                                    <tr>
                                        <td class="fw-semibold"><?= esc($sp['politica']) ?></td>
                                        <td><?= esc($sp['area']) ?></td>
                                        <td class="text-center"><?= (int)$sp['tickets'] ?></td>
                                        <td class="text-center <?= $clsResp ?>" title="<?= esc($txtResp) ?>">
                                            <i class="bi <?= $icoResp ?>"></i>
                                            <?= $sp['resp_pct'] !== null ? $sp['resp_pct'] . '%' : 'Sin datos' ?>
                                            <div class="small text-muted"><?= (int)$sp['resp_evaluados'] ?> evaluado(s)</div>
                                        </td>
                                        <td class="text-center <?= $clsRes ?>" title="<?= esc($txtRes) ?>">
                                            <i class="bi <?= $icoRes ?>"></i>
                                            <?= $sp['res_pct'] !== null ? $sp['res_pct'] . '%' : 'Sin datos' ?>
                                            <div class="small text-muted"><?= (int)$sp['res_evaluados'] ?> evaluado(s)</div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="5" class="text-center text-muted py-3">No hay tickets con política en el período.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="row g-4 mb-4">
            <div class="col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <h5 class="fw-bold mb-1">Tiempo por Estado</h5>
                        <p class="small text-muted mb-3">Suma de los segmentos del ciclo de vida de cada ticket. Los segmentos abiertos cuentan hasta ahora.</p>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead class="text-muted small">
                                    <tr>
                                        <th>Estado</th>
                                        <th class="text-center">Tickets</th>
                                        <th class="text-center">Promedio</th>
                                        <th class="text-center">Total acumulado</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($tiempoEstados as $te): ?>
                                    <tr>
                                        <td class="fw-semibold"><?= esc($te['nombre']) ?></td>
                                        <td class="text-center"><?= (int)$te['tickets'] ?></td>
                                        <td class="text-center"><?= $te['promedio'] !== null ? formato_minutos($te['promedio']) : '—' ?></td>
                                        <td class="text-center"><?= formato_minutos((int)$te['total']) ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <h5 class="fw-bold mb-1">Esperas por Motivo</h5>
                        <p class="small text-muted mb-3">Tiempo en que el ticket quedó detenido. La espera es un subregistro de «En Proceso»: no cambia el estado principal.</p>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead class="text-muted small">
                                    <tr>
                                        <th>Motivo</th>
                                        <th class="text-center">Tickets</th>
                                        <th class="text-center">Promedio</th>
                                        <th class="text-center">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!empty($esperasMotivo)): ?>
                                        <?php foreach ($esperasMotivo as $em): ?>
                                        <tr>
                                            <td class="fw-semibold">
                                                <?= esc($em['motivo']) ?>
                                                <?= $em['sistema'] ? '<span class="badge bg-dark ms-1">Sistema</span>' : '' ?>
                                            </td>
                                            <td class="text-center"><?= (int)$em['tickets'] ?></td>
                                            <td class="text-center"><?= $em['promedio'] !== null ? formato_minutos($em['promedio']) : '—' ?></td>
                                            <td class="text-center"><?= formato_minutos((int)$em['total']) ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr><td colspan="4" class="text-center text-muted py-3">No se registraron esperas en el período.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-4 mb-4">
            <div class="col-lg-7">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <h5 class="fw-bold mb-1">Antiguedad de Tickets Pendientes</h5>
                        <p class="small text-muted mb-3">Tickets Pendientes y En Proceso en este momento (no depende del rango de fechas, sí de los demás filtros).</p>
                        <?php $maxBucket = max(1, ...array_column($antiguedad['buckets'], 'total')); ?>
                        <?php foreach ($antiguedad['buckets'] as $bucket): ?>
                            <?php $pctBucket = $antiguedad['total'] ? round($bucket['total'] / $antiguedad['total'] * 100) : 0; ?>
                            <div class="barra-fila mb-3" title="<?= esc($bucket['etiqueta']) ?>: <?= (int)$bucket['total'] ?> ticket(s) · <?= $pctBucket ?>%">
                                <div class="d-flex justify-content-between small mb-1">
                                    <span><?= esc($bucket['etiqueta']) ?></span>
                                    <span class="fw-semibold"><?= (int)$bucket['total'] ?> <span class="text-muted fw-normal">(<?= $pctBucket ?>%)</span></span>
                                </div>
                                <div class="barra-pista"><div class="barra-valor" style="width: <?= round($bucket['total'] / $maxBucket * 100) ?>%"></div></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <h5 class="fw-bold mb-3">Resumen de Tickets Pendientes</h5>
                        <div class="d-flex justify-content-between border-bottom py-2">
                            <span class="text-muted">Tickets abiertos</span>
                            <span class="fw-bold"><?= (int)$antiguedad['total'] ?></span>
                        </div>
                        <div class="d-flex justify-content-between border-bottom py-2">
                            <span class="text-muted">Con SLA vencido</span>
                            <span class="fw-bold <?= $antiguedad['vencidos'] > 0 ? 'text-danger' : 'text-success' ?>"><?= (int)$antiguedad['vencidos'] ?></span>
                        </div>
                        <div class="d-flex justify-content-between border-bottom py-2">
                            <span class="text-muted">Antiguedad promedio</span>
                            <span class="fw-semibold"><?= $antiguedad['promedio'] !== null ? formato_minutos($antiguedad['promedio']) : '—' ?></span>
                        </div>
                        <div class="d-flex justify-content-between py-2">
                            <span class="text-muted">Ticket más antiguo</span>
                            <span class="fw-semibold"><?= $antiguedad['max'] !== null ? formato_minutos($antiguedad['max']) : '—' ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <h5 class="fw-bold mb-1">Tiempo por Nivel de Soporte</h5>
                <p class="small text-muted mb-3">Tiempo que el ticket permaneció en cada nivel, medido en las atenciones por nivel. Las atenciones abiertas cuentan hasta ahora.</p>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="text-muted small">
                            <tr>
                                <th>Nivel</th>
                                <th class="text-center">Tickets</th>
                                <th class="text-center">Atenciones por nivel</th>
                                <th class="text-center">Promedio</th>
                                <th class="text-center">Total acumulado</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tiempoNivel as $tn): ?>
                            <tr>
                                <td><span class="badge bg-primary">N<?= (int)$tn['nivel'] ?></span></td>
                                <td class="text-center"><?= (int)$tn['tickets'] ?></td>
                                <td class="text-center"><?= (int)$tn['visitas'] ?></td>
                                <td class="text-center"><?= $tn['promedio'] !== null ? formato_minutos($tn['promedio']) : '—' ?></td>
                                <td class="text-center"><?= formato_minutos((int)$tn['total']) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Soporte por niveles (N0-N3) -->
        <div class="row g-4 mb-4">
            <div class="col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <h5 class="fw-bold mb-1">Tickets por Nivel de Soporte</h5>
                        <p class="small text-muted mb-3">
                            Escalados: <strong><?= $r['escalados'] ?></strong> de <?= $r['total'] ?>
                            (<?= $r['total'] ? round($r['escalados'] / $r['total'] * 100) : 0 ?>%).
                            Todo ticket entra por N1 y solo sube por escalamiento del técnico dueño.
                        </p>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead class="text-muted small">
                                    <tr>
                                        <th>Nivel</th>
                                        <th class="text-center">Total</th>
                                        <th class="text-center">Abiertos</th>
                                        <th class="text-center">Resueltos</th>
                                        <th class="text-center">% del total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($porNivel as $n): ?>
                                    <tr>
                                        <td><span class="badge bg-primary">N<?= $n['nivel'] ?></span></td>
                                        <td class="text-center fw-semibold"><?= $n['total'] ?></td>
                                        <td class="text-center"><?= $n['abiertos'] ?></td>
                                        <td class="text-center"><?= $n['resueltos'] ?></td>
                                        <td class="text-center"><?= $r['total'] ? round($n['total'] / $r['total'] * 100) : 0 ?>%</td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <h5 class="fw-bold mb-1">OLA por Nivel de Atención</h5>
                        <p class="small text-muted mb-3">
                            Cada ingreso a un nivel abre una atención con su propio plazo, configurado en la política.
                            Reasignar dentro del mismo nivel no reinicia la atención; escalar abre una nueva.
                            El vencimiento efectivo nunca supera el SLA global.
                        </p>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead class="text-muted small">
                                    <tr>
                                        <th>Nivel</th>
                                        <th class="text-center">Evaluados</th>
                                        <th class="text-center">Cumplidos</th>
                                        <th class="text-center">OLA pendiente</th>
                                        <th class="text-center">Cumplimiento</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($olaNivel as $o): ?>
                                    <?php [$clsOlaNivel, $icoOlaNivel, $txtOlaNivel] = $estadoCumplimiento($o['porcentaje'] !== null ? (float)$o['porcentaje'] : null, $metaOla); ?>
                                    <tr>
                                        <td><span class="badge bg-primary">N<?= $o['nivel'] ?></span></td>
                                        <td class="text-center"><?= $o['evaluados'] ?></td>
                                        <td class="text-center"><?= $o['cumplidos'] ?></td>
                                        <td class="text-center">
                                            <?php if ($o['sin_configurar'] > 0): ?>
                                                <span class="badge bg-warning-subtle text-warning-emphasis"><?= $o['sin_configurar'] ?></span>
                                            <?php else: ?>
                                                <span class="text-muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center <?= $clsOlaNivel ?>" title="<?= $txtOlaNivel ?>">
                                            <i class="bi <?= $icoOlaNivel ?>"></i>
                                            <?= $o['porcentaje'] !== null ? $o['porcentaje'] . '%' : 'Sin datos' ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Ocupación de técnicos y autoservicio N0 -->
        <div class="row g-4 mb-4">
            <div class="col-lg-8">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <h5 class="fw-bold mb-1">Ocupación Actual de Técnicos</h5>
                        <p class="small text-muted mb-3">Carga ponderada de sus tickets En Proceso sobre la capacidad de su nivel.</p>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead class="text-muted small">
                                    <tr>
                                        <th>Técnico</th>
                                        <th class="text-center">Nivel</th>
                                        <th class="text-center">Disponible</th>
                                        <th class="text-center">Carga / Capacidad</th>
                                        <th class="text-center">Ocupación</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!empty($ocupacion)): ?>
                                        <?php foreach ($ocupacion as $o): ?>
                                        <?php $pctOcup = (int)$o['ocupacion']; ?>
                                        <tr>
                                            <td class="fw-semibold"><?= esc($o['nombre']) ?></td>
                                            <td class="text-center"><span class="badge bg-primary">N<?= (int)$o['nivel'] ?></span></td>
                                            <td class="text-center">
                                                <?= $o['disponible'] ? '<span class="badge bg-success">Sí</span>' : '<span class="badge bg-secondary">No</span>' ?>
                                            </td>
                                            <td class="text-center"><?= (int)$o['carga'] ?> / <?= (int)$o['capacidad'] ?></td>
                                            <td class="text-center">
                                                <span class="fw-semibold <?= $pctOcup >= 100 ? 'text-danger' : ($pctOcup >= 75 ? 'text-warning-emphasis' : 'text-success') ?>"><?= $pctOcup ?>%</span>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr><td colspan="5" class="text-center text-muted py-3">No hay técnicos activos.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <h5 class="fw-bold mb-1">Autoservicio N0</h5>
                        <p class="small text-muted mb-3">Problemas resueltos con artículos públicos, sin crear ticket.</p>
                        <div class="display-5 fw-bold text-primary"><?= (int)$n0['total'] ?></div>
                        <div class="small text-muted mb-3">atención(es) N0 en el período</div>
                        <div class="d-flex justify-content-between small border-top pt-2">
                            <span class="text-muted">Usuarios distintos</span>
                            <span class="fw-semibold"><?= (int)$n0['usuarios'] ?></span>
                        </div>
                        <div class="d-flex justify-content-between small">
                            <span class="text-muted">Tickets creados</span>
                            <span class="fw-semibold"><?= $r['total'] ?></span>
                        </div>
                        <div class="d-flex justify-content-between small border-top mt-2 pt-2">
                            <span class="text-muted">Valoraciones de artículos</span>
                            <span class="fw-semibold">
                                <span class="text-success"><?= (int)($n0['utiles'] ?? 0) ?> útiles</span>
                                ·
                                <span class="text-danger"><?= (int)($n0['no_utiles'] ?? 0) ?> no útiles</span>
                            </span>
                        </div>
                        <?php $totalAtenciones = (int)$n0['total'] + (int)$r['total']; ?>
                        <div class="d-flex justify-content-between small">
                            <span class="text-muted">% resuelto en N0</span>
                            <span class="fw-semibold"><?= $totalAtenciones ? round($n0['total'] / $totalAtenciones * 100) : 0 ?>%</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Auditoría de incumplimientos -->
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
                    <h5 class="fw-bold mb-0">Auditoría de Incumplimientos (SLA / OLA)</h5>
                    <span class="small text-muted">
                        <?= $pager->getTotal('auditoria') ?> ticket(s) con incumplimiento
                        <?php if ($pager->getTotal('auditoria') > $maxAuditoriaImpresion): ?>
                            <span class="solo-impresion">(se incluyen los primeros <?= $maxAuditoriaImpresion ?>)</span>
                        <?php endif; ?>
                    </span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="text-muted small">
                            <tr>
                                <th>Ticket</th>
                                <th>Técnico responsable</th>
                                <th>Área</th>
                                <th>Prioridad</th>
                                <th>Incumplimiento</th>
                                <th>Retraso</th>
                                <th>Estado</th>
                            </tr>
                        </thead>
                        <!-- En pantalla: página actual. En impresión / PDF: la lista completa -->
                        <tbody class="auditoria-pantalla">
                            <?= view('reportes/_filas_auditoria', ['ticketsAuditoria' => $auditoria]) ?>
                        </tbody>
                        <tbody class="auditoria-impresion">
                            <?= view('reportes/_filas_auditoria', ['ticketsAuditoria' => $auditoriaCompleta]) ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($pager->getPageCount('auditoria') > 1): ?>
                    <div class="d-flex justify-content-end mt-3 no-imprimir">
                        <?= $pager->links('auditoria', 'bootstrap') ?>
                    </div>
                <?php endif; ?>
                <div class="small text-muted mt-2">
                    <strong>SLA:</strong> plazo global de solución según la prioridad. <strong>OLA:</strong> plazo interno de cada atención por nivel, configurado por política y limitado por el SLA global.
                </div>
            </div>
        </div>
    </div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
// Rangos rápidos: rellenan las fechas y aplican el filtro
document.querySelectorAll('.rango-reporte').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var hoy = new Date(), desde = new Date(hoy), hasta = new Date(hoy);
        switch (btn.dataset.rango) {
            case 'hoy': break;
            case '7': desde.setDate(hoy.getDate() - 6); break;
            case '30': desde.setDate(hoy.getDate() - 29); break;
            case 'mes': desde = new Date(hoy.getFullYear(), hoy.getMonth(), 1); break;
            case 'mes_anterior':
                desde = new Date(hoy.getFullYear(), hoy.getMonth() - 1, 1);
                hasta = new Date(hoy.getFullYear(), hoy.getMonth(), 0);
                break;
            case 'anio': desde = new Date(hoy.getFullYear(), 0, 1); break;
            case 'todo': desde = null; hasta = null; break;
        }
        var iso = function (d) {
            return d ? d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0') : '';
        };
        document.getElementById('repDesde').value = iso(desde);
        document.getElementById('repHasta').value = iso(hasta);
        document.getElementById('filtrosReporte').submit();
    });
});
</script>
<?= $this->endSection() ?>
