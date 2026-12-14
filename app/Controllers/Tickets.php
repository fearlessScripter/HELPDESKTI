<?php

namespace App\Controllers;

use App\Models\TicketModel;
use App\Models\UsuarioModel;
use App\Models\AreaModel;
use App\Models\EmpresaModel;
use App\Models\HistorialTicketModel;
use App\Models\NotificacionModel;
use App\Models\BaseConocimientoModel;
use App\Models\EstadoTicketModel;
use App\Models\PrioridadModel;
use App\Models\TicketAsignacionModel;
use App\Models\TicketProveedorModel;
use App\Models\MotivoEsperaModel;
use App\Models\TicketPausaSolicitudModel;
use App\Models\ConfiguracionModel;
use App\Libraries\Notificador;
use App\Libraries\AsignadorTickets;
use App\Libraries\CicloVida;
use App\Libraries\OlaVisitas;
use App\Libraries\PoliticasSla;
use Config\Enrutamiento;
use Config\Notificaciones;

class Tickets extends BaseController
{
    protected TicketModel $ticketModel;
    protected UsuarioModel $usuarioModel;
    protected AreaModel $areaModel;
    protected HistorialTicketModel $historialModel;
    protected NotificacionModel $notificacionModel;
    protected BaseConocimientoModel $kbModel;
    protected Notificador $notificador;
    protected AsignadorTickets $asignador;
    protected TicketAsignacionModel $asignacionModel;
    protected TicketProveedorModel $proveedorModel;
    protected MotivoEsperaModel $motivoEsperaModel;
    protected TicketPausaSolicitudModel $pausaSolicitudModel;
    protected CicloVida $cicloVida;
    protected OlaVisitas $olaVisitas;
    protected PoliticasSla $politicasSla;

    /** Longitud máxima del motivo en asignaciones y escalamientos (nivel y proveedor). */
    private const MAX_MOTIVO = 255;

    /**
     * Obtiene los porcentajes de aviso SLA/OLA que se registrarán en el ticket al momento de su creación.
     * Estos valores se mantienen como referencia para el seguimiento del ticket, aunque la configuración general sea modificada posteriormente.
     *
     * @return array{sla:int, ola:int}
     */
    private function umbralesAviso(): array
    {
        $configuracion = new ConfiguracionModel();
        $sla = $configuracion->entero('sla.aviso_porcentaje', (int)config(Notificaciones::class)->slaPorcentajeAviso);
        $ola = $configuracion->entero('ola.aviso_porcentaje', (int)config(Enrutamiento::class)->olaAvisoPorcentaje);

        return [
            'sla' => max(1, min(99, $sla)),
            'ola' => max(1, min(99, $ola)),
        ];
    }

    /**
     * Texto breve con el OLA configurado por nivel para el historial.
     */
    private function textoOlaPolitica(array $politica): string
    {
        $partes = [];
        foreach ([1 => 'N1', 2 => 'N2', 3 => 'N3'] as $nivel => $etiqueta) {
            $minutos = $politica['ola_minutos_n' . $nivel] ?? null;
            $partes[] = $etiqueta . ': ' . ($minutos !== null ? $minutos . ' min' : 'pendiente');
        }

        return implode(', ', $partes);
    }

    public function __construct()
    {
        $this->notificador       = new Notificador();
        $this->ticketModel       = new TicketModel();
        $this->usuarioModel      = new UsuarioModel();
        $this->areaModel         = new AreaModel();
        $this->historialModel    = new HistorialTicketModel();
        $this->notificacionModel = new NotificacionModel();
        $this->kbModel           = new BaseConocimientoModel();
        $this->asignador         = new AsignadorTickets($this->ticketModel, $this->usuarioModel, $this->notificador);
        $this->asignacionModel   = new TicketAsignacionModel();
        $this->proveedorModel    = new TicketProveedorModel();
        $this->motivoEsperaModel = new MotivoEsperaModel();
        $this->pausaSolicitudModel = new TicketPausaSolicitudModel();
        $this->cicloVida         = new CicloVida();
        $this->olaVisitas        = new OlaVisitas($this->ticketModel);
        $this->politicasSla      = new PoliticasSla();
    }

    private function getSessionData()
    {
        $session = session();
        if (!$session->get('isLoggedIn')) {
            return null;
        }

        $idUsuario = (int)$session->get('id_usuario');
        $notificaciones = $this->notificacionModel->getPorUsuario($idUsuario, 5);
        $conteoNoLeidas = $this->notificacionModel->getConteoNoLeidas($idUsuario);

        return [
            'id_usuario'     => $idUsuario,
            'nombre'         => $session->get('nombre_completo'),
            'rol'            => $session->get('rol'),
            'id_rol'         => (int)$session->get('id_rol'),
            'correo'         => $session->get('correo'),
            'area'           => $session->get('area'),
            'id_empresa'     => (int)($session->get('id_empresa') ?? 0),
            'empresa'        => $session->get('empresa'),
            'notificaciones' => $notificaciones,
            'conteoNoLeidas' => $conteoNoLeidas,
        ];
    }

    /**
     * En registros creados antes de la corrección, el motivo de un escalamiento
     * quedó guardado dos veces: en "Ticket Escalado" y también en "Ticket Asignado"
     * o "Ticket sin asignar". Aquí se oculta la copia al mostrar el historial; el
     * dato almacenado no se modifica.
     */
    private function ocultarMotivoDuplicado(array $historial): array
    {
        $motivosEscalado = [];
        foreach ($historial as $h) {
            if (($h['accion'] ?? '') === 'Ticket Escalado'
                && preg_match('/ Motivo:\s*(.+)$/us', (string)($h['descripcion'] ?? ''), $m)) {
                $motivosEscalado[] = trim($m[1]);
            }
        }
        if ($motivosEscalado === []) {
            return $historial;
        }

        foreach ($historial as &$h) {
            $accion = (string)($h['accion'] ?? '');
            $desc   = (string)($h['descripcion'] ?? '');

            // Solo las asignaciones automáticas de un escalamiento llevan
            // "por asignación automática" y "Antes estaba con". Las reasignaciones
            // manuales conservan su motivo.
            if ($accion === 'Ticket Asignado'
                && str_contains($desc, 'por asignación automática')
                && preg_match('/ Motivo:\s*(.*?)\s*Estado: En Proceso\.\s*$/us', $desc, $m)
                && in_array(trim($m[1]), $motivosEscalado, true)) {
                $h['descripcion'] = preg_replace('/ Motivo:\s*.*?(?=\s*Estado: En Proceso\.\s*$)/us', '', $desc);
            } elseif ($accion === 'Ticket sin asignar'
                && preg_match('/ Motivo:\s*(.*)$/us', $desc, $m)
                && in_array(trim($m[1]), $motivosEscalado, true)) {
                $h['descripcion'] = preg_replace('/ Motivo:\s*.*$/us', '', $desc);
            }
        }
        unset($h);

        return $historial;
    }

    /**
     * Lee y normaliza los filtros de los listados de tickets desde la URL (GET).
     */
    private function leerFiltros(): array
    {
        $tecnico = (string)$this->request->getGet('id_tecnico');
        $sla     = (string)$this->request->getGet('sla');
        $orden   = (string)$this->request->getGet('orden');

        $f = [
            'q'            => trim((string)$this->request->getGet('q')),
            'id_estado'    => (int)$this->request->getGet('id_estado'),
            'id_area'      => (int)$this->request->getGet('id_area'),
            'id_empresa'   => (int)$this->request->getGet('id_empresa'),
            'id_prioridad' => (int)$this->request->getGet('id_prioridad'),
            'id_tecnico'   => $tecnico === 'sin' ? 'sin' : (int)$tecnico,
            'nivel'        => in_array((int)$this->request->getGet('nivel'), [1, 2, 3], true) ? (int)$this->request->getGet('nivel') : 0,
            'sla'          => in_array($sla, ['vencido', 'en_plazo'], true) ? $sla : '',
            'desde'        => $this->fechaGet('desde'),
            'hasta'        => $this->fechaGet('hasta'),
            'orden'        => array_key_exists($orden, TicketModel::ORDENES) ? $orden : '',
            'por_pagina'   => $this->porPaginaGet(),
        ];

        // Si el rango viene invertido, se corrige
        if ($f['desde'] && $f['hasta'] && $f['desde'] > $f['hasta']) {
            [$f['desde'], $f['hasta']] = [$f['hasta'], $f['desde']];
        }

        return $f;
    }

    /**
     * Ejecuta la consulta filtrada y paginada, y agrega los catálogos para el formulario de filtros.
     */
    private function prepararListado(array $data, $query, array $filtros, string $ordenDefecto): array
    {
        $data['tickets']      = $query->aplicarFiltros($filtros, $ordenDefecto)->paginate($filtros['por_pagina']);
        $data['pager']        = $this->ticketModel->pager;
        $data['filtros']      = $filtros;
        $data['ordenDefecto'] = $ordenDefecto;
        // Para mostrar "sin resultados para la búsqueda" en vez de "no hay tickets"
        $data['hayFiltros']   = (bool)array_filter(array_diff_key($filtros, ['orden' => 1, 'por_pagina' => 1]));
        $data['areas']        = $this->areaModel->getActivas();
        $data['empresas']     = (new EmpresaModel())->getActivas();
        $data['estados']      = (new EstadoTicketModel())->findAll();
        $data['prioridades']  = (new PrioridadModel())->orderBy('id_prioridad', 'DESC')->findAll();
        $data['tecnicos']     = $this->usuarioModel->getTecnicos();
        return $data;
    }

