<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Historial de asignaciones por nivel (trazabilidad y OLA por nivel).
 */
class TicketAsignacionModel extends Model
{
    protected $table            = 'ticket_asignaciones';
    protected $primaryKey       = 'id_asignacion';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'id_ticket',
        'id_tecnico',
        'nivel',
        'fecha_inicio',
        'fecha_fin',
        'tipo',
        'motivo',
        'automatica',
        'id_usuario_accion',
    ];
}
