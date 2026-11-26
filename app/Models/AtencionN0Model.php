<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Atenciones resueltas por autoservicio (N0): el solicitante encontró la solución
 * en "Problemas frecuentes" y no fue necesario crear un ticket.
 */
class AtencionN0Model extends Model
{
    protected $table            = 'atenciones_n0';
    protected $primaryKey       = 'id_atencion_n0';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'id_usuario',
        'id_articulo',
        'asunto_texto',
        'fecha',
    ];
}
