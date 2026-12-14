<?= $this->extend('layout/principal') ?>
<?php
$this->setVar('menuActivo', 'configuracion');
$this->setVar('topbar', ['pageTitle' => 'Configuración del Sistema']);
?>

<?= $this->section('titulo') ?>Configuración - HelpDesk TI<?= $this->endSection() ?>

<?= $this->section('estilos') ?>
<style>
    /* Plazos: cada valor se edita con desplegables de horas y minutos */
    .regla-tiempo { max-width: 22rem; }
    .regla-tiempo .form-select { min-width: 4.25rem; }
    .regla-tiempo .input-group-text { background: #f8f9fa; }
    .regla-equivalente { font-size: .75rem; }
    .tabla-politicas td, .tabla-politicas th { vertical-align: middle; }
    .motivo-resumen { overflow-wrap: anywhere; }
    /* Mismo dorado del rol Administrador para el peso máximo de un área */
    .badge-peso-alto { background-color: #A77D32; color: #fff; }
    /* Reglas por prioridad: etiqueta y plazos en columnas alineadas */
    .reglas-politica { display: grid; grid-template-columns: 5rem auto; gap: .35rem 1rem; width: max-content; }
    .reglas-politica > .badge {
        justify-self: stretch;
        align-self: center;
        width: 100%;
        padding: .32rem .5rem;
        font-size: .7rem;
        line-height: 1.1;
    }
    .reglas-politica .regla-valor { text-align: left; }
    /* Bitácora: JSON original con scroll y saltos de línea */
    .bitacora-json { max-height: 260px; overflow: auto; white-space: pre-wrap; word-break: break-word; }
</style>
<?= $this->endSection() ?>

<?= $this->section('contenido') ?>

<div class="content">
    <div class="mb-3">
        <ul class="nav nav-tabs" id="tabsConfiguracion" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active fw-semibold" id="tab-parametros-btn" data-bs-toggle="tab" data-bs-target="#tab-parametros" type="button" role="tab">
                    <i class="bi bi-sliders me-1"></i> Parámetros
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link fw-semibold" id="tab-sla-btn" data-bs-toggle="tab" data-bs-target="#tab-sla" type="button" role="tab">
                    <i class="bi bi-file-earmark-text me-1"></i> Políticas de SLA y OLA
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link fw-semibold" id="tab-areas-btn" data-bs-toggle="tab" data-bs-target="#tab-areas" type="button" role="tab">
                    <i class="bi bi-diagram-3 me-1"></i> Áreas
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link fw-semibold" id="tab-empresas-btn" data-bs-toggle="tab" data-bs-target="#tab-empresas" type="button" role="tab">
                    <i class="bi bi-building me-1"></i> Empresas
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link fw-semibold" id="tab-motivos-btn" data-bs-toggle="tab" data-bs-target="#tab-motivos" type="button" role="tab">
                    <i class="bi bi-hourglass-split me-1"></i> Motivos de espera
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link fw-semibold" id="tab-bitacora-btn" data-bs-toggle="tab" data-bs-target="#tab-bitacora" type="button" role="tab">
                    <i class="bi bi-journal-text me-1"></i> Bitácora
                </button>
            </li>
        </ul>
    </div>

    <div class="tab-content" id="tabsConfiguracionContenido">

        <!-- ── Parámetros de reportes y avisos ───────────────────────────── -->
        <div class="tab-pane fade show active" id="tab-parametros" role="tabpanel">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <h5 class="fw-bold mb-1">Metas y avisos</h5>
                    <p class="text-muted small mb-4">
                        Estos valores se usan en los reportes y en las alertas automáticas. Los plazos de SLA y
                        OLA se configuran en cada política, por prioridad y nivel; el modelo de soporte se muestra
                        más abajo solo como referencia de asignación.
                    </p>
                    <form action="<?= base_url('/configuracion/actualizar') ?>" method="post">
                        <?= csrf_field() ?>
                        <div class="row g-4">
                            <div class="col-md-3">
                                <label class="form-label fw-semibold" for="meta_sla">Meta de cumplimiento SLA (%)</label>
                                <input type="number" class="form-control" id="meta_sla" name="meta_sla" min="1" max="100" value="<?= (int)$metaSla ?>" required>
                                <div class="form-text">Sobre el plazo de resolución de los tickets evaluados.</div>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label fw-semibold" for="meta_ola">Meta de cumplimiento OLA (%)</label>
                                <input type="number" class="form-control" id="meta_ola" name="meta_ola" min="1" max="100" value="<?= (int)$metaOla ?>" required>
                                <div class="form-text">Sobre las atenciones por nivel cerradas o vencidas que tengan un plazo configurado.</div>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label fw-semibold" for="aviso_sla">Aviso "SLA por vencer" (%)</label>
                                <input type="number" class="form-control" id="aviso_sla" name="aviso_sla" min="1" max="99" value="<?= (int)$avisoSla ?>" required>
                                <div class="form-text">Porcentaje del plazo consumido antes de avisar.</div>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label fw-semibold" for="aviso_ola">Aviso "OLA por vencer" (%)</label>
                                <input type="number" class="form-control" id="aviso_ola" name="aviso_ola" min="1" max="99" value="<?= (int)$avisoOla ?>" required>
                                <div class="form-text">Porcentaje del OLA de cada atención antes de avisar.</div>
                            </div>
                        </div>
                        <div class="row g-4 mt-0">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold" for="contacto">Correo de contacto (Acerca de)</label>
                                <input type="email" class="form-control" id="contacto" name="contacto" maxlength="150"
                                       value="<?= esc($contacto) ?>" required>
                                <div class="form-text">Se muestra en el panel "Acerca de" y en su enlace de contacto.</div>
                            </div>
                        </div>
                        <div class="mt-4">
                            <button type="submit" class="btn btn-primary fw-bold"><i class="bi bi-save me-1"></i> Guardar parámetros</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card border-0 shadow-sm mt-4">
                <div class="card-body">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                        <div>
                            <h5 class="fw-bold mb-1">Modelo de soporte por niveles</h5>
                            <p class="text-muted small mb-0">
                                Valores técnicos actuales del sistema. Esta tarjeta es informativa y no se edita desde aquí.
                            </p>
                        </div>
                        <span class="badge bg-secondary align-self-start"><i class="bi bi-lock me-1"></i>Solo lectura</span>
                    </div>

                    <div class="row g-4">
                        <div class="col-lg-4">
                            <h6 class="fw-semibold small text-uppercase text-muted mb-2">Peso de cada prioridad</h6>
                            <ul class="list-group list-group-flush small">
                                <?php
                                    $nombresPrioridad = [4 => 'Urgente', 3 => 'Alta', 2 => 'Media', 1 => 'Baja'];
                                ?>
                                <?php foreach ($enrutamiento->pesosPrioridad as $idPrioridad => $peso): ?>
                                    <li class="list-group-item d-flex justify-content-between align-items-center px-0 py-2">
                                        <span><?= esc($nombresPrioridad[(int)$idPrioridad] ?? ('Prioridad ' . (int)$idPrioridad)) ?></span>
                                        <span class="badge bg-primary"><?= (int)$peso ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                            <div class="small text-muted mt-2">
                                La carga ponderada suma el peso de los tickets <strong>En Proceso</strong> del técnico.
                            </div>
                        </div>

                        <div class="col-lg-4">
                            <h6 class="fw-semibold small text-uppercase text-muted mb-2">Capacidad por nivel</h6>
                            <ul class="list-group list-group-flush small">
                                <?php foreach ([1, 2, 3] as $nivel): ?>
                                    <li class="list-group-item d-flex justify-content-between align-items-center px-0 py-2">
                                        <span>Nivel N<?= $nivel ?></span>
                                        <span class="badge bg-info text-dark"><?= (int)($enrutamiento->capacidadPorNivel[$nivel] ?? 0) ?> unidades</span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                            <div class="small text-muted mt-2">
                                <strong>Ocupación</strong> = carga ponderada ÷ capacidad. Se usa la capacidad propia del
                                técnico; si no tiene, la del nivel.
                            </div>
                        </div>

                        <div class="col-lg-4">
                            <h6 class="fw-semibold small text-uppercase text-muted mb-2">OLA por nivel de atención</h6>
                            <p class="small mb-2">
                                Se configura por política, prioridad y nivel (N1/N2/N3). No se calcula con porcentajes.
                            </p>
                            <ul class="list-group list-group-flush small">
                                <li class="list-group-item d-flex justify-content-between align-items-center px-0 py-2">
                                    <span>Inicio</span><span class="badge bg-primary">Al entrar al nivel</span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between align-items-center px-0 py-2">
                                    <span>Reasignar mismo nivel</span><span class="badge bg-secondary">No reinicia</span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between align-items-center px-0 py-2">
                                    <span>Escalar</span><span class="badge bg-warning text-dark">Nueva atención</span>
                                </li>
                            </ul>
                            <div class="small text-muted mt-2">
                                Vencimiento efectivo = mínimo entre OLA configurado y SLA global. Sin OLA configurado,
                                la atención queda pendiente y no genera alertas OLA.
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ── Políticas de SLA ──────────────────────────────────────────── -->
        <div class="tab-pane fade" id="tab-sla" role="tabpanel">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                        <div>
                            <h5 class="fw-bold mb-1">Acuerdos de nivel de servicio</h5>
                            <p class="text-muted small mb-0">
                                Cada política define el SLA de respuesta/resolución y el OLA por prioridad y nivel, con
                                fecha de vigencia y alcance por área. Si hay más de una política vigente para el mismo
                                alcance, se usa la de vigencia más reciente. Los tickets ya creados conservan su snapshot.
                            </p>
                        </div>
                        <button type="button" class="btn btn-primary fw-bold" data-bs-toggle="modal" data-bs-target="#modalNuevaPolitica">
                            <i class="bi bi-plus-circle me-1"></i> Nueva política
                        </button>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-sm align-middle tabla-politicas mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Política</th>
                                    <th>Alcance</th>
                                    <th>Empresa</th>
                                    <th class="text-center">Vigencia</th>
                                    <th class="text-center">Estado</th>
                                    <th class="text-start">Reglas (SLA / OLA por nivel)</th>
                                    <th class="text-end">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($politicas)): ?>
                                    <?php foreach ($politicas as $politica): ?>
                                    <?php
                                        $idP = (int)$politica['id_politica'];
                                        $nombreAlcance = $politica['id_area'] === null
                                            ? 'General (todas las áreas)'
                                            : ($politica['area_nombre'] ?? 'Área eliminada');
                                    ?>
                                    <tr>
                                        <td class="fw-semibold"><?= esc($politica['nombre']) ?></td>
                                        <td><?= esc($nombreAlcance) ?></td>
                                        <td>
                                            <?php if (!empty($politica['id_empresa'])): ?>
                                                <span class="badge bg-dark"><?= esc($politica['empresa_nombre'] ?? ('Empresa #' . (int)$politica['id_empresa'])) ?></span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">Matriz (respaldo)</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center small text-nowrap">
                                            <?= esc(fecha_corta($politica['vigente_desde'])) ?>
                                            <?= !empty($politica['vigente_hasta']) ? ' al ' . esc(fecha_corta($politica['vigente_hasta'])) : ' (sin fin)' ?>
                                        </td>
                                        <td class="text-center">
                                            <?php if ((int)$politica['activo'] !== 1): ?>
                                                <span class="badge bg-secondary">Desactivada</span>
                                            <?php elseif ($politica['vigente']): ?>
                                                <span class="badge bg-success">Vigente</span>
                                            <?php else: ?>
                                                <span class="badge bg-warning text-dark">Fuera de vigencia</span>
                                            <?php endif; ?>
                                            <?php if ((int)($politica['pausar_en_espera'] ?? 0) === 1): ?>
                                                <div class="mt-1"><span class="badge bg-info text-dark">Pausa SLA</span></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="small">
                                            <?php if (!empty($politica['reglas'])): ?>
                                                <div class="reglas-politica">
                                                <?php foreach ($prioridades as $prioridad): ?>
                                                    <?php
                                                        $regla = $politica['reglas'][(int)$prioridad['id_prioridad']] ?? null;
                                                        if ($regla === null) continue;
                                                        $olas = [];
                                                        foreach ([1, 2, 3] as $nivel) {
                                                            $valor = $regla['minutos_ola_n' . $nivel] ?? null;
                                                            $olas[] = 'N' . $nivel . ' ' . ($valor !== null
                                                                ? formato_minutos((int)$valor)
                                                                : 'pendiente');
                                                        }
                                                    ?>
                                                    <?= badge_prioridad($prioridad['nombre']) ?>
                                                    <span class="regla-valor">
                                                        <span class="text-nowrap">
                                                            <?= formato_minutos((int)$regla['minutos_respuesta']) ?>
                                                            /
                                                            <strong><?= formato_minutos((int)$regla['minutos_resolucion']) ?></strong>
                                                        </span>
                                                        <div class="text-muted small text-nowrap">
                                                            OLA <?= esc(implode(' · ', $olas)) ?>
                                                        </div>
                                                    </span>
                                                <?php endforeach; ?>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-muted">Sin reglas (se usa el catálogo heredado)</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end text-nowrap">
                                            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalEditarPolitica<?= $idP ?>">
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                            <form action="<?= base_url('/configuracion/sla/estado') ?>" method="post" class="d-inline">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="id_politica" value="<?= $idP ?>">
                                                <input type="hidden" name="activo" value="<?= (int)$politica['activo'] === 1 ? 0 : 1 ?>">
                                                <button type="submit" class="btn btn-sm <?= (int)$politica['activo'] === 1 ? 'btn-outline-secondary' : 'btn-outline-success' ?>"
                                                        title="<?= (int)$politica['activo'] === 1 ? 'Desactivar' : 'Activar' ?>">
                                                    <i class="bi <?= (int)$politica['activo'] === 1 ? 'bi-pause-circle' : 'bi-play-circle' ?>"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="7" class="text-center text-muted py-4">No hay políticas de SLA/OLA configuradas.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="small text-muted mt-3">
                        <i class="bi bi-info-circle me-1"></i>
                        Las políticas no se eliminan: se desactivan. Así los tickets históricos y los reportes conservan su referencia.
                    </div>
                </div>
            </div>
        </div>

        <!-- ── Áreas y su puntuación ─────────────────────────────────────── -->
        <div class="tab-pane fade" id="tab-areas" role="tabpanel">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                        <div>
                            <h5 class="fw-bold mb-1">Áreas y puntuación</h5>
                            <p class="text-muted small mb-0">
                                La puntuación de cada área (1 a 3) se suma al impacto y a la urgencia para calcular
                                la prioridad del ticket. Las áreas no se eliminan: se desactivan para conservar la
                                trazabilidad de los tickets y de las políticas de SLA.
                            </p>
                        </div>
                        <button type="button" class="btn btn-primary fw-bold" data-bs-toggle="modal" data-bs-target="#modalNuevaArea">
                            <i class="bi bi-plus-circle me-1"></i> Nueva área
                        </button>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Área / Departamento</th>
                                    <th>Empresa</th>
                                    <th class="text-center">Puntuación</th>
                                    <th class="text-center">Estado</th>
                                    <th class="text-end">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($areas)): ?>
                                    <?php foreach ($areas as $area): ?>
                                    <?php
                                        $idA = (int)$area['id_area'];
                                        $pts = max(1, min(3, (int)($area['puntuacion'] ?? 1)));
                                        $clasePts = [1 => 'bg-secondary', 2 => 'bg-primary', 3 => 'badge-peso-alto'][$pts];
                                    ?>
                                    <tr>
                                        <td class="fw-semibold"><?= esc($area['nombre']) ?></td>
                                        <td>
                                            <?= !empty($area['empresa_nombre'])
                                                ? '<span class="badge bg-dark">' . esc($area['empresa_nombre']) . '</span>'
                                                : '<span class="text-muted small">HelpDesk TI</span>' ?>
                                        </td>
                                        <td class="text-center">
                                            <span class="badge <?= $clasePts ?>"><?= $pts ?> / 3</span>
                                            <div class="small text-muted"><?= $pts === 1 ? 'Menor peso' : ($pts === 2 ? 'Peso medio' : 'Mayor peso') ?></div>
                                        </td>
                                        <td class="text-center">
                                            <?= $area['estado'] === 'activo'
                                                ? '<span class="badge bg-success">Activa</span>'
                                                : '<span class="badge bg-secondary">Inactiva</span>' ?>
                                        </td>
                                        <td class="text-end text-nowrap">
                                            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalEditarArea<?= $idA ?>">
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                            <form action="<?= base_url('/configuracion/areas/estado') ?>" method="post" class="d-inline">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="id_area" value="<?= $idA ?>">
                                                <input type="hidden" name="activo" value="<?= $area['estado'] === 'activo' ? 0 : 1 ?>">
                                                <button type="submit" class="btn btn-sm <?= $area['estado'] === 'activo' ? 'btn-outline-secondary' : 'btn-outline-success' ?>"
                                                        title="<?= $area['estado'] === 'activo' ? 'Desactivar' : 'Activar' ?>">
                                                    <i class="bi <?= $area['estado'] === 'activo' ? 'bi-pause-circle' : 'bi-play-circle' ?>"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="4" class="text-center text-muted py-4">No hay áreas configuradas.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="small text-muted mt-3">
                        <i class="bi bi-info-circle me-1"></i>
                        Un ticket de un área con puntuación 3 suma 3 puntos; con puntuación 1 suma 1. El SLA final
                        sigue saliendo de la política vigente para la prioridad resultante.
                    </div>
                </div>
            </div>
        </div>

        <!-- ── Empresas ─────────────────────────────────────────────────── -->
        <div class="tab-pane fade" id="tab-empresas" role="tabpanel">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                        <div>
                            <h5 class="fw-bold mb-1">Empresas</h5>
                            <p class="text-muted small mb-0">
                                Cada empresa puede tener su propio contrato SLA. No se eliminan: se activan o desactivan.
                            </p>
                        </div>
                        <button type="button" class="btn btn-primary fw-bold btn-empresa" data-id="0">
                            <i class="bi bi-plus-circle me-1"></i> Nueva empresa
                        </button>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Empresa</th>
                                    <th>Nombre corto</th>
                                    <th class="text-center">Estado</th>
                                    <th class="text-end">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($empresas)): ?>
                                    <?php foreach ($empresas as $emp): ?>
                                    <?php $idE = (int)$emp['id_empresa']; $activaE = ($emp['estado'] ?? '') === 'activa'; ?>
                                    <tr>
                                        <td class="fw-semibold"><?= esc($emp['nombre']) ?></td>
                                        <td><?= esc($emp['nombre_corto'] ?? '—') ?></td>
                                        <td class="text-center">
                                            <span class="badge <?= $activaE ? 'bg-success' : 'bg-secondary' ?>"><?= $activaE ? 'Activa' : 'Inactiva' ?></span>
                                        </td>
                                        <td class="text-end text-nowrap">
                                            <button type="button" class="btn btn-sm btn-outline-primary btn-empresa"
                                                    data-id="<?= $idE ?>"
                                                    data-nombre="<?= esc($emp['nombre']) ?>"
                                                    data-corto="<?= esc($emp['nombre_corto'] ?? '') ?>"
                                                    data-activa="<?= $activaE ? '1' : '0' ?>">
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                            <form action="<?= base_url('/configuracion/empresas/estado') ?>" method="post" class="d-inline">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="id_empresa" value="<?= $idE ?>">
                                                <input type="hidden" name="activo" value="<?= $activaE ? 0 : 1 ?>">
                                                <button type="submit" class="btn btn-sm <?= $activaE ? 'btn-outline-secondary' : 'btn-outline-success' ?>"
                                                        title="<?= $activaE ? 'Desactivar' : 'Activar' ?>">
                                                    <i class="bi <?= $activaE ? 'bi-pause-circle' : 'bi-play-circle' ?>"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="5" class="text-center text-muted py-4">No hay empresas configuradas.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="small text-muted mt-3">
                        <i class="bi bi-info-circle me-1"></i>
                        Una empresa inactiva no permite nuevos usuarios ni tickets; sus tickets existentes siguen su curso.
                    </div>
                </div>
            </div>
        </div>

        <!-- ── Motivos de espera ────────────────────────────────────────── -->
        <div class="tab-pane fade" id="tab-motivos" role="tabpanel">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                        <div>
                            <h5 class="fw-bold mb-1">Motivos de espera</h5>
                            <p class="text-muted small mb-0">
                                Clasifican el tiempo en que el ticket queda detenido. El motivo de proveedor es del sistema
                                y no se puede desactivar porque lo usa el flujo de casos N4.
                            </p>
                        </div>
                        <button type="button" class="btn btn-primary fw-bold" data-bs-toggle="modal" data-bs-target="#modalNuevoMotivo">
                            <i class="bi bi-plus-circle me-1"></i> Nuevo motivo
                        </button>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Motivo</th>
                                    <th class="text-center">Tipo</th>
                                    <th class="text-center">Orden</th>
                                    <th class="text-center">Estado</th>
                                    <th class="text-end">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($motivos as $motivo): ?>
                                <?php $idM = (int)$motivo['id_motivo']; $esSistema = (int)$motivo['es_sistema'] === 1; ?>
                                <tr>
                                    <td class="fw-semibold"><?= esc($motivo['nombre']) ?></td>
                                    <td class="text-center">
                                        <?= $esSistema ? '<span class="badge bg-dark">Sistema</span>' : '<span class="badge bg-secondary">Manual</span>' ?>
                                    </td>
                                    <td class="text-center"><?= (int)$motivo['orden'] ?></td>
                                    <td class="text-center">
                                        <?= (int)$motivo['activo'] === 1
                                            ? '<span class="badge bg-success">Activo</span>'
                                            : '<span class="badge bg-secondary">Inactivo</span>' ?>
                                    </td>
                                    <td class="text-end text-nowrap">
                                        <?php if (!$esSistema): ?>
                                            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalEditarMotivo<?= $idM ?>">
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                            <form action="<?= base_url('/configuracion/motivos/estado') ?>" method="post" class="d-inline">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="id_motivo" value="<?= $idM ?>">
                                                <input type="hidden" name="activo" value="<?= (int)$motivo['activo'] === 1 ? 0 : 1 ?>">
                                                <button type="submit" class="btn btn-sm <?= (int)$motivo['activo'] === 1 ? 'btn-outline-secondary' : 'btn-outline-success' ?>"
                                                        title="<?= (int)$motivo['activo'] === 1 ? 'Desactivar' : 'Activar' ?>">
                                                    <i class="bi <?= (int)$motivo['activo'] === 1 ? 'bi-pause-circle' : 'bi-play-circle' ?>"></i>
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <span class="text-muted small">Fijo del flujo N4</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- ── Bitácora de cambios de configuración ──────────────────────── -->
        <div class="tab-pane fade" id="tab-bitacora" role="tabpanel">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="mb-3">
                        <h5 class="fw-bold mb-1">Bitácora de cambios</h5>
                        <p class="text-muted small mb-0">
                            Quién cambió qué y cuándo. Se conservan los 100 movimientos más recientes.
                        </p>
                    </div>

                    <?php
                    $resumenCambios = static function (array $cambios): string {
                        if ($cambios === []) {
                            return '—';
                        }
                        $primero = $cambios[0];
                        $texto   = $primero['campo'] . ': ' . $primero['antes'] . ' → ' . $primero['despues'];
                        $extra   = count($cambios) - 1;
                        if ($extra > 0) {
                            $texto .= ' (+' . $extra . ' más)';
                        }

                        return $texto;
                    };
                    $badgeAccion = static function (string $accion): string {
                        $clase = match ($accion) {
                            'crear'      => 'bg-success',
                            'editar'     => 'bg-primary',
                            'activar'    => 'bg-info text-dark',
                            'desactivar' => 'bg-secondary',
                            default      => 'bg-light text-dark',
                        };
                        return '<span class="badge ' . $clase . '">' . esc($accion) . '</span>';
                    };
                    ?>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 9rem;">Fecha</th>
                                    <th>Usuario</th>
                                    <th>Entidad</th>
                                    <th>Acción</th>
                                    <th>Cambios</th>
                                    <th>Detalle</th>
                                    <th class="text-end">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($historialConfig)): ?>
                                    <?php foreach ($historialConfig as $hc): ?>
                                    <tr>
                                        <td class="small text-nowrap"><?= esc(fecha_hora($hc['fecha'])) ?></td>
                                        <td class="small"><?= esc($hc['usuario_nombre'] ?? 'Sistema') ?></td>
                                        <td class="small">
                                            <?= esc(ucfirst((string)$hc['entidad'])) ?>
                                            <?php if (!empty($hc['id_entidad'])): ?>
                                                <span class="text-muted">#<?= (int)$hc['id_entidad'] ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= $badgeAccion((string)$hc['accion']) ?></td>
                                        <td class="small"><?= esc($resumenCambios($hc['cambios'] ?? [])) ?></td>
                                        <td class="small"><?= esc((string)($hc['detalle'] ?? '—')) ?></td>
                                        <td class="text-end">
                                            <button type="button" class="btn btn-sm btn-outline-primary btn-ver-bitacora"
                                                    data-bs-toggle="modal" data-bs-target="#modalBitacoraDetalle"
                                                    data-entidad="<?= esc(ucfirst((string)$hc['entidad']) . (!empty($hc['id_entidad']) ? ' #' . (int)$hc['id_entidad'] : '')) ?>"
                                                    data-accion="<?= esc((string)$hc['accion']) ?>"
                                                    data-usuario="<?= esc($hc['usuario_nombre'] ?? 'Sistema') ?>"
                                                    data-fecha="<?= esc(fecha_hora($hc['fecha'])) ?>"
                                                    data-detalle="<?= esc((string)($hc['detalle'] ?? '')) ?>"
                                                    data-cambios="<?= esc(json_encode($hc['cambios'] ?? [], JSON_UNESCAPED_UNICODE)) ?>"
                                                    data-antes="<?= esc((string)($hc['valor_anterior'] ?? '')) ?>"
                                                    data-despues="<?= esc((string)($hc['valor_nuevo'] ?? '')) ?>">
                                                <i class="bi bi-eye"></i> Ver
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="7" class="text-center text-muted py-4">Todavía no hay cambios registrados.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?= $this->endSection() ?>

