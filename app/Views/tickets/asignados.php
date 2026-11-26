<?= $this->extend('layout/principal') ?>
<?php
$this->setVar('menuActivo', 'tickets');
$this->setVar('topbar', ['pageTitle' => 'Tickets Asignados']);
?>

<?= $this->section('titulo') ?>Tickets - HelpDesk TI<?= $this->endSection() ?>

<?= $this->section('contenido') ?>



    <!-- ================================================= -->
    <!-- CONTENIDO -->
    <!-- ================================================= -->

    <div class="content">


        <!-- PESTAÑAS -->

        <?= view('layout/ticket_tabs', ['activeTab' => 'asignados']) ?>



        <!-- BUSCADOR Y FILTROS -->

        <?= view('layout/filtros_tickets', ['campos' => $rol === 'Administrador' ? ['area', 'prioridad', 'nivel', 'tecnico', 'sla', 'fechas'] : ['area', 'prioridad', 'nivel', 'sla', 'fechas'], 'ordenes' => ['sla', 'prioridad', 'recientes', 'antiguos']]) ?>




        <!-- ================================================= -->
        <!-- TABLA DE TICKETS -->
        <!-- ================================================= -->

        <div class="ticket-table" data-region="resultados" data-tiempo-real>
            <table class="table table-hover align-middle mb-0">

                <thead class="table-light">

                    <tr>

                        <th>ID</th>

                        <th>Solicitante</th>

                        <th>Asunto</th>

                        <th class="text-center">Nivel</th>

                        <th>Prioridad (SLA)</th>

                        <th>Estado</th>

                        <th>Vencimiento SLA</th>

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
                                <span class="asunto-resumen" title="<?= esc($t['asunto']) ?>"><?= esc($t['asunto']) ?></span>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-primary">N<?= (int)($t['nivel_actual'] ?? 1) ?></span>
                            </td>
                            <td>
                                <?= badge_prioridad($t['prioridad_nombre'], (int)$t['sla_minutos']) ?>
                            </td>
                            <td><span class="badge bg-warning text-dark">En Proceso</span></td>
                            <td>
                                <?= sla_restante_html($t) ?>
                            </td>
                            <td class="text-center">
                                <?php $duenioAusenteA = (int)($t['tecnico_disponible'] ?? 1) === 0; ?>
                                <?php if (isset($rol) && $rol === 'Administrador'): ?>
                                <!-- El admin supervisa y asigna; la solución la registra el técnico.
                                     En un ticket En Proceso, "Asignar" solo aparece si el dueño está No disponible. -->
                                <div class="btn-group btn-group-sm">
                                    <a href="<?= base_url('/tickets/detalles/' . $t['id_ticket']) ?>" class="btn btn-outline-secondary" title="Ver Detalles">
                                        <i class="bi bi-eye"></i> Ver
                                    </a>
                                    <?php if ($duenioAusenteA): ?>
                                    <button class="btn btn-primary fw-bold" data-bs-toggle="modal" data-bs-target="#asignarModal<?= $t['id_ticket'] ?>">
                                        <i class="bi bi-person-check me-1"></i> Asignar
                                    </button>
                                    <?php endif; ?>
                                </div>
                                <?php else: ?>
                                <a href="<?= base_url('/tickets/detalles/' . $t['id_ticket']) ?>" class="btn btn-sm btn-primary fw-bold">
                                    <i class="bi bi-tools me-1"></i> Atender
                                </a>
                                <?php endif; ?>

                                <?php if (isset($rol) && $rol === 'Administrador' && $duenioAusenteA): ?>
                                <div class="modal fade" id="asignarModal<?= $t['id_ticket'] ?>" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog text-start">
                                        <div class="modal-content">
                                            <form action="<?= base_url('/tickets/asignar') ?>" method="post">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="id_ticket" value="<?= $t['id_ticket'] ?>">
                                                <div class="modal-header">
                                                    <h5 class="modal-title fw-bold">Asignar Técnico a #<?= esc($t['codigo_ticket']) ?></h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <p class="small text-muted mb-3">
                                                        Ticket en <strong>N<?= (int)($t['nivel_actual'] ?? 1) ?></strong>.
                                                        Solo se pueden elegir técnicos de ese nivel.
                                                    </p>
                                                    <div class="alert alert-warning small py-2">
                                                        <i class="bi bi-exclamation-triangle me-1"></i>
                                                        El técnico actual está <strong>No disponible</strong>. Indica el motivo del cambio.
                                                    </div>
                                                    <div class="mb-3">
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
                                                    </div>
                                                    <div class="mb-1">
                                                        <label class="form-label text-muted fw-bold small">Motivo <span class="text-danger">*</span></label>
                                                        <input type="text" class="form-control form-control-sm" name="motivo" maxlength="255" required
                                                               placeholder="Ej: técnico ausente por vacaciones">
                                                    </div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-light fw-bold" data-bs-dismiss="modal">Cancelar</button>
                                                    <button type="submit" class="btn btn-primary fw-bold">Guardar Asignación</button>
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
                        <?= view('layout/sin_resultados', ['columnas' => 8, 'mensaje' => 'No hay tickets asignados en proceso.']) ?>
                    <?php endif; ?>
                </tbody>
            </table>

            <?= view('layout/paginacion') ?>
        </div>
    </div>
<?= $this->endSection() ?>
