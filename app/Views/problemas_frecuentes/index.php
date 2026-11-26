<?= $this->extend('layout/principal') ?>
<?php
$this->setVar('menuActivo', 'problemas_frecuentes');
$this->setVar('topbar', ['pageTitle' => 'Problemas Frecuentes']);
?>

<?= $this->section('titulo') ?>Problemas Frecuentes - HelpDesk TI<?= $this->endSection() ?>

<?= $this->section('contenido') ?>

    <div class="content">
        <div class="container-fluid p-0">
            <div class="row justify-content-center mb-4">
                <div class="col-md-8 text-center">
                    <h2 class="fw-bold">Problemas Frecuentes</h2>
                    <p class="text-muted mb-0">
                        Busca tu problema antes de crear un ticket. Muchas fallas comunes tienen una solución paso a paso.
                    </p>
                </div>
            </div>

            <div class="row justify-content-center mb-4">
                <div class="col-md-8">
                    <form method="get" action="<?= base_url('/problemas-frecuentes') ?>" class="d-flex gap-2">
                        <div class="input-group input-group-lg shadow-sm">
                            <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                            <input type="search" name="q" value="<?= esc($q) ?>" class="form-control" autocomplete="off"
                                   aria-label="Buscar en problemas frecuentes"
                                   placeholder="Ej: no tengo internet, no enciende el computador, contraseña...">
                        </div>
                        <button class="btn btn-primary fw-bold text-nowrap" type="submit">Buscar</button>
                    </form>
                    <?php if ($q !== ''): ?>
                        <div class="small text-muted mt-2">
                            Resultados para <strong><?= esc($q) ?></strong> ·
                            <a href="<?= base_url('/problemas-frecuentes') ?>" class="text-decoration-none">ver todos</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="row justify-content-center">
                <div class="col-md-8">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <span class="text-muted small"><?= $pager->getTotal() ?> solución(es) disponibles</span>
                        <?php if ($rol !== 'Técnico'): ?>
                        <a href="<?= base_url('/tickets/nuevo') ?>" class="btn btn-sm btn-outline-primary fw-semibold">
                            <i class="bi bi-plus-lg me-1"></i> Crear ticket
                        </a>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($articulos)): ?>
                        <div class="accordion shadow-sm" id="accordionFrecuentes">
                            <?php foreach ($articulos as $index => $art): ?>
                            <div class="accordion-item border-0 mb-2">
                                <h2 class="accordion-header">
                                    <button class="accordion-button <?= $index === 0 ? '' : 'collapsed' ?> fw-bold bg-white"
                                            type="button" data-bs-toggle="collapse" data-bs-target="#frecuente<?= $art['id_solucion'] ?>">
                                        <span class="badge bg-primary me-2"><?= esc($art['codigo_solucion']) ?></span>
                                        <?= esc($art['titulo']) ?>
                                    </button>
                                </h2>
                                <div id="frecuente<?= $art['id_solucion'] ?>" class="accordion-collapse collapse <?= $index === 0 ? 'show' : '' ?>"
                                     data-bs-parent="#accordionFrecuentes">
                                    <div class="accordion-body">
                                        <p class="text-secondary mb-3" style="white-space: pre-line;"><?= esc($art['contenido']) ?></p>
                                        <a href="<?= base_url('/problemas-frecuentes/ver/' . (int)$art['id_solucion']) ?>"
                                           class="btn btn-sm btn-success fw-semibold">
                                            <i class="bi bi-check2-circle me-1"></i> Ver y marcar como resuelto
                                        </a>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-light text-center py-4 text-muted">
                            <?= $q !== ''
                                ? 'No encontramos soluciones para tu búsqueda. Puedes crear un ticket y te ayudamos.'
                                : 'Todavía no hay soluciones publicadas.' ?>
                        </div>
                    <?php endif; ?>

                    <div class="card border-0 shadow-sm mt-3 overflow-hidden">
                        <?= view('layout/paginacion') ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?= $this->endSection() ?>
