<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Historial de asignaciones de técnico.
 *
 * La visita OLA vive en `ticket_nivel_visitas`; `id_visita` relaciona esta
 * asignación con el ingreso al nivel. Reasignar dentro del mismo nivel conserva
 * la misma visita.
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
        'id_visita',
        'fecha_inicio',
        'fecha_fin',
        'tipo',
        'motivo',
        'automatica',
        'id_usuario_accion',
    ];
}
