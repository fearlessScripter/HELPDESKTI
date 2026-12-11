<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Reglas de una política de SLA/OLA por prioridad.
 *
 * Los minutos OLA son opcionales: NULL significa que el nivel aún no tiene un
 * acuerdo operativo definido y no se deben inventar valores.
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
        'minutos_ola_n1',
        'minutos_ola_n2',
        'minutos_ola_n3',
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
