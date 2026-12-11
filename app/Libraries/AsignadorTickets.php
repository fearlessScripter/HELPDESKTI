<?php

namespace App\Libraries;

use App\Models\TicketModel;
use App\Models\UsuarioModel;
use App\Models\HistorialTicketModel;
use Config\Enrutamiento;

/**
 * Motor de asignación de tickets (manual y automática) del modelo N1-N3.
 *
 * Reglas:
 *  - Un ticket solo puede asignarse a un técnico del MISMO nivel del ticket
 *    (el nivel del ticket solo sube por escalamiento del técnico dueño).
 *  - La asignación automática elige, entre los técnicos disponibles del nivel,
 *    al de menor ocupación ponderada. Desempate: la última asignación más
 *    antigua y, por último, el id.
 *  - Cada asignación deja un registro en ticket_asignaciones y cierra el
 *    registro abierto anterior (si lo hay). El SLA global y la visita OLA no
 *    se reinician: una reasignación del mismo nivel conserva la visita.
 *  - La asignación se guarda en una transacción. Las notificaciones se envían
 *    después de confirmar la transacción, para que un fallo al notificar no
 *    deshaga la asignación.
 */
class AsignadorTickets
{
    private TicketModel $ticketModel;
    private UsuarioModel $usuarioModel;
    private HistorialTicketModel $historialModel;
    private Enrutamiento $config;
    private Notificador $notificador;
    private CicloVida $cicloVida;
    private OlaVisitas $olaVisitas;

    public function __construct(
        ?TicketModel $ticketModel = null,
        ?UsuarioModel $usuarioModel = null,
        ?Notificador $notificador = null
    ) {
        $this->ticketModel  = $ticketModel ?? new TicketModel();
        $this->usuarioModel = $usuarioModel ?? new UsuarioModel();
        $this->historialModel = new HistorialTicketModel();
        $this->config       = config(Enrutamiento::class);
        $this->notificador  = $notificador ?? new Notificador();
        $this->cicloVida    = new CicloVida();
        $this->olaVisitas   = new OlaVisitas();
    }

    /**
     * Técnicos activos y disponibles de un nivel, ordenados por conveniencia
     * para recibir un ticket nuevo.
     *
     * @return list<array>
     */
    public function candidatos(int $nivel): array
    {
        // Solo entran los que aún tienen cupo: ocupación < 100 % de su capacidad.
        $tecnicos = array_values(array_filter(
            $this->usuarioModel->getTecnicos(true, $nivel),
            static fn (array $t): bool => (float)$t['ocupacion'] < 1.0
        ));

        usort($tecnicos, static function (array $a, array $b): int {
            // 1) menor ocupación
            if ($a['ocupacion'] != $b['ocupacion']) {
                return $a['ocupacion'] <=> $b['ocupacion'];
            }
            // 2) quien lleva más tiempo sin recibir un ticket (null = nunca)
            $ua = $a['ultima_asignacion'];
            $ub = $b['ultima_asignacion'];
            if ($ua !== $ub) {
                if ($ua === null) return -1;
                if ($ub === null) return 1;
                return strcmp($ua, $ub);
            }
            // 3) id, para que el resultado sea estable
            return (int)$a['id_usuario'] <=> (int)$b['id_usuario'];
        });

        return $tecnicos;
    }

    /**
     * Mejor candidato del nivel, excluyendo los ids indicados.
     *
     * @param int $peso Peso de la prioridad del ticket que se va a asignar. Se
     *                  suma a la carga actual para no aceptar a un técnico que
     *                  quedaría por encima de su capacidad.
     */
    public function elegir(int $nivel, array $excluir = [], int $peso = 0): ?array
    {
        $excluir = array_map('intval', $excluir);
        foreach ($this->candidatos($nivel) as $tecnico) {
            if (in_array((int)$tecnico['id_usuario'], $excluir, true)) {
                continue;
            }

            $capacidad = max(1, (int)($tecnico['capacidad_efectiva'] ?? 1));
            $carga     = (int)($tecnico['carga_actual'] ?? 0);
            if ($carga + $peso > $capacidad) {
                continue;
            }

            return $tecnico;
        }
        return null;
    }

