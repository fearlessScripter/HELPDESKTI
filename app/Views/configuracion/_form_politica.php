<?php
/**
 * Formulario de política de SLA/OLA (partial).
 *
 * Variables esperadas:
 *  - $politica    array|null  Política con sus reglas, o null al crear.
 *  - $areas       list<array> Áreas disponibles.
 *  - $prioridades list<array> Prioridades del catálogo.
 *  - $idPrefijo   string      Prefijo único para los id del DOM (varios modales en la página).
 *
 * El formulario se divide en dos bloques: primero el SLA global del ticket y
 * después el OLA por nivel de atención. Ambos plazos se editan con horas y
 * minutos y se guardan en minutos.
 */
$esEdicion   = $politica !== null;
$idPrefijo   = $idPrefijo ?? 'politica';
$idArea      = $esEdicion && $politica['id_area'] !== null ? (int)$politica['id_area'] : '';
$idEmpresa   = $esEdicion && ($politica['id_empresa'] ?? null) !== null ? (int)$politica['id_empresa'] : '';
$empresas    = $empresas ?? [];
$reglas      = $esEdicion ? ($politica['reglas'] ?? []) : [];
$vigenteDesde = $esEdicion ? ($politica['vigente_desde'] ?? '') : date('Y-m-d');
$vigenteHasta = $esEdicion ? ($politica['vigente_hasta'] ?? '') : '';
$activo       = $esEdicion ? (int)$politica['activo'] === 1 : true;
$pausarSla    = $esEdicion ? (int)($politica['pausar_en_espera'] ?? 0) === 1 : false;
?>
<div class="alert alert-info d-flex gap-2 py-2 small">
    <i class="bi bi-info-circle-fill"></i>
    <div>
        Los cambios se aplican a <strong>tickets nuevos</strong>. Los tickets existentes conservan su SLA, su OLA y sus fechas.
    </div>
