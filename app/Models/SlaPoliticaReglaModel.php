<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Reglas de una política de SLA: minutos de respuesta y de resolución por prioridad.
 */
class SlaPoliticaReglaModel extends Model
{
    protected $table            = 'sla_politica_reglas';
    protected $primaryKey       = 'id_regla';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'id_politica',
        'id_prioridad',
        'minutos_respuesta',
        'minutos_resolucion',
    ];

    /**
     * Reglas de una política indexadas por id_prioridad.
     *
     * @return array<int, array>
     */
    public function porPolitica(int $idPolitica): array
    {
        $reglas = $this->where('id_politica', $idPolitica)->findAll();
        $indice = [];
        foreach ($reglas as $regla) {
            $indice[(int)$regla['id_prioridad']] = $regla;
        }
        return $indice;
    }
}
