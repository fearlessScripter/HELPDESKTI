<?php

namespace App\Models;

use CodeIgniter\Model;

class AreaModel extends Model
{
    protected $table            = 'areas_departamentos';
    protected $primaryKey       = 'id_area';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = ['nombre', 'estado', 'puntuacion', 'id_empresa'];

    /**
     * Áreas activas, opcionalmente de una empresa.
     *
     * @return list<array>
     */
    public function getActivas(?int $idEmpresa = null): array
    {
        $builder = $this->select('areas_departamentos.*, empresas.nombre AS empresa_nombre')
            ->join('empresas', 'empresas.id_empresa = areas_departamentos.id_empresa', 'left')
            ->where('areas_departamentos.estado', 'activo');

        if ($idEmpresa !== null) {
            $builder->where('areas_departamentos.id_empresa', $idEmpresa);
        }

        return $builder
            ->orderBy('empresas.nombre', 'ASC')
            ->orderBy('areas_departamentos.nombre', 'ASC')
            ->findAll();
    }
}
