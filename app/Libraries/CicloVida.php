<?php

namespace App\Libraries;

use App\Models\HistorialTicketModel;
use App\Models\MotivoEsperaModel;
use App\Models\TicketEsperaModel;
use App\Models\TicketEstadoHistorialModel;

/**
 * Ciclo de vida del ticket: segmentos por estado y períodos de espera.
 *
 * Decisiones:
 *  - No se agrega un estado principal "En Espera": la espera es un subregistro
 *    de "En Proceso" para no romper filtros, capacidad, asignación ni reportes.
 *  - Cada transición de estado cierra el segmento abierto y abre el nuevo.
 *  - Al cerrar una espera se calculan sus minutos. Si la política del ticket
 *    tiene `pausar_en_espera = 1`, se extienden los plazos de SLA por esos
 *    minutos (resolución y, si aún no hubo asignación, respuesta).
 *  - Los métodos usan la conexión compartida, por lo que pueden ejecutarse
 *    dentro de la transacción del asignador sin abrir una segunda transacción.
 */
class CicloVida
{
    private $db;
    private TicketEstadoHistorialModel $historialEstados;
    private TicketEsperaModel $esperas;
    private MotivoEsperaModel $motivos;
    private HistorialTicketModel $historialAcciones;
    private PoliticasSla $politicas;

    public function __construct()
    {
        $this->db                = \Config\Database::connect();
        $this->historialEstados  = new TicketEstadoHistorialModel();
        $this->esperas           = new TicketEsperaModel();
        $this->motivos           = new MotivoEsperaModel();
        $this->historialAcciones = new HistorialTicketModel();
        $this->politicas         = new PoliticasSla();
    }

    /**
     * Abre un segmento de estado. Si hay otro abierto, lo cierra en la misma fecha.
     * Si el segmento abierto ya es del mismo estado, no hace nada (idempotente).
     */
    public function abrirEstado(
        int $idTicket,
        int $idEstado,
        ?int $idUsuario = null,
        ?string $motivo = null,
        ?string $fecha = null
    ): void {
        $fecha = $this->fecha($fecha);

        $abierto = $this->db->table('ticket_estado_historial')
            ->where('id_ticket', $idTicket)
            ->where('fecha_fin IS NULL', null, false)
            ->orderBy('id_segmento', 'DESC')
            ->get()->getRowArray();

        if ($abierto !== null) {
            if ((int)$abierto['id_estado'] === $idEstado) {
                return;
            }
            $this->db->table('ticket_estado_historial')
                ->where('id_segmento', (int)$abierto['id_segmento'])
                ->update(['fecha_fin' => $fecha]);
        }

        $this->db->table('ticket_estado_historial')->insert([
            'id_ticket'         => $idTicket,
            'id_estado'         => $idEstado,
            'fecha_inicio'      => $fecha,
            'fecha_fin'         => null,
            'id_usuario_accion' => $idUsuario,
            'motivo'            => $motivo !== null ? mb_substr($motivo, 0, 200) : null,
        ]);
    }

    /**
     * Alias semántico para las transiciones del controlador/asignador.
     */
    public function cambiarEstado(
        int $idTicket,
        int $idEstado,
        ?int $idUsuario = null,
        ?string $motivo = null,
        ?string $fecha = null
    ): void {
        $this->abrirEstado($idTicket, $idEstado, $idUsuario, $motivo, $fecha);
    }

    /**
     * Pone el ticket en espera. Solo puede existir una espera abierta a la vez.
     *
     * @return array{ok:bool, mensaje:string, id_espera:?int}
     */
    public function ponerEnEspera(
        int $idTicket,
        int $idMotivo,
        ?string $detalle,
        ?int $idUsuario,
        ?string $fecha = null
    ): array {
        if ($this->esperaAbierta($idTicket) !== null) {
            return ['ok' => false, 'mensaje' => 'El ticket ya tiene una espera abierta. Reanúdalo antes de registrar otra.', 'id_espera' => null];
        }

        $motivo = $this->motivos->find($idMotivo);
        if ($motivo === null || (int)($motivo['activo'] ?? 0) !== 1) {
            return ['ok' => false, 'mensaje' => 'El motivo de espera no es válido o está inactivo.', 'id_espera' => null];
        }

        $this->db->table('ticket_esperas')->insert([
            'id_ticket'         => $idTicket,
            'id_motivo'         => $idMotivo,
            'detalle'           => $detalle !== null && $detalle !== '' ? mb_substr($detalle, 0, 255) : null,
            'fecha_inicio'      => $this->fecha($fecha),
            'fecha_fin'         => null,
            'minutos'           => null,
            'id_usuario_inicio' => $idUsuario,
            'id_usuario_fin'    => null,
            'aplicado_sla'      => 0,
        ]);

        return ['ok' => true, 'mensaje' => 'Ticket puesto en espera.', 'id_espera' => (int)$this->db->insertID()];
    }

