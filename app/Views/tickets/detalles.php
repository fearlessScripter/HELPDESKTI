<?= $this->extend('layout/principal') ?>
<?php
$this->setVar('menuActivo', 'tickets');
$this->setVar('topbar', ['pageTitle' => 'Detalles del Ticket #' . esc($ticket['codigo_ticket'] ?? 'TK-' . $ticket['id_ticket'])]);
?>

<?= $this->section('titulo') ?>Detalles del Ticket <?= esc($ticket['codigo_ticket'] ?? '#TK-1050') ?> - HelpDesk TI<?= $this->endSection() ?>

<?= $this->section('estilos') ?>
<style>
    .timeline { position: relative; padding-left: 20px; border-left: 2px solid #dee2e6; margin-left: 10px; }

    .timeline-item { position: relative; margin-bottom: 20px; }

    .timeline-item::before { content: ''; position: absolute; left: -26px; top: 4px; width: 12px; height: 12px; border-radius: 50%; background-color: #0d6efd; border: 2px solid white; }

    /* El asunto puede ser largo: se parte en varias líneas, nunca se corta */
    .asunto-detalle { overflow-wrap: anywhere; word-break: break-word; }

    /* Las descripciones del historial (incluyen el motivo) tampoco deben desbordar la tarjeta */
    .descripcion-historial { overflow-wrap: anywhere; word-break: break-word; }
</style>
<?= $this->endSection() ?>

<?= $this->section('contenido') ?>

    <div class="content" data-ticket-actual="<?= (int)$ticket['id_ticket'] ?>">
        <div class="container-fluid p-0">
            <div class="row">
                <!-- Columna Izquierda: Información del Problema y Trazabilidad -->
                <div class="col-md-7">
                    <div class="card shadow-sm border-0 mb-4">
                        <div class="card-header bg-white pt-4 pb-3 border-bottom text-start">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <h4 class="fw-bold mb-0 asunto-detalle"><?= esc($ticket['asunto']) ?></h4>
                                <div class="text-end d-flex flex-wrap justify-content-end align-items-center gap-1">
                                    <?php if ($ticket['estado_nombre'] === 'Pendiente'): ?>
                                        <span class="badge bg-danger fs-6">Pendiente</span>
                                    <?php elseif ($ticket['estado_nombre'] === 'En Proceso'): ?>
                                        <span class="badge bg-warning text-dark fs-6">En Proceso</span>
                                    <?php elseif ($ticket['estado_nombre'] === 'Resuelto'): ?>
                                        <span class="badge bg-success fs-6">Resuelto</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary fs-6">Cerrado</span>
                                    <?php endif; ?>
                                    <?php if (!empty($esperaAbierta)): ?>
                                        <span class="badge bg-info text-dark fs-6 ms-1" title="<?= esc($esperaAbierta['motivo_nombre'] ?? 'Espera') ?>">
                                            <i class="bi bi-pause-circle me-1"></i><?= ((int)($esperaAbierta['es_sistema'] ?? 0) === 1) ? 'Espera del proveedor' : 'En espera' ?>
                                        </span>
                                    <?php endif; ?>
                                    <?php if (!empty($solicitudPausa) && ($rol ?? '') !== 'Solicitante'): ?>
                                        <span class="badge bg-warning text-dark fs-6 ms-1">
                                            <i class="bi bi-hourglass-split me-1"></i>Pausa solicitada
                                        </span>
                                    <?php endif; ?>
                                    <?php
                                        $proveedorAbierto = false;
                                        foreach ($proveedores ?? [] as $prov) {
                                            if (($prov['estado'] ?? '') === 'abierto') { $proveedorAbierto = true; break; }
                                        }
                                    ?>
                                    <?php if ($proveedorAbierto && ($rol ?? '') !== 'Solicitante'): ?>
                                        <span class="badge bg-secondary fs-6 ms-1">
                                            <i class="bi bi-truck me-1"></i>Con proveedor
                                        </span>
                                    <?php endif; ?>
                                    <?php if (!empty($ticket['empresa_nombre'])): ?>
                                        <span class="badge bg-dark fs-6 ms-1">
                                            <i class="bi bi-building me-1"></i><?= esc($ticket['empresa_nombre']) ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <p class="text-muted mb-0">
                                <i class="bi bi-clock"></i> Creado el <?= esc(fecha_texto($ticket['fecha_creacion'])) ?> por <strong><?= esc($ticket['solicitante_nombre']) ?></strong> (<?= esc($ticket['solicitante_rol']) ?>)
                                <?php if (!empty($esperaAbierta)): ?>
                                    <span class="text-info-emphasis">· En espera desde <?= esc(fecha_hora($esperaAbierta['fecha_inicio'])) ?></span>
                                <?php endif; ?>
                            </p>
                        </div>
                        <div class="card-body p-4">
                            <h6 class="fw-bold mb-3">Descripción del Problema:</h6>
                            <p class="text-secondary" style="line-height: 1.6; white-space: pre-line;">
                                <?= esc($ticket['descripcion']) ?>
                            </p>

                            <?php if (!empty($ticket['solucion_aplicada'])): ?>
                            <hr class="my-4">
                            <div class="alert alert-success border-0 shadow-sm mb-0">
                                <h6 class="fw-bold mb-2"><i class="bi bi-check-circle-fill me-2 text-success"></i>Solución Técnica Aplicada:</h6>
                                <p class="mb-0 text-dark" style="white-space: pre-line;"><?= esc($ticket['solucion_aplicada']) ?></p>
                                <?php if (!empty($ticket['fecha_resolucion'])): ?>
                                <small class="text-muted d-block mt-2">
                                    Registrada el <?= esc(fecha_texto($ticket['fecha_resolucion'])) ?>
                                    <?php if (!empty($ticket['tecnico_nombre'])): ?>
                                        por <?= esc(nombre_con_rol($ticket['tecnico_nombre'], 'Técnico')) ?>
                                    <?php endif; ?>
                                </small>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Trazabilidad / Historial ITIL -->
                    <div class="card shadow-sm border-0 mb-4">
                        <div class="card-header bg-white pt-3 pb-2 border-bottom">
                            <h6 class="fw-bold mb-0"><i class="bi bi-clock-history me-2 text-primary"></i>Historial de Acciones (Trazabilidad)</h6>
                        </div>
                        <div class="card-body p-4">
                            <?php
                            // El solicitante no debe ver referencias internas a niveles (N1-N4).
                            $esSolicitante = ($rol ?? '') === 'Solicitante';
                            $descripcionVisible = static function (string $texto) use ($esSolicitante): string {
                                if (!$esSolicitante) return $texto;
                                // La política de SLA y sus plazos son información interna:
                                // el solicitante no debe verlos en la trazabilidad.
                                $texto = preg_replace('/\s*Política de SLA:.*?\(respuesta \d+ min, resolución \d+ min\)\.?/u', '', $texto);
                                $texto = preg_replace('/\s*\(N\d\)/u', '', $texto);
                                $texto = preg_replace('/\bde N\d a N\d\b/u', 'a un nivel superior', $texto);
                                $texto = preg_replace('/\bEscalamiento a N\d\b/u', 'Escalamiento', $texto);
                                $texto = preg_replace('/\bCaso N\d\b/u', 'Caso', $texto);
                                $texto = preg_replace('/\bN\d\b/u', '', $texto);
                                $texto = preg_replace('/\s+([.,;:])/u', '$1', $texto);
                                return trim(preg_replace('/\s{2,}/u', ' ', $texto));
                            };
                            ?>
                            <?php if (!empty($historial)): ?>
                                <div class="timeline">
                                    <?php foreach ($historial as $h): ?>
                                    <?php
                                        $accionHistorial = (string)$h['accion'];
                                        // Los eventos internos de nivel/OLA no se muestran al solicitante.
                                        if ($esSolicitante && mb_stripos($accionHistorial, 'Atención por nivel') !== false) {
                                            continue;
                                        }
                                        $descripcionHistorial = (string)$h['descripcion'];
                                        if ($esSolicitante && $accionHistorial === 'Ticket Creado') {
                                            $descripcionHistorial = 'Ticket registrado. Estado inicial: Pendiente.';
                                        }
                                    ?>
                                    <div class="timeline-item">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <strong><?= esc($accionHistorial) ?></strong>
                                            <small class="text-muted"><?= esc(fecha_hora($h['fecha_registro'])) ?></small>
                                        </div>
                                        <p class="mb-1 text-secondary small descripcion-historial"><?= esc($descripcionVisible($descripcionHistorial)) ?></p>
                                        <small class="text-muted">Por: <?= esc(nombre_con_rol($h['usuario_nombre'], $h['usuario_rol'])) ?></small>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p class="text-muted small mb-0">No hay registros de historial.</p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Trazabilidad por nivel (solo Administrador) -->
                    <?php if ($rol === 'Administrador' && !empty($asignaciones)): ?>
                    <div class="card shadow-sm border-0 mb-4">
                        <div class="card-header bg-white pt-3 pb-2 border-bottom">
                            <h6 class="fw-bold mb-0"><i class="bi bi-diagram-3 me-2 text-primary"></i>Trazabilidad por Nivel</h6>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th class="text-center">Nivel</th>
                                            <th>Técnico</th>
                                            <th>Desde</th>
                                            <th>Hasta</th>
                                            <th>Tiempo</th>
                                            <th>Tipo</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($asignaciones as $a): ?>
                                        <tr>
                                            <td class="text-center"><span class="badge bg-primary">N<?= (int)$a['nivel'] ?></span></td>
                                            <td>
                                                <?= esc($a['tecnico_nombre']) ?>
                                                <?php if (!empty($a['automatica'])): ?>
                                                    <span class="badge bg-info text-dark ms-1" title="Asignación automática">Auto</span>
                                                <?php endif; ?>
                                                <?php if (!empty($a['motivo'])): ?>
                                                    <div class="small text-muted"><span class="motivo-resumen" title="<?= esc($a['motivo']) ?>"><?= esc($a['motivo']) ?></span></div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="small"><?= esc(fecha_hora($a['fecha_inicio'])) ?></td>
                                            <td class="small"><?= !empty($a['fecha_fin']) ? esc(fecha_hora($a['fecha_fin'])) : '<span class="badge bg-warning text-dark">En curso</span>' ?></td>
                                            <td class="small text-nowrap">
                                                <?php
                                                    $finTramo = !empty($a['fecha_fin']) ? strtotime($a['fecha_fin']) : time();
                                                    $minutos  = max(0, intdiv($finTramo - strtotime($a['fecha_inicio']), 60));
                                                ?>
                                                <?= esc(formato_minutos($minutos)) ?>
                                            </td>
                                            <td class="small text-capitalize"><?= esc($a['tipo']) ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Casos con proveedor externo (N4) -->
                    <?php if (in_array($rol, ['Administrador', 'Técnico'], true) && !empty($proveedores)): ?>
                    <?php $puedeGestionarProveedor = $rol === 'Administrador' || (int)$ticket['id_tecnico_asignado'] === (int)$id_usuario; ?>
                    <div class="card shadow-sm border-0 mb-4">
                        <div class="card-header bg-white pt-3 pb-2 border-bottom">
                            <h6 class="fw-bold mb-0"><i class="bi bi-building me-2 text-dark"></i>Casos con Proveedor (N4)</h6>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Proveedor</th>
                                            <th>N° Caso</th>
                                            <th>Motivo</th>
                                            <th class="text-center">Estado</th>
                                            <th>Registrado</th>
                                            <th>Cierre / Solución</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($proveedores as $p): ?>
                                        <?php $casoAbierto = ($p['estado'] ?? 'abierto') === 'abierto'; ?>
                                        <tr>
                                            <td class="fw-semibold"><?= esc($p['proveedor']) ?></td>
                                            <td><?= esc($p['numero_caso']) ?></td>
                                            <td class="small"><span class="motivo-resumen" title="<?= esc($p['motivo']) ?>"><?= esc($p['motivo']) ?></span></td>
                                            <td class="text-center">
                                                <?= $casoAbierto
                                                    ? '<span class="badge bg-warning text-dark">Abierto</span>'
                                                    : '<span class="badge bg-success">Cerrado</span>' ?>
                                            </td>
                                            <td class="small">
                                                <?= esc(fecha_hora($p['fecha'])) ?>
                                                <div class="text-muted"><?= esc($p['usuario_nombre'] ?? '') ?></div>
                                            </td>
                                            <td class="small">
                                                <?php if ($casoAbierto): ?>
                                                    <?php if ($puedeGestionarProveedor): ?>
                                                    <button class="btn btn-sm btn-outline-success fw-semibold" data-bs-toggle="modal" data-bs-target="#cerrarProveedor<?= (int)$p['id_caso_proveedor'] ?>">
                                                        <i class="bi bi-check2-circle me-1"></i> Cerrar caso
                                                    </button>
                                                    <?php else: ?>
                                                    <span class="text-muted">En espera del proveedor</span>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <div><?= esc(fecha_hora($p['fecha_cierre'])) ?></div>
                                                    <div class="text-muted">por <?= esc($p['cierre_nombre'] ?? '—') ?></div>
                                                    <div class="mt-1"><span class="motivo-resumen" title="<?= esc($p['solucion_proveedor'] ?? '') ?>"><?= esc($p['solucion_proveedor'] ?? '') ?></span></div>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                            <?php
                                $proveedoresCerrados = array_values(array_filter(
                                    $proveedores,
                                    static fn (array $p): bool => ($p['estado'] ?? 'abierto') === 'cerrado'
                                        && trim((string)($p['solucion_proveedor'] ?? '')) !== ''
                                ));
                            ?>
                            <?php if ($proveedoresCerrados !== [] && (int)$ticket['id_estado'] === 2): ?>
                            <div class="alert alert-warning border-0 rounded-0 mb-0 small">
                                <i class="bi bi-exclamation-triangle me-1"></i>
                                <strong>Falta registrar la solución definitiva.</strong>
                                <?php if ($rol === 'Técnico' && (int)$ticket['id_tecnico_asignado'] === (int)$id_usuario): ?>
                                    El caso con el proveedor está cerrado. Usa “Aplicar Solución Técnica” para dejar el ticket en Resuelto.
                                <?php else: ?>
                                    El caso con el proveedor está cerrado. El técnico dueño debe registrar la solución definitiva del ticket.
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>

                            <?php if ($puedeGestionarProveedor): ?>
                                <?php foreach ($proveedores as $p): ?>
                                <?php if (($p['estado'] ?? 'abierto') === 'abierto'): ?>
                                <!-- Modal Cerrar Caso Proveedor -->
                                <div class="modal fade" id="cerrarProveedor<?= (int)$p['id_caso_proveedor'] ?>" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog">
                                        <div class="modal-content">
                                            <form action="<?= base_url('/tickets/cerrar-proveedor') ?>" method="post">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="id_caso_proveedor" value="<?= (int)$p['id_caso_proveedor'] ?>">
                                                <div class="modal-header">
                                                    <h5 class="modal-title fw-bold">Cerrar caso con <?= esc($p['proveedor']) ?></h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <p class="small text-muted mb-3">
                                                        Caso <strong><?= esc($p['numero_caso']) ?></strong>. Registra la respuesta del proveedor.
                                                        El ticket seguirá en <strong>N3</strong> para que el técnico aplique la solución definitiva.
                                                    </p>
                                                    <label class="form-label fw-bold">Respuesta / solución del proveedor <span class="text-danger">*</span></label>
                                                    <textarea class="form-control" name="solucion_proveedor" rows="4" maxlength="5000" required
                                                              placeholder="Ej: el proveedor reemplazó el módulo y confirmó el restablecimiento del servicio..."></textarea>
                                                    <div class="form-text">Máximo 5000 caracteres.</div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                                                    <button type="submit" class="btn btn-success fw-bold">Cerrar Caso</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                                <?php endif; ?>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Ciclo de vida: tiempos por estado y esperas.
                         Es información interna de gestión: el solicitante no la ve. -->
                    <?php if (($rol ?? '') !== 'Solicitante' && (!empty($cicloEstados) || !empty($esperas))): ?>
                    <div class="card shadow-sm border-0 mb-4">
                        <div class="card-header bg-white pt-3 pb-2 border-bottom">
                            <h6 class="fw-bold mb-0"><i class="bi bi-hourglass-split me-2 text-primary"></i>Ciclo de Vida: Estados y Esperas</h6>
                        </div>
                        <div class="card-body p-4">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <span class="small text-muted">Tiempo total en espera</span>
                                <span class="badge bg-dark"><?= formato_minutos((int)($minutosEspera ?? 0)) ?></span>
                            </div>

                            <?php if (!empty($cicloEstados)): ?>
                            <h6 class="fw-semibold small text-uppercase text-muted mb-2">Tiempo por estado</h6>
                            <div class="table-responsive mb-3">
                                <table class="table table-sm align-middle mb-0">
                                    <thead class="table-light small">
                                        <tr>
                                            <th>Estado</th>
                                            <th>Desde</th>
                                            <th>Hasta</th>
                                            <th class="text-end">Duración</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($cicloEstados as $seg): ?>
                                        <?php
                                            $idEst    = (int)$seg['id_estado'];
                                            $abierto  = empty($seg['fecha_fin']);
                                            // "Cerrado" es un estado final: no sigue acumulando tiempo.
                                            $esFinal  = $idEst === 4 || ($seg['estado_nombre'] ?? '') === 'Cerrado';
                                            $finSeg   = !$abierto
                                                ? strtotime($seg['fecha_fin'])
                                                : ($esFinal ? strtotime($seg['fecha_inicio']) : time());
                                            $minSeg   = max(0, intdiv($finSeg - strtotime($seg['fecha_inicio']), 60));
                                            $claseEst = [1 => 'bg-danger', 2 => 'bg-warning text-dark', 3 => 'bg-success', 4 => 'bg-secondary'][$idEst] ?? 'bg-secondary';
                                        ?>
                                        <tr>
                                            <td><span class="badge <?= $claseEst ?>"><?= esc($seg['estado_nombre']) ?></span></td>
                                            <td class="small"><?= esc(fecha_hora($seg['fecha_inicio'])) ?></td>
                                            <td class="small">
                                                <?php if (!$abierto): ?>
                                                    <?= esc(fecha_hora($seg['fecha_fin'])) ?>
                                                <?php elseif ($esFinal): ?>
                                                    <span class="text-muted fw-semibold">Final</span>
                                                <?php else: ?>
                                                    <span class="text-primary fw-semibold">En curso</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-end small text-nowrap">
                                                <?= ($abierto && $esFinal) ? '—' : formato_minutos($minSeg) ?>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php endif; ?>

                            <?php if (!empty($esperas)): ?>
                            <h6 class="fw-semibold small text-uppercase text-muted mb-2">Esperas registradas</h6>
                            <ul class="list-unstyled mb-0">
                                <?php foreach ($esperas as $esp): ?>
                                <?php
                                    $finEsp = !empty($esp['fecha_fin']) ? strtotime($esp['fecha_fin']) : time();
                                    $minEsp = !empty($esp['minutos']) ? (int)$esp['minutos'] : max(0, intdiv($finEsp - strtotime($esp['fecha_inicio']), 60));
                                ?>
                                <li class="border rounded p-2 mb-2 <?= empty($esp['fecha_fin']) ? 'border-info bg-info bg-opacity-10' : '' ?>">
                                    <div class="d-flex justify-content-between align-items-start gap-2">
                                        <div>
                                            <span class="fw-semibold"><?= esc($esp['motivo_nombre'] ?? 'Motivo eliminado') ?></span>
                                            <?php if ((int)($esp['es_sistema'] ?? 0) === 1): ?>
                                                <span class="badge bg-dark ms-1">Sistema</span>
                                            <?php endif; ?>
                                            <?php if (!empty($esp['detalle'])): ?>
                                                <div class="small text-muted"><?= esc($esp['detalle']) ?></div>
                                            <?php endif; ?>
                                        </div>
                                        <span class="badge <?= empty($esp['fecha_fin']) ? 'bg-info text-dark' : 'bg-light text-dark' ?> text-nowrap">
                                            <?= empty($esp['fecha_fin']) ? 'En curso · ' : '' ?><?= formato_minutos((int)$minEsp) ?>
                                        </span>
                                    </div>
                                    <div class="small text-muted mt-1">
                                        <?= esc(fecha_hora($esp['fecha_inicio'])) ?>
                                        <?= !empty($esp['fecha_fin']) ? ' → ' . esc(fecha_hora($esp['fecha_fin'])) : '' ?>
                                        <?php if ((int)($esp['aplicado_sla'] ?? 0) === 1): ?>
                                            · <span class="text-secondary"><i class="bi bi-pause-circle"></i> Pausa operativa registrada</span>
                                        <?php endif; ?>
                                    </div>
                                </li>
                                <?php endforeach; ?>
                            </ul>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Columna Derecha: Información Adicional y Flujo de Solución -->
                <div class="col-md-5">
                    <div class="card shadow-sm border-0 mb-4 bg-light">
                        <div class="card-body p-4">
                            <h6 class="fw-bold mb-3">Información del Ticket</h6>
                            <ul class="list-unstyled mb-0">
                                <li class="mb-2"><strong>Código:</strong> #<?= esc($ticket['codigo_ticket']) ?></li>
                                <li class="mb-2"><strong>Área Afectada:</strong> <?= esc($ticket['area_nombre']) ?></li>
                                <?php if ($rol !== 'Solicitante'): ?>
                                <li class="mb-2"><strong>Nivel de Soporte:</strong>
                                    <span class="badge bg-primary">N<?= (int)($ticket['nivel_actual'] ?? 1) ?></span>
                                    <?php if (!empty($ticket['nivel_resolucion'])): ?>
                                        <span class="text-muted small">· resuelto en N<?= (int)$ticket['nivel_resolucion'] ?></span>
                                    <?php endif; ?>
                                </li>
                                <?php endif; ?>
                                <?php $verSla = ($rol !== 'Solicitante'); // El solicitante no ve impacto/urgencia, prioridad ni información de SLA ?>
                                <?php if ($verSla): ?>
                                <li class="mb-2"><strong>Impacto / Urgencia:</strong> <?= ucfirst(esc($ticket['nivel_impacto'])) ?> / <?= ucfirst(esc($ticket['nivel_urgencia'])) ?></li>
                                <li class="mb-2"><strong>Prioridad:</strong>
                                    <?= badge_prioridad($ticket['prioridad_nombre'], (int)$ticket['sla_minutos'], 'SLA ') ?>
                                </li>
                                <?php endif; ?>
                                <li class="mb-2"><strong>Técnico Asignado:</strong>
                                    <?= !empty($ticket['tecnico_nombre']) ? esc($ticket['tecnico_nombre']) : '<span class="text-danger fw-semibold">Sin asignar (En cola)</span>' ?>
                                </li>
                                <?php if ($verSla && !empty($ticket['fecha_vencimiento_sla'])): ?>
                                <li class="mb-2"><strong>Vencimiento SLA:</strong> <?= esc(fecha_hora($ticket['fecha_vencimiento_sla'])) ?></li>
                                <?php endif; ?>
                            </ul>

                            <?php // Control de SLA (solo Técnico y Administrador)
                                  $sla = $verSla ? sla_estado($ticket) : null; ?>
                            <?php if ($sla !== null): ?>
                                <?php $colorBarra = $sla['vencido'] ? 'bg-danger' : ($sla['porcentaje'] > (int)($ticket['sla_aviso_porcentaje'] ?? 75) ? 'bg-warning' : 'bg-success'); ?>
                                <div class="mt-4 pt-3 border-top" id="slaControl"
                                     data-vence="<?= esc(strtotime($ticket['fecha_vencimiento_sla']) * 1000) ?>"
                                     data-creado="<?= esc(strtotime($ticket['fecha_creacion']) * 1000) ?>"
                                     data-detenido="<?= $sla['detenido'] ? '1' : '0' ?>">
                                    <h6 class="fw-bold mb-2">Control de SLA</h6>
                                    <div class="d-flex justify-content-between mb-1 small">
                                        <span id="slaRestante">
                                            <?php if ($sla['detenido']): ?>
                                                <?= $sla['vencido']
                                                    ? '<strong class="text-danger">Resuelto fuera de SLA</strong>'
                                                    : '<strong class="text-success">Resuelto dentro de SLA</strong>' ?>
                                            <?php elseif ($sla['vencido']): ?>
                                                <strong class="text-danger">¡SLA vencido hace <?= formato_minutos(-$sla['minutos_restantes']) ?>!</strong>
                                            <?php else: ?>
                                                Tiempo restante: <strong><?= formato_minutos($sla['minutos_restantes']) ?></strong>
                                            <?php endif; ?>
                                        </span>
                                        <span class="text-muted" id="slaPorcentaje"><?= $sla['porcentaje'] ?>%</span>
                                    </div>
                                    <div class="progress" style="height: 8px;">
                                        <div class="progress-bar <?= $colorBarra ?>" id="slaBarra" role="progressbar" style="width: <?= $sla['porcentaje'] ?>%;"></div>
                                    </div>
                                    <div class="d-flex justify-content-between mt-1 small text-muted">
                                        <span>Transcurrido: <span id="slaTranscurrido"><?= formato_minutos($sla['minutos_transcurridos']) ?></span></span>
                                        <span>Total: <?= formato_minutos($sla['minutos_totales']) ?></span>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <?php // Control de OLA por nivel (solo Técnico y Administrador) ?>
                            <?php if ($verSla && !empty($visitasNivel)): ?>
                                <?php
                                    $visitaActual = $visitaOlaActual ?? null;
                                    $inicioOla = $visitaActual !== null ? strtotime((string)$visitaActual['fecha_inicio']) : false;
                                    $venceOla  = $visitaActual !== null && !empty($visitaActual['fecha_vencimiento_ola'])
                                        ? strtotime((string)$visitaActual['fecha_vencimiento_ola'])
                                        : false;
                                    $ahoraOla = time();
                                    $pctOla = 0;
                                    if ($inicioOla !== false && $venceOla !== false && $venceOla > $inicioOla) {
                                        $pctOla = (int)min(100, max(0, round(($ahoraOla - $inicioOla) / ($venceOla - $inicioOla) * 100)));
                                    }
                                ?>
                                <div class="mt-4 pt-3 border-top" id="olaControl"
                                     data-inicio="<?= $inicioOla !== false ? esc($inicioOla * 1000) : '' ?>"
                                     data-vence="<?= $venceOla !== false ? esc($venceOla * 1000) : '' ?>">
                                    <h6 class="fw-bold mb-2">Control de OLA por nivel</h6>
                                    <?php if ($visitaActual !== null): ?>
                                        <?php $nivelOla = (int)$visitaActual['nivel']; ?>
                                        <div class="d-flex justify-content-between mb-1 small">
                                            <span>
                                                <span class="badge bg-primary">N<?= $nivelOla ?></span>
                                                <span id="olaRestante">
                                                    <?php if ($venceOla === false): ?>
                                                        <strong class="text-warning-emphasis">OLA no aplica (sin plazo configurado)</strong>
                                                    <?php elseif ($ahoraOla > $venceOla): ?>
                                                        <strong class="text-danger">OLA vencido hace <?= formato_minutos((int)floor(($ahoraOla - $venceOla) / 60)) ?></strong>
                                                    <?php else: ?>
                                                        Tiempo restante: <strong><?= formato_minutos((int)floor(($venceOla - $ahoraOla) / 60)) ?></strong>
                                                    <?php endif; ?>
                                                </span>
                                            </span>
                                            <span class="text-muted" id="olaPorcentaje"><?= $pctOla ?>%</span>
                                        </div>
                                        <?php if ($venceOla !== false): ?>
                                            <div class="progress" style="height: 8px;">
                                                <div class="progress-bar <?= $ahoraOla > $venceOla ? 'bg-danger' : ($pctOla > (int)($visitaActual['aviso_porcentaje'] ?? 75) ? 'bg-warning' : 'bg-success') ?>"
                                                     id="olaBarra" role="progressbar" style="width: <?= $pctOla ?>%;"></div>
                                            </div>
                                            <div class="d-flex justify-content-between mt-1 small text-muted">
                                                <span>Inicio: <?= esc(fecha_hora($visitaActual['fecha_inicio'])) ?></span>
                                                <span>Vence: <?= esc(fecha_hora($visitaActual['fecha_vencimiento_ola'])) ?></span>
                                            </div>
                                            <?php if (!empty($visitaActual['fecha_vencimiento_ola_teorica'])
                                                && $visitaActual['fecha_vencimiento_ola_teorica'] !== $visitaActual['fecha_vencimiento_ola']): ?>
                                                <div class="small text-muted">El OLA configurado fue limitado por el vencimiento global del SLA.</div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <div class="small text-muted">
                                                La política no definió OLA para este nivel. La atención queda sin plazo ni alertas OLA.
                                            </div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <div class="small text-muted">No hay una atención por nivel abierta (ticket resuelto o cerrado).</div>
                                    <?php endif; ?>

                                    <h6 class="fw-semibold small text-uppercase text-muted mt-3 mb-2">Historial de atención por nivel</h6>
                                    <?php
                                        $fechaVisita = static function (?string $fecha): array {
                                            if (empty($fecha) || ($ts = strtotime($fecha)) === false) {
                                                return ['corta' => '—', 'larga' => '—'];
                                            }
                                            return ['corta' => date('d/m H:i', $ts), 'larga' => date('d-m-Y H:i', $ts)];
                                        };
                                    ?>
                                    <div class="table-responsive">
                                        <table class="table table-sm align-middle mb-0">
                                            <thead class="text-muted small">
                                                <tr>
                                                    <th>Nivel</th>
                                                    <th>Inicio / Fin</th>
                                                    <th>Vence (OLA)</th>
                                                    <th>Estado</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($visitasNivel as $v): ?>
                                                    <?php
                                                        $venceV = !empty($v['fecha_vencimiento_ola']) ? strtotime((string)$v['fecha_vencimiento_ola']) : false;
                                                        if (($v['minutos_ola'] ?? null) === null) {
                                                            $estadoV = ['No aplica', 'bg-secondary'];
                                                        } elseif (!empty($v['fecha_fin'])) {
                                                            $estadoV = (int)($v['cumplido'] ?? 0) === 1
                                                                ? ['Cumplida', 'bg-success']
                                                                : ['Incumplida', 'bg-danger'];
                                                        } elseif ($venceV !== false && time() > $venceV) {
                                                            $estadoV = ['Vencida (abierta)', 'bg-danger'];
                                                        } else {
                                                            $estadoV = ['En curso', 'bg-info text-dark'];
                                                        }
                                                        $inicioV = $fechaVisita($v['fecha_inicio'] ?? null);
                                                        $finV    = $fechaVisita($v['fecha_fin'] ?? null);
                                                        $venceTexto = $fechaVisita($v['fecha_vencimiento_ola'] ?? null);
                                                    ?>
                                                    <tr>
                                                        <td><span class="badge bg-primary">N<?= (int)$v['nivel'] ?></span></td>
                                                        <td class="small">
                                                            <div class="text-nowrap" title="Inicio: <?= esc($inicioV['larga']) ?>"><?= esc($inicioV['corta']) ?></div>
                                                            <div class="text-muted text-nowrap" title="Fin: <?= esc($finV['larga']) ?>">→ <?= esc($finV['corta']) ?></div>
                                                        </td>
                                                        <td class="small">
                                                            <?php if (($v['minutos_ola'] ?? null) !== null): ?>
                                                                <div class="text-nowrap"><?= formato_minutos((int)$v['minutos_ola']) ?></div>
                                                                <div class="text-muted text-nowrap" title="<?= esc($venceTexto['larga']) ?>"><?= esc($venceTexto['corta']) ?></div>
                                                            <?php else: ?>
                                                                <span class="text-muted">No aplica</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td class="small">
                                                            <span class="badge <?= $estadoV[1] ?>"><?= $estadoV[0] ?></span>
                                                            <?php if (!empty($v['motivo_cierre'])): ?>
                                                                <div class="text-muted"><?= esc($v['motivo_cierre']) ?></div>
                                                            <?php endif; ?>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <!-- Acciones del Administrador: asignar, reasignar o escalar -->
                            <?php
                                $estadoActual      = (int)$ticket['id_estado'];
                                $tieneTecnico      = !empty($ticket['id_tecnico_asignado']);
                                $nivelActual       = (int)($ticket['nivel_actual'] ?? 1);
                                $puedeAsignar      = $rol === 'Administrador' && $estadoActual === 1;
                                $puedeAuto         = $puedeAsignar && !$tieneTecnico;
                                $puedeReasignar    = $rol === 'Administrador' && $estadoActual === 2 && $tieneTecnico;
                                $puedeEscalarAdmin = $puedeReasignar && $nivelActual < 3;
                            ?>
                            <?php if ($puedeAsignar || $puedeAuto): ?>
                                <div class="mt-3 pt-3 border-top d-grid gap-2">
                                    <?php if ($puedeAsignar): ?>
                                    <button class="btn btn-outline-primary btn-sm w-100 fw-semibold" data-bs-toggle="modal" data-bs-target="#modalAsignar">
                                        <i class="bi bi-person-check me-1"></i> Asignar Técnico
                                    </button>
                                    <?php endif; ?>
                                    <?php if ($puedeAuto): ?>
                                    <form action="<?= base_url('/tickets/asignar-automatico') ?>" method="post">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id_ticket" value="<?= (int)$ticket['id_ticket'] ?>">
                                        <button type="submit" class="btn btn-outline-success btn-sm w-100 fw-semibold">
                                            <svg class="icono-workflow me-1" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="8" height="8" x="3" y="3" rx="2"/><path d="M7 11v4a2 2 0 0 0 2 2h4"/><rect width="8" height="8" x="13" y="13" rx="2"/></svg> Asignación automática
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <?php if ($puedeReasignar): ?>
                                <div class="mt-3 pt-3 border-top d-grid gap-2">
                                    <button class="btn btn-warning text-dark btn-sm w-100 fw-bold" data-bs-toggle="modal" data-bs-target="#modalReasignar">
                                        <i class="bi bi-arrow-left-right me-1"></i> Reasignar Técnico
                                    </button>
                                    <?php if ($puedeEscalarAdmin): ?>
                                    <button class="btn btn-outline-warning text-dark btn-sm w-100 fw-semibold" data-bs-toggle="modal" data-bs-target="#modalEscalarAdmin">
                                        <i class="bi bi-arrow-up-circle me-1"></i> Escalar a N<?= $nivelActual + 1 ?>
                                    </button>
                                    <?php elseif ($nivelActual === 3): ?>
                                    <button class="btn btn-outline-dark btn-sm w-100 fw-semibold" data-bs-toggle="modal" data-bs-target="#modalProveedor">
                                        <i class="bi bi-building me-1"></i> Escalar a proveedor (N4)
                                    </button>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <!-- Escalamiento (solo el técnico dueño, con el ticket En Proceso) -->
                            <?php if ($rol === 'Técnico' && (int)$ticket['id_estado'] === 2 && (int)$ticket['id_tecnico_asignado'] === (int)$id_usuario): ?>
                                <div class="mt-3 pt-3 border-top d-grid gap-2">
                                    <?php if ((int)($ticket['nivel_actual'] ?? 1) < 3): ?>
                                        <button class="btn btn-warning text-dark btn-sm w-100 fw-semibold" data-bs-toggle="modal" data-bs-target="#modalEscalar">
                                            <i class="bi bi-arrow-up-circle me-1"></i> Escalar a N<?= (int)($ticket['nivel_actual'] ?? 1) + 1 ?>
                                        </button>
                                    <?php else: ?>
                                        <button class="btn btn-outline-dark btn-sm w-100 fw-semibold" data-bs-toggle="modal" data-bs-target="#modalProveedor">
                                            <i class="bi bi-building me-1"></i> Escalar a proveedor (N4)
                                        </button>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <?php
                                // Pausa / reanudación: la espera sigue siendo un subregistro de
                                // "En Proceso". El técnico ya no pausa directamente: solicita la
                                // pausa y el administrador la aprueba o rechaza.
                                $estadoActual       = (int)$ticket['id_estado'];
                                $esTecnicoDuenio    = $rol === 'Técnico' && (int)$ticket['id_tecnico_asignado'] === (int)$id_usuario;
                                $solicitudPausa     = $solicitudPausa ?? null;
                                $esperaEsProveedor  = !empty($esperaAbierta) && (int)($esperaAbierta['es_sistema'] ?? 0) === 1;
                                $puedeReanudar      = $estadoActual === 2
                                    && ($rol === 'Administrador' || $esTecnicoDuenio)
                                    && !empty($esperaAbierta);
                                $puedePausarAdmin   = $estadoActual === 2
                                    && $rol === 'Administrador'
                                    && empty($esperaAbierta)
                                    && empty($solicitudPausa)
                                    && !empty($motivosEspera);
                                $puedeSolicitarPausa = $estadoActual === 2
                                    && $esTecnicoDuenio
                                    && empty($esperaAbierta)
                                    && empty($solicitudPausa)
                                    && !empty($motivosEspera);
                            ?>

                            <?php if (!empty($solicitudPausa) && $rol === 'Administrador'): ?>
                            <div class="mt-3 pt-3 border-top">
                                <div class="alert alert-warning border-0 small mb-3">
                                    <div class="fw-bold mb-1"><i class="bi bi-hourglass-split me-1"></i>Pausa solicitada, esperando aprobación</div>
                                    <div>Solicitada por <strong><?= esc($solicitudPausa['tecnico_nombre'] ?? 'el técnico') ?></strong> el <?= esc(fecha_hora($solicitudPausa['fecha_solicitud'])) ?>.</div>
                                    <div>Motivo: <strong><?= esc($solicitudPausa['motivo_nombre'] ?? 'Motivo no disponible') ?></strong></div>
                                    <?php if (!empty($solicitudPausa['detalle'])): ?>
                                        <div class="mt-1">Detalle: <?= esc($solicitudPausa['detalle']) ?></div>
                                    <?php endif; ?>
                                </div>
                                <div class="d-grid gap-2">
                                    <form action="<?= base_url('/tickets/pausa/aprobar') ?>" method="post">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id_solicitud" value="<?= (int)$solicitudPausa['id_solicitud'] ?>">
                                        <button type="submit" class="btn btn-success btn-sm w-100 fw-semibold">
                                            <i class="bi bi-check2-circle me-1"></i> Aprobar pausa
                                        </button>
                                    </form>
                                    <button type="button" class="btn btn-outline-danger btn-sm w-100 fw-semibold"
                                            data-bs-toggle="modal" data-bs-target="#modalRechazarPausa">
                                        <i class="bi bi-x-circle me-1"></i> Rechazar solicitud
                                    </button>
                                </div>
                            </div>
                            <?php elseif (!empty($solicitudPausa) && $esTecnicoDuenio): ?>
                            <div class="mt-3 pt-3 border-top">
                                <div class="alert alert-info border-0 small mb-0 py-2">
                                    <div class="fw-bold mb-1"><i class="bi bi-hourglass-split me-1"></i>Pausa solicitada, esperando aprobación.</div>
                                    <div>Motivo: <strong><?= esc($solicitudPausa['motivo_nombre'] ?? 'Motivo no disponible') ?></strong></div>
                                    <?php if (!empty($solicitudPausa['detalle'])): ?>
                                        <div>Detalle: <?= esc($solicitudPausa['detalle']) ?></div>
                                    <?php endif; ?>
                                    <div class="text-muted mt-1">Solicitada el <?= esc(fecha_hora($solicitudPausa['fecha_solicitud'])) ?>.</div>
                                </div>
                            </div>
                            <?php endif; ?>

                            <?php if ($puedeReanudar): ?>
                            <div class="mt-3 pt-3 border-top d-grid gap-2">
                                <?php if ($esperaEsProveedor): ?>
                                    <div class="alert alert-info small mb-0 py-2">
                                        <i class="bi bi-building me-1"></i>
                                        En espera del proveedor<?= !empty($esperaAbierta['motivo_nombre']) ? ' (' . esc($esperaAbierta['motivo_nombre']) . ')' : '' ?>.
                                        Cierra el caso con proveedor para reanudar la atención.
                                    </div>
                                <?php else: ?>
                                    <form action="<?= base_url('/tickets/reanudar') ?>" method="post">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id_ticket" value="<?= (int)$ticket['id_ticket'] ?>">
                                        <input type="hidden" name="id_espera" value="<?= (int)$esperaAbierta['id_espera'] ?>">
                                        <button type="submit" class="btn btn-success btn-sm w-100 fw-semibold">
                                            <i class="bi bi-play-circle me-1"></i> Reanudar atención
                                        </button>
                                    </form>
                                    <div class="small text-muted text-center">
                                        En espera por «<?= esc($esperaAbierta['motivo_nombre'] ?? 'motivo') ?>» desde <?= esc(fecha_hora($esperaAbierta['fecha_inicio'])) ?>.
                                    </div>
                                <?php endif; ?>
                            </div>
                            <?php elseif ($puedePausarAdmin): ?>
                            <div class="mt-3 pt-3 border-top d-grid gap-2">
                                <button type="button" class="btn btn-outline-info btn-sm w-100 fw-semibold" data-bs-toggle="modal" data-bs-target="#modalEspera">
                                    <i class="bi bi-pause-circle me-1"></i> Poner en espera
                                </button>
                                <div class="small text-muted text-center">La espera no cambia el estado En Proceso; solo registra el tiempo detenido.</div>
                            </div>
                            <?php elseif ($puedeSolicitarPausa): ?>
                            <div class="mt-3 pt-3 border-top d-grid gap-2">
                                <button type="button" class="btn btn-outline-warning text-dark btn-sm w-100 fw-semibold" data-bs-toggle="modal" data-bs-target="#modalSolicitarPausa">
                                    <i class="bi bi-pause-circle me-1"></i> Solicitar pausa
                                </button>
                                <div class="small text-muted text-center">El administrador debe aprobar la pausa antes de que el ticket quede en espera.</div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- ACCIÓN: Formulario de Solución (solo el técnico asignado, cuando el ticket está En Proceso) -->
                    <?php
                        $puedeResolver = (int)$ticket['id_estado'] === 2
                            && $rol === 'Técnico' && (int)$ticket['id_tecnico_asignado'] === (int)$id_usuario;

                        // Si ya se cerró un caso con proveedor, se precarga su respuesta
                        // en el formulario para que el técnico no la reescriba.
                        $solucionProveedorSugerida = '';
                        foreach ($proveedores as $p) {
                            if (($p['estado'] ?? 'abierto') === 'cerrado'
                                && trim((string)($p['solucion_proveedor'] ?? '')) !== '') {
                                $solucionProveedorSugerida = trim((string)$p['solucion_proveedor']);
                            }
                        }
                    ?>
                    <?php if ((int)$ticket['id_estado'] === 2 && !$puedeResolver): ?>
                    <div class="alert alert-info border-0 shadow-sm">
                        <div class="d-flex align-items-center">
                            <i class="bi bi-tools fs-3 text-info me-3"></i>
                            <div>
                                <h6 class="fw-bold mb-1">En Proceso</h6>
                                <p class="small mb-0 text-dark">
                                    <?= esc(nombre_con_rol($ticket['tecnico_nombre'], 'Técnico')) ?> está trabajando en la solución.
                                </p>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php if ($puedeResolver): ?>
                    <div class="card shadow-sm border-0 mb-4">
                        <div class="card-header bg-white pt-3 pb-2 border-bottom text-start">
                            <h6 class="fw-bold mb-0 text-success"><i class="bi bi-tools me-2"></i>Aplicar Solución Técnica</h6>
                        </div>
                        <div class="card-body p-4">
                            <form action="<?= base_url('/tickets/resolver') ?>" method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id_ticket" value="<?= esc($ticket['id_ticket']) ?>">
                                
                                <small class="text-muted mb-3 d-block">
                                    <i class="bi bi-info-circle"></i> Al registrar la solución, el ticket pasará al estado <strong>Resuelto</strong> y se notificará al solicitante para su validación final.
                                </small>
                                
                                <?php if ($solucionProveedorSugerida !== ''): ?>
                                <div class="alert alert-info py-2 small">
                                    <i class="bi bi-building me-1"></i>
                                    Se precargó la respuesta del proveedor. Revísala y ajústala antes de registrar la solución definitiva.
                                </div>
                                <?php endif; ?>
                                <div class="mb-3">
                                    <label class="form-label fw-semibold" for="solucion_aplicada">Detalle la solución aplicada <span class="text-danger">*</span></label>
                                    <textarea class="form-control" id="solucion_aplicada" name="solucion_aplicada" rows="4" minlength="20" maxlength="5000" placeholder="Ej: Se reemplazó el cable de red y se reconfiguró la IP estática del equipo..." required><?= esc($solucionProveedorSugerida) ?></textarea>
                                    <div class="form-text">Entre 20 y 5000 caracteres.</div>
                                </div>
                                
                                <div class="d-grid">
                                    <button type="submit" class="btn btn-success fw-bold">
                                        <i class="bi bi-check-circle me-1"></i> Marcar como Resuelto
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- ACCIÓN: Validación y Cierre (Para el Solicitante o Admin cuando el ticket está Resuelto) -->
                    <?php if ((int)$ticket['id_estado'] === 3): ?>
                    <div class="card shadow-sm border-0 mb-4">
                        <div class="card-header bg-white pt-3 pb-2 border-bottom text-start">
                            <h6 class="fw-bold mb-0 text-success"><i class="bi bi-check2-circle me-2"></i>Confirmación de Cierre del Ticket</h6>
                        </div>
                        <div class="card-body p-4">
                            <p class="text-muted small mb-3">
                                El técnico ha indicado que el problema fue solucionado. Si confirmas que todo funciona correctamente, procede a cerrar el ticket.
                            </p>
                            
                            <?php // Solo quien creó el ticket puede confirmar y cerrarlo ?>
                            <?php if ((int)$ticket['id_solicitante'] === (int)$id_usuario): ?>
                                <form action="<?= base_url('/tickets/cerrar') ?>" method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id_ticket" value="<?= esc($ticket['id_ticket']) ?>">
                                    <div class="d-grid gap-2">
                                        <button type="submit" class="btn btn-success fw-bold btn-lg">
                                            <i class="bi bi-check-all me-1"></i> Confirmar y Cerrar Ticket
                                        </button>
                                    </div>
                                </form>
                            <?php else: ?>
                                <div class="alert alert-info small mb-0">
                                    <i class="bi bi-hourglass-split me-1"></i> Esperando que el solicitante (<strong><?= esc($ticket['solicitante_nombre']) ?></strong>) confirme y cierre el ticket.
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- ESTADO FINAL: Ticket Cerrado -->
                    <?php if ((int)$ticket['id_estado'] === 4): ?>
                    <div class="alert alert-secondary border-0 shadow-sm">
                        <div class="d-flex align-items-center">
                            <i class="bi bi-shield-check fs-2 text-success me-3"></i>
                            <div>
                                <h6 class="fw-bold mb-1">Ticket Finalizado y Cerrado</h6>
                                <p class="small mb-0 text-muted">Cerrado el <?= esc(fecha_texto($ticket['fecha_cierre'])) ?> por <?= esc(nombre_con_rol($ticket['solicitante_nombre'], $ticket['solicitante_rol'])) ?>. La solución ha sido archivada en la base de conocimientos.</p>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- ESTADO INICIAL: Ticket Pendiente -->
                    <?php if ((int)$ticket['id_estado'] === 1): ?>
                    <div class="alert alert-warning border-0 shadow-sm">
                        <div class="d-flex align-items-center">
                            <i class="bi bi-hourglass-top fs-3 text-warning me-3"></i>
                            <div>
                                <h6 class="fw-bold mb-1">En Cola de Espera</h6>
                                <p class="small mb-0 text-dark">El ticket está pendiente de asignación por parte del administrador.</p>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                </div>
            </div>
            
            <div class="mt-2">
                <a href="<?= base_url('/tickets/mis-tickets') ?>" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left"></i> Volver a Mis Tickets
                </a>
            </div>

        </div>
    </div>
<?= $this->endSection() ?>

<?= $this->section('modales') ?>
<?php
    // Modal para registrar una espera manual (solo Administrador).
    // El Técnico ya no pausa directamente: usa "Solicitar pausa".
    $solicitudPausa = $solicitudPausa ?? null;
    $puedePonerEspera = (int)$ticket['id_estado'] === 2
        && empty($esperaAbierta)
        && empty($solicitudPausa)
        && !empty($motivosEspera)
        && $rol === 'Administrador';
    $puedeSolicitarPausaModal = (int)$ticket['id_estado'] === 2
        && empty($esperaAbierta)
        && empty($solicitudPausa)
        && !empty($motivosEspera)
        && $rol === 'Técnico'
        && (int)$ticket['id_tecnico_asignado'] === (int)$id_usuario;
?>
<?php if ($puedePonerEspera): ?>
<div class="modal fade" id="modalEspera" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="<?= base_url('/tickets/poner-en-espera') ?>" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="id_ticket" value="<?= (int)$ticket['id_ticket'] ?>">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Poner el ticket en espera</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-3">
                        El ticket seguirá <strong>En Proceso</strong> y su técnico actual no cambia. Solo se registra el motivo
                        y el tiempo detenido; <strong>no se adjuntan archivos ni imágenes</strong>.
                        La pausa es un control operativo: <strong>el SLA global y el OLA siguen corriendo</strong>.
                    </p>
                    <div class="mb-3">
                        <label class="form-label fw-bold" for="id_motivo_espera">Motivo <span class="text-danger">*</span></label>
                        <select class="form-select" id="id_motivo_espera" name="id_motivo" required>
                            <option value="" selected disabled>Selecciona un motivo...</option>
                            <?php foreach ($motivosEspera as $motivo): ?>
                                <option value="<?= (int)$motivo['id_motivo'] ?>"><?= esc($motivo['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-1">
                        <label class="form-label small fw-semibold text-muted mb-1">Detalle (opcional)</label>
                        <textarea class="form-control" name="detalle" rows="2" maxlength="255"
                                  placeholder="Ej: se pidió al usuario confirmar el número de equipo afectado"></textarea>
                        <div class="form-text">Máximo 255 caracteres. Es solo texto: no se adjuntan archivos.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-info fw-bold text-dark">Poner en espera</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($puedeSolicitarPausaModal): ?>
<!-- Modal Solicitar pausa (técnico dueño) -->
<div class="modal fade" id="modalSolicitarPausa" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="<?= base_url('/tickets/solicitar-pausa') ?>" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="id_ticket" value="<?= (int)$ticket['id_ticket'] ?>">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Solicitar pausa del ticket</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-3">
                        El ticket seguirá <strong>En Proceso</strong> y no se pausará todavía. El administrador debe
                        aprobar la solicitud para que se abra la espera. Si la política del ticket lo define, el SLA
                        se extenderá al reanudar.
                    </p>
                    <div class="mb-3">
                        <label class="form-label fw-bold" for="id_motivo_solicitud">Motivo <span class="text-danger">*</span></label>
                        <select class="form-select" id="id_motivo_solicitud" name="id_motivo" required>
                            <option value="" selected disabled>Selecciona un motivo...</option>
                            <?php foreach ($motivosEspera as $motivo): ?>
                                <option value="<?= (int)$motivo['id_motivo'] ?>"><?= esc($motivo['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-1">
                        <label class="form-label small fw-semibold text-muted mb-1">Detalle (opcional)</label>
                        <textarea class="form-control" name="detalle" rows="2" maxlength="1000"
                                  placeholder="Ej: se espera la confirmación del usuario para continuar"></textarea>
                        <div class="form-text">Máximo 1000 caracteres.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-warning text-dark fw-bold">Solicitar pausa</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if (!empty($solicitudPausa) && $rol === 'Administrador'): ?>
<!-- Modal Rechazar solicitud de pausa (Administrador) -->
<div class="modal fade" id="modalRechazarPausa" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="<?= base_url('/tickets/pausa/rechazar') ?>" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="id_solicitud" value="<?= (int)$solicitudPausa['id_solicitud'] ?>">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Rechazar solicitud de pausa</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-3">
                        Solicitud de <strong><?= esc($solicitudPausa['tecnico_nombre'] ?? 'el técnico') ?></strong>
                        por «<?= esc($solicitudPausa['motivo_nombre'] ?? 'motivo') ?>».
                        El ticket seguirá En Proceso y no se abrirá ninguna espera.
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
<?php endif; ?>

<!-- Modal Asignar Técnico (Administrador) -->
<?php if ($rol === 'Administrador'): ?>
<div class="modal fade" id="modalAsignar" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="<?= base_url('/tickets/asignar') ?>" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="id_ticket" value="<?= esc($ticket['id_ticket']) ?>">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Asignar Técnico</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-3">
                        Ticket en <strong>N<?= (int)($ticket['nivel_actual'] ?? 1) ?></strong>.
                        Solo se pueden elegir técnicos de ese nivel.
                    </p>
                    <?php if ((int)$ticket['id_estado'] === 2 && !empty($tecnicoActualNoDisponible)): ?>
                    <div class="alert alert-warning small py-2">
                        <i class="bi bi-exclamation-triangle me-1"></i>
                        El técnico actual está <strong>No disponible</strong>. Indica el motivo del cambio.
                    </div>
                    <?php endif; ?>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Seleccionar Técnico <span class="text-danger">*</span></label>
                        <select class="form-select" name="id_tecnico" required>
                            <option value="" disabled selected>Selecciona un técnico...</option>
                            <?php if (!empty($tecnicos)): ?>
                                <?php foreach ($tecnicos as $tec): ?>
                                    <?php $mismoNivel = (int)($tec['nivel_soporte'] ?? 1) === (int)($ticket['nivel_actual'] ?? 1); ?>
                                    <?php $noDisponible = (int)($tec['disponible'] ?? 1) !== 1; ?>
                                    <option value="<?= esc($tec['id_usuario']) ?>"
                                        <?= ((int)($ticket['id_tecnico_asignado'] ?? 0) === (int)$tec['id_usuario']) ? 'selected' : '' ?>
                                        <?= (!$mismoNivel || $noDisponible) ? 'disabled' : '' ?>>
                                        <?= esc($tec['nombre_completo']) ?> · N<?= (int)($tec['nivel_soporte'] ?? 1) ?><?= $noDisponible ? ' · No disponible' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="mb-1">
                        <?php $motivoObligatorio = (int)$ticket['id_estado'] === 2; ?>
                        <label class="form-label small fw-semibold text-muted mb-1">
                            Motivo <?= $motivoObligatorio ? '<span class="text-danger">*</span>' : '(opcional)' ?>
                        </label>
                        <input type="text" class="form-control form-control-sm" name="motivo" maxlength="255"
                               <?= $motivoObligatorio ? 'required' : '' ?>
                               placeholder="<?= $motivoObligatorio ? 'Ej: técnico ausente por vacaciones' : 'Ej: especialidad del técnico' ?>">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary fw-bold">Guardar Asignación</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php if ((int)$ticket['id_estado'] === 2 && !empty($ticket['id_tecnico_asignado'])): ?>
<!-- Modal Reasignar Técnico (Administrador) -->
<div class="modal fade" id="modalReasignar" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="<?= base_url('/tickets/reasignar') ?>" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="id_ticket" value="<?= esc($ticket['id_ticket']) ?>">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Reasignar Ticket #<?= esc($ticket['codigo_ticket']) ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-3">
                        Ticket en <strong>N<?= (int)($ticket['nivel_actual'] ?? 1) ?></strong>.
                        Solo se pueden elegir técnicos activos, disponibles y de ese mismo nivel.
                    </p>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Nuevo técnico <span class="text-danger">*</span></label>
                        <select class="form-select" name="id_tecnico" required>
                            <option value="" selected disabled>Selecciona un técnico...</option>
                            <?php if (!empty($tecnicos)): ?>
                                <?php foreach ($tecnicos as $tec): ?>
                                    <?php
                                        $esActual     = (int)($ticket['id_tecnico_asignado'] ?? 0) === (int)$tec['id_usuario'];
                                        $mismoNivel   = (int)($tec['nivel_soporte'] ?? 1) === (int)($ticket['nivel_actual'] ?? 1);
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

<?php if ((int)($ticket['nivel_actual'] ?? 1) < 3): ?>
<!-- Modal Escalar de Nivel (Administrador) -->
<div class="modal fade" id="modalEscalarAdmin" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="<?= base_url('/tickets/escalar') ?>" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="id_ticket" value="<?= esc($ticket['id_ticket']) ?>">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Escalar a N<?= (int)($ticket['nivel_actual'] ?? 1) + 1 ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-3">
                        El ticket sube de <strong>N<?= (int)($ticket['nivel_actual'] ?? 1) ?></strong> a
                        <strong>N<?= (int)($ticket['nivel_actual'] ?? 1) + 1 ?></strong> y se asigna al técnico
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
<?php endif; ?>

<?php if ($rol === 'Técnico' && (int)$ticket['id_estado'] === 2 && (int)$ticket['id_tecnico_asignado'] === (int)$id_usuario && (int)($ticket['nivel_actual'] ?? 1) < 3): ?>
<!-- Modal Escalar de Nivel (técnico dueño) -->
<div class="modal fade" id="modalEscalar" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="<?= base_url('/tickets/escalar') ?>" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="id_ticket" value="<?= esc($ticket['id_ticket']) ?>">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Escalar a N<?= (int)($ticket['nivel_actual'] ?? 1) + 1 ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-3">
                        El ticket sube de <strong>N<?= (int)($ticket['nivel_actual'] ?? 1) ?></strong> a
                        <strong>N<?= (int)($ticket['nivel_actual'] ?? 1) + 1 ?></strong> y se asigna al técnico
                        disponible de ese nivel con menor carga. El SLA no se reinicia.
                    </p>
                    <label class="form-label fw-bold">Motivo del escalamiento <span class="text-danger">*</span></label>
                    <textarea class="form-control" name="motivo" rows="3" maxlength="255" required placeholder="Ej: se requiere especialista en redes..."></textarea>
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

<?php
    $puedeEscalarProveedorModal = (int)$ticket['id_estado'] === 2
        && (int)($ticket['nivel_actual'] ?? 1) === 3
        && !empty($ticket['id_tecnico_asignado'])
        && ($rol === 'Administrador' || ($rol === 'Técnico' && (int)$ticket['id_tecnico_asignado'] === (int)$id_usuario));
?>
<?php if ($puedeEscalarProveedorModal): ?>
<!-- Modal Escalar a Proveedor (N4) -->
<div class="modal fade" id="modalProveedor" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="<?= base_url('/tickets/escalar-proveedor') ?>" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="id_ticket" value="<?= esc($ticket['id_ticket']) ?>">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Escalar a Proveedor (N4)</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-3">
                        Se abre un caso con el proveedor. El ticket sigue en <strong>N3</strong>, con el mismo
                        técnico y el mismo SLA. Cuando el proveedor responda, registra el cierre del caso y luego
                        la solución definitiva del ticket.
                    </p>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Proveedor <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="proveedor" maxlength="150" required placeholder="Ej: Proveedor de internet">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Número de caso <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="numero_caso" maxlength="100" required placeholder="Ej: CASO-12345">
                    </div>
                    <div class="mb-1">
                        <label class="form-label fw-bold">Motivo <span class="text-danger">*</span></label>
                        <textarea class="form-control" name="motivo" rows="3" maxlength="255" required placeholder="Ej: falla física que requiere reemplazo del equipo..."></textarea>
                        <div class="form-text">Máximo 255 caracteres.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary fw-bold">Registrar Caso</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<?php if ($sla !== null && !$sla['detenido']): ?>
<!-- Refresco del SLA cada minuto sin recargar (el cálculo oficial se hace en el servidor en cada F5) -->
<script>
(function () {
    var box = document.getElementById('slaControl');
    if (!box || box.dataset.detenido === '1') return;

    var vence = parseInt(box.dataset.vence, 10);
    var creado = parseInt(box.dataset.creado, 10);

    function formatoMinutos(min) {
        min = Math.max(0, Math.floor(min));
        var dias = Math.floor(min / 1440), horas = Math.floor((min % 1440) / 60), mins = min % 60;
        var partes = [];
        if (horas > 0) partes.push(horas + ' h');
        if (mins > 0 || (dias === 0 && horas === 0)) partes.push(mins + ' min');
        var texto = partes.join(' ');
        if (dias > 0) {
            var d = dias + (dias === 1 ? ' día' : ' días');
            texto = texto === '' ? d : d + ', ' + texto;
        }
        return texto;
    }

    function actualizar() {
        var ahora = Date.now();
        var total = Math.max(1, Math.floor((vence - creado) / 60000));
        var transcurrido = Math.max(0, Math.floor((ahora - creado) / 60000));
        var restante = Math.trunc((vence - ahora) / 60000);
        var porcentaje = Math.min(100, Math.round(transcurrido / total * 100));
        var vencido = ahora > vence;

        document.getElementById('slaRestante').innerHTML = vencido
            ? '<strong class="text-danger">¡SLA vencido hace ' + formatoMinutos(-restante) + '!</strong>'
            : 'Tiempo restante: <strong>' + formatoMinutos(restante) + '</strong>';
        document.getElementById('slaTranscurrido').textContent = formatoMinutos(transcurrido);
        document.getElementById('slaPorcentaje').textContent = porcentaje + '%';

        var barra = document.getElementById('slaBarra');
        barra.style.width = porcentaje + '%';
        barra.className = 'progress-bar ' + (vencido ? 'bg-danger' : (porcentaje > 75 ? 'bg-warning' : 'bg-success'));
    }

    setInterval(actualizar, 60000);
})();
</script>
<?php endif; ?>

<?php
    $olaJsInicio = !empty($visitaOlaActual['fecha_inicio']) ? strtotime((string)$visitaOlaActual['fecha_inicio']) : false;
    $olaJsVence  = !empty($visitaOlaActual['fecha_vencimiento_ola']) ? strtotime((string)$visitaOlaActual['fecha_vencimiento_ola']) : false;
?>
<?php if ($olaJsInicio !== false && $olaJsVence !== false): ?>
<script>
(function () {
    var box = document.getElementById('olaControl');
    if (!box) return;

    var inicio = parseInt(box.dataset.inicio, 10);
    var vence  = parseInt(box.dataset.vence, 10);
    if (!inicio || !vence) return;

    function formatoMinutosOla(min) {
        min = Math.max(0, Math.floor(min));
        var dias = Math.floor(min / 1440), horas = Math.floor((min % 1440) / 60), mins = min % 60;
        var partes = [];
        if (horas > 0) partes.push(horas + ' h');
        if (mins > 0 || (dias === 0 && horas === 0)) partes.push(mins + ' min');
        var texto = partes.join(' ');
        if (dias > 0) {
            var d = dias + (dias === 1 ? ' día' : ' días');
            texto = texto === '' ? d : d + ', ' + texto;
        }
        return texto;
    }

    function actualizarOla() {
        var ahora = Date.now();
        var total = Math.max(1, Math.floor((vence - inicio) / 60000));
        var transcurrido = Math.max(0, Math.floor((ahora - inicio) / 60000));
        var restante = Math.trunc((vence - ahora) / 60000);
        var porcentaje = Math.min(100, Math.round(transcurrido / total * 100));
        var vencido = ahora > vence;

        var texto = document.getElementById('olaRestante');
        if (texto) {
            texto.innerHTML = vencido
                ? '<strong class="text-danger">OLA vencido hace ' + formatoMinutosOla(-restante) + '</strong>'
                : 'Tiempo restante: <strong>' + formatoMinutosOla(restante) + '</strong>';
        }

        var pct = document.getElementById('olaPorcentaje');
        if (pct) pct.textContent = porcentaje + '%';

        var barra = document.getElementById('olaBarra');
        if (barra) {
            barra.style.width = porcentaje + '%';
            barra.className = 'progress-bar ' + (vencido ? 'bg-danger' : (porcentaje > 75 ? 'bg-warning' : 'bg-success'));
        }
    }

    setInterval(actualizarOla, 60000);
})();
</script>
<?php endif; ?>
<?= $this->endSection() ?>