</div>
<div class="row g-3">
    <div class="col-md-6">
        <label class="form-label fw-semibold" for="<?= esc($idPrefijo) ?>_nombre">Nombre <span class="text-danger">*</span></label>
        <input type="text" class="form-control" id="<?= esc($idPrefijo) ?>_nombre" name="nombre"
               maxlength="100" required placeholder="Ej: SLA Mesa de Ayuda - 2026"
               value="<?= $esEdicion ? esc($politica['nombre']) : '' ?>">
    </div>

    <div class="col-md-3">
        <label class="form-label fw-semibold" for="<?= esc($idPrefijo) ?>_empresa">Empresa</label>
        <select class="form-select" id="<?= esc($idPrefijo) ?>_empresa" name="id_empresa"
                <?= $esEdicion ? 'disabled' : '' ?>>
            <option value="">Matriz (respaldo general)</option>
            <?php foreach ($empresas as $emp): ?>
                <option value="<?= (int)$emp['id_empresa'] ?>"
                    <?= $idEmpresa !== '' && (int)$emp['id_empresa'] === $idEmpresa ? 'selected' : '' ?>>
                    <?= esc($emp['nombre']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <?php if ($esEdicion): ?>
            <input type="hidden" name="id_empresa" value="<?= esc($idEmpresa) ?>">
            <div class="form-text text-warning"><i class="bi bi-lock me-1"></i>El alcance no se cambia.</div>
        <?php else: ?>
            <div class="form-text">Vacío = respaldo general de la matriz.</div>
        <?php endif; ?>
    </div>

    <div class="col-md-3">
        <label class="form-label fw-semibold" for="<?= esc($idPrefijo) ?>_area">Alcance</label>
        <select class="form-select" id="<?= esc($idPrefijo) ?>_area" name="id_area"
                <?= $esEdicion ? 'disabled' : '' ?>>
            <option value="">General (todas las áreas)</option>
            <?php
                $areasPorEmpresa = [];
                foreach ($areas as $area) {
                    $grupo = $area['empresa_nombre'] ?? 'HelpDesk TI';
                    $areasPorEmpresa[$grupo][] = $area;
                }
            ?>
            <?php foreach ($areasPorEmpresa as $grupo => $lista): ?>
            <optgroup label="<?= esc($grupo) ?>">
                <?php foreach ($lista as $area): ?>
                    <option value="<?= (int)$area['id_area'] ?>"
                        <?= $idArea !== '' && (int)$area['id_area'] === $idArea ? 'selected' : '' ?>>
                        <?= esc($area['nombre']) ?>
                    </option>
                <?php endforeach; ?>
            </optgroup>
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

<div class="row g-3 mt-0">
    <div class="col-12">
        <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" role="switch"
                   id="<?= esc($idPrefijo) ?>_pausar_sla" name="pausar_en_espera" value="1"
                   <?= $pausarSla ? 'checked' : '' ?>>
            <label class="form-check-label fw-semibold" for="<?= esc($idPrefijo) ?>_pausar_sla">Pausar SLA/OLA en espera</label>
        </div>
        <div class="form-text">Si se activa, al reanudar una pausa aprobada se suman los minutos de espera al vencimiento del SLA y del OLA. Desactivado: la pausa solo queda como trazabilidad.</div>
    </div>
</div>

<hr class="my-4">

<?php
$horasMaximas = (int)($maxHoras ?? 168); // Igual que Configuracion::MAX_HORAS.
$opcionesHoras = static function (string $valor, bool $pendiente) use ($horasMaximas): string {
    $html = $pendiente ? '<option value=""' . ($valor === '' ? ' selected' : '') . '>—</option>' : '';
    for ($h = 0; $h <= $horasMaximas; $h++) {
        $html .= '<option value="' . $h . '"' . ($valor !== '' && (int)$valor === $h ? ' selected' : '') . '>' . $h . '</option>';
    }
    if ($valor !== '' && (int)$valor > $horasMaximas) {
        $html .= '<option value="' . (int)$valor . '" selected>' . (int)$valor . '</option>';
    }
    return $html;
};
$opcionesMinutos = static function (string $valor, bool $pendiente): string {
    $html = $pendiente ? '<option value=""' . ($valor === '' ? ' selected' : '') . '>—</option>' : '';
    for ($m = 0; $m < 60; $m += 5) {
        $html .= '<option value="' . $m . '"' . ($valor !== '' && (int)$valor === $m ? ' selected' : '') . '>' . str_pad((string)$m, 2, '0', STR_PAD_LEFT) . '</option>';
    }
    if ($valor !== '' && (int)$valor % 5 !== 0) {
        $html .= '<option value="' . (int)$valor . '" selected>' . str_pad((string)(int)$valor, 2, '0', STR_PAD_LEFT) . '</option>';
    }
    return $html;
};

// Grupo de horas + minutos con su equivalencia legible.
$campoTiempo = static function (
    int $idPrioridad,
    string $clave,
    string $etiqueta,
    string $valor,
    bool $requerido,
    bool $pendiente
) use ($opcionesHoras, $opcionesMinutos): string {
    $horasVal   = $valor === '' ? '' : (string)intdiv((int)$valor, 60);
    $minutosVal = $valor === '' ? '' : (string)((int)$valor % 60);
    $equivalente = $valor === '' ? 'Pendiente de definición.' : '= ' . formato_minutos((int)$valor);
    $nombreBase  = 'reglas[' . $idPrioridad . '][' . $clave;

    return '<div class="input-group input-group-sm regla-tiempo" data-campo="' . esc($clave) . '">'
        . '<select class="form-select regla-horas" name="' . $nombreBase . '_h]"'
        . ' aria-label="' . esc($etiqueta) . ': horas"' . ($requerido ? ' required' : '') . '>'
        . $opcionesHoras($horasVal, $pendiente)
        . '</select>'
        . '<span class="input-group-text">h</span>'
        . '<select class="form-select regla-minutos" name="' . $nombreBase . '_m]"'
        . ' aria-label="' . esc($etiqueta) . ': minutos"' . ($requerido ? ' required' : '')
        . ($pendiente && $valor === '' ? ' disabled' : '') . '>'
        . $opcionesMinutos($minutosVal, $pendiente)
        . '</select>'
        . '<span class="input-group-text">min</span>'
        . '</div>'
        . '<div class="form-text regla-equivalente">' . esc($equivalente) . '</div>'
        . '<div class="form-text text-danger regla-error d-none"></div>';
};
?>

<h6 class="fw-bold mb-1">
    <span class="badge bg-primary me-1">1</span>SLA del ticket
</h6>
<p class="text-muted small mb-2">
    Plazo global desde la creación hasta la solución. La respuesta se mide hasta la primera asignación
    y debe ser menor que la resolución. Si la política permite pausar, las esperas aprobadas detienen
    este plazo; si no, la pausa es solo trazabilidad.
</p>

<div class="table-responsive">
    <table class="table table-sm align-middle mb-0" data-tabla="sla">
        <thead class="table-light">
            <tr>
                <th style="width: 9rem;">Prioridad</th>
                <th>Respuesta <span class="text-danger">*</span></th>
                <th>Resolución <span class="text-danger">*</span></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($prioridades as $prioridad): ?>
                <?php
                    $idPrioridad = (int)$prioridad['id_prioridad'];
                    $regla       = $reglas[$idPrioridad] ?? null;
                    $respuesta   = $regla !== null ? (int)$regla['minutos_respuesta'] : (int)round((int)$prioridad['tiempo_sla_minutos'] * 0.25);
                    $resolucion  = $regla !== null ? (int)$regla['minutos_resolucion'] : (int)$prioridad['tiempo_sla_minutos'];
                ?>
                <tr data-prioridad="<?= $idPrioridad ?>">
                    <td class="fw-semibold"><?= esc($prioridad['nombre']) ?></td>
                    <td><?= $campoTiempo($idPrioridad, 'respuesta', 'Respuesta', (string)$respuesta, true, false) ?></td>
                    <td><?= $campoTiempo($idPrioridad, 'resolucion', 'Resolución', (string)$resolucion, true, false) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<h6 class="fw-bold mt-4 mb-1">
    <span class="badge bg-primary me-1">2</span>OLA por nivel de atención
</h6>
<p class="text-muted small mb-2">
    Plazo interno de cada atención por nivel. Inicia al entrar al nivel, aunque todavía no haya técnico asignado.
    Reasignar dentro del mismo nivel no reinicia la atención; escalar abre una nueva.
    Si un nivel queda sin horas, su OLA queda pendiente: no se generan plazos ni alertas OLA.
</p>

<div class="table-responsive">
    <table class="table table-sm align-middle mb-0" data-tabla="ola">
        <thead class="table-light">
            <tr>
                <th style="width: 9rem;">Prioridad</th>
                <th>OLA N1</th>
                <th>OLA N2</th>
                <th>OLA N3</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($prioridades as $prioridad): ?>
                <?php
                    $idPrioridad = (int)$prioridad['id_prioridad'];
                    $regla       = $reglas[$idPrioridad] ?? null;
                    $olaN1 = $regla !== null && array_key_exists('minutos_ola_n1', $regla) && $regla['minutos_ola_n1'] !== null ? (int)$regla['minutos_ola_n1'] : '';
                    $olaN2 = $regla !== null && array_key_exists('minutos_ola_n2', $regla) && $regla['minutos_ola_n2'] !== null ? (int)$regla['minutos_ola_n2'] : '';
                    $olaN3 = $regla !== null && array_key_exists('minutos_ola_n3', $regla) && $regla['minutos_ola_n3'] !== null ? (int)$regla['minutos_ola_n3'] : '';
                ?>
                <tr data-prioridad="<?= $idPrioridad ?>">
                    <td class="fw-semibold"><?= esc($prioridad['nombre']) ?></td>
                    <td><?= $campoTiempo($idPrioridad, 'ola_n1', 'OLA N1', (string)$olaN1, false, true) ?></td>
                    <td><?= $campoTiempo($idPrioridad, 'ola_n2', 'OLA N2', (string)$olaN2, false, true) ?></td>
                    <td><?= $campoTiempo($idPrioridad, 'ola_n3', 'OLA N3', (string)$olaN3, false, true) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="alert alert-info d-flex gap-2 mt-3 mb-0 py-2">
    <i class="bi bi-info-circle-fill"></i>
    <div class="small">
        El OLA es independiente del SLA global y se configura por prioridad y nivel de atención.
        El vencimiento efectivo de la atención nunca supera la fecha de vencimiento del SLA del ticket.
    </div>
</div>

<script>
(() => {
    const modal = document.currentScript ? document.currentScript.closest('.modal') : null;
    const raiz = modal || document;

    // Formatea minutos igual que el helper PHP (días, horas y minutos).
    const formato = (minutos) => {
        minutos = Math.max(0, parseInt(minutos, 10) || 0);
        const dias = Math.floor(minutos / 1440);
        const horas = Math.floor((minutos % 1440) / 60);
        const mins = minutos % 60;
        const partes = [];
        if (dias) partes.push(dias + (dias === 1 ? ' día' : ' días'));
        if (horas) partes.push(horas + ' h');
        if (mins || (!dias && !horas)) partes.push(mins + ' min');
        return partes.join(' ');
    };

    const leer = (grupo) => {
        if (!grupo) return null;
        const horas = grupo.querySelector('.regla-horas');
        if (!horas || horas.value === '') return null;
        const minutos = grupo.querySelector('.regla-minutos');
        return (parseInt(horas.value, 10) || 0) * 60 + (parseInt(minutos ? minutos.value : '0', 10) || 0);
    };

    const actualizar = () => {
        raiz.querySelectorAll('.regla-tiempo').forEach((grupo) => {
            const horas = grupo.querySelector('.regla-horas');
            const minutos = grupo.querySelector('.regla-minutos');
            if (minutos) {
                if (horas.value === '') {
                    minutos.disabled = true;
                } else {
                    minutos.disabled = false;
                    if (minutos.value === '') minutos.value = '0';
                }
            }
            const equivalente = grupo.parentElement.querySelector('.regla-equivalente');
            if (equivalente) {
                const valor = leer(grupo);
                equivalente.textContent = valor == null ? 'Pendiente de definición.' : '= ' + formato(valor);
            }
        });

        // La respuesta y cada OLA deben caber dentro de la resolución del SLA.
        raiz.querySelectorAll('tr[data-prioridad]').forEach((fila) => {
            const resolucion = leer(fila.querySelector('[data-campo="resolucion"]'));

            const grupoRespuesta = fila.querySelector('[data-campo="respuesta"]');
            if (grupoRespuesta) {
                const horasRespuesta = grupoRespuesta.querySelector('.regla-horas');
                const respuesta = leer(grupoRespuesta);
                const invalido = respuesta != null && resolucion != null && respuesta >= resolucion;
                horasRespuesta.setCustomValidity(invalido ? 'La respuesta debe ser menor que la resolución del SLA.' : '');
                horasRespuesta.classList.toggle('is-invalid', invalido);
            }

            ['ola_n1', 'ola_n2', 'ola_n3'].forEach((campo) => {
                const grupo = fila.querySelector('[data-campo="' + campo + '"]');
                if (!grupo) return;
                const horasOla = grupo.querySelector('.regla-horas');
                const ola = leer(grupo);
                const invalido = ola != null && resolucion != null && ola > resolucion;
                const mensaje = 'El OLA no puede superar la resolución del SLA (' + formato(resolucion) + ').';
                horasOla.setCustomValidity(invalido ? mensaje : '');
                horasOla.classList.toggle('is-invalid', invalido);
                const error = grupo.parentElement.querySelector('.regla-error');
                if (error) {
                    error.classList.toggle('d-none', !invalido);
                    error.textContent = invalido ? mensaje : '';
                }
            });
        });
    };

    raiz.addEventListener('change', actualizar);
    raiz.addEventListener('input', actualizar);
    actualizar();
})();
</script>
