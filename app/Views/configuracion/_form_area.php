<?php
/**
 * Formulario de área/departamento (partial).
 *
 * Variables esperadas:
 *  - $area      array|null  Área a editar, o null al crear.
 *  - $idPrefijo string      Prefijo único para los id del DOM.
 */
$esEdicion  = $area !== null;
$idPrefijo  = $idPrefijo ?? 'area';
$puntuacion = $esEdicion ? (int)($area['puntuacion'] ?? 1) : 1;
$activo     = $esEdicion ? ($area['estado'] ?? 'activo') === 'activo' : true;
$idEmpresa  = $esEdicion ? (int)($area['id_empresa'] ?? 0) : 0;
?>
<div class="mb-3">
    <label class="form-label fw-semibold" for="<?= esc($idPrefijo) ?>_empresa">Empresa <span class="text-danger">*</span></label>
    <select class="form-select" id="<?= esc($idPrefijo) ?>_empresa" name="id_empresa" required>
        <option value="" disabled <?= $idEmpresa === 0 ? 'selected' : '' ?>>Selecciona una empresa...</option>
        <?php foreach ($empresas ?? [] as $emp): ?>
            <?php if (($emp['estado'] ?? 'activa') !== 'activa' && (int)$emp['id_empresa'] !== $idEmpresa) { continue; } ?>
            <option value="<?= (int)$emp['id_empresa'] ?>" <?= $idEmpresa === (int)$emp['id_empresa'] ? 'selected' : '' ?>><?= esc($emp['nombre']) ?></option>
        <?php endforeach; ?>
    </select>
</div>

<div class="mb-3">
    <label class="form-label fw-semibold" for="<?= esc($idPrefijo) ?>_nombre">Nombre del área <span class="text-danger">*</span></label>
    <input type="text" class="form-control" id="<?= esc($idPrefijo) ?>_nombre" name="nombre"
           maxlength="100" required placeholder="Ej: Telefonía IP"
           value="<?= $esEdicion ? esc($area['nombre']) : '' ?>">
</div>

<div class="row g-3">
    <div class="col-md-6">
        <label class="form-label fw-semibold" for="<?= esc($idPrefijo) ?>_puntuacion">Puntuación (1 a 3) <span class="text-danger">*</span></label>
        <select class="form-select" id="<?= esc($idPrefijo) ?>_puntuacion" name="puntuacion" required>
            <option value="1" <?= $puntuacion === 1 ? 'selected' : '' ?>>1 · Menor peso</option>
            <option value="2" <?= $puntuacion === 2 ? 'selected' : '' ?>>2 · Peso medio</option>
            <option value="3" <?= $puntuacion === 3 ? 'selected' : '' ?>>3 · Mayor peso</option>
        </select>
        <div class="form-text">Se suma al impacto y a la urgencia para calcular la prioridad del ticket.</div>
    </div>
    <div class="col-md-6 d-flex align-items-center">
        <div class="form-check form-switch mt-3">
            <input class="form-check-input" type="checkbox" role="switch"
                   id="<?= esc($idPrefijo) ?>_activo" name="activo" value="1"
                   <?= $activo ? 'checked' : '' ?>>
            <label class="form-check-label fw-semibold" for="<?= esc($idPrefijo) ?>_activo">Área activa</label>
        </div>
    </div>
</div>

<div class="alert alert-light border small mt-3 mb-0">
    <i class="bi bi-info-circle me-1"></i>
    Las áreas no se eliminan: se desactivan para conservar los tickets y las políticas de SLA históricas.
    La puntuación se aplica a los tickets nuevos; los ya creados conservan su prioridad y sus plazos.
</div>
