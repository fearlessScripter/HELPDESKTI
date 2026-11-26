<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Alertas de OLA ya enviadas. El índice único (id_asignacion, tipo) evita
 * notificar dos veces el mismo vencimiento aunque la revisión corra varias veces.
 */
class AlertaOlaModel extends Model
{
    protected $table            = 'alertas_ola';
    protected $primaryKey       = 'id_alerta_ola';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'id_asignacion',
        'tipo',
        'fecha_envio',
    ];
}
