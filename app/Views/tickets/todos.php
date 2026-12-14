<?= $this->extend('layout/principal') ?>
<?php
$this->setVar('menuActivo', 'tickets');
$this->setVar('topbar', ['pageTitle' => 'Inicio (Todos los Tickets)']);
?>

<?= $this->section('titulo') ?>Tickets - HelpDesk TI<?= $this->endSection() ?>

<?= $this->section('contenido') ?>



    <!-- ================================================= -->
    <!-- CONTENIDO -->
    <!-- ================================================= -->

    <div class="content">


        <!-- PESTAÑAS -->

        <?= view('layout/ticket_tabs', ['activeTab' => 'todos']) ?>



        <!-- BUSCADOR Y FILTROS -->

        <?= view('layout/filtros_tickets', ['campos' => ['estado', 'area', 'empresa', 'prioridad', 'nivel', 'tecnico', 'tecnico_sin', 'sla', 'fechas']]) ?>




        <!-- ================================================= -->
        <!-- TABLA DE TICKETS -->
        <!-- ================================================= -->

        <div class="ticket-table" data-region="resultados" data-tiempo-real>
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>ID Ticket</th>
                        <th>Solicitante</th>
                        <th>Empresa</th>
                        <th>Asunto</th>
                        <th>Área</th>
                        <th class="text-center">Nivel</th>
                        <th>Técnico</th>
                        <th>Prioridad (SLA)</th>
                        <th>Estado</th>
                        <th class="text-center">Acción</th>
                    </tr>
                </thead>
                <tbody data-resaltable>
                    <?php if (!empty($tickets)): ?>
                        <?php foreach ($tickets as $t): ?>
                        <tr>
                            <td class="fw-bold">
                                <a href="<?= base_url('/tickets/detalles/' . $t['id_ticket']) ?>" class="text-decoration-none">
                                    #<?= esc($t['codigo_ticket'] ?? 'TK-' . $t['id_ticket']) ?>
                                </a>
                            </td>
                            <td><?= esc($t['solicitante_nombre']) ?></td>
                            <td>
                                <?php if (!empty($t['empresa_nombre'])): ?>
                                    <span class="badge bg-dark"><?= esc($t['empresa_nombre']) ?></span>
                                <?php else: ?>
                                    <span class="text-muted small">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="asunto-resumen" title="<?= esc($t['asunto']) ?>"><?= esc($t['asunto']) ?></span>
                            </td>
                            <td><?= esc($t['area_nombre']) ?></td>
                            <td class="text-center">
                                <span class="badge bg-primary">N<?= (int)($t['nivel_actual'] ?? 1) ?></span>
                            </td>
                            <td>
                                <?= !empty($t['tecnico_nombre']) ? esc($t['tecnico_nombre']) : '<span class="text-muted small fst-italic">Sin asignar</span>' ?>
                            </td>
                            <td>
                                <?= badge_prioridad($t['prioridad_nombre'], (int)$t['sla_minutos']) ?>
                            </td>
                            <td>
                                <?php if ($t['estado_nombre'] === 'Pendiente'): ?>
                                    <span class="badge bg-danger">Pendiente</span>
                                <?php elseif ($t['estado_nombre'] === 'En Proceso'): ?>
                                    <span class="badge bg-warning text-dark">En Proceso</span>
                                <?php elseif ($t['estado_nombre'] === 'Resuelto'): ?>
                                    <span class="badge bg-success">Resuelto</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Cerrado</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php
                                    $estadoT          = (int)$t['id_estado'];
                                    $puedeAsignar     = $rol === 'Administrador' && $estadoT === 1;
                                    $puedeReasignar   = $rol === 'Administrador' && $estadoT === 2 && !empty($t['id_tecnico_asignado']);
                                    $puedeEscalarAdm  = $puedeReasignar && (int)($t['nivel_actual'] ?? 1) < 3;
                                ?>
                                <div class="btn-group btn-group-sm">
                                    <a href="<?= base_url('/tickets/detalles/' . $t['id_ticket']) ?>" class="btn btn-outline-secondary" title="Ver Detalles">
                                        <i class="bi bi-eye"></i> Ver
                                    </a>
                                    <?php if ($puedeAsignar): ?>
                                    <button class="btn btn-primary fw-bold" data-bs-toggle="modal" data-bs-target="#modalAsignarTodos<?= $t['id_ticket'] ?>">
                                        <i class="bi bi-person-check"></i> Asignar
                                    </button>
                                    <?php elseif ($puedeReasignar): ?>
                                    <button class="btn btn-warning text-dark fw-bold" data-bs-toggle="modal" data-bs-target="#modalReasignarTodos<?= $t['id_ticket'] ?>">
                                        <i class="bi bi-arrow-left-right"></i> Reasignar
                                    </button>
                                    <?php if ($puedeEscalarAdm): ?>
                                    <button class="btn btn-outline-warning text-dark fw-bold" data-bs-toggle="modal" data-bs-target="#modalEscalarAdminTodos<?= $t['id_ticket'] ?>">
                                        <i class="bi bi-arrow-up-circle"></i> Escalar
                                    </button>
                                    <?php endif; ?>
                                    <?php endif; ?>
                                </div>

                                <?php if ($puedeAsignar): ?>
                                <div class="modal fade" id="modalAsignarTodos<?= $t['id_ticket'] ?>" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog text-start">
                                        <div class="modal-content">
                                            <form action="<?= base_url('/tickets/asignar') ?>" method="post">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="id_ticket" value="<?= $t['id_ticket'] ?>">
                                                <div class="modal-header">
                                                    <h5 class="modal-title fw-bold">Asignar Técnico a #<?= esc($t['codigo_ticket']) ?></h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <p class="small text-muted mb-3">
                                                        Ticket en <strong>N<?= (int)($t['nivel_actual'] ?? 1) ?></strong>.
                                                        Solo se pueden elegir técnicos de ese nivel.
                                                    </p>
                                                    <label class="form-label fw-bold">Técnico <span class="text-danger">*</span></label>
                                                    <select class="form-select" name="id_tecnico" required>
                                                        <option value="" selected disabled>Selecciona un técnico...</option>
                                                        <?php if (!empty($tecnicos)): ?>
                                                            <?php foreach ($tecnicos as $tec): ?>
                                                                <?php $mismoNivel = (int)($tec['nivel_soporte'] ?? 1) === (int)($t['nivel_actual'] ?? 1); ?>
                                                                <?php $noDisponible = (int)($tec['disponible'] ?? 1) !== 1; ?>
                                                                <option value="<?= esc($tec['id_usuario']) ?>"
                                                                    <?= ((int)($t['id_tecnico_asignado'] ?? 0) === (int)$tec['id_usuario']) ? 'selected' : '' ?>
                                                                    <?= (!$mismoNivel || $noDisponible) ? 'disabled' : '' ?>>
                                                                    <?= esc($tec['nombre_completo']) ?> · N<?= (int)($tec['nivel_soporte'] ?? 1) ?><?= $noDisponible ? ' · No disponible' : '' ?>
                                                                </option>
                                                            <?php endforeach; ?>
                                                        <?php endif; ?>
                                                    </select>
                                                    <div class="mt-3">
                                                        <label class="form-label small fw-semibold text-muted mb-1">Motivo (opcional)</label>
                                                        <input type="text" class="form-control form-control-sm" name="motivo" maxlength="255"
                                                               placeholder="Ej: especialidad del técnico">
                                                    </div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                                                    <button type="submit" class="btn btn-primary fw-bold">Asignar</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                                <?php endif; ?>

                                <?php if ($puedeReasignar): ?>
                                <!-- Modal Reasignar (admin) -->
                                <div class="modal fade" id="modalReasignarTodos<?= $t['id_ticket'] ?>" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog text-start">
                                        <div class="modal-content">
                                            <form action="<?= base_url('/tickets/reasignar') ?>" method="post">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="id_ticket" value="<?= $t['id_ticket'] ?>">
                                                <div class="modal-header">
                                                    <h5 class="modal-title fw-bold">Reasignar Ticket #<?= esc($t['codigo_ticket']) ?></h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <p class="small text-muted mb-3">
                                                        Ticket en <strong>N<?= (int)($t['nivel_actual'] ?? 1) ?></strong>.
                                                        Solo se pueden elegir técnicos activos, disponibles y de ese mismo nivel.
                                                    </p>
                                                    <div class="mb-3">
                                                        <label class="form-label fw-bold">Nuevo técnico <span class="text-danger">*</span></label>
                                                        <select class="form-select" name="id_tecnico" required>
                                                            <option value="" selected disabled>Selecciona un técnico...</option>
                                                            <?php if (!empty($tecnicos)): ?>
                                                                <?php foreach ($tecnicos as $tec): ?>
                                                                    <?php
                                                                        $esActual     = (int)($t['id_tecnico_asignado'] ?? 0) === (int)$tec['id_usuario'];
                                                                        $mismoNivel   = (int)($tec['nivel_soporte'] ?? 1) === (int)($t['nivel_actual'] ?? 1);
                                                                        $noDisponible = (int)($tec['disponible'] ?? 1) !== 1;
                                                                        $habilitado   = $mismoNivel && !$noDisponible && !$esActual;
                                                                    ?>
                                                                    <option value="<?= esc($tec['id_usuario']) ?>" <?= $habilitado ? '' : 'disabled' ?>>
                                                                        <?= esc($tec['nombre_completo']) ?> · N<?= (int)($tec['nivel_soporte'] ?? 1) ?><?= $esActual ? ' · Actual' : '' ?><?= $noDisponible ? ' · No disponible' : '' ?>
                                                                    </option>
                                                                <?php endforeach; ?>
                                                            <?php endif; ?>
                                                        </select>
                                                    </div>
                                                    <div class="mb-1">
                                                        <label class="form-label small fw-semibold text-muted mb-1">Motivo <span class="text-danger">*</span></label>
                                                        <input type="text" class="form-control form-control-sm" name="motivo" maxlength="255" required
                                                               placeholder="Ej: el técnico actual no puede continuar">
                                                    </div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-light fw-bold" data-bs-dismiss="modal">Cancelar</button>
                                                    <button type="submit" class="btn btn-warning text-dark fw-bold">Confirmar Reasignación</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>

                                <?php if ($puedeEscalarAdm): ?>
                                <!-- Modal Escalar (admin) -->
                                <div class="modal fade" id="modalEscalarAdminTodos<?= $t['id_ticket'] ?>" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog text-start">
                                        <div class="modal-content">
                                            <form action="<?= base_url('/tickets/escalar') ?>" method="post">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="id_ticket" value="<?= $t['id_ticket'] ?>">
                                                <div class="modal-header">
                                                    <h5 class="modal-title fw-bold">Escalar Ticket #<?= esc($t['codigo_ticket']) ?></h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <p class="small text-muted mb-3">
                                                        El ticket sube de <strong>N<?= (int)($t['nivel_actual'] ?? 1) ?></strong> a
                                                        <strong>N<?= (int)($t['nivel_actual'] ?? 1) + 1 ?></strong> y se asigna al técnico
                                                        disponible de ese nivel con menor carga. El SLA no se reinicia.
                                                    </p>
                                                    <label class="form-label fw-bold">Motivo del escalamiento <span class="text-danger">*</span></label>
                                                    <textarea class="form-control" name="motivo" rows="3" maxlength="255" required
                                                              placeholder="Ej: se requiere un especialista de nivel superior..."></textarea>
                                                    <div class="form-text">Máximo 255 caracteres.</div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                                                    <button type="submit" class="btn btn-warning text-dark fw-bold">Confirmar Escalamiento</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                                <?php endif; ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <?= view('layout/sin_resultados', ['columnas' => 10, 'mensaje' => 'No hay tickets registrados en el sistema.']) ?>
                    <?php endif; ?>
                </tbody>
            </table>

            <?= view('layout/paginacion') ?>
        </div>


    </div>
<?= $this->endSection() ?>