    /**
     * Crean tickets el Solicitante y el Administrador (el técnico solo los atiende).
     */
    private function puedeCrearTickets(array $data): bool
    {
        return in_array($data['rol'], ['Solicitante', 'Administrador'], true);
    }

    public function nuevo()
    {
        $data = $this->getSessionData();
        if (!$data) return redirect()->to('/auth');
        if (!$this->puedeCrearTickets($data)) return redirect()->to('/dashboard');

        $data['idEmpresaSesion'] = (int)($data['id_empresa'] ?? 0);
        // El solicitante solo ve las áreas de su empresa; el admin ve todas (agrupadas).
        $data['areas'] = ($data['rol'] === 'Solicitante' && $data['idEmpresaSesion'] > 0)
            ? $this->areaModel->getActivas($data['idEmpresaSesion'])
            : $this->areaModel->getActivas();
        $data['empresas'] = (new EmpresaModel())->getActivas();
        // Si viene desde "Problemas frecuentes" (?asunto=...), se precarga el asunto.
        $data['asuntoPrellenado'] = mb_substr(trim((string)$this->request->getGet('asunto')), 0, 200);
        // Token de envío único: identifica ESTE formulario abierto (ver crear())
        $data['tokenEnvio'] = bin2hex(random_bytes(16));
        return view('tickets/nuevo', $data);
    }

    /**
     * Mensaje de éxito y vuelta a Mis tickets (el solicitante no ve la prioridad; el administrador sí).
     */
    private function redirigirTicketRegistrado(array $data, string $codigo, ?string $prioridad)
    {
        $conPrioridad = ($data['rol'] === 'Solicitante' || empty($prioridad)) ? '' : " con prioridad {$prioridad}";
        session()->setFlashdata('success', "¡Ticket #{$codigo} registrado exitosamente{$conPrioridad}!");
        return redirect()->to('/tickets/mis-tickets');
    }

    public function crear()
    {
        $data = $this->getSessionData();
        if (!$data) return redirect()->to('/auth');
        if (!$this->puedeCrearTickets($data)) return redirect()->to('/dashboard');

        // Envío único: si el mismo formulario llega varias veces (doble clic, varios Enter, F5),
        // solo el primer envío crea el ticket; los demás responden con ese mismo ticket.
        $token = (string)$this->request->getPost('token_envio');
        if (!preg_match('/^[0-9a-f]{32}$/', $token)) {
            session()->setFlashdata('error', 'El formulario expiró. Vuelve a completarlo y envíalo nuevamente.');
            return redirect()->to('/tickets/nuevo');
        }
        $yaCreado = $this->ticketModel->buscarPorTokenEnvio($token, $data['id_usuario']);
        if ($yaCreado !== null) {
            log_message('notice', "Envío repetido del formulario ignorado: ticket #{$yaCreado['codigo_ticket']} (usuario {$data['id_usuario']}).");
            return $this->redirigirTicketRegistrado($data, $yaCreado['codigo_ticket'], $yaCreado['prioridad_nombre']);
        }

        $idArea    = (int)$this->request->getPost('id_area_afectada');
        $asunto    = trim((string)$this->request->getPost('asunto'));
        $impacto   = strtolower(trim((string)$this->request->getPost('nivel_impacto')));
        $urgencia  = strtolower(trim((string)$this->request->getPost('nivel_urgencia')));
        $desc      = trim((string)$this->request->getPost('descripcion'));

        if (empty($idArea) || empty($asunto) || empty($impacto) || empty($urgencia) || empty($desc)) {
            session()->setFlashdata('error', 'Todos los campos marcados con * son obligatorios.');
            return redirect()->back()->withInput();
        }

        // Empresa: el solicitante la trae de su cuenta; el staff debe elegirla.
        $idEmpresa = ($data['rol'] ?? '') === 'Solicitante'
            ? (int)($data['id_empresa'] ?? 0)
            : (int)$this->request->getPost('id_empresa');
        if ($idEmpresa <= 0 || !(new EmpresaModel())->activa($idEmpresa)) {
            session()->setFlashdata('error', 'Selecciona una empresa activa para registrar el ticket.');
            return redirect()->back()->withInput();
        }

        // Validación contra los catálogos: área existente, activa y de la empresa.
        $area = $this->areaModel->where('id_area', $idArea)->where('estado', 'activo')->first();
        if ($area === null || (int)($area['id_empresa'] ?? 0) !== $idEmpresa) {
            session()->setFlashdata('error', 'El área afectada no es válida para la empresa seleccionada.');
            return redirect()->back()->withInput();
        }

        if (!in_array($impacto, ['bajo', 'medio', 'alto'], true)
            || !in_array($urgencia, ['baja', 'media', 'alta'], true)) {
            session()->setFlashdata('error', 'El impacto o la urgencia seleccionados no son válidos.');
            return redirect()->back()->withInput();
        }

        // El asunto se guarda en un campo de 200 caracteres: sin este control, la base lo cortaría sin avisar
        if (mb_strlen($asunto) > 200) {
            session()->setFlashdata('error', 'El asunto puede tener como máximo 200 caracteres. Los detalles van en la descripción.');
            return redirect()->back()->withInput();
        }

        // Asunto demasiado corto: exige un mínimo de contexto para poder atender el caso.
        if (mb_strlen($asunto) < 30) {
            session()->setFlashdata('error', 'El asunto debe tener al menos 30 caracteres. Sé un poco más específico para que el equipo pueda ayudarte.');
            return redirect()->back()->withInput();
        }

        // 1. Calcular prioridad y resolver la política de SLA vigente.
        //    La política se elige por área + prioridad + fecha de creación, y se
        //    guarda su copia de la configuración SLA/OLA aplicada al ticket. Editar o vencer la política
        //    después solo afectará a los tickets nuevos de ese alcance.
        $prioInfo = $this->ticketModel->calcularPrioridad($impacto, $urgencia, $idArea);
        $idPrioridad = $prioInfo['id_prioridad'];
        $ahora = time();
        $now = date('Y-m-d H:i:s', $ahora);

        $politica = $this->politicasSla->resolver($idEmpresa, $idArea, $idPrioridad, $now);
        $minutosSla      = $politica['minutos_resolucion'];
        $minutosRespuesta = $politica['minutos_respuesta'];

        $fechaVencimientoSla = date('Y-m-d H:i:s', $ahora + $minutosSla * 60);
        $fechaLimiteRespuesta = date('Y-m-d H:i:s', $ahora + $minutosRespuesta * 60);
        $umbrales = $this->umbralesAviso();

        // 2-3. Insertar ticket con su código correlativo (TK-xxxx), seguro ante creaciones simultáneas.
        //      Se registran las condiciones SLA/OLA aplicadas al momento de crear el ticket, incluyendo los minutos de respuesta, 
        //      conserva los minutos de SLA/OLA y los umbrales aplicados.
        try {
            $creado = $this->ticketModel->crearConCodigo([
                'token_envio'           => $token,
                'id_solicitante'        => $data['id_usuario'],
                'id_tecnico_asignado'   => null,
                'id_area_afectada'      => $idArea,
                'id_empresa'            => $idEmpresa,
                'nivel_impacto'         => $impacto,
                'nivel_urgencia'        => $urgencia,
                'id_prioridad'          => $idPrioridad,
                'id_sla_politica'       => $politica['id_politica'],
                'id_estado'             => 1, // Pendiente
                'nivel_actual'          => 1, // Todo ticket entra por N1
                'asunto'                => $asunto,
                'descripcion'           => $desc,
                'solucion_aplicada'     => null,
                'fecha_creacion'        => $now,
                'fecha_asignacion'      => null,
                'fecha_resolucion'      => null,
                'fecha_cierre'          => null,
                'fecha_vencimiento_sla' => $fechaVencimientoSla,
                'fecha_limite_respuesta'=> $fechaLimiteRespuesta,
                'sla_minutos_respuesta' => $minutosRespuesta,
                'sla_minutos_resolucion'=> $minutosSla,
                'ola_minutos_n1'        => $politica['ola_minutos_n1'] ?? null,
                'ola_minutos_n2'        => $politica['ola_minutos_n2'] ?? null,
                'ola_minutos_n3'        => $politica['ola_minutos_n3'] ?? null,
                'sla_aviso_porcentaje'  => $umbrales['sla'],
                'ola_aviso_porcentaje'  => $umbrales['ola'],
                'pausar_en_espera'      => $politica['pausar_en_espera'] ? 1 : 0,
            ]);
        } catch (\Throwable $e) {
            // dos envíos del mismo formulario llegaron a la vez: el índice único de token_envio
            // solo deja guardar uno, y el otro responde con el ticket ya creado.
            $yaCreado = $this->ticketModel->buscarPorTokenEnvio($token, $data['id_usuario']);
            if ($yaCreado !== null) {
                return $this->redirigirTicketRegistrado($data, $yaCreado['codigo_ticket'], $yaCreado['prioridad_nombre']);
            }

            // Error real: se registra en el log y se responde con un mensaje
            // amable. Nunca se deja que la excepción llegue a la página de error
            // (evita exponer trazas, SQL y credenciales de la base).
            log_message('error', 'No se pudo crear el ticket (usuario ' . $data['id_usuario'] . '): ' . $e->getMessage());
            session()->setFlashdata('error', 'No se pudo registrar el ticket. Revisa los datos e inténtalo nuevamente.');
            return redirect()->back()->withInput();
        }
        $idTicket = $creado['id'];
        $codigo   = $creado['codigo'];

        // 4. Abrir el primer segmento del ciclo de vida (Pendiente) y registrar en historial.
        $this->cicloVida->abrirEstado($idTicket, 1, $data['id_usuario'], 'Ticket creado', $now);

        $this->historialModel->registrarAccion(
            $idTicket,
            $data['id_usuario'],
            'Ticket Creado',
            "Ticket creado con prioridad {$prioInfo['nombre']}. Estado inicial: Pendiente. "
                . "Política de SLA: {$politica['politica_nombre']} "
                . "(respuesta {$politica['minutos_respuesta']} min, resolución {$politica['minutos_resolucion']} min). "
                . "El SLA global corre desde la creación y no se pausa. "
                . "OLA por nivel: " . $this->textoOlaPolitica($politica) . '.'
        );

        // 5. Abrir la visita OLA del nivel inicial. El OLA empieza al entrar al
        //    nivel, aunque el ticket todavía no tenga técnico.
        $visitaInicial = $this->olaVisitas->abrir(
            $idTicket,
            1,
            $data['id_usuario'],
            $now,
            'Ingreso inicial a N1'
        );
        if ($visitaInicial === null) {
            log_message('error', 'No se pudo abrir la visita OLA N1 del ticket ' . $idTicket . '.');
        }

        // 6. Notificar administradores
        $this->notificador->enviarAAdministradores(
            "Nuevo ticket #{$codigo} en cola pendiente: {$asunto}",
            'alerta',
            $idTicket
        );

        return $this->redirigirTicketRegistrado($data, $codigo, $prioInfo['nombre']);
    }

