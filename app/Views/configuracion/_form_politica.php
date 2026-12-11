<?php
/**
 * Formulario de política de SLA/OLA (partial).
 *
 * Variables esperadas:
 *  - $politica    array|null  Política con sus reglas, o null al crear.
 *  - $areas       list<array> Áreas disponibles.
 *  - $prioridades list<array> Prioridades del catálogo.
 *  - $idPrefijo   string      Prefijo único para los id del DOM (varios modales en la página).
 */
$esEdicion   = $politica !== null;
$idPrefijo   = $idPrefijo ?? 'politica';
$idArea      = $esEdicion && $politica['id_area'] !== null ? (int)$politica['id_area'] : '';
$reglas      = $esEdicion ? ($politica['reglas'] ?? []) : [];
$vigenteDesde = $esEdicion ? ($politica['vigente_desde'] ?? '') : date('Y-m-d');
$vigenteHasta = $esEdicion ? ($politica['vigente_hasta'] ?? '') : '';
$activo       = $esEdicion ? (int)$politica['activo'] === 1 : true;
?>
<div class="row g-3">
    <div class="col-md-8">
        <label class="form-label fw-semibold" for="<?= esc($idPrefijo) ?>_nombre">Nombre <span class="text-danger">*</span></label>
        <input type="text" class="form-control" id="<?= esc($idPrefijo) ?>_nombre" name="nombre"
               maxlength="100" required placeholder="Ej: SLA Mesa de Ayuda - 2026"
               value="<?= $esEdicion ? esc($politica['nombre']) : '' ?>">
    </div>
    <div class="col-md-4">
        <label class="form-label fw-semibold" for="<?= esc($idPrefijo) ?>_area">Alcance</label>
        <select class="form-select" id="<?= esc($idPrefijo) ?>_area" name="id_area"
                <?= $esEdicion ? 'disabled' : '' ?>>
            <option value="">General (todas las áreas)</option>
            <?php foreach ($areas as $area): ?>
                <option value="<?= (int)$area['id_area'] ?>"
                    <?= $idArea !== '' && (int)$area['id_area'] === $idArea ? 'selected' : '' ?>>
                    <?= esc($area['nombre']) ?><?= ($area['estado'] ?? 'activo') !== 'activo' ? ' (inactiva)' : '' ?>
                </option>
            <?php endforeach; ?>
        </select>
        <?php if ($esEdicion): ?>
            <input type="hidden" name="id_area" value="<?= esc($idArea) ?>">
            <div class="form-text text-warning">
                <i class="bi bi-lock me-1"></i>El alcance no se cambia para no distorsionar los reportes históricos.
            </div>
        <?php else: ?>
            <div class="form-text">Si no hay política del área, se usa la general.</div>
        <?php endif; ?>
    </div>

    <div class="col-md-4">
        <label class="form-label fw-semibold" for="<?= esc($idPrefijo) ?>_desde">Vigente desde <span class="text-danger">*</span></label>
        <input type="date" class="form-control" id="<?= esc($idPrefijo) ?>_desde" name="vigente_desde"
               required value="<?= esc($vigenteDesde) ?>">
    </div>
    <div class="col-md-4">
        <label class="form-label fw-semibold" for="<?= esc($idPrefijo) ?>_hasta">Vigente hasta</label>
        <input type="date" class="form-control" id="<?= esc($idPrefijo) ?>_hasta" name="vigente_hasta"
               value="<?= esc($vigenteHasta) ?>">
        <div class="form-text">Déjalo vacío para una política sin fecha de fin.</div>
    </div>
    <div class="col-md-4 d-flex align-items-center">
        <div class="w-100">
            <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" role="switch"
                       id="<?= esc($idPrefijo) ?>_activo" name="activo" value="1"
                       <?= $activo ? 'checked' : '' ?>>
                <label class="form-check-label fw-semibold" for="<?= esc($idPrefijo) ?>_activo">Activa</label>
            </div>
        </div>
    </div>