<?= $this->section('modales') ?>

<!-- Modal Detalle de Bitácora -->
<div class="modal fade" id="modalBitacoraDetalle" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Detalle del cambio</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3" id="bitacoraMeta"></p>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 40%;">Campo</th>
                                <th>Antes</th>
                                <th>Después</th>
                            </tr>
                        </thead>
                        <tbody id="bitacoraCambios"></tbody>
                    </table>
                </div>
                <details class="mt-3">
                    <summary class="small text-muted" style="cursor: pointer;">Ver JSON original</summary>
                    <div class="row g-2 mt-1">
                        <div class="col-md-6">
                            <div class="small fw-semibold">Antes</div>
                            <pre class="small bg-light p-2 rounded mb-0 bitacora-json" id="bitacoraAntes"></pre>
                        </div>
                        <div class="col-md-6">
                            <div class="small fw-semibold">Después</div>
                            <pre class="small bg-light p-2 rounded mb-0 bitacora-json" id="bitacoraDespues"></pre>
                        </div>
                    </div>
                </details>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Empresa -->
<div class="modal fade" id="modalEmpresa" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" action="<?= base_url('/configuracion/empresas/guardar') ?>" method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="id_empresa" id="empresaId" value="0">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="empresaTitulo">Nueva empresa</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="empresaNombre">Nombre <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="empresaNombre" name="nombre" maxlength="150" required>
                </div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold" for="empresaCorto">Nombre corto</label>
                        <input type="text" class="form-control" id="empresaCorto" name="nombre_corto" maxlength="50">
                    </div>
                </div>
                <div class="form-check form-switch mt-3">
                    <input class="form-check-input" type="checkbox" id="empresaActiva" name="activo" value="1" checked>
                    <label class="form-check-label fw-semibold" for="empresaActiva">Activa</label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary fw-bold">Guardar empresa</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Nueva política -->