    public function todos()
    {
        $data = $this->getSessionData();
        if (!$data) return redirect()->to('/auth');
        if ($data['rol'] !== 'Administrador') return redirect()->to('/dashboard'); // el técnico solo ve sus tickets

        $query = $this->ticketModel->getTicketsQuery();
        $data  = $this->prepararListado($data, $query, $this->leerFiltros(), 'recientes');
        return view('tickets/todos', $data);
    }

    public function cola()
    {
        $data = $this->getSessionData();
        if (!$data) return redirect()->to('/auth');
        if ($data['rol'] !== 'Administrador') return redirect()->to('/dashboard'); // la cola la gestiona el admin

        $data = $this->prepararListado($data, $this->ticketModel->queryCola(), $this->leerFiltros(), 'prioridad');
        return view('tickets/cola', $data);
    }

    public function misTickets()
    {
        $data = $this->getSessionData();
        if (!$data) return redirect()->to('/auth');

        $filtros = $this->leerFiltros();
        if ($data['rol'] === 'Solicitante') {
            // El solicitante no trabaja con SLA, prioridad ni niveles internos
            // (tampoco escribiéndolos en la URL).
            $filtros['sla']          = '';
            $filtros['id_prioridad'] = 0;
            $filtros['nivel']        = 0;
            if (!in_array($filtros['orden'], ['recientes', 'antiguos'], true)) {
                $filtros['orden'] = '';
            }
        }

        $query = $this->ticketModel->queryMisTickets($data['id_usuario'], $data['rol']);
        $data  = $this->prepararListado($data, $query, $filtros, 'recientes');
        return view('tickets/mis_tickets', $data);
    }

    public function asignados()
    {
        $data = $this->getSessionData();
        if (!$data) return redirect()->to('/auth');
        if (!in_array($data['rol'], ['Administrador', 'Técnico'])) return redirect()->to('/dashboard');

        $idTecnico = ($data['rol'] === 'Técnico') ? $data['id_usuario'] : null;
        $data = $this->prepararListado($data, $this->ticketModel->queryAsignados($idTecnico), $this->leerFiltros(), 'sla');
        return view('tickets/asignados', $data);
    }

    public function detalles($id = null)
    {
        $data = $this->getSessionData();
        if (!$data) return redirect()->to('/auth');

        $idBusqueda = $id ?? $this->request->getGet('id') ?? '1';
        $ticket = $this->ticketModel->getTicketCompleto($idBusqueda);

        if (!$ticket) {
            session()->setFlashdata('error', 'El ticket solicitado no existe.');
            return redirect()->to('/tickets/mis-tickets');
        }

        // Solo el admin, el creador o el técnico asignado actualmente pueden ver el ticket
        if (!TicketModel::usuarioPuedeVer($ticket, $data['id_usuario'], $data['rol'])) {
            session()->setFlashdata('error', $data['rol'] === 'Técnico'
                ? "El ticket #{$ticket['codigo_ticket']} ya no está asignado a ti."
                : 'No tienes permiso para ver este ticket.');
            return redirect()->to('/tickets/mis-tickets');
        }

        // Al abrir el ticket, sus notificaciones pendientes quedan leídas
        $this->notificacionModel->marcarLeidasPorTicket($data['id_usuario'], (int)$ticket['id_ticket']);
        $data['notificaciones'] = $this->notificacionModel->getPorUsuario($data['id_usuario'], 5);
        $data['conteoNoLeidas'] = $this->notificacionModel->getConteoNoLeidas($data['id_usuario']);

        $data['ticket'] = $ticket;
        $data['ticket_id'] = $ticket['codigo_ticket'];
        $data['historial'] = $this->historialModel->getHistorialPorTicket((int)$ticket['id_ticket']);
        $data['historial'] = $this->ocultarMotivoDuplicado($data['historial']);
        $data['tecnicos']  = $this->usuarioModel->getTecnicos();

        // El aviso "el técnico actual está No disponible" solo debe mostrarse
        // cuando realmente lo está (antes aparecía siempre en tickets En Proceso).
        $data['tecnicoActualNoDisponible'] = false;
        if ((int)$ticket['id_estado'] === 2 && !empty($ticket['id_tecnico_asignado'])) {
            foreach ($data['tecnicos'] as $tecnico) {
                if ((int)$tecnico['id_usuario'] === (int)$ticket['id_tecnico_asignado']) {
                    $data['tecnicoActualNoDisponible'] = (int)($tecnico['disponible'] ?? 1) !== 1;
                    break;
                }
            }
        }

        // Trazabilidad por nivel (solo Administrador) y casos con proveedor (N4)
        $data['asignaciones'] = [];
        if ($data['rol'] === 'Administrador') {
            $data['asignaciones'] = $this->asignacionModel
                ->select('ticket_asignaciones.*, usuarios.nombre_completo AS tecnico_nombre, accion.nombre_completo AS accion_nombre')
                ->join('usuarios', 'usuarios.id_usuario = ticket_asignaciones.id_tecnico')
                ->join('usuarios AS accion', 'accion.id_usuario = ticket_asignaciones.id_usuario_accion', 'left')
                ->where('ticket_asignaciones.id_ticket', (int)$ticket['id_ticket'])
                ->orderBy('ticket_asignaciones.fecha_inicio', 'ASC')
                ->orderBy('ticket_asignaciones.id_asignacion', 'ASC')
                ->findAll();
        }

        // Visitas OLA por nivel: el técnico y el administrador ven el reloj
        // interno; el solicitante no ve información operativa interna.
        $data['visitasNivel'] = [];
        $data['visitaOlaActual'] = null;
        if (in_array($data['rol'], ['Administrador', 'Técnico'], true)) {
            $data['visitasNivel'] = $this->olaVisitas->porTicket((int)$ticket['id_ticket']);
            $data['visitaOlaActual'] = $this->olaVisitas->abierta((int)$ticket['id_ticket']);
        }

        $data['proveedores'] = [];
        if (in_array($data['rol'], ['Administrador', 'Técnico'], true)) {
            $data['proveedores'] = $this->proveedorModel
                ->select('ticket_proveedores.*, usuarios.nombre_completo AS usuario_nombre, cierre.nombre_completo AS cierre_nombre')
                ->join('usuarios', 'usuarios.id_usuario = ticket_proveedores.id_usuario', 'left')
                ->join('usuarios AS cierre', 'cierre.id_usuario = ticket_proveedores.id_usuario_cierre', 'left')
                ->where('id_ticket', (int)$ticket['id_ticket'])
                ->orderBy('fecha', 'ASC')
                ->findAll();
        }

        // Ciclo de vida: segmentos por estado, esperas y motivos disponibles.
        $data['cicloEstados']   = $this->cicloVida->historialEstados((int)$ticket['id_ticket']);
        $data['esperas']        = $this->cicloVida->esperas((int)$ticket['id_ticket']);
        $data['esperaAbierta']  = $this->cicloVida->esperaAbierta((int)$ticket['id_ticket']);
        $data['minutosEspera']  = $this->cicloVida->minutosEspera((int)$ticket['id_ticket']);
        $data['motivosEspera']  = $this->motivoEsperaModel->getManuales();
        $data['solicitudPausa'] = in_array($data['rol'], ['Administrador', 'Técnico'], true)
            ? $this->pausaSolicitudModel->pendientePorTicket((int)$ticket['id_ticket'])
            : null;

        // El solicitante no ve la prioridad: se quita del registro "Ticket creado con prioridad x como estaba antes"
        // (el historial guardado no cambia, el administrador y el técnico lo siguen viendo completo)
        if ($data['rol'] === 'Solicitante') {
            $data['historial'] = array_map(static function (array $h) {
                $h['descripcion'] = preg_replace('/\s+con prioridad [^.]+/u', '', (string)$h['descripcion']);
                return $h;
            }, $data['historial']);
        }

        return view('tickets/detalles', $data);
    }