    /**
     * Cierra una espera y aplica la pausa del SLA si la política lo define.
     *
     * @return array{ok:bool, mensaje:string, minutos:int, aplicado_sla:bool}
     */
    public function reanudar(
        int $idTicket,
        ?int $idUsuario,
        ?int $idEspera = null,
        ?string $fecha = null
    ): array {
        $fecha  = $this->fecha($fecha);
        $espera = $idEspera !== null
            ? $this->esperas->find($idEspera)
            : $this->esperas->abiertaPorTicket($idTicket);

        if ($espera === null || !empty($espera['fecha_fin'])) {
            return ['ok' => false, 'mensaje' => 'No hay una espera abierta para este ticket.', 'minutos' => 0, 'aplicado_sla' => false];
        }

        $inicio  = strtotime((string)$espera['fecha_inicio']);
        $fin     = strtotime($fecha);
        $minutos = ($inicio !== false && $fin !== false) ? max(0, (int)round(($fin - $inicio) / 60)) : 0;

        $aplicado = $this->extenderSlaPorEspera($idTicket, $minutos);

        $this->db->table('ticket_esperas')
            ->where('id_espera', (int)$espera['id_espera'])
            ->update([
                'fecha_fin'      => $fecha,
                'minutos'        => $minutos,
                'id_usuario_fin' => $idUsuario,
                'aplicado_sla'   => $aplicado ? 1 : 0,
            ]);

        return [
            'ok'           => true,
            'mensaje'      => 'Ticket reanudado.',
            'minutos'      => $minutos,
            'aplicado_sla' => $aplicado,
        ];
    }

    /**
     * Cierra todas las esperas abiertas (por ejemplo, al resolver o cerrar).
     *
     * @return array{esperas:int, minutos:int, aplicadas:int}
     */
    public function cerrarEsperasAbiertas(int $idTicket, ?int $idUsuario, ?string $fecha = null): array
    {
        $filas = $this->db->table('ticket_esperas')
            ->where('id_ticket', $idTicket)
            ->where('fecha_fin IS NULL', null, false)
            ->orderBy('id_espera', 'ASC')
            ->get()->getResultArray();

        $total = 0;
        $aplicadas = 0;
        foreach ($filas as $fila) {
            $r = $this->reanudar($idTicket, $idUsuario, (int)$fila['id_espera'], $fecha);
            if ($r['ok']) {
                $total += $r['minutos'];
                $aplicadas += $r['aplicado_sla'] ? 1 : 0;
            }
        }

        return ['esperas' => count($filas), 'minutos' => $total, 'aplicadas' => $aplicadas];
    }

    /**
     * Extiende los plazos del ticket por los minutos de espera, si su política
     * pausa en espera. Devuelve true si realmente se extendió el SLA.
     */
    public function extenderSlaPorEspera(int $idTicket, int $minutos): bool
    {
        if ($minutos <= 0) {
            return false;
        }

        $ticket = $this->db->table('tickets')
            ->select('id_ticket, id_sla_politica, fecha_vencimiento_sla, fecha_limite_respuesta, fecha_asignacion')
            ->where('id_ticket', $idTicket)
            ->get()->getRowArray();

        if ($ticket === null || empty($ticket['fecha_vencimiento_sla'])) {
            return false;
        }

        if (!$this->politicas->pausaEnEspera(isset($ticket['id_sla_politica']) ? (int)$ticket['id_sla_politica'] : null)) {
            return false;
        }

        $minutos = (int)$minutos;
        $this->db->query(
            'UPDATE tickets
             SET fecha_vencimiento_sla = DATE_ADD(fecha_vencimiento_sla, INTERVAL ' . $minutos . ' MINUTE)
             WHERE id_ticket = ?',
            [$idTicket]
        );

        // La primera respuesta aún no ocurrió: su plazo también se pausa.
        if (empty($ticket['fecha_asignacion']) && !empty($ticket['fecha_limite_respuesta'])) {
            $this->db->query(
                'UPDATE tickets
                 SET fecha_limite_respuesta = DATE_ADD(fecha_limite_respuesta, INTERVAL ' . $minutos . ' MINUTE)
                 WHERE id_ticket = ?',
                [$idTicket]
            );
        }

        return true;
    }

    public function esperaAbierta(int $idTicket): ?array
    {
        return $this->esperas->abiertaPorTicket($idTicket);
    }

    /**
     * @return list<array>
     */
    public function esperas(int $idTicket): array
    {
        return $this->esperas->porTicket($idTicket);
    }

    /**
     * @return list<array>
     */
    public function historialEstados(int $idTicket): array
    {
        return $this->historialEstados->porTicket($idTicket);
    }

    /**
     * Minutos totales de espera (las esperas abiertas cuentan hasta ahora).
     */
    public function minutosEspera(int $idTicket): int
    {
        $minutos = 0;
        $ahora   = time();
        foreach ($this->esperas($idTicket) as $espera) {
            if (!empty($espera['fecha_fin'])) {
                $minutos += (int)($espera['minutos'] ?? 0);
                continue;
            }
            $inicio = strtotime((string)$espera['fecha_inicio']);
            if ($inicio !== false) {
                $minutos += max(0, (int)round(($ahora - $inicio) / 60));
            }
        }
        return $minutos;
    }

    /**
     * Registra una acción en el historial general del ticket.
     */
    public function registrarAccion(int $idTicket, ?int $idUsuario, string $accion, string $descripcion): void
    {
        $this->historialAcciones->registrarAccion($idTicket, (int)$idUsuario, $accion, $descripcion);
    }

    private function fecha(?string $fecha): string
    {
        return $fecha !== null && $fecha !== '' ? $fecha : date('Y-m-d H:i:s');
    }
}