<div class="modal fade" id="modalNuevaPolitica" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <form class="modal-content" action="<?= base_url('/configuracion/sla/guardar') ?>" method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="id_politica" value="0">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Nueva política de SLA y OLA</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <?= view('configuracion/_form_politica', [
                    'politica'    => null,
                    'areas'       => $areas,
                    'empresas'    => $empresas,
                    'prioridades' => $prioridades,
                    'idPrefijo'   => 'nueva',
                    'maxHoras'    => $maxHoras,
                ]) ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary fw-bold">Guardar política</button>
            </div>
        </form>
    </div>
</div>

<!-- Modales Editar política -->
<?php foreach ($politicas as $politica): ?>
<?php $idP = (int)$politica['id_politica']; ?>
<div class="modal fade" id="modalEditarPolitica<?= $idP ?>" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <form class="modal-content" action="<?= base_url('/configuracion/sla/guardar') ?>" method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="id_politica" value="<?= $idP ?>">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Editar política de SLA y OLA</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <?= view('configuracion/_form_politica', [
                    'politica'    => $politica,
                    'areas'       => $areas,
                    'empresas'    => $empresas,
                    'prioridades' => $prioridades,
                    'idPrefijo'   => 'editar' . $idP,
                    'maxHoras'    => $maxHoras,
                ]) ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary fw-bold">Guardar cambios</button>
            </div>
        </form>
    </div>