    public function asignar()
    {
        $data = $this->getSessionData();
        if (!$data) return redirect()->to('/auth');
        if ($data['rol'] !== 'Administrador') {
            session()->setFlashdata('error', 'Solo los administradores pueden asignar tickets.');
            return redirect()->to('/dashboard');
        }

        $idTicket  = (int)$this->request->getPost('id_ticket');
        $idTecnico = (int)$this->request->getPost('id_tecnico');
        $motivo    = mb_substr(trim((string)$this->request->getPost('motivo')), 0, self::MAX_MOTIVO);

        $resultado = $this->asignador->asignar(
            $idTicket,
            $idTecnico,
            $data['id_usuario'],
            $motivo !== '' ? $motivo : null
        );

        if (!$resultado['ok']) {
            session()->setFlashdata('error', $resultado['mensaje']);
            return redirect()->back();
        }

        $this->asignador->notificarAsignacion(
            $resultado['ticket'],
            (int)$resultado['tecnico']['id_usuario'],
            $resultado['anterior']
        );

        session()->setFlashdata('success', $resultado['mensaje']);
        return redirect()->back();
    }

    /**
     * Reasignación manual (solo Administrador): cambia el técnico dueño de un
     * ticket En Proceso por otro técnico activo, disponible y del mismo nivel.
     * No cambia el nivel, la prioridad ni el SLA, y no reinicia fecha_asignacion.
     */
    public function reasignar()
    {
        $data = $this->getSessionData();
        if (!$data) return redirect()->to('/auth');
        if ($data['rol'] !== 'Administrador') {
            session()->setFlashdata('error', 'Solo los administradores pueden reasignar tickets.');
            return redirect()->to('/dashboard');
        }

        $idTicket  = (int)$this->request->getPost('id_ticket');
        $idTecnico = (int)$this->request->getPost('id_tecnico');
        $motivo    = mb_substr(trim((string)$this->request->getPost('motivo')), 0, self::MAX_MOTIVO);

        $ticket = $this->ticketModel->find($idTicket);
        if (!$ticket) {
            session()->setFlashdata('error', 'Ticket no encontrado.');
            return redirect()->back();
        }
        if ((int)$ticket['id_estado'] !== 2 || empty($ticket['id_tecnico_asignado'])) {
            session()->setFlashdata('error', 'Solo se pueden reasignar tickets En Proceso que ya tengan técnico.');
            return redirect()->back();
        }
        if ($motivo === '') {
            session()->setFlashdata('error', 'Debes indicar el motivo de la reasignación.');
            return redirect()->back();
        }

        $resultado = $this->asignador->asignar(
            $idTicket,
            $idTecnico,
            $data['id_usuario'],
            $motivo,
            false,
            'reasignacion'
        );

        if (!$resultado['ok']) {
            session()->setFlashdata('error', $resultado['mensaje']);
            return redirect()->back();
        }

        $this->asignador->notificarAsignacion(
            $resultado['ticket'],
            (int)$resultado['tecnico']['id_usuario'],
            $resultado['anterior']
        );

        session()->setFlashdata('success', $resultado['mensaje']);
        return redirect()->back();
    }

    /**
     * Asignación automática de un ticket (botón del administrador).
     */
    public function asignarAutomatico()
    {
        $data = $this->getSessionData();
        if (!$data) return redirect()->to('/auth');
        if ($data['rol'] !== 'Administrador') {
            session()->setFlashdata('error', 'Solo los administradores pueden asignar tickets.');
            return redirect()->to('/dashboard');
        }

        $idTicket = (int)$this->request->getPost('id_ticket');
        $resultado = $this->asignador->asignarAutomatico($idTicket, $data['id_usuario']);

        if ($resultado['ok']) {
            $this->asignador->notificarAsignacion(
                $resultado['ticket'],
                (int)$resultado['tecnico']['id_usuario'],
                $resultado['anterior']
            );
            session()->setFlashdata('success', $resultado['mensaje']);
        } else {
            if (($resultado['motivo'] ?? '') === 'sin_candidatos' && !empty($resultado['ticket'])) {
                $this->notificador->enviarAAdministradores(
                    "Asignación automática: no hay técnicos disponibles para el ticket #{$resultado['ticket']['codigo_ticket']}.",
                    'alerta',
                    (int)$resultado['ticket']['id_ticket']
                );
            }
            session()->setFlashdata('error', $resultado['mensaje']);
        }

        return redirect()->back();
    }

    /**
     * Vista previa (sin cambios en la base) de la asignación automática masiva.
     */
    public function asignacionAutomatica()
    {
        $data = $this->getSessionData();
        if (!$data) return redirect()->to('/auth');
        if ($data['rol'] !== 'Administrador') return redirect()->to('/dashboard');

        $nivel = (int)$this->request->getGet('nivel');
        $nivel = in_array($nivel, [1, 2, 3], true) ? $nivel : null;

        $data['nivel']  = $nivel;
        $data['previa'] = $this->asignador->vistaPreviaPendientes($nivel);
        $data['candidatosPorNivel'] = [
            1 => $this->asignador->candidatos(1),
            2 => $this->asignador->candidatos(2),
            3 => $this->asignador->candidatos(3),
        ];

        return view('tickets/asignacion_automatica', $data);
    }

    /**
     * Ejecuta la asignación automática masiva de los tickets Pendientes sin técnico.
     */
    public function asignarPendientes()
    {
        $data = $this->getSessionData();
        if (!$data) return redirect()->to('/auth');
        if ($data['rol'] !== 'Administrador') return redirect()->to('/dashboard');

        $nivel = (int)$this->request->getPost('nivel');
        $nivel = in_array($nivel, [1, 2, 3], true) ? $nivel : null;

        $resultado = $this->asignador->asignarPendientes($data['id_usuario'], false, $nivel);

        $mensaje = "Asignación automática: {$resultado['asignados']} ticket(s) asignado(s).";
        if ($resultado['sin_candidatos'] > 0) {
            $mensaje .= " {$resultado['sin_candidatos']} quedaron Pendientes por falta de técnicos disponibles.";
        }
        if ($resultado['errores'] > 0) {
            $mensaje .= " {$resultado['errores']} no se pudieron asignar.";
        }
        session()->setFlashdata($resultado['errores'] > 0 ? 'error' : 'success', $mensaje);

        return redirect()->to('/tickets/cola');
    }

    /**
     * Escalamiento de nivel: lo puede hacer el técnico dueño del ticket o el
     * administrador, de a un nivel por vez. Al escalar, el ticket pasa al mejor
     * técnico disponible del nuevo nivel; si no hay ninguno, queda Pendiente y
     * se avisa a los administradores.
     */
    public function escalar()
    {
        $data = $this->getSessionData();
        if (!$data) return redirect()->to('/auth');

        if (!in_array($data['rol'], ['Técnico', 'Administrador'], true)) {
            session()->setFlashdata('error', 'No tienes permiso para escalar tickets.');
            return redirect()->back();
        }

        $idTicket = (int)$this->request->getPost('id_ticket');
        $motivo   = mb_substr(trim((string)$this->request->getPost('motivo')), 0, self::MAX_MOTIVO);
        $ticket   = $this->ticketModel->find($idTicket);

        if (!$ticket) {
            session()->setFlashdata('error', 'Ticket no encontrado.');
            return redirect()->back();
        }
        if ((int)$ticket['id_estado'] !== 2) {
            session()->setFlashdata('error', 'Solo se puede escalar un ticket En Proceso.');
            return redirect()->back();
        }
        if ($data['rol'] === 'Técnico') {
            if ((int)$ticket['id_tecnico_asignado'] !== $data['id_usuario']) {
                session()->setFlashdata('error', 'Solo el técnico dueño del ticket puede escalarlo.');
                return redirect()->back();
            }
        } elseif (empty($ticket['id_tecnico_asignado'])) {
            session()->setFlashdata('error', 'El ticket debe estar asignado a un técnico para poder escalarlo.');
            return redirect()->back();
        }

        if ($motivo === '') {
            session()->setFlashdata('error', 'Debes indicar el motivo del escalamiento.');
            return redirect()->back();
        }

        $nivel = (int)($ticket['nivel_actual'] ?? 1);
        if ($nivel >= 3) {
            session()->setFlashdata('error', $data['rol'] === 'Administrador'
                ? 'El ticket ya está en N3; no hay un nivel superior. El caso con proveedor lo registra el técnico dueño.'
                : 'El ticket ya está en N3. Para involucrar al proveedor usa "Escalar a proveedor".');
            return redirect()->back();
        }

        // El técnico solo puede escalar si su nivel coincide con el del ticket.
        // El administrador puede escalar cualquier ticket En Proceso.
        if ($data['rol'] === 'Técnico') {
            $tecnicoDuenio = $this->usuarioModel->find($data['id_usuario']);
            if ($tecnicoDuenio === null || (int)($tecnicoDuenio['nivel_soporte'] ?? 1) !== $nivel) {
                session()->setFlashdata('error', 'Tu nivel de soporte no coincide con el nivel actual del ticket: no puedes escalarlo.');
                return redirect()->back();
            }
        }

        $nuevoNivel = $nivel + 1;
        $etiquetaRol = $data['rol'] === 'Administrador' ? 'el administrador' : 'el técnico';
        $now = date('Y-m-d H:i:s');

        // Al escalar el ticket, se cierra el período de atención del nivel actual
        // y se inicia uno nuevo para el nivel de destino, independientemente
        // de que exista un técnico asignado.
        $this->olaVisitas->cerrar(
            $idTicket,
            $data['id_usuario'],
            "Escalamiento de N{$nivel} a N{$nuevoNivel}",
            $now
        );

        // Sube el nivel del ticket (el único cambio de nivel permitido)
        $this->ticketModel->update($idTicket, ['nivel_actual' => $nuevoNivel]);

        $this->historialModel->registrarAccion(
            $idTicket,
            $data['id_usuario'],
            'Ticket Escalado',
            "Escalado de N{$nivel} a N{$nuevoNivel} por {$etiquetaRol} {$data['nombre']}."
                . ($motivo !== '' ? " Motivo: {$motivo}" : '')
        );

        $visitaNueva = $this->olaVisitas->abrir(
            $idTicket,
            $nuevoNivel,
            $data['id_usuario'],
            $now,
            "Escalamiento desde N{$nivel}"
        );
        if ($visitaNueva === null) {
            log_message('error', 'No se pudo abrir la visita OLA N' . $nuevoNivel . ' del ticket ' . $idTicket . '.');
        }

        // Asignación automática en el nuevo nivel
        $resultado = $this->asignador->asignarAutomatico(
            $idTicket,
            $data['id_usuario'],
            $motivo !== '' ? $motivo : "Escalamiento a N{$nuevoNivel}",
            'escalamiento'
        );

        if ($resultado['ok']) {
            $this->asignador->notificarAsignacion(
                $resultado['ticket'],
                (int)$resultado['tecnico']['id_usuario'],
                $resultado['anterior']
            );
            session()->setFlashdata('success', "Ticket escalado a N{$nuevoNivel} y asignado a {$resultado['tecnico']['nombre_completo']}.");
        } elseif (($resultado['motivo'] ?? '') === 'sin_candidatos') {
            $this->notificador->enviarAAdministradores(
                "El ticket #{$ticket['codigo_ticket']} fue escalado a N{$nuevoNivel} pero no hay técnicos disponibles. Quedó Pendiente para asignación manual.",
                'alerta',
                $idTicket
            );
            session()->setFlashdata('success', "Ticket escalado a N{$nuevoNivel}. No hay técnicos disponibles en ese nivel: quedó Pendiente y se avisó a los administradores.");
        } else {
            // Revertir el nivel si la asignación falló por un error real. La
            // visita del nivel destino se cierra y, al volver al nivel anterior,
            // se abre una visita nueva (no se reutiliza la anterior).
            $this->olaVisitas->cerrar(
                $idTicket,
                $data['id_usuario'],
                "Reversión de escalamiento a N{$nuevoNivel} por error de asignación",
                $now
            );
            $this->ticketModel->update($idTicket, ['nivel_actual' => $nivel]);
            $this->olaVisitas->abrir(
                $idTicket,
                $nivel,
                $data['id_usuario'],
                $now,
                'Reversión de escalamiento al nivel anterior'
            );
            session()->setFlashdata('error', $resultado['mensaje']);
        }

        return redirect()->to('/tickets/detalles/' . $idTicket);
    }