</div>

<hr class="my-4">

<h6 class="fw-bold mb-1">Plazos por prioridad</h6>
<p class="text-muted small mb-3">
    Los minutos de respuesta se miden hasta la primera asignación; los de resolución, hasta que el técnico registra la solución.
    La respuesta no puede superar a la resolución. El SLA es global para el ticket y no se pausa por esperas.
</p>

<div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
        <thead class="table-light">
            <tr>
                <th>Prioridad</th>
                <th class="text-center" style="width: 120px;">Respuesta (min)</th>
                <th class="text-center" style="width: 120px;">Resolución (min)</th>
                <th class="text-center" style="width: 105px;">OLA N1 (min)</th>
                <th class="text-center" style="width: 105px;">OLA N2 (min)</th>
                <th class="text-center" style="width: 105px;">OLA N3 (min)</th>
                <th class="text-muted small">Equivale a</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($prioridades as $prioridad): ?>
                <?php
                    $idPrioridad = (int)$prioridad['id_prioridad'];
                    $regla       = $reglas[$idPrioridad] ?? null;
                    $respuesta   = $regla !== null ? (int)$regla['minutos_respuesta'] : (int)round((int)$prioridad['tiempo_sla_minutos'] * 0.25);
                    $resolucion  = $regla !== null ? (int)$regla['minutos_resolucion'] : (int)$prioridad['tiempo_sla_minutos'];
                    $olaN1       = $regla !== null && array_key_exists('minutos_ola_n1', $regla) && $regla['minutos_ola_n1'] !== null ? (int)$regla['minutos_ola_n1'] : '';
                    $olaN2       = $regla !== null && array_key_exists('minutos_ola_n2', $regla) && $regla['minutos_ola_n2'] !== null ? (int)$regla['minutos_ola_n2'] : '';
                    $olaN3       = $regla !== null && array_key_exists('minutos_ola_n3', $regla) && $regla['minutos_ola_n3'] !== null ? (int)$regla['minutos_ola_n3'] : '';
                ?>
                <tr>
                    <td class="fw-semibold"><?= esc($prioridad['nombre']) ?></td>
                    <td>
                        <input type="number" class="form-control form-control-sm text-center regla-minuto"
                               name="reglas[<?= $idPrioridad ?>][respuesta]"
                               min="0" max="525600" step="1" required
                               value="<?= $respuesta ?>">
                    </td>
                    <td>
                        <input type="number" class="form-control form-control-sm text-center regla-minuto"
                               name="reglas[<?= $idPrioridad ?>][resolucion]"
                               min="1" max="525600" step="1" required
                               value="<?= $resolucion ?>">
                    </td>
                    <?php foreach ([1 => $olaN1, 2 => $olaN2, 3 => $olaN3] as $nivel => $valorOla): ?>
                        <td>
                            <input type="number" class="form-control form-control-sm text-center regla-minuto"
                                   name="reglas[<?= $idPrioridad ?>][ola_n<?= $nivel ?>]"
                                   min="1" max="525600" step="1"
                                   placeholder="Pendiente"
                                   value="<?= esc((string)$valorOla) ?>">
                        </td>
                    <?php endforeach; ?>
                    <td class="text-muted small">
                        SLA: <?= formato_minutos($resolucion) ?>
                        <div class="text-muted">OLA se mide desde el ingreso al nivel; vacío = pendiente.</div>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="alert alert-info d-flex gap-2 mt-3 mb-0 py-2">
    <i class="bi bi-info-circle-fill"></i>
    <div class="small">
        El OLA se configura por prioridad y nivel y es independiente del SLA global.
        Si un valor queda vacío, la visita de ese nivel no tendrá objetivo OLA y no generará alertas de OLA.
        El vencimiento efectivo nunca supera la fecha de vencimiento del SLA del ticket.
    </div>
</div>
