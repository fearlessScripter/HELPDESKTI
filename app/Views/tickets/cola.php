<?= $this->extend('layout/principal') ?>
<?php
$this->setVar('menuActivo', 'tickets');
$this->setVar('topbar', ['pageTitle' => 'Tickets Sin Asignar']);
?>

<?= $this->section('titulo') ?>Tickets - HelpDesk TI<?= $this->endSection() ?>

<?= $this->section('contenido') ?>



    <!-- ================================================= -->
    <!-- CONTENIDO -->
    <!-- ================================================= -->

    <div class="content">


        <!-- PESTAÑAS -->

        <?= view('layout/ticket_tabs', ['activeTab' => 'cola']) ?>



        <!-- BUSCADOR Y FILTROS -->

        <?= view('layout/filtros_tickets', ['campos' => ['area', 'empresa', 'prioridad', 'nivel', 'fechas'], 'ordenes' => ['prioridad', 'antiguos', 'recientes']]) ?>


        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
            <span class="text-muted small">
                <i class="bi bi-inbox me-1"></i> Tickets Pendientes sin técnico asignado.
            </span>
            <a href="<?= base_url('/tickets/asignacion-automatica') ?>" class="btn btn-outline-primary btn-sm fw-semibold">
                <svg class="icono-workflow me-1" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="8" height="8" x="3" y="3" rx="2"/><path d="M7 11v4a2 2 0 0 0 2 2h4"/><rect width="8" height="8" x="13" y="13" rx="2"/></svg> Asignación automática
            </a>
        </div>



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

                        <th>Área Afectada</th>

                        <th class="text-center">Nivel</th>

                        <th>Prioridad (SLA)</th>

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
                            <td>
                                <?= esc($t['solicitante_nombre']) ?>
                            </td>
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
                            <td>
                                <?= esc($t['area_nombre']) ?>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-primary">N<?= (int)($t['nivel_actual'] ?? 1) ?></span>
                            </td>
                            <td>
                                <?= badge_prioridad($t['prioridad_nombre'], (int)$t['sla_minutos']) ?>
                            </td>
                            <td class="text-center">
                                <div class="btn-group btn-group-sm">
                                    <a href="<?= base_url('/tickets/detalles/' . $t['id_ticket']) ?>" class="btn btn-outline-secondary" title="Ver Detalles">
                                        <i class="bi bi-eye"></i> Ver
                                    </a>
                                    <?php if ($rol === 'Administrador'): ?>
                                    <button class="btn btn-success fw-bold" data-bs-toggle="modal" data-bs-target="#modalAsignar<?= $t['id_ticket'] ?>">
                                        <i class="bi bi-person-check me-1"></i> Asignar
                                    </button>
                                    <?php endif; ?>
                                </div>

                                <!-- Modal Asignar Técnico -->
                                <?php if ($rol === 'Administrador'): ?>
                                <div class="modal fade" id="modalAsignar<?= $t['id_ticket'] ?>" tabindex="-1" aria-hidden="true">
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
                                                    <p class="mb-2"><strong>Asunto:</strong> <?= esc($t['asunto']) ?></p>
                                                    <p class="text-muted small mb-3"><strong>Área:</strong> <?= esc($t['area_nombre']) ?> | <strong>Prioridad:</strong> <?= badge_prioridad($t['prioridad_nombre'], (int)$t['sla_minutos']) ?></p>

                                                    <label class="form-label fw-bold">Seleccionar Técnico Encargado <span class="text-danger">*</span></label>
                                                    <select class="form-select" name="id_tecnico" required>
                                                        <option value="" selected disabled>Selecciona un técnico...</option>
                                                        <?php if (!empty($tecnicos)): ?>
                                                            <?php foreach ($tecnicos as $tec): ?>
                                                                <option value="<?= esc($tec['id_usuario']) ?>" <?= (int)($tec['nivel_soporte'] ?? 1) !== (int)($t['nivel_actual'] ?? 1) ? 'disabled' : '' ?>>
                                                                    <?= esc($tec['nombre_completo']) ?> · N<?= (int)($tec['nivel_soporte'] ?? 1) ?><?= (int)($tec['disponible'] ?? 1) !== 1 ? ' · No disponible' : '' ?>
                                                                </option>
                                                            <?php endforeach; ?>
                                                        <?php endif; ?>
                                                    </select>
                                                    <div class="form-text">Solo se muestran los técnicos del nivel del ticket (N<?= (int)($t['nivel_actual'] ?? 1) ?>). Al asignar, el ticket pasa a <strong>En Proceso</strong>.</div>

                                                    <div class="mt-3">
                                                        <label class="form-label small fw-semibold text-muted mb-1">Motivo (opcional)</label>
                                                        <input type="text" class="form-control form-control-sm" name="motivo" maxlength="255" placeholder="Ej: especialidad del técnico">
                                                    </div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                                                    <button type="submit" class="btn btn-success fw-bold">Confirmar Asignación</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <?= view('layout/sin_resultados', ['columnas' => 8, 'mensaje' => 'No hay tickets pendientes en la cola en este momento.']) ?>
                    <?php endif; ?>
                </tbody>

            </table>


            <?= view('layout/paginacion') ?>

        </div>


    </div>
<?= $this->endSection() ?>