</div>
<?php endforeach; ?>

<!-- Modal Nueva área -->
<div class="modal fade" id="modalNuevaArea" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="<?= base_url('/configuracion/areas/guardar') ?>" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="id_area" value="0">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Nueva área / departamento</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <?= view('configuracion/_form_area', [
                        'area'      => null,
                        'empresas'  => $empresas,
                        'idPrefijo' => 'nuevaArea',
                    ]) ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary fw-bold">Guardar área</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modales Editar área -->
<?php foreach ($areas as $area): ?>
<?php $idA = (int)$area['id_area']; ?>
<div class="modal fade" id="modalEditarArea<?= $idA ?>" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="<?= base_url('/configuracion/areas/guardar') ?>" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="id_area" value="<?= $idA ?>">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Editar área</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <?= view('configuracion/_form_area', [
                        'area'      => $area,
                        'empresas'  => $empresas,
                        'idPrefijo' => 'editarArea' . $idA,
                    ]) ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary fw-bold">Guardar cambios</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endforeach; ?>

<!-- Modal Nuevo motivo -->
<div class="modal fade" id="modalNuevoMotivo" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="<?= base_url('/configuracion/motivos/guardar') ?>" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="id_motivo" value="0">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Nuevo motivo de espera</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Nombre <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="nombre" maxlength="100" required placeholder="Ej: Espera de repuesto en bodega">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Orden</label>
                        <input type="number" class="form-control" name="orden" min="0" max="999" value="10">
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="activo" value="1" id="nuevoMotivoActivo" checked>
                        <label class="form-check-label" for="nuevoMotivoActivo">Activo</label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary fw-bold">Guardar motivo</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modales Editar motivo -->
