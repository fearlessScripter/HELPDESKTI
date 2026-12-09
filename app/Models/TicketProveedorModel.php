<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Escalamiento de un ticket a un proveedor externo (N4).
 * El ticket sigue siendo del técnico N3: esto solo deja el registro del caso.
 */
class TicketProveedorModel extends Model
{
    protected $table            = 'ticket_proveedores';
    protected $primaryKey       = 'id_caso_proveedor';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'id_ticket',
        'id_espera',
        'proveedor',
        'numero_caso',
        'motivo',
        'estado',
        'fecha_cierre',
        'solucion_proveedor',
        'id_usuario_cierre',
        'fecha',
        'id_usuario',
    ];
}
