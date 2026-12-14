<?= $this->extend('layout/principal') ?>
<?php
$this->setVar('menuActivo', 'tickets');
$this->setVar('topbar', ['pageTitle' => 'Nuevo Ticket']);
?>

<?= $this->section('titulo') ?>Nuevo Ticket - HelpDesk TI<?= $this->endSection() ?>

<?= $this->section('contenido') ?>

    <!-- ================================================= -->
    <!-- CONTENIDO -->
    <!-- ================================================= -->
    <div class="content">
        <div class="container-fluid p-0">
            <div class="row justify-content-center">
                <div class="col-md-8">
                    <div class="card shadow-sm border-0 mt-2">
                        <div class="card-header bg-white pt-4 pb-3 border-bottom-0 text-center">
                            <h3 class="fw-bold mb-1">Registrar Nuevo Ticket</h3>
                            <p class="text-muted mb-0">Por favor, detalla tu problema para que el equipo técnico pueda ayudarte.</p>
                        </div>
                        <div class="card-body p-4">
                            <form action="<?= base_url('/tickets/crear') ?>" method="post">
                                <?= csrf_field() ?>
                                <!-- identifica este formulario: aunque se envíe varias veces, crea un solo ticket -->
                                <input type="hidden" name="token_envio" value="<?= esc($tokenEnvio ?? '') ?>">
                                
                                <div class="mb-3">
                                    <label class="form-label fw-bold" for="id_area_afectada">¿Con qué servicio o sistema tienes el problema? <span class="text-danger">*</span></label>
                                    <select class="form-select" id="id_area_afectada" name="id_area_afectada" required>
                                        <option value="" selected disabled>Selecciona el servicio o sistema...</option>
                                        <?php if (!empty($areas)): ?>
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
                                                    <option value="<?= esc($area['id_area']) ?>"><?= esc($area['nombre']) ?></option>
                                                <?php endforeach; ?>
                                            </optgroup>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <option value="1">Soporte TI (Equipos y Hardware)</option>
                                            <option value="2">Redes y Conectividad (Internet/WiFi)</option>
                                            <option value="3">Sistemas ERP (Cuentas y Software)</option>
                                        <?php endif; ?>
                                    </select>
                                </div>

                                <?php if (($rol ?? '') === 'Solicitante'): ?>
                                <input type="hidden" name="id_empresa" value="<?= (int)$idEmpresaSesion ?>">
                                <div class="alert alert-light border small py-2 mb-3">
                                    <i class="bi bi-building me-1"></i> Empresa:
                                    <strong><?= esc($empresa ?? '') ?></strong>
                                </div>
                                <?php else: ?>
                                <div class="mb-3">
                                    <label class="form-label fw-bold" for="id_empresa">Empresa <span class="text-danger">*</span></label>
                                    <select class="form-select" id="id_empresa" name="id_empresa" required>
                                        <option value="" selected disabled>Selecciona la empresa...</option>
                                        <?php foreach ($empresas ?? [] as $emp): ?>
                                            <option value="<?= (int)$emp['id_empresa'] ?>"><?= esc($emp['nombre']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <?php endif; ?>

                                <div class="mb-3">
                                    <label class="form-label fw-bold" for="asunto">Asunto breve <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="asunto" name="asunto" value="<?= esc(old('asunto', $asuntoPrellenado ?? '')) ?>" placeholder="Ej: No me enciende el computador o no tengo internet" required minlength="30" maxlength="200" aria-describedby="ayudaAsunto ayudaAsuntoCorto">
                                    <div class="form-text" id="ayudaAsunto">Entre 30 y 200 caracteres. Los detalles van en la descripción.</div>
                                    <div class="invalid-feedback" id="avisoAsuntoCorto">
                                        El asunto debe tener al menos 30 caracteres. Sé un poco más específico.
                                    </div>
                                    <div class="small text-muted mt-1" id="contadorAsunto" aria-live="polite"></div>

                                    <!-- Sugerencias de autoservicio (N0) mientras escribe el asunto -->
                                    <div id="sugerenciasKb" class="mt-2 d-none">
                                        <div class="small text-muted mb-1"><i class="bi bi-lightbulb me-1"></i> Quizás ya está resuelto:</div>
                                        <div class="list-group list-group-flush" id="listaSugerencias"></div>
                                    </div>
                                </div>

                                <!--
                                    El usuario describe su situación; el sistema calcula la prioridad (TicketModel::calcularPrioridad).
                                    Los valores internos no cambian: dos opciones pueden compartir el mismo valor.
                                -->
                                <div class="mb-3">
                                    <label class="form-label fw-bold" for="nivel_impacto">¿A quiénes está afectando este problema? <span class="text-danger">*</span></label>
                                    <select class="form-select" id="nivel_impacto" name="nivel_impacto" required aria-describedby="ayudaImpacto">
                                        <option value="" selected disabled>Selecciona una opción...</option>
                                        <option value="bajo">Solo a mí</option>
                                        <option value="medio">A varias personas de mi área</option>
                                        <option value="alto">A toda mi área o a varias áreas</option>
                                        <option value="alto">A gran parte de la institución</option>
                                    </select>
                                    <div class="form-text" id="ayudaImpacto">Indica cuántas personas o qué grupo de trabajo tienen el mismo problema.</div>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-bold" for="nivel_urgencia">¿Cómo afecta este problema a tu trabajo? <span class="text-danger">*</span></label>
                                    <select class="form-select" id="nivel_urgencia" name="nivel_urgencia" required aria-describedby="ayudaUrgencia">
                                        <option value="" selected disabled>Selecciona una opción...</option>
                                        <option value="baja">Puedo seguir trabajando con normalidad</option>
                                        <option value="media">Puedo trabajar, pero con limitaciones o de otra forma</option>
                                        <option value="alta">No puedo realizar una tarea importante y no tengo otra forma de hacerla</option>
                                        <option value="alta">No puedo continuar con mi trabajo</option>
                                    </select>
                                    <div class="form-text" id="ayudaUrgencia">Considera si puedes seguir trabajando y si tienes otra forma de realizar la tarea.</div>
                                </div>

                                <div class="mb-4">
                                    <label class="form-label fw-bold" for="descripcion">Descripción detallada del problema <span class="text-danger">*</span></label>
                                    <textarea class="form-control" id="descripcion" name="descripcion" rows="5" placeholder="Describe qué estabas haciendo y qué error apareció en pantalla..." required></textarea>
                                </div>

                                <div class="d-grid gap-2">
                                    <button type="submit" class="btn btn-primary btn-lg fw-bold">
                                        <i class="bi bi-send me-1"></i> Enviar Ticket de Soporte
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
// Sugerencias de autoservicio (N0): al escribir el asunto se buscan artículos
// públicos relacionados. El usuario puede abrirlos antes de enviar el ticket.
(function () {
    var input = document.getElementById('asunto');
    var caja  = document.getElementById('sugerenciasKb');
    var lista = document.getElementById('listaSugerencias');
    if (!input || !caja || !lista) return;

    var temporizador = null;
    var ultimaConsulta = '';

    function limpiar() {
        lista.innerHTML = '';
        caja.classList.add('d-none');
    }

    function pintar(items) {
        lista.innerHTML = '';
        if (!items.length) {
            caja.classList.add('d-none');
            return;
        }
        items.forEach(function (it) {
            var a = document.createElement('a');
            a.href = it.url;
            a.target = '_blank';
            a.rel = 'noopener';
            a.className = 'list-group-item list-group-item-action py-2 small';
            a.innerHTML = '<span class="badge bg-primary me-2">' + it.codigo + '</span>';
            a.appendChild(document.createTextNode(it.titulo));
            lista.appendChild(a);
        });
        caja.classList.remove('d-none');
    }

    input.addEventListener('input', function () {
        var q = input.value.trim();
        clearTimeout(temporizador);

        if (q.length < 3) {
            ultimaConsulta = '';
            limpiar();
            return;
        }

        temporizador = setTimeout(function () {
            if (q === ultimaConsulta) return;
            ultimaConsulta = q;
            fetch('<?= base_url('/problemas-frecuentes/sugerencias') ?>?q=' + encodeURIComponent(q), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
                .then(function (r) { return r.ok ? r.json() : { sugerencias: [] }; })
                .then(function (data) { pintar(data.sugerencias || []); })
                .catch(limpiar);
        }, 300);
    });
})();

// Asunto mínimo de 30 caracteres: aviso inmediato y validación del navegador.
(function () {
    var campo = document.getElementById('asunto');
    var contador = document.getElementById('contadorAsunto');
    if (!campo) return;

    var MINIMO = 30;
    var MAXIMO = 200;

    function revisar() {
        var largo = campo.value.trim().length;
        var corto = largo > 0 && largo < MINIMO;

        campo.classList.toggle('is-invalid', corto);
        if (corto) {
            campo.setCustomValidity('El asunto debe tener al menos ' + MINIMO + ' caracteres.');
        } else {
            campo.setCustomValidity('');
        }

        if (contador) {
            if (largo === 0) {
                contador.textContent = 'Mínimo ' + MINIMO + ' caracteres.';
                contador.className = 'small text-muted mt-1';
            } else if (corto) {
                contador.textContent = 'Faltan ' + (MINIMO - largo) + ' caracteres para el mínimo.';
                contador.className = 'small text-danger mt-1 fw-semibold';
            } else {
                contador.textContent = largo + ' de ' + MAXIMO + ' caracteres.';
                contador.className = 'small text-success mt-1';
            }
        }
    }

    campo.addEventListener('input', revisar);
    campo.addEventListener('blur', revisar);
    revisar();

    // Si el navegador no aplica minlength (o el valor viene precargado), el submit
    // se detiene igualmente y se marca el campo.
    var formulario = campo.form;
    if (formulario) {
        formulario.addEventListener('submit', function (e) {
            revisar();
            if (campo.value.trim().length < MINIMO) {
                e.preventDefault();
                campo.reportValidity();
                campo.focus();
            }
        });
    }
})();
</script>
<?= $this->endSection() ?>