    /**
     * Escalamiento a proveedor externo (N4): registra el caso sin cambiar el nivel,
     * el dueño ni el SLA del ticket. Puede hacerlo el técnico dueño o el
     * administrador (supervisión), siempre en un ticket N3 En Proceso.
     */
    public function escalarProveedor()
    {
        $data = $this->getSessionData();
        if (!$data) return redirect()->to('/auth');

        if (!in_array($data['rol'], ['Técnico', 'Administrador'], true)) {
            session()->setFlashdata('error', 'No tienes permiso para registrar un caso con el proveedor.');
            return redirect()->back();
        }

        $idTicket   = (int)$this->request->getPost('id_ticket');
        $proveedor  = trim((string)$this->request->getPost('proveedor'));
        $numeroCaso = trim((string)$this->request->getPost('numero_caso'));
        $motivo     = mb_substr(trim((string)$this->request->getPost('motivo')), 0, self::MAX_MOTIVO);
        $ticket     = $this->ticketModel->find($idTicket);

        if (!$ticket) {
            session()->setFlashdata('error', 'Ticket no encontrado.');
            return redirect()->back();
        }
        if ((int)$ticket['id_estado'] !== 2) {
            session()->setFlashdata('error', 'Solo se puede escalar al proveedor un ticket En Proceso.');
            return redirect()->back();
        }
        if ($data['rol'] === 'Técnico' && (int)$ticket['id_tecnico_asignado'] !== $data['id_usuario']) {
            session()->setFlashdata('error', 'Solo el técnico dueño del ticket puede escalar al proveedor.');
            return redirect()->back();
        }
        if (empty($ticket['id_tecnico_asignado'])) {
            session()->setFlashdata('error', 'El ticket debe estar asignado a un técnico antes de escalar al proveedor.');
            return redirect()->back();
        }
        if ((int)($ticket['nivel_actual'] ?? 1) !== 3) {
            session()->setFlashdata('error', 'El ticket debe estar en N3 antes de escalar al proveedor (N4).');
            return redirect()->back();
        }
        if ($proveedor === '' || $numeroCaso === '' || $motivo === '') {
            session()->setFlashdata('error', 'Proveedor, número de caso y motivo son obligatorios.');
            return redirect()->back();
        }

        // Un ticket no puede tener dos casos N4 abiertos a la vez: el cierre del
        // caso actual debe registrarse antes de abrir uno nuevo.
        $casosAbiertos = $this->proveedorModel
            ->where('id_ticket', $idTicket)
            ->where('estado', 'abierto')
            ->countAllResults();
        if ($casosAbiertos > 0) {
            session()->setFlashdata('error', 'Ya existe un caso abierto con proveedor para este ticket. Cierra el caso actual antes de registrar otro.');
            return redirect()->back();
        }

        // Una espera manual abierta y un caso con proveedor no se mezclan:
        // el ticket debe estar en atención activa para abrir el caso.
        if ($this->cicloVida->esperaAbierta($idTicket) !== null) {
            session()->setFlashdata('error', 'El ticket tiene una espera abierta. Reanúdalo antes de registrar un caso con proveedor.');
            return redirect()->back();
        }

        $now = date('Y-m-d H:i:s');
        $this->proveedorModel->insert([
            'id_ticket'   => $idTicket,
            'proveedor'   => mb_substr($proveedor, 0, 150),
            'numero_caso' => mb_substr($numeroCaso, 0, 100),
            'motivo'      => $motivo,
            'estado'      => 'abierto',
            'fecha'       => $now,
            'id_usuario'  => $data['id_usuario'],
        ]);
        $idCasoProveedor = (int)$this->proveedorModel->insertID();

        // La espera del proveedor es un subregistro de "En Proceso" y solo
        // aporta trazabilidad operativa. El SLA global y la visita OLA siguen
        // corriendo. Si la espera no puede abrirse, se revierte el caso para no
        // dejar un N4 abierto sin trazabilidad.
        $idMotivoProveedor = $this->motivoEsperaModel->idProveedor();
        $espera = $idMotivoProveedor !== null
            ? $this->cicloVida->ponerEnEspera(
                $idTicket,
                $idMotivoProveedor,
                "Caso {$numeroCaso} con {$proveedor}",
                $data['id_usuario'],
                $now
            )
            : null;

        if ($espera === null || !$espera['ok'] || $espera['id_espera'] === null) {
            $this->proveedorModel->delete($idCasoProveedor);
            session()->setFlashdata('error', 'No se pudo abrir la espera del caso con proveedor. Inténtalo nuevamente.');
            return redirect()->back();
        }

        $this->proveedorModel->update($idCasoProveedor, ['id_espera' => (int)$espera['id_espera']]);

        $etiquetaRol = $data['rol'] === 'Administrador' ? 'el administrador' : 'el técnico';
        $this->historialModel->registrarAccion(
            $idTicket,
            $data['id_usuario'],
            'Escalado a Proveedor',
            "Caso N4 con {$proveedor} (caso {$numeroCaso}) registrado por {$etiquetaRol} {$data['nombre']}. "
                . "Motivo: {$motivo}. El nivel y el técnico dueño no cambian. "
                . "El ticket queda en espera del proveedor como control operativo; el SLA global y el OLA por nivel siguen corriendo."
        );

        if ($data['rol'] === 'Administrador') {
            $this->notificador->enviar(
                (int)$ticket['id_tecnico_asignado'],
                "El administrador registró un caso con el proveedor {$proveedor} (caso {$numeroCaso}) para el ticket #{$ticket['codigo_ticket']}.",
                'info',
                $idTicket
            );
        } else {
            $this->notificador->enviarAAdministradores(
                "El ticket #{$ticket['codigo_ticket']} fue escalado al proveedor {$proveedor} (caso {$numeroCaso}).",
                'alerta',
                $idTicket
            );
        }

        session()->setFlashdata('success', 'Caso con el proveedor registrado. El ticket sigue en N3 con el mismo técnico; el SLA y el OLA no se pausan.');
        return redirect()->to('/tickets/detalles/' . $idTicket);
    }

