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
 *  - Al cerrar una espera se calculan sus minutos. Si el ticket nació con una
 *    política que permite pausar el SLA/OLA, se extienden sus vencimientos;
 *    si no, la pausa es solo trazabilidad operativa.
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

    public function __construct()
    {
        $this->db                = \Config\Database::connect();
        $this->historialEstados  = new TicketEstadoHistorialModel();
        $this->esperas           = new TicketEsperaModel();
        $this->motivos           = new MotivoEsperaModel();
        $this->historialAcciones = new HistorialTicketModel();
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
     * Cierra una espera. Si el ticket permite pausar su SLA/OLA, suma los
     * minutos de espera a los vencimientos; si no, queda como trazabilidad.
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

        $motivoEspera = $this->db->table('ticket_esperas')
            ->select('motivos_espera.es_sistema')
            ->join('motivos_espera', 'motivos_espera.id_motivo = ticket_esperas.id_motivo', 'left')
            ->where('ticket_esperas.id_espera', (int)$espera['id_espera'])
            ->get()->getRowArray();
        $esSistema = $motivoEspera !== null && (int)($motivoEspera['es_sistema'] ?? 0) === 1;

        $inicio  = strtotime((string)$espera['fecha_inicio']);
        $fin     = strtotime($fecha);
        $minutos = ($inicio !== false && $fin !== false) ? max(0, (int)round(($fin - $inicio) / 60)) : 0;

        $ticket      = $this->db->table('tickets')->where('id_ticket', $idTicket)->get()->getRowArray();
        $pausaActiva = $ticket !== null && (int)($ticket['pausar_en_espera'] ?? 0) === 1;

        // Solo la pausa manual (solicitada por el técnico) detiene el SLA/OLA.
        // La espera del proveedor (es_sistema) sigue corriendo los plazos.
        $aplicadoSla = false;
        if ($pausaActiva && !$esSistema && $minutos > 0) {
            $this->extenderPlazosPorPausa($idTicket, $minutos);
            $aplicadoSla = true;
        }

        $this->db->table('ticket_esperas')
            ->where('id_espera', (int)$espera['id_espera'])
            ->update([
                'fecha_fin'      => $fecha,
                'minutos'        => $minutos,
                'id_usuario_fin' => $idUsuario,
                'aplicado_sla'   => $aplicadoSla ? 1 : 0,
            ]);

        return [
            'ok'           => true,
            'mensaje'      => $aplicadoSla ? 'Ticket reanudado. Se extendió el SLA/OLA por la pausa.' : 'Ticket reanudado.',
            'minutos'      => $minutos,
            'aplicado_sla' => $aplicadoSla,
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
     * Compatibilidad: la pausa ya no extiende el SLA. Se deja el método como
     * no-op explícito para que ninguna llamada antigua reactive la extensión.
     */
    public function extenderSlaPorEspera(int $idTicket, int $minutos): bool
    {
        return false;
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

    /**
     * Extiende los vencimientos del SLA y del OLA activo por los minutos de
     * pausa. Solo se invoca cuando la política del ticket permite pausar.
     */
    private function extenderPlazosPorPausa(int $idTicket, int $minutos): void
    {
        $minutos = max(1, (int)$minutos);
        $idTicket = (int)$idTicket;

        $this->db->query(
            'UPDATE tickets
             SET fecha_vencimiento_sla = IF(fecha_vencimiento_sla IS NULL, NULL, DATE_ADD(fecha_vencimiento_sla, INTERVAL ' . $minutos . ' MINUTE)),
                 fecha_limite_respuesta = IF(fecha_limite_respuesta IS NULL, NULL, DATE_ADD(fecha_limite_respuesta, INTERVAL ' . $minutos . ' MINUTE))
             WHERE id_ticket = ' . $idTicket
        );

        $this->db->query(
            'UPDATE ticket_nivel_visitas
             SET fecha_vencimiento_ola = IF(fecha_vencimiento_ola IS NULL, NULL, DATE_ADD(fecha_vencimiento_ola, INTERVAL ' . $minutos . ' MINUTE)),
                 fecha_vencimiento_ola_teorica = IF(fecha_vencimiento_ola_teorica IS NULL, NULL, DATE_ADD(fecha_vencimiento_ola_teorica, INTERVAL ' . $minutos . ' MINUTE))
             WHERE id_ticket = ' . $idTicket . ' AND fecha_fin IS NULL'
        );
    }

    private function fecha(?string $fecha): string
    {
        return $fecha !== null && $fecha !== '' ? $fecha : date('Y-m-d H:i:s');
    }
}
