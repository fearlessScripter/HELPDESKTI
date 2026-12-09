<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Segmentos de estado del ticket (ciclo de vida).
 *
 * Cada transición cierra el segmento abierto y abre uno nuevo. Así se puede
 * calcular cuánto tiempo pasó el ticket en Pendiente, En Proceso, Resuelto y
 * Cerrado sin modificar la tabla principal `tickets`.
 */
class TicketEstadoHistorialModel extends Model
{
    protected $table            = 'ticket_estado_historial';
    protected $primaryKey       = 'id_segmento';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'id_ticket',
        'id_estado',
        'fecha_inicio',
        'fecha_fin',
        'id_usuario_accion',
        'motivo',
    ];

    /**
     * Segmentos del ticket con el nombre del estado, en orden cronológico.
     *
     * @return list<array>
     */
    public function porTicket(int $idTicket): array
    {
        return $this->select('ticket_estado_historial.*, estados_ticket.nombre AS estado_nombre, usuarios.nombre_completo AS usuario_nombre')
            ->join('estados_ticket', 'estados_ticket.id_estado = ticket_estado_historial.id_estado')
            ->join('usuarios', 'usuarios.id_usuario = ticket_estado_historial.id_usuario_accion', 'left')
            ->where('ticket_estado_historial.id_ticket', $idTicket)
            ->orderBy('ticket_estado_historial.fecha_inicio', 'ASC')
            ->orderBy('ticket_estado_historial.id_segmento', 'ASC')
            ->findAll();
    }
}
