<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Alertas de OLA ya enviadas.
 *
 * Las alertas nuevas se registran por visita (`id_visita`, tipo). Las filas
 * históricas conservan `id_asignacion` aunque la asignación ya esté cerrada.
 */
class AlertaOlaModel extends Model
{
    protected $table            = 'alertas_ola';
    protected $primaryKey       = 'id_alerta_ola';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'id_asignacion',
        'id_visita',
        'tipo',
        'fecha_envio',
    ];
}
