<?= $this->extend('layout/principal') ?>
<?php
$this->setVar('menuActivo', 'problemas_frecuentes');
$this->setVar('topbar', ['pageTitle' => 'Problema Frecuente']);
?>

<?= $this->section('titulo') ?><?= esc($articulo['titulo']) ?> - HelpDesk TI<?= $this->endSection() ?>

<?= $this->section('contenido') ?>

    <div class="content">
        <div class="container-fluid p-0">
            <div class="row justify-content-center">
                <div class="col-md-8">
                    <a href="<?= base_url('/problemas-frecuentes') ?>" class="btn btn-sm btn-outline-secondary mb-3">
                        <i class="bi bi-arrow-left me-1"></i> Volver a Problemas frecuentes
                    </a>

                    <div class="card shadow-sm border-0">
                        <div class="card-header bg-white pt-4 pb-3 border-bottom">
                            <span class="badge bg-primary mb-2"><?= esc($articulo['codigo_solucion']) ?></span>
                            <?php if (empty($articulo['es_publico'])): ?>
                                <span class="badge bg-secondary mb-2">Privado</span>
                            <?php endif; ?>
                            <h3 class="fw-bold mb-1"><?= esc($articulo['titulo']) ?></h3>
                            <div class="small text-muted">
                                Actualizado el <?= esc(fecha_hora($articulo['fecha_actualizacion'] ?? $articulo['fecha_creacion'])) ?>
                            </div>
                        </div>
                        <div class="card-body p-4">
                            <div class="text-secondary mb-4" style="white-space: pre-line; line-height: 1.7;"><?= esc($articulo['contenido']) ?></div>

                            <div class="border-top pt-4">
                                <?php
                                    $yaVoto = !empty($miValoracion);
                                    $fueUtil = $yaVoto && (int)($miValoracion['util'] ?? 0) === 1;
                                ?>
                                <?php if ($yaVoto): ?>
                                    <div class="alert <?= $fueUtil ? 'alert-success' : 'alert-warning' ?> py-2 small mb-3">
                                        <i class="bi <?= $fueUtil ? 'bi-check2-circle' : 'bi-info-circle' ?> me-1"></i>
                                        Ya respondiste: <strong><?= $fueUtil ? 'Sí me sirvió' : 'No me sirvió' ?></strong>.
                                        Si cambias de opinión, usa el otro botón: siempre se guarda la última respuesta.
                                    </div>
                                <?php endif; ?>

                                <h6 class="fw-bold mb-1">¿Esta solución resolvió tu problema?</h6>
                                <p class="small text-muted mb-3">Tu respuesta nos ayuda a mejorar los problemas frecuentes.</p>
                                <div class="d-flex flex-wrap gap-2">
                                    <form action="<?= base_url('/problemas-frecuentes/resuelto') ?>" method="post" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id_articulo" value="<?= (int)$articulo['id_solucion'] ?>">
                                        <input type="hidden" name="asunto_texto" value="<?= esc($articulo['titulo']) ?>">
                                        <button type="submit" class="btn btn-success fw-bold" <?= $fueUtil ? 'disabled' : '' ?>>
                                            <i class="bi bi-check2-circle me-1"></i>
                                            <?= $fueUtil ? 'Ya marcaste que sí' : 'Sí, resolvió mi problema' ?>
                                        </button>
                                    </form>
                                    <form action="<?= base_url('/problemas-frecuentes/no-resuelto') ?>" method="post" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id_articulo" value="<?= (int)$articulo['id_solucion'] ?>">
                                        <input type="hidden" name="asunto_texto" value="<?= esc($articulo['titulo']) ?>">
                                        <button type="submit" class="btn btn-outline-danger fw-semibold" <?= $yaVoto && !$fueUtil ? 'disabled' : '' ?>>
                                            <i class="bi bi-x-circle me-1"></i>
                                            <?= $yaVoto && !$fueUtil ? 'Ya marcaste que no' : 'No me sirvió' ?>
                                        </button>
                                    </form>
                                    <?php if ($rol !== 'Técnico'): ?>
                                    <a href="<?= base_url('/tickets/nuevo') ?>" class="btn btn-outline-primary fw-semibold">
                                        <i class="bi bi-ticket-detailed me-1"></i> Crear un ticket
                                    </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?= $this->endSection() ?>
