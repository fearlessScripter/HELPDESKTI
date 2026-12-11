<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Solicitudes de pausa de un ticket.
 *
 * El técnico dueño solicita la pausa; el administrador la aprueba o rechaza.
 * Solo al aprobarla se crea la espera real en `ticket_esperas`.
 */
class TicketPausaSolicitudModel extends Model
{
    protected $table            = 'ticket_pausas_solicitudes';
    protected $primaryKey       = 'id_solicitud';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'id_ticket',
        'id_tecnico',
        'id_motivo',
        'detalle',
        'estado',
        'fecha_solicitud',
        'id_admin',
        'fecha_resolucion',
        'motivo_rechazo',
        'id_espera',
    ];

    /**
     * Solicitud pendiente del ticket (solo puede haber una a la vez).
     */
    public function pendientePorTicket(int $idTicket): ?array
    {
        return $this->select('
                ticket_pausas_solicitudes.*,
                motivos_espera.nombre AS motivo_nombre,
                tec.nombre_completo AS tecnico_nombre
            ')
            ->join('motivos_espera', 'motivos_espera.id_motivo = ticket_pausas_solicitudes.id_motivo', 'left')
            ->join('usuarios AS tec', 'tec.id_usuario = ticket_pausas_solicitudes.id_tecnico', 'left')
            ->where('ticket_pausas_solicitudes.id_ticket', $idTicket)
            ->where('ticket_pausas_solicitudes.estado', 'pendiente')
            ->orderBy('ticket_pausas_solicitudes.id_solicitud', 'DESC')
            ->first();
    }

    /**
     * Listado de solicitudes pendientes para el administrador.
     *
     * @return list<array>
     */
    public function pendientes(): array
    {
        return $this->select('
                ticket_pausas_solicitudes.*,
                tickets.codigo_ticket,
                tickets.asunto,
                tickets.id_tecnico_asignado,
                tickets.nivel_actual,
                tickets.id_estado,
                motivos_espera.nombre AS motivo_nombre,
                tec.nombre_completo AS tecnico_nombre,
                sol.nombre_completo AS solicitante_nombre,
                areas_departamentos.nombre AS area_nombre
            ')
            ->join('tickets', 'tickets.id_ticket = ticket_pausas_solicitudes.id_ticket')
            ->join('motivos_espera', 'motivos_espera.id_motivo = ticket_pausas_solicitudes.id_motivo', 'left')
            ->join('usuarios AS tec', 'tec.id_usuario = ticket_pausas_solicitudes.id_tecnico', 'left')
            ->join('usuarios AS sol', 'sol.id_usuario = tickets.id_solicitante', 'left')
            ->join('areas_departamentos', 'areas_departamentos.id_area = tickets.id_area_afectada', 'left')
            ->where('ticket_pausas_solicitudes.estado', 'pendiente')
            ->where('tickets.id_estado', 2)
            ->orderBy('ticket_pausas_solicitudes.fecha_solicitud', 'ASC')
            ->orderBy('ticket_pausas_solicitudes.id_solicitud', 'ASC')
            ->findAll();
    }

    /**
     * Historial de solicitudes del ticket, con nombres para mostrarlo en el detalle.
     *
     * @return list<array>
     */
    public function porTicket(int $idTicket): array
    {
        return $this->select('
                ticket_pausas_solicitudes.*,
                motivos_espera.nombre AS motivo_nombre,
                tec.nombre_completo AS tecnico_nombre,
                admin.nombre_completo AS admin_nombre
            ')
            ->join('motivos_espera', 'motivos_espera.id_motivo = ticket_pausas_solicitudes.id_motivo', 'left')
            ->join('usuarios AS tec', 'tec.id_usuario = ticket_pausas_solicitudes.id_tecnico', 'left')
            ->join('usuarios AS admin', 'admin.id_usuario = ticket_pausas_solicitudes.id_admin', 'left')
            ->where('ticket_pausas_solicitudes.id_ticket', $idTicket)
            ->orderBy('ticket_pausas_solicitudes.fecha_solicitud', 'ASC')
            ->orderBy('ticket_pausas_solicitudes.id_solicitud', 'ASC')
            ->findAll();
    }
}
