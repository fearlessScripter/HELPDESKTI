<?= $this->extend('layout/principal') ?>
<?php
$this->setVar('menuActivo', 'tickets');
$this->setVar('topbar', ['pageTitle' => 'Asignación Automática']);
$nivelTexto = $nivel ? "N{$nivel}" : 'todos los niveles';
$totalTickets = count($previa['tickets']);
$asignables = $totalTickets - (int)$previa['sin_candidatos'];
?>

<?= $this->section('titulo') ?>Asignación Automática - HelpDesk TI<?= $this->endSection() ?>

<?= $this->section('contenido') ?>

    <div class="content">
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
            <div>
                <h3 class="fw-bold mb-1">Asignación Automática</h3>
                <p class="text-muted mb-0">
                    Vista previa para <?= esc($nivelTexto) ?>. No se modifica nada hasta confirmar.
                </p>
            </div>
            <a href="<?= base_url('/tickets/cola') ?>" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Volver a la cola
            </a>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="small text-muted text-uppercase fw-bold mb-1">Tickets pendientes</div>
                        <div class="display-6 fw-bold"><?= $totalTickets ?></div>
                        <div class="small text-muted">Sin técnico asignado</div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="small text-muted text-uppercase fw-bold mb-1">Se pueden asignar</div>
                        <div class="display-6 fw-bold text-success"><?= $asignables ?></div>
                        <div class="small text-muted">Hay técnico disponible en su nivel</div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="small text-muted text-uppercase fw-bold mb-1">Sin candidatos</div>
                        <div class="display-6 fw-bold <?= $previa['sin_candidatos'] > 0 ? 'text-danger' : 'text-muted' ?>"><?= (int)$previa['sin_candidatos'] ?></div>
                        <div class="small text-muted">Quedarían Pendientes</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Técnicos disponibles por nivel -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white pt-3 pb-2 border-bottom">
                <h6 class="fw-bold mb-0"><i class="bi bi-people me-2 text-primary"></i>Técnicos disponibles y su carga actual</h6>
            </div>
            <div class="card-body p-3">
                <div class="row g-3">
                    <?php foreach ([1, 2, 3] as $n): ?>
                        <div class="col-md-4">
                            <div class="border rounded p-3 h-100">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="badge bg-primary">N<?= $n ?></span>
                                    <span class="small text-muted"><?= count($candidatosPorNivel[$n] ?? []) ?> disponible(s)</span>
                                </div>
                                <?php if (!empty($candidatosPorNivel[$n])): ?>
                                    <ul class="list-unstyled mb-0 small">
                                        <?php foreach ($candidatosPorNivel[$n] as $tec): ?>
                                            <?php $pct = (int)round($tec['ocupacion'] * 100); ?>
                                            <li class="d-flex justify-content-between align-items-center py-1">
                                                <span><?= esc($tec['nombre_completo']) ?></span>
                                                <span class="badge <?= $pct >= 100 ? 'bg-danger' : ($pct >= 75 ? 'bg-warning text-dark' : 'bg-success') ?>"
                                                      title="Carga ponderada / capacidad">
                                                    <?= (int)$tec['carga_actual'] ?>/<?= (int)$tec['capacidad_efectiva'] ?> (<?= $pct ?>%)
                                                </span>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php else: ?>
                                    <p class="small text-muted mb-0">Sin técnicos disponibles en este nivel.</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Vista previa -->
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white pt-3 pb-2 border-bottom d-flex justify-content-between align-items-center">
                <h6 class="fw-bold mb-0"><i class="bi bi-list-check me-2 text-primary"></i>Propuesta de asignación</h6>
                <span class="small text-muted">Orden: prioridad y antigüedad</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Ticket</th>
                                <th>Asunto</th>
                                <th>Prioridad</th>
                                <th class="text-center">Nivel</th>
                                <th>Técnico propuesto</th>
                                <th class="text-center">Ocupación estimada</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($previa['tickets'])): ?>
                                <?php foreach ($previa['tickets'] as $fila): ?>
                                    <?php $t = $fila['ticket']; ?>
                                    <tr>
                                        <td class="fw-bold">
                                            <a href="<?= base_url('/tickets/detalles/' . $t['id_ticket']) ?>" class="text-decoration-none">
                                                #<?= esc($t['codigo_ticket']) ?>
                                            </a>
                                        </td>
                                        <td>
                                            <span class="asunto-resumen" title="<?= esc($t['asunto']) ?>"><?= esc($t['asunto']) ?></span>
                                        </td>
                                        <td><?= badge_prioridad($t['prioridad_nombre'] ?? null) ?></td>
                                        <td class="text-center"><span class="badge bg-primary">N<?= (int)$fila['nivel'] ?></span></td>
                                        <td>
                                            <?php if ($fila['tecnico']): ?>
                                                <?= esc($fila['tecnico']['nombre_completo']) ?>
                                            <?php else: ?>
                                                <span class="text-danger fw-semibold"><i class="bi bi-exclamation-triangle me-1"></i>Sin técnico disponible</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <?php if ($fila['ocupacion'] !== null): ?>
                                                <?php $pct = (int)round($fila['ocupacion'] * 100); ?>
                                                <span class="badge <?= $pct >= 100 ? 'bg-danger' : ($pct >= 75 ? 'bg-warning text-dark' : 'bg-success') ?>"><?= $pct ?>%</span>
                                            <?php else: ?>
                                                <span class="text-muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-4">
                                        No hay tickets Pendientes sin asignar<?= $nivel ? " en N{$nivel}" : '' ?>.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php if ($totalTickets > 0): ?>
            <div class="card-footer bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="small text-muted">
                    Se asignarán <strong><?= $asignables ?></strong> ticket(s) al técnico de menor carga de su nivel.
                    <?php if ($previa['sin_candidatos'] > 0): ?>
                        Los <?= (int)$previa['sin_candidatos'] ?> sin candidato quedarán Pendientes.
                    <?php endif; ?>
                </div>
                <form action="<?= base_url('/tickets/asignar-pendientes') ?>" method="post" class="d-inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="nivel" value="<?= $nivel ?? '' ?>">
                    <button type="submit" class="btn btn-success fw-bold" <?= $asignables === 0 ? 'disabled' : '' ?>>
                        <svg class="icono-workflow me-1" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="8" height="8" x="3" y="3" rx="2"/><path d="M7 11v4a2 2 0 0 0 2 2h4"/><rect width="8" height="8" x="13" y="13" rx="2"/></svg> Confirmar asignación automática
                    </button>
                </form>
            </div>
            <?php endif; ?>
        </div>
    </div>
<?= $this->endSection() ?>