    /**
     * Cierra un caso con proveedor (N4) dejando la respuesta/solución entregada.
     * No cambia el estado del ticket: el técnico dueño sigue siendo responsable
     * de registrar la solución definitiva y el solicitante de cerrar el ticket.
     */
    public function cerrarProveedor()
    {
        $data = $this->getSessionData();
        if (!$data) return redirect()->to('/auth');

        if (!in_array($data['rol'], ['Técnico', 'Administrador'], true)) {
            session()->setFlashdata('error', 'No tienes permiso para cerrar casos de proveedor.');
            return redirect()->back();
        }

        $idCaso   = (int)$this->request->getPost('id_caso_proveedor');
        $solucion = trim((string)$this->request->getPost('solucion_proveedor'));

        $caso = $this->proveedorModel->find($idCaso);
        if (!$caso) {
            session()->setFlashdata('error', 'El caso de proveedor indicado no existe.');
            return redirect()->back();
        }
        if (($caso['estado'] ?? 'abierto') !== 'abierto') {
            session()->setFlashdata('error', 'Ese caso con proveedor ya está cerrado.');
            return redirect()->back();
        }

        $ticket = $this->ticketModel->find((int)$caso['id_ticket']);
        if (!$ticket) {
            session()->setFlashdata('error', 'El ticket asociado al caso no existe.');
            return redirect()->back();
        }
        if ($data['rol'] === 'Técnico' && (int)$ticket['id_tecnico_asignado'] !== $data['id_usuario']) {
            session()->setFlashdata('error', 'Solo el técnico dueño del ticket puede cerrar este caso.');
            return redirect()->back();
        }
        if ($solucion === '') {
            session()->setFlashdata('error', 'Debes registrar la respuesta o solución entregada por el proveedor.');
            return redirect()->back();
        }

        $now = date('Y-m-d H:i:s');
        $this->proveedorModel->update($idCaso, [
            'estado'             => 'cerrado',
            'fecha_cierre'       => $now,
            'solucion_proveedor' => mb_substr($solucion, 0, 5000),
            'id_usuario_cierre'  => $data['id_usuario'],
        ]);

        // Cierra la espera del proveedor. Solo se registran los minutos para
        // trazabilidad operativa: el SLA y el OLA no se pausan ni se extienden.
        $idEspera = (int)($caso['id_espera'] ?? 0);
        $espera   = $this->cicloVida->reanudar(
            (int)$caso['id_ticket'],
            $data['id_usuario'],
            $idEspera > 0 ? $idEspera : null,
            $now
        );

        $etiquetaRol = $data['rol'] === 'Administrador' ? 'el administrador' : 'el técnico';
        $textoEspera = '';
        if ($espera['ok']) {
            $textoEspera = ' Espera del proveedor: ' . formato_minutos($espera['minutos'])
                . '. El SLA y el OLA siguieron corriendo.';
        }

        $this->historialModel->registrarAccion(
            (int)$caso['id_ticket'],
            $data['id_usuario'],
            'Caso Proveedor Cerrado',
            "Caso con {$caso['proveedor']} ({$caso['numero_caso']}) cerrado por {$etiquetaRol} {$data['nombre']}. "
                . "Solución del proveedor: {$solucion}" . $textoEspera
        );

        if ($data['rol'] === 'Administrador' && !empty($ticket['id_tecnico_asignado'])) {
            $this->notificador->enviar(
                (int)$ticket['id_tecnico_asignado'],
                "El administrador cerró el caso con {$caso['proveedor']} del ticket #{$ticket['codigo_ticket']}. Ya puedes registrar la solución definitiva.",
                'info',
                (int)$caso['id_ticket']
            );
        } else {
            $this->notificador->enviarAAdministradores(
                "El caso con {$caso['proveedor']} del ticket #{$ticket['codigo_ticket']} fue cerrado.",
                'info',
                (int)$caso['id_ticket']
            );
        }

        session()->setFlashdata('success', 'Caso con proveedor cerrado. El ticket sigue en N3: registra ahora la solución definitiva.');
        return redirect()->to('/tickets/detalles/' . (int)$caso['id_ticket']);
    }

    /**
     * Pone el ticket En Proceso en espera (usuario, repuestos, autorización...).
     * La espera es un subregistro: el estado principal sigue siendo En Proceso.
     *
     * A partir de este flujo solo el Administrador puede ejecutar la pausa.
     * El Técnico debe solicitarla y esperar la aprobación.
     */
    public function ponerEnEspera()
    {
        $data = $this->getSessionData();
        if (!$data) return redirect()->to('/auth');

        // Se rechaza siempre, incluso si el técnico envía el POST directamente.
        if ($data['rol'] === 'Técnico') {
            session()->setFlashdata('error', 'Para pausar el ticket debes solicitar la pausa al administrador.');
            return redirect()->back();
        }
        if ($data['rol'] !== 'Administrador') {
            session()->setFlashdata('error', 'Solo los administradores pueden poner un ticket en espera.');
            return redirect()->back();
        }

        $idTicket = (int)$this->request->getPost('id_ticket');
        $idMotivo = (int)$this->request->getPost('id_motivo');
        $detalle  = mb_substr(trim((string)$this->request->getPost('detalle')), 0, self::MAX_MOTIVO);
        $ticket   = $this->ticketModel->find($idTicket);

        if (!$ticket) {
            session()->setFlashdata('error', 'Ticket no encontrado.');
            return redirect()->back();
        }
        if ((int)$ticket['id_estado'] !== 2) {
            session()->setFlashdata('error', 'Solo se puede poner en espera un ticket En Proceso.');
            return redirect()->back();
        }

        $motivo = $this->motivoEsperaModel->find($idMotivo);
        if (!$motivo || (int)($motivo['activo'] ?? 0) !== 1 || (int)($motivo['es_sistema'] ?? 0) === 1) {
            session()->setFlashdata('error', 'Selecciona un motivo de espera válido.');
            return redirect()->back();
        }

        $resultado = $this->cicloVida->ponerEnEspera($idTicket, $idMotivo, $detalle !== '' ? $detalle : null, $data['id_usuario']);
        if (!$resultado['ok']) {
            session()->setFlashdata('error', $resultado['mensaje']);
            return redirect()->back();
        }

        $this->historialModel->registrarAccion(
            $idTicket,
            $data['id_usuario'],
            'Ticket en Espera',
            "El ticket quedó en espera por «{$motivo['nombre']}»."
                . ($detalle !== '' ? " Detalle: {$detalle}." : '')
                . " El estado principal sigue siendo En Proceso."
        );

        session()->setFlashdata('success', 'Ticket puesto en espera. El tiempo de espera quedará registrado en el ciclo de vida.');
        return redirect()->to('/tickets/detalles/' . $idTicket);
    }

    /**
     * El técnico dueño solicita al Administrador que pause el ticket.
     * La solicitud no cambia el estado ni abre una espera todavía.
     */
    public function solicitarPausa()
    {
        $data = $this->getSessionData();
        if (!$data) return redirect()->to('/auth');

        if ($data['rol'] !== 'Técnico') {
            session()->setFlashdata('error', 'Solo el técnico dueño del ticket puede solicitar la pausa.');
            return redirect()->back();
        }

        $idTicket = (int)$this->request->getPost('id_ticket');
        $idMotivo = (int)$this->request->getPost('id_motivo');
        $detalle  = mb_substr(trim((string)$this->request->getPost('detalle')), 0, 1000);

        $ticket = $this->ticketModel->find($idTicket);
        if (!$ticket) {
            session()->setFlashdata('error', 'Ticket no encontrado.');
            return redirect()->back();
        }
        if ((int)$ticket['id_estado'] !== 2) {
            session()->setFlashdata('error', 'Solo se puede solicitar la pausa de un ticket En Proceso.');
            return redirect()->back();
        }
        if ((int)$ticket['id_tecnico_asignado'] !== $data['id_usuario']) {
            session()->setFlashdata('error', 'Solo el técnico dueño del ticket puede solicitar la pausa.');
            return redirect()->back();
        }
        if ($this->cicloVida->esperaAbierta($idTicket) !== null) {
            session()->setFlashdata('error', 'El ticket ya tiene una espera abierta.');
            return redirect()->back();
        }

        $motivo = $this->motivoEsperaModel->find($idMotivo);
        if (!$motivo || (int)($motivo['activo'] ?? 0) !== 1 || (int)($motivo['es_sistema'] ?? 0) === 1) {
            session()->setFlashdata('error', 'Selecciona un motivo de espera válido.');
            return redirect()->back();
        }

        $db = \Config\Database::connect();
        $db->transBegin();

        try {
            // Bloquear el ticket serializa dos solicitudes simultáneas del mismo
            // técnico y evita que queden dos solicitudes pendientes.
            $ticketBloqueado = $db->query(
                'SELECT id_ticket, id_estado, id_tecnico_asignado FROM tickets WHERE id_ticket = ? FOR UPDATE',
                [$idTicket]
            )->getRowArray();

            if (!$ticketBloqueado
                || (int)$ticketBloqueado['id_estado'] !== 2
                || (int)$ticketBloqueado['id_tecnico_asignado'] !== (int)$data['id_usuario']) {
                throw new \DomainException('El ticket ya no está En Proceso o no está asignado a ti.');
            }
            if ($this->cicloVida->esperaAbierta($idTicket) !== null) {
                throw new \DomainException('El ticket ya tiene una espera abierta.');
            }
            $pendientes = $db->query(
                'SELECT id_solicitud FROM ticket_pausas_solicitudes
                 WHERE id_ticket = ? AND estado = ? LIMIT 1 FOR UPDATE',
                [$idTicket, 'pendiente']
            )->getRowArray();
            if ($pendientes !== null) {
                throw new \DomainException('Ya existe una solicitud de pausa pendiente para este ticket.');
            }

            $now = date('Y-m-d H:i:s');
            $nueva = $this->pausaSolicitudModel->insert([
                'id_ticket'       => $idTicket,
                'id_tecnico'      => $data['id_usuario'],
                'id_motivo'       => $idMotivo,
                'detalle'         => $detalle !== '' ? $detalle : null,
                'estado'          => 'pendiente',
                'fecha_solicitud' => $now,
            ], true);
            if ($nueva === false) {
                throw new \RuntimeException('No se pudo registrar la solicitud.');
            }

            $registrada = $this->historialModel->registrarAccion(
                $idTicket,
                $data['id_usuario'],
                'Pausa Solicitada',
                "El técnico {$data['nombre']} solicitó pausar el ticket por «{$motivo['nombre']}»."
                    . ($detalle !== '' ? " Detalle: {$detalle}." : '')
                    . ' Queda a la espera de la aprobación del administrador. '
                    . ((int)($ticket['pausar_en_espera'] ?? 0) === 1
                        ? 'Esta política permite pausar el SLA/OLA: el plazo se detendrá al aprobar.'
                        : 'Esta política no pausa el SLA/OLA: la pausa será solo trazabilidad.')
            );
            if (!$registrada) {
                throw new \RuntimeException('No se pudo registrar la solicitud en el historial.');
            }

            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'No se pudo registrar la solicitud de pausa del ticket ' . $idTicket . ': ' . $e->getMessage());
            session()->setFlashdata('error', $e instanceof \DomainException
                ? $e->getMessage()
                : 'No se pudo registrar la solicitud de pausa. Inténtalo nuevamente.');
            return redirect()->back();
        }