<?php foreach ($motivos as $motivo): ?>
<?php if ((int)$motivo['es_sistema'] === 1) continue; $idM = (int)$motivo['id_motivo']; ?>
<div class="modal fade" id="modalEditarMotivo<?= $idM ?>" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="<?= base_url('/configuracion/motivos/guardar') ?>" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="id_motivo" value="<?= $idM ?>">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Editar motivo</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Nombre <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="nombre" maxlength="100" value="<?= esc($motivo['nombre']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Orden</label>
                        <input type="number" class="form-control" name="orden" min="0" max="999" value="<?= (int)$motivo['orden'] ?>">
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="activo" value="1" id="motivoActivo<?= $idM ?>" <?= (int)$motivo['activo'] === 1 ? 'checked' : '' ?>>
                        <label class="form-check-label" for="motivoActivo<?= $idM ?>">Activo</label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary fw-bold">Guardar cambios</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endforeach; ?>

<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
// Si la URL trae un ancla (#tab-sla o #tab-motivos), abrir esa pestaña.
(function () {
    var hash = window.location.hash;
    if (!hash) return;
    var trigger = document.querySelector('[data-bs-target="' + hash + '"]');
    if (trigger) new bootstrap.Tab(trigger).show();
})();

// Bitácora: arma el detalle del cambio en el modal.
(function () {
    var modal = document.getElementById('modalBitacoraDetalle');
    if (!modal) return;

    var meta       = document.getElementById('bitacoraMeta');
    var tbody      = document.getElementById('bitacoraCambios');
    var preAntes   = document.getElementById('bitacoraAntes');
    var preDespues = document.getElementById('bitacoraDespues');

    var pretty = function (texto) {
        if (!texto) return '—';
        try {
            return JSON.stringify(JSON.parse(texto), null, 2);
        } catch (err) {
            return texto;
        }
    };

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.btn-ver-bitacora');
        if (!btn) return;

        var entidad = btn.dataset.entidad || '';
        var accion  = btn.dataset.accion || '';
        var usuario = btn.dataset.usuario || '';
        var fecha   = btn.dataset.fecha || '';
        var detalle = btn.dataset.detalle || '';

        meta.textContent = [entidad, accion, usuario, fecha, detalle].filter(Boolean).join(' · ');

        var cambios = [];
        try {
            cambios = JSON.parse(btn.dataset.cambios || '[]');
        } catch (err) {
            cambios = [];
        }

        tbody.innerHTML = '';
        if (!cambios.length) {
            tbody.innerHTML = '<tr><td colspan="3" class="text-center text-muted py-3">Sin cambios detallados. Revisa el JSON original.</td></tr>';
        } else {
            cambios.forEach(function (c) {
                var tr = document.createElement('tr');

                var tdCampo = document.createElement('td');
                tdCampo.className = 'small fw-semibold';
                tdCampo.textContent = c.campo;

                var tdAntes = document.createElement('td');
                tdAntes.className = 'small';
                tdAntes.textContent = c.antes;

                var tdDespues = document.createElement('td');
                tdDespues.className = 'small';
                tdDespues.textContent = c.despues;

                tr.appendChild(tdCampo);
                tr.appendChild(tdAntes);
                tr.appendChild(tdDespues);
                tbody.appendChild(tr);
            });
        }

        preAntes.textContent   = pretty(btn.dataset.antes || '');
        preDespues.textContent = pretty(btn.dataset.despues || '');
    });
})();

// Empresas: abre el modal de alta/edición y carga sus datos.
document.addEventListener('click', function (e) {
    var btn = e.target.closest('.btn-empresa');
    if (!btn) return;

    var id = btn.dataset.id || '0';
    document.getElementById('empresaId').value = id;
    document.getElementById('empresaTitulo').textContent = id === '0' ? 'Nueva empresa' : 'Editar empresa';
    document.getElementById('empresaNombre').value = btn.dataset.nombre || '';
    document.getElementById('empresaCorto').value = btn.dataset.corto || '';
    document.getElementById('empresaActiva').checked = id === '0' ? true : btn.dataset.activa === '1';

    new bootstrap.Modal(document.getElementById('modalEmpresa')).show();
});
</script>
<?= $this->endSection() ?>
