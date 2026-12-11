<?= $this->extend('layout/principal') ?>
<?php
$this->setVar('menuActivo', 'tickets');
$this->setVar('topbar', ['pageTitle' => 'Solicitudes de Pausa Pendientes']);
?>

<?= $this->section('titulo') ?>Solicitudes de pausa - HelpDesk TI<?= $this->endSection() ?>

<?= $this->section('contenido') ?>

<div class="content">
    <?= view('layout/ticket_tabs', ['activeTab' => 'pausas']) ?>

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <span class="text-muted small">
            <i class="bi bi-hourglass-split me-1"></i>
            El técnico solicitó pausar estos tickets. Aprobar abre la espera; rechazar exige un motivo.
        </span>
        <span class="badge bg-warning text-dark"><?= count($solicitudes ?? []) ?> pendiente(s)</span>
    </div>

    <div class="ticket-table" data-region="resultados">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Ticket</th>
                    <th>Asunto</th>
                    <th>Técnico</th>
                    <th>Motivo / detalle</th>
                    <th>Solicitada</th>
                    <th class="text-center">Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($solicitudes)): ?>
                    <?php foreach ($solicitudes as $s): ?>
                    <?php $idS = (int)$s['id_solicitud']; ?>
                    <tr>
                        <td class="fw-bold text-nowrap">
                            <a href="<?= base_url('/tickets/detalles/' . (int)$s['id_ticket']) ?>" class="text-decoration-none">
                                #<?= esc($s['codigo_ticket'] ?? 'TK-' . $s['id_ticket']) ?>
                            </a>
                            <div class="small text-muted">N<?= (int)($s['nivel_actual'] ?? 1) ?> · <?= esc($s['area_nombre'] ?? '') ?></div>
                        </td>
                        <td><span class="asunto-resumen" title="<?= esc($s['asunto'] ?? '') ?>"><?= esc($s['asunto'] ?? '') ?></span></td>
                        <td>
                            <span class="fw-semibold"><?= esc($s['tecnico_nombre'] ?? 'Técnico no disponible') ?></span>
                            <div class="small text-muted">Solicitante: <?= esc($s['solicitante_nombre'] ?? '—') ?></div>
                        </td>
                        <td class="small">
                            <div class="fw-semibold"><?= esc($s['motivo_nombre'] ?? 'Motivo no disponible') ?></div>
                            <?php if (!empty($s['detalle'])): ?>
                                <div class="text-muted"><?= esc($s['detalle']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="small text-nowrap"><?= esc(fecha_hora($s['fecha_solicitud'])) ?></td>
                        <td class="text-center text-nowrap">
                            <form action="<?= base_url('/tickets/pausa/aprobar') ?>" method="post" class="d-inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id_solicitud" value="<?= $idS ?>">
                                <button type="submit" class="btn btn-sm btn-success fw-semibold" title="Aprobar pausa">
                                    <i class="bi bi-check2-circle me-1"></i> Aprobar
                                </button>
                            </form>
                            <button type="button" class="btn btn-sm btn-outline-danger fw-semibold ms-1"
                                    data-bs-toggle="modal" data-bs-target="#modalRechazarPausa<?= $idS ?>">
                                <i class="bi bi-x-circle me-1"></i> Rechazar
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted py-5">
                            <i class="bi bi-check2-circle fs-3 d-block mb-2 text-success"></i>
                            No hay solicitudes de pausa pendientes.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php foreach (($solicitudes ?? []) as $s): ?>
<?php $idS = (int)$s['id_solicitud']; ?>
<div class="modal fade" id="modalRechazarPausa<?= $idS ?>" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="<?= base_url('/tickets/pausa/rechazar') ?>" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="id_solicitud" value="<?= $idS ?>">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Rechazar solicitud de pausa</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-3">
                        Ticket <strong>#<?= esc($s['codigo_ticket'] ?? '') ?></strong>,
                        solicitud de <strong><?= esc($s['tecnico_nombre'] ?? 'el técnico') ?></strong>
                        por «<?= esc($s['motivo_nombre'] ?? 'motivo') ?>».
                    </p>
                    <label class="form-label fw-bold">Motivo del rechazo <span class="text-danger">*</span></label>
                    <textarea class="form-control" name="motivo_rechazo" rows="3" maxlength="2000" required
                              placeholder="Ej: el ticket debe continuar en atención activa..."></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-danger fw-bold">Rechazar solicitud</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endforeach; ?>

<?= $this->endSection() ?>