        $this->notificador->enviarAAdministradores(
            "El técnico solicitó pausar el ticket #{$ticket['codigo_ticket']}: {$motivo['nombre']}.",
            'alerta',
            $idTicket
        );

        session()->setFlashdata('success', 'Solicitud de pausa enviada. El ticket seguirá En Proceso hasta que el administrador la apruebe.');
        return redirect()->to('/tickets/detalles/' . $idTicket);
    }

    /**
     * El Administrador aprueba una solicitud de pausa: abre la espera real,
     * la vincula a la solicitud, registra el historial y notifica.
     */
    public function aprobarPausa()
    {
        $data = $this->getSessionData();
        if (!$data) return redirect()->to('/auth');

        if ($data['rol'] !== 'Administrador') {
            session()->setFlashdata('error', 'Solo los administradores pueden aprobar una solicitud de pausa.');
            return redirect()->back();
        }

        $idSolicitud = (int)$this->request->getPost('id_solicitud');
        $db          = \Config\Database::connect();
        $db->transBegin();

        try {
            $solicitud = $db->query(
                'SELECT * FROM ticket_pausas_solicitudes WHERE id_solicitud = ? FOR UPDATE',
                [$idSolicitud]
            )->getRowArray();

            if (!$solicitud) {
                throw new \DomainException('La solicitud de pausa no existe.');
            }
            if (($solicitud['estado'] ?? '') !== 'pendiente') {
                throw new \DomainException('La solicitud ya fue aprobada o rechazada.');
            }

            $ticket = $db->query(
                'SELECT * FROM tickets WHERE id_ticket = ? FOR UPDATE',
                [(int)$solicitud['id_ticket']]
            )->getRowArray();

            if (!$ticket) {
                throw new \DomainException('El ticket asociado ya no existe.');
            }
            if ((int)$ticket['id_estado'] !== 2) {
                throw new \DomainException('Solo se puede aprobar la pausa de un ticket En Proceso.');
            }
            if ((int)$ticket['id_tecnico_asignado'] !== (int)$solicitud['id_tecnico']) {
                throw new \DomainException('El ticket ya no está asignado al técnico que solicitó la pausa.');
            }
            if ($this->cicloVida->esperaAbierta((int)$solicitud['id_ticket']) !== null) {
                throw new \DomainException('El ticket ya tiene una espera abierta.');
            }

            $now    = date('Y-m-d H:i:s');
            $espera = $this->cicloVida->ponerEnEspera(
                (int)$solicitud['id_ticket'],
                (int)$solicitud['id_motivo'],
                $solicitud['detalle'] !== null ? (string)$solicitud['detalle'] : null,
                $data['id_usuario'],
                $now
            );
            if (!$espera['ok'] || $espera['id_espera'] === null) {
                throw new \DomainException($espera['mensaje']);
            }

            $actualizada = $this->pausaSolicitudModel->update($idSolicitud, [
                'estado'           => 'aprobada',
                'id_admin'         => $data['id_usuario'],
                'fecha_resolucion' => $now,
                'id_espera'        => (int)$espera['id_espera'],
            ]);
            if ($actualizada === false) {
                throw new \RuntimeException('No se pudo actualizar la solicitud.');
            }

            $motivo = $this->motivoEsperaModel->find((int)$solicitud['id_motivo']);
            $nombreMotivo = $motivo['nombre'] ?? 'motivo registrado';

            $registrada = $this->historialModel->registrarAccion(
                (int)$solicitud['id_ticket'],
                $data['id_usuario'],
                'Pausa Aprobada',
                "El administrador {$data['nombre']} aprobó la pausa solicitada por el técnico. "
                    . "El ticket quedó en espera por «{$nombreMotivo}» y el estado principal sigue siendo En Proceso. "
                    . ((int)($ticket['pausar_en_espera'] ?? 0) === 1
                        ? 'Al reanudar se extenderán el SLA y el OLA por el tiempo en espera.'
                        : 'La pausa es solo trazabilidad: el SLA y el OLA siguen corriendo.')
            );
            if (!$registrada) {
                throw new \RuntimeException('No se pudo registrar la aprobación en el historial.');
            }

            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'No se pudo aprobar la solicitud de pausa ' . $idSolicitud . ': ' . $e->getMessage());
            session()->setFlashdata('error', $e instanceof \DomainException
                ? $e->getMessage()
                : 'No se pudo aprobar la solicitud de pausa. Inténtalo nuevamente.');
            return redirect()->back();
        }

        $this->notificador->enviar(
            (int)$solicitud['id_tecnico'],
            "Se aprobó tu solicitud de pausa para el ticket #{$ticket['codigo_ticket']}. Quedó en espera por «{$nombreMotivo}».",
            'info',
            (int)$solicitud['id_ticket']
        );
        $this->notificador->enviar(
            (int)$ticket['id_solicitante'],
            "El ticket #{$ticket['codigo_ticket']} quedó temporalmente en espera por «{$nombreMotivo}». El equipo retomará la atención.",
            'info',
            (int)$solicitud['id_ticket']
        );

        session()->setFlashdata('success', 'Solicitud aprobada. El ticket quedó en espera y se notificó al técnico y al solicitante.');
        return redirect()->back();
    }

    /**
     * El Administrador rechaza una solicitud de pausa. El motivo es obligatorio.
     */
    public function rechazarPausa()
    {
        $data = $this->getSessionData();
        if (!$data) return redirect()->to('/auth');

        if ($data['rol'] !== 'Administrador') {
            session()->setFlashdata('error', 'Solo los administradores pueden rechazar una solicitud de pausa.');
            return redirect()->back();
        }

        $idSolicitud   = (int)$this->request->getPost('id_solicitud');
        $motivoRechazo = mb_substr(trim((string)$this->request->getPost('motivo_rechazo')), 0, 2000);

        if ($motivoRechazo === '') {
            session()->setFlashdata('error', 'Debes indicar el motivo del rechazo.');
            return redirect()->back();
        }

        $db = \Config\Database::connect();
        $db->transBegin();

        try {
            $solicitud = $db->query(
                'SELECT * FROM ticket_pausas_solicitudes WHERE id_solicitud = ? FOR UPDATE',
                [$idSolicitud]
            )->getRowArray();

            if (!$solicitud) {
                throw new \DomainException('La solicitud de pausa no existe.');
            }
            if (($solicitud['estado'] ?? '') !== 'pendiente') {
                throw new \DomainException('La solicitud ya fue aprobada o rechazada.');
            }

            $ticket = $this->ticketModel->find((int)$solicitud['id_ticket']);
            if (!$ticket) {
                throw new \DomainException('El ticket asociado ya no existe.');
            }

            $now         = date('Y-m-d H:i:s');
            $actualizada = $this->pausaSolicitudModel->update($idSolicitud, [
                'estado'           => 'rechazada',
                'id_admin'         => $data['id_usuario'],
                'fecha_resolucion' => $now,
                'motivo_rechazo'   => $motivoRechazo,
            ]);
            if ($actualizada === false) {
                throw new \RuntimeException('No se pudo actualizar la solicitud.');
            }

            $registrada = $this->historialModel->registrarAccion(
                (int)$solicitud['id_ticket'],
                $data['id_usuario'],
                'Pausa Rechazada',
                "El administrador {$data['nombre']} rechazó la solicitud de pausa. Motivo: {$motivoRechazo}"
            );
            if (!$registrada) {
                throw new \RuntimeException('No se pudo registrar el rechazo en el historial.');
            }

            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'No se pudo rechazar la solicitud de pausa ' . $idSolicitud . ': ' . $e->getMessage());
            session()->setFlashdata('error', $e instanceof \DomainException
                ? $e->getMessage()
                : 'No se pudo rechazar la solicitud de pausa. Inténtalo nuevamente.');
            return redirect()->back();
        }

        $this->notificador->enviar(
            (int)$solicitud['id_tecnico'],
            "Se rechazó tu solicitud de pausa para el ticket #{$ticket['codigo_ticket']}. Motivo: {$motivoRechazo}",
            'alerta',
            (int)$solicitud['id_ticket']
        );

        session()->setFlashdata('success', 'Solicitud rechazada. Se notificó al técnico con el motivo.');
        return redirect()->back();
    }

    /**
     * Listado de solicitudes de pausa pendientes (solo Administrador).
     */
    public function pausasPendientes()
    {
        $data = $this->getSessionData();
        if (!$data) return redirect()->to('/auth');
        if ($data['rol'] !== 'Administrador') return redirect()->to('/dashboard');

        $data['solicitudes'] = $this->pausaSolicitudModel->pendientes();
        return view('tickets/pausas_pendientes', $data);
    }

    /**
     * Reanuda el ticket: cierra la espera abierta. Si la política del ticket
     * permite pausar, se extienden el SLA y el OLA; si no, es solo trazabilidad.
     */
    public function reanudar()
    {
        $data = $this->getSessionData();
        if (!$data) return redirect()->to('/auth');

        if (!in_array($data['rol'], ['Administrador', 'Técnico'], true)) {
            session()->setFlashdata('error', 'No tienes permiso para reanudar un ticket.');
            return redirect()->back();
        }

        $idTicket = (int)$this->request->getPost('id_ticket');
        $idEspera = (int)$this->request->getPost('id_espera');
        $ticket   = $this->ticketModel->find($idTicket);

        if (!$ticket) {
            session()->setFlashdata('error', 'Ticket no encontrado.');
            return redirect()->back();
        }
        if ((int)$ticket['id_estado'] !== 2) {
            session()->setFlashdata('error', 'Solo se puede reanudar un ticket En Proceso.');
            return redirect()->back();
        }
        if ($data['rol'] === 'Técnico' && (int)$ticket['id_tecnico_asignado'] !== $data['id_usuario']) {
            session()->setFlashdata('error', 'Solo el técnico dueño del ticket puede reanudarlo.');
            return redirect()->back();
        }

        // La espera de un caso con proveedor se cierra desde el cierre del caso,
        // no manualmente, para no desvincular el N4 de su trazabilidad operativa.
        $esperaAbierta = $this->cicloVida->esperaAbierta($idTicket);
        if ($esperaAbierta !== null && (int)($esperaAbierta['es_sistema'] ?? 0) === 1) {
            session()->setFlashdata('error', 'La espera corresponde a un caso con proveedor. Ciérralo desde el caso para reanudar el ticket.');
            return redirect()->back();
        }

        $resultado = $this->cicloVida->reanudar($idTicket, $data['id_usuario'], $idEspera > 0 ? $idEspera : null);
        if (!$resultado['ok']) {
            session()->setFlashdata('error', $resultado['mensaje']);
            return redirect()->back();
        }

        $textoPlazos = $resultado['aplicado_sla']
            ? ' Se extendieron el SLA global y el OLA por la pausa.'
            : ' El SLA global y el OLA siguieron corriendo: la pausa fue solo operativa.';

        $this->historialModel->registrarAccion(
            $idTicket,
            $data['id_usuario'],
            'Ticket Reanudado',
            'El ticket volvió a atención activa tras ' . formato_minutos($resultado['minutos']) . ' de espera.' . $textoPlazos
        );

        session()->setFlashdata('success', 'Ticket reanudado tras ' . formato_minutos($resultado['minutos']) . ' de espera.' . $textoPlazos);
        return redirect()->to('/tickets/detalles/' . $idTicket);
    }

    public function resolver()
    {
        $data = $this->getSessionData();
        if (!$data) return redirect()->to('/auth');
        // Registrar la solución es tarea exclusiva del técnico (el admin asigna/reasigna, no resuelve)
        if ($data['rol'] !== 'Técnico') {
            session()->setFlashdata('error', 'Solo el técnico asignado puede registrar la solución de un ticket.');
            return redirect()->back();
        }

        $idTicket = (int)$this->request->getPost('id_ticket');
        $solucion = trim((string)$this->request->getPost('solucion_aplicada'));

        if (mb_strlen($solucion) < 20) {
            session()->setFlashdata('error', 'La solución debe tener al menos 20 caracteres para que quede documentada.');
            return redirect()->back();
        }
        if (mb_strlen($solucion) > 5000) {
            session()->setFlashdata('error', 'La solución puede tener como máximo 5000 caracteres.');
            return redirect()->back();
        }

        $ticket = $this->ticketModel->find($idTicket);
        if (!$ticket) {
            session()->setFlashdata('error', 'Ticket no encontrado.');
            return redirect()->back();
        }

        if ((int)$ticket['id_estado'] !== 2) {
            session()->setFlashdata('error', 'Solo se puede registrar la solución de un ticket En Proceso.');
            return redirect()->back();
        }

        // El técnico solo puede resolver los tickets que tiene asignados
        if ((int)$ticket['id_tecnico_asignado'] !== $data['id_usuario']) {
            session()->setFlashdata('error', 'Solo el técnico asignado puede resolver este ticket.');
            return redirect()->back();
        }

        // Si el ticket está en manos de un proveedor (N4), primero debe cerrarse
        // el caso: mientras siga abierto la solución aún no está confirmada.
        $casoProveedorAbierto = $this->proveedorModel
            ->where('id_ticket', $idTicket)
            ->where('estado', 'abierto')
            ->countAllResults();
        if ($casoProveedorAbierto > 0) {
            session()->setFlashdata('error', 'El ticket tiene un caso abierto con el proveedor. Cierra ese caso antes de registrar la solución.');
            return redirect()->back();
        }

        $now = date('Y-m-d H:i:s');

        // Cierra esperas abiertas solo para trazabilidad operativa. El SLA
        // global no se extiende y la visita OLA se cierra al resolver.
        $espera = $this->cicloVida->cerrarEsperasAbiertas($idTicket, $data['id_usuario'], $now);

        $this->ticketModel->update($idTicket, [
            'solucion_aplicada' => $solucion,
            'id_estado'         => 3, // Resuelto (esperando confirmación del solicitante)
            'nivel_resolucion'  => (int)($ticket['nivel_actual'] ?? 1),
            'fecha_resolucion'  => $now,
        ]);

        // Ciclo de vida: cierra "En Proceso" y abre "Resuelto".
        $this->cicloVida->cambiarEstado($idTicket, 3, $data['id_usuario'], 'Solución registrada', $now);

        // Cerrar la asignación abierta y la visita OLA activa. La visita se
        // cierra con la fecha de resolución y se marca cumplida o incumplida
        // según su vencimiento efectivo.
        $this->ticketModel->db->table('ticket_asignaciones')
            ->where('id_ticket', $idTicket)
            ->where('fecha_fin IS NULL', null, false)
            ->update(['fecha_fin' => $now]);

        $this->olaVisitas->cerrar(
            $idTicket,
            $data['id_usuario'],
            'Ticket resuelto',
            $now
        );

        $this->historialModel->registrarAccion(
            $idTicket,
            $data['id_usuario'],
            'Solución Registrada',
            "El técnico registró la solución y marcó el ticket como Resuelto. Solución: {$solucion}"
                . ($espera['esperas'] > 0
                    ? ' Esperas cerradas: ' . $espera['esperas'] . ' (' . formato_minutos($espera['minutos']) . ').'
                    : '')
        );

        // Notificar al solicitante para que revise y cierre
        $this->notificador->enviar(
            (int)$ticket['id_solicitante'],
            "El técnico resolvió tu ticket #{$ticket['codigo_ticket']}. Por favor confirma y cierra la solicitud.",
            'resolucion',
            $idTicket
        );

        session()->setFlashdata('success', 'Solución registrada con éxito. El ticket quedó en estado Resuelto a la espera del cierre del solicitante.');
        return redirect()->to('/tickets/detalles/' . $idTicket);
    }

    public function cerrar()
    {
        $data = $this->getSessionData();
        if (!$data) return redirect()->to('/auth');

        $idTicket = (int)$this->request->getPost('id_ticket');
        $ticket = $this->ticketModel->find($idTicket);

        if (!$ticket) {
            session()->setFlashdata('error', 'Ticket no encontrado.');
            return redirect()->back();
        }

        // Solo quien creó el ticket (solicitante, o el admin si él lo creó) puede finalizarlo
        if ((int)$ticket['id_solicitante'] !== $data['id_usuario']) {
            session()->setFlashdata('error', 'Solo quien creó el ticket puede confirmar y cerrarlo.');
            return redirect()->back();
        }

        if ((int)$ticket['id_estado'] !== 3) {
            session()->setFlashdata('error', 'Solo se puede cerrar un ticket que esté Resuelto.');
            return redirect()->back();
        }

        $now = date('Y-m-d H:i:s');
        $this->ticketModel->update($idTicket, [
            'id_estado'    => 4, // Cerrado
            'fecha_cierre' => $now,
        ]);

        // Por seguridad, cerrar cualquier registro de asignación o visita OLA
        // que hubiera quedado abierto.
        $this->ticketModel->db->table('ticket_asignaciones')
            ->where('id_ticket', $idTicket)
            ->where('fecha_fin IS NULL', null, false)
            ->update(['fecha_fin' => $now]);

        $this->olaVisitas->cerrar(
            $idTicket,
            $data['id_usuario'],
            'Cierre definitivo del ticket',
            $now
        );

        // Ciclo de vida: cierra "Resuelto" y abre "Cerrado".
        $this->cicloVida->cambiarEstado($idTicket, 4, $data['id_usuario'], 'Cierre confirmado', $now);

        $this->historialModel->registrarAccion(
            $idTicket,
            $data['id_usuario'],
            'Ticket Cerrado',
            "El ticket fue confirmado y cerrado definitivamente por {$data['nombre']}."
        );

        // Archivar la solución aplicada en la Base de Conocimientos (una sola vez por ticket)
        if (!empty($ticket['solucion_aplicada']) && !$this->kbModel->existePorTicket($idTicket)) {
            $this->kbModel->crearConCodigo([
                'titulo'               => $ticket['asunto'],
                'contenido'            => $ticket['solucion_aplicada'],
                'id_autor'             => $ticket['id_tecnico_asignado'] ?? $data['id_usuario'],
                'id_ticket_referencia' => $idTicket,
                'fecha_creacion'       => $now,
                'fecha_actualizacion'  => $now,
            ]);
        }

        // Notificar al técnico asignado si existe
        if (!empty($ticket['id_tecnico_asignado'])) {
            $this->notificador->enviar(
                (int)$ticket['id_tecnico_asignado'],
                "El ticket #{$ticket['codigo_ticket']} ha sido validado y cerrado exitosamente por el solicitante.",
                'info',
                $idTicket
            );
        }

        session()->setFlashdata('success', "Ticket #{$ticket['codigo_ticket']} cerrado y finalizado exitosamente.");
        return redirect()->to('/tickets/mis-tickets');
    }
}