    /**
     * Asigna un ticket a un técnico. No notifica.
     *
     * @return array{ok: bool, mensaje: string, anterior: ?int, asignacion: ?int, tecnico: ?array, ticket: ?array}
     */
    public function asignar(
        int $idTicket,
        int $idTecnico,
        int $idUsuarioAccion,
        ?string $motivo = null,
        bool $automatica = false,
        ?string $tipo = null
    ): array {
        $ticket = $this->ticketModel->find($idTicket);
        if (!$ticket) {
            return $this->error('El ticket indicado no existe.');
        }
        if (!in_array((int)$ticket['id_estado'], [1, 2], true)) {
            return $this->error('Solo se pueden asignar tickets en estado Pendiente o En Proceso.');
        }

        $tecnico = $this->usuarioModel->find($idTecnico);
        if (!$tecnico || (int)$tecnico['id_rol'] !== 2 || $tecnico['estado'] !== 'activo') {
            return $this->error('El técnico indicado no existe o no está activo.');
        }

        $nivelTicket = (int)($ticket['nivel_actual'] ?? 1);
        $nivelTecnico = (int)($tecnico['nivel_soporte'] ?? 1);
        if ($nivelTecnico !== $nivelTicket) {
            return $this->error("El ticket está en N{$nivelTicket} y {$tecnico['nombre_completo']} es N{$nivelTecnico}. Solo puede asignarse a un técnico del mismo nivel.");
        }
        if ((int)($tecnico['disponible'] ?? 1) !== 1) {
            return $this->error("{$tecnico['nombre_completo']} está marcado como No disponible.");
        }

        $anterior = !empty($ticket['id_tecnico_asignado']) ? (int)$ticket['id_tecnico_asignado'] : null;
        if ($anterior === $idTecnico) {
            return $this->error("El ticket ya está asignado a {$tecnico['nombre_completo']}.");
        }

        // Ticket En Proceso: el administrador puede reasignar explícitamente
        // entre técnicos del mismo nivel. Los demás cambios de dueño solo se
        // permiten si el técnico actual está ausente o por escalamiento.
        $esEscalamiento = $tipo === 'escalamiento';
        if ($anterior !== null && (int)$ticket['id_estado'] === 2 && !$esEscalamiento && $tipo !== 'reasignacion') {
            $duenio = $this->usuarioModel->find($anterior);
            if ($duenio === null || (int)($duenio['disponible'] ?? 1) === 1) {
                return $this->error('El ticket está En Proceso con un técnico disponible: solo puede cambiar de dueño si ese técnico está marcado como No disponible.');
            }
            if ($motivo === null || trim($motivo) === '') {
                return $this->error('Debes indicar el motivo del cambio de técnico (ausencia del técnico actual).');
            }
        }

        // Tipo del registro: el primero es 'asignacion'; un cambio de nivel es
        // 'escalamiento'; cualquier otro cambio de técnico es 'reasignacion'.
        if ($tipo === null) {
            if ($anterior === null) {
                $tipo = 'asignacion';
            } else {
                $nivelAnterior = (int)$this->ticketModel->db->table('ticket_asignaciones')
                    ->select('nivel')
                    ->where('id_ticket', $idTicket)
                    ->where('id_tecnico', $anterior)
                    ->orderBy('id_asignacion', 'DESC')
                    ->get()->getRow()->nivel ?? $nivelTicket;
                $tipo = $nivelTicket > (int)$nivelAnterior ? 'escalamiento' : 'reasignacion';
            }
        }

        $esReasignacion = $tipo === 'reasignacion';

        $db  = $this->ticketModel->db;
        $now = date('Y-m-d H:i:s');

        // Carga del técnico ANTES de asignar, para dejarla en el historial.
        $cargaPrevia = (int)($this->ticketModel->cargaPorTecnico()[$idTecnico] ?? 0);
        $capacidad   = $this->config->capacidadTecnico(
            $nivelTecnico,
            isset($tecnico['capacidad_maxima']) && $tecnico['capacidad_maxima'] !== null
                ? (int)$tecnico['capacidad_maxima']
                : null
        );

        // Tanto la asignación manual como la automática respetan la capacidad:
        // el peso del ticket se suma a la carga actual antes de aceptar.
        $peso = $this->config->pesoPrioridad((int)($ticket['id_prioridad'] ?? 0));
        if ($cargaPrevia + $peso > $capacidad) {
            return $this->error("{$tecnico['nombre_completo']} alcanzó su capacidad máxima ({$cargaPrevia}/{$capacidad}). Elige otro técnico o amplía su capacidad.");
        }

        $db->transBegin();
        try {
            // Red de seguridad: toda asignación debe pertenecer a una visita de
            // nivel. En reasignaciones la visita ya existe y NO se reinicia.
            $visita = $this->olaVisitas->asegurarAbierta($ticket, $idUsuarioAccion, $now);

            // Cerrar la asignación abierta (si existe)
            $db->table('ticket_asignaciones')
                ->where('id_ticket', $idTicket)
                ->where('fecha_fin IS NULL', null, false)
                ->update(['fecha_fin' => $now]);

            $db->table('ticket_asignaciones')->insert([
                'id_ticket'         => $idTicket,
                'id_tecnico'        => $idTecnico,
                'nivel'             => $nivelTicket,
                'id_visita'         => $visita !== null ? (int)$visita['id_visita'] : null,
                'fecha_inicio'      => $now,
                'fecha_fin'         => null,
                'tipo'              => $tipo,
                'motivo'            => $motivo,
                'automatica'        => $automatica ? 1 : 0,
                'id_usuario_accion' => $idUsuarioAccion,
            ]);
            $idAsignacion = (int)$db->insertID();

            $datos = [
                'id_tecnico_asignado' => $idTecnico,
                'id_estado'           => 2, // En Proceso
            ];
            // La primera asignación fija fecha_asignacion; las siguientes NO la
            // reinician: el SLA global y la visita OLA tampoco se reinician.
            if (empty($ticket['fecha_asignacion'])) {
                $datos['fecha_asignacion'] = $now;
            }

            $db->table('tickets')->where('id_ticket', $idTicket)->update($datos);

            // Ciclo de vida: si venía de Pendiente, cierra ese segmento y abre
            // "En Proceso". Reasignar o escalar no cambia el estado principal.
            if ((int)$ticket['id_estado'] === 1) {
                $this->cicloVida->cambiarEstado(
                    $idTicket,
                    2,
                    $idUsuarioAccion,
                    $motivo !== null && $motivo !== '' ? $motivo : 'Asignación de técnico',
                    $now
                );
            }

            if (!$db->transStatus()) {
                throw new \RuntimeException('No se pudo guardar la asignación.');
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Asignación fallida (ticket ' . $idTicket . '): ' . $e->getMessage());
            return $this->error('No se pudo guardar la asignación. Intenta nuevamente.');
        }

        $verbo   = $esReasignacion ? 'Reasignado' : 'Asignado';
        $detalle = "{$verbo} a {$tecnico['nombre_completo']} (N{$nivelTicket})";
        if ($automatica) {
            $detalle .= " por asignación automática (carga previa: {$cargaPrevia}/{$capacidad})";
        }
        $detalle .= '.';
        if ($anterior !== null) {
            $antes = $this->usuarioModel->find($anterior);
            if ($antes) {
                $detalle .= " Antes estaba con {$antes['nombre_completo']}.";
            }
        }
        // En un escalamiento el motivo ya quedó narrado en el registro "Ticket Escalado":
        // repetirlo en "Ticket Asignado" duplicaba la misma información en la trazabilidad.
        if ($tipo !== 'escalamiento' && $motivo !== null && $motivo !== '') {
            $detalle .= " Motivo: {$motivo}.";
        }
        $detalle .= ' Estado: En Proceso.';

        $this->historialModel->registrarAccion(
            $idTicket,
            $idUsuarioAccion,
            $esReasignacion ? 'Ticket Reasignado' : 'Ticket Asignado',
            $detalle
        );

        return [
            'ok'         => true,
            'mensaje'    => ($esReasignacion ? 'Ticket reasignado a ' : 'Ticket asignado a ') . $tecnico['nombre_completo'] . '.',
            'anterior'   => $anterior,
            'asignacion' => $idAsignacion,
            'tecnico'    => $tecnico,
            'ticket'     => $ticket,
        ];
    }

    /**
     * Asigna automáticamente un ticket al mejor técnico disponible de su nivel.
     * Si no hay candidatos, deja el ticket Pendiente y sin técnico.
     *
     * @return array{ok: bool, mensaje: string, motivo: string, tecnico: ?array, anterior: ?int, ticket: ?array}
     */
    public function asignarAutomatico(int $idTicket, int $idUsuarioAccion, ?string $motivo = null, ?string $tipoForzado = null): array
    {
        $ticket = $this->ticketModel->find($idTicket);
        if (!$ticket) {
            return ['ok' => false, 'mensaje' => 'El ticket indicado no existe.', 'motivo' => 'no_existe', 'tecnico' => null, 'anterior' => null, 'ticket' => null];
        }

        $nivel   = (int)($ticket['nivel_actual'] ?? 1);
        $excluir = !empty($ticket['id_tecnico_asignado']) ? [(int)$ticket['id_tecnico_asignado']] : [];

        // La asignación automática es para tickets sin técnico. Un ticket En Proceso
        // solo cambia de dueño por la excepción del técnico ausente ("Asignar") o
        // por escalamiento (que sí pasa tipoForzado = 'escalamiento').
        if ((int)$ticket['id_estado'] === 2 && $tipoForzado !== 'escalamiento') {
            return ['ok' => false, 'motivo' => 'en_proceso', 'tecnico' => null, 'anterior' => null, 'ticket' => $ticket,
                'mensaje' => 'La asignación automática solo aplica a tickets Pendientes sin técnico.'];
        }

        $tecnico = $this->elegir($nivel, $excluir, $this->config->pesoPrioridad((int)($ticket['id_prioridad'] ?? 0)));

        if ($tecnico === null) {
            // Sin técnico disponible: el ticket vuelve a la cola (Pendiente, sin dueño).
            $db  = $this->ticketModel->db;
            $now = date('Y-m-d H:i:s');
            $db->transBegin();
            try {
                $db->table('ticket_asignaciones')
                    ->where('id_ticket', $idTicket)
                    ->where('fecha_fin IS NULL', null, false)
                    ->update(['fecha_fin' => $now]);
                $db->table('tickets')->where('id_ticket', $idTicket)->update([
                    'id_tecnico_asignado' => null,
                    'id_estado'           => 1, // Pendiente
                ]);

                // Si venía de un nivel superior, vuelve a la cola sin técnico.
                $this->cicloVida->cambiarEstado(
                    $idTicket,
                    1,
                    $idUsuarioAccion,
                    "Sin técnico disponible en N{$nivel}; vuelve a la cola",
                    $now
                );

                if (!$db->transStatus()) {
                    throw new \RuntimeException('No se pudo liberar el ticket.');
                }
                $db->transCommit();
            } catch (\Throwable $e) {
                $db->transRollback();
                log_message('error', 'Liberación de ticket fallida (' . $idTicket . '): ' . $e->getMessage());
                return ['ok' => false, 'mensaje' => 'No se pudo actualizar el ticket.', 'motivo' => 'error', 'tecnico' => null, 'anterior' => null, 'ticket' => $ticket];
            }

            $anterior = !empty($ticket['id_tecnico_asignado']) ? (int)$ticket['id_tecnico_asignado'] : null;

            // En un escalamiento el motivo ya quedó narrado en "Ticket Escalado";
            // repetirlo aquí (o en "Ticket Asignado") lo duplicaría en la trazabilidad.
            $motivoDetalle = ($tipoForzado !== 'escalamiento' && $motivo !== null && $motivo !== '')
                ? " Motivo: {$motivo}"
                : '';

            if ($anterior !== null) {
                $this->historialModel->registrarAccion(
                    $idTicket,
                    $idUsuarioAccion,
                    'Ticket sin asignar',
                    "El ticket quedó sin técnico en N{$nivel} porque no había ninguno disponible. Quedó Pendiente para asignación manual."
                        . $motivoDetalle
                );
            }

            return [
                'ok'       => false,
                'mensaje'  => "No hay técnicos disponibles en N{$nivel}. El ticket quedó Pendiente para asignación manual.",
                'motivo'   => 'sin_candidatos',
                'tecnico'  => null,
                'anterior' => $anterior,
                'ticket'   => $ticket,
            ];
        }

        $resultado = $this->asignar(
            $idTicket,
            (int)$tecnico['id_usuario'],
            $idUsuarioAccion,
            $motivo,
            true,
            $tipoForzado
        );
        $resultado['motivo'] = $resultado['ok'] ? 'asignado' : 'error';
        return $resultado;
    }

    /**
     * Vista previa (sin escribir en la base) de la asignación automática masiva.
     *
     * @return array{tickets: list<array>, sin_candidatos: int, por_nivel: array<int, int>}
     */
    public function vistaPreviaPendientes(?int $nivel = null): array
    {
        $tickets = $this->ticketsPendientes($nivel);
        $candidatos = [];
        foreach (array_unique(array_map(static fn ($t) => (int)($t['nivel_actual'] ?? 1), $tickets)) as $n) {
            $candidatos[$n] = $this->candidatos($n);
        }

        $cargaSimulada = [];
        $ultimaSimulada = [];
        $filas = [];
        $sinCandidatos = 0;
        $porNivel = [];

        foreach ($tickets as $ticket) {
            $n = (int)($ticket['nivel_actual'] ?? 1);
            $peso = $this->config->pesoPrioridad((int)($ticket['id_prioridad'] ?? 0));
            $elegido = null;
            $mejor = null;

            foreach ($candidatos[$n] ?? [] as $tec) {
                $id = (int)$tec['id_usuario'];
                $carga = ($cargaSimulada[$id] ?? (int)$tec['carga_actual']);
                $cap   = max(1, (int)$tec['capacidad_efectiva']);
                $ocupacion = $carga / $cap;
                $ultima = $ultimaSimulada[$id] ?? $tec['ultima_asignacion'];

                // Capacidad: el peso del ticket también cuenta. Si al sumarlo se
                // pasa del cupo, este técnico no es candidato.
                if ($carga + $peso > $cap) {
                    continue;
                }

                if ($mejor === null) {
                    $mejor = [$ocupacion, $ultima, $id];
                    $elegido = $tec;
                    continue;
                }
                [$ocO, $ulO, $idO] = $mejor;
                $gana = $ocupacion < $ocO
                    || ($ocupacion == $ocO && $this->ultimaEsMenor($ultima, $ulO))
                    || ($ocupacion == $ocO && $ultima === $ulO && $id < $idO);
                if ($gana) {
                    $mejor = [$ocupacion, $ultima, $id];
                    $elegido = $tec;
                }
            }

            if ($elegido === null) {
                $sinCandidatos++;
                $filas[] = [
                    'ticket'   => $ticket,
                    'nivel'    => $n,
                    'tecnico'  => null,
                    'ocupacion' => null,
                ];
                continue;
            }

            $id = (int)$elegido['id_usuario'];
            $cargaSimulada[$id] = ($cargaSimulada[$id] ?? (int)$elegido['carga_actual'])
                + $this->config->pesoPrioridad((int)$ticket['id_prioridad']);
            $ultimaSimulada[$id] = date('Y-m-d H:i:s');
            $porNivel[$n] = ($porNivel[$n] ?? 0) + 1;

            $filas[] = [
                'ticket'    => $ticket,
                'nivel'     => $n,
                'tecnico'   => $elegido,
                'ocupacion' => $cargaSimulada[$id] / max(1, (int)$elegido['capacidad_efectiva']),
            ];
        }

        return [
            'tickets'        => $filas,
            'sin_candidatos' => $sinCandidatos,
            'por_nivel'      => $porNivel,
        ];
    }

    /**
     * Asigna automáticamente todos los tickets Pendientes sin técnico.
     *
     * @return array{asignados: int, sin_candidatos: int, errores: int, detalle: list<array>}
     */
    public function asignarPendientes(int $idUsuarioAccion, bool $dryRun = false, ?int $nivel = null): array
    {
        if ($dryRun) {
            $previa = $this->vistaPreviaPendientes($nivel);
            return [
                'asignados'      => count($previa['tickets']) - $previa['sin_candidatos'],
                'sin_candidatos' => $previa['sin_candidatos'],
                'errores'        => 0,
                'detalle'        => $previa['tickets'],
            ];
        }

        $tickets = $this->ticketsPendientes($nivel);
        $asignados = 0;
        $sinCandidatos = 0;
        $errores = 0;
        $detalle = [];

        foreach ($tickets as $ticket) {
            $resultado = $this->asignarAutomatico((int)$ticket['id_ticket'], $idUsuarioAccion, 'Asignación automática masiva');
            $detalle[] = [
                'ticket'  => $ticket,
                'nivel'   => (int)($ticket['nivel_actual'] ?? 1),
                'tecnico' => $resultado['tecnico'] ?? null,
                'mensaje' => $resultado['mensaje'],
                'ok'      => $resultado['ok'],
            ];

            if ($resultado['ok']) {
                $asignados++;
                $this->notificarAsignacion($ticket, (int)$resultado['tecnico']['id_usuario'], $resultado['anterior'] ?? null);
            } elseif (($resultado['motivo'] ?? '') === 'sin_candidatos') {
                $sinCandidatos++;
                $this->notificador->enviarAAdministradores(
                    "Asignación automática: no hay técnicos disponibles en N" . (int)($ticket['nivel_actual'] ?? 1)
                        . " para el ticket #{$ticket['codigo_ticket']}. Quedó Pendiente.",
                    'alerta',
                    (int)$ticket['id_ticket']
                );
            } else {
                $errores++;
            }
        }

        return [
            'asignados'      => $asignados,
            'sin_candidatos' => $sinCandidatos,
            'errores'        => $errores,
            'detalle'        => $detalle,
        ];
    }

    /**
     * Notifica a técnico nuevo, técnico anterior y solicitante.
     * Se llama SIEMPRE después de confirmar la transacción de asignación.
     */
    public function notificarAsignacion(array $ticket, int $idTecnico, ?int $idAnterior = null): void
    {
        $idTicket = (int)$ticket['id_ticket'];
        $codigo   = $ticket['codigo_ticket'];
        $asunto   = $ticket['asunto'];
        $nombre   = (string)($this->usuarioModel->find($idTecnico)['nombre_completo'] ?? 'un técnico');

        $this->notificador->enviar(
            $idTecnico,
            "Se te asignó el ticket #{$codigo}: {$asunto}",
            'asignacion',
            $idTicket
        );

        if ($idAnterior !== null && $idAnterior !== $idTecnico) {
            $this->notificador->enviar(
                $idAnterior,
                "El ticket #{$codigo} pasó a otro técnico.",
                'info',
                $idTicket
            );
        }

        if (!empty($ticket['id_solicitante'])) {
            $this->notificador->enviar(
                (int)$ticket['id_solicitante'],
                "Tu ticket #{$codigo} ahora está En Proceso, asignado a {$nombre}.",
                'info',
                $idTicket
            );
        }
    }

    /**
     * Tickets Pendientes sin técnico, primero los más urgentes y antiguos.
     *
     * @return list<array>
     */
    private function ticketsPendientes(?int $nivel): array
    {
        $b = $this->ticketModel->db->table('tickets')
            ->select('tickets.id_ticket, tickets.codigo_ticket, tickets.asunto, tickets.id_prioridad, tickets.nivel_actual, tickets.id_solicitante, tickets.id_tecnico_asignado, tickets.fecha_creacion, prioridades.nombre AS prioridad_nombre, prioridades.tiempo_sla_minutos AS sla_minutos')
            ->join('prioridades', 'prioridades.id_prioridad = tickets.id_prioridad', 'left')
            ->where('tickets.id_estado', 1)
            ->where('tickets.id_tecnico_asignado IS NULL', null, false)
            ->orderBy('tickets.id_prioridad', 'DESC')
            ->orderBy('tickets.fecha_creacion', 'ASC');

        if ($nivel !== null) {
            $b->where('tickets.nivel_actual', $nivel);
        }

        return $b->get()->getResultArray();
    }

    private function ultimaEsMenor(?string $a, ?string $b): bool
    {
        if ($a === $b) return false;
        if ($a === null) return true;
        if ($b === null) return false;
        return strcmp($a, $b) < 0;
    }

    /**
     * @return array{ok: false, mensaje: string, anterior: null, asignacion: null, tecnico: null, ticket: null}
     */
    private function error(string $mensaje): array
    {
        return ['ok' => false, 'mensaje' => $mensaje, 'anterior' => null, 'asignacion' => null, 'tecnico' => null, 'ticket' => null];
    }
}
