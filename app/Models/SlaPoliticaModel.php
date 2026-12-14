<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Políticas (acuerdos) de SLA con vigencia y alcance por área.
 *
 * `id_area = null` representa la política general. Un ticket guarda una copia
 * de la política y de sus plazos al crearse, por lo que editar o vencer una
 * política nunca altera los tickets históricos.
 */
class SlaPoliticaModel extends Model
{
    protected $table            = 'sla_politicas';
    protected $primaryKey       = 'id_politica';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'nombre',
        'id_area',
        'id_empresa',
        'vigente_desde',
        'vigente_hasta',
        'activo',
        'pausar_en_espera',
        'id_usuario_creacion',
        'fecha_creacion',
        'fecha_actualizacion',
    ];

    /**
     * Políticas con el nombre del área y de la empresa resueltos.
     * `id_empresa = NULL` es el respaldo general de la matriz.
     *
     * @return list<array>
     */
    public function getConArea(): array
    {
        return $this->select('sla_politicas.*, areas_departamentos.nombre AS area_nombre, empresas.nombre AS empresa_nombre')
            ->join('areas_departamentos', 'areas_departamentos.id_area = sla_politicas.id_area', 'left')
            ->join('empresas', 'empresas.id_empresa = sla_politicas.id_empresa', 'left')
            ->orderBy('sla_politicas.activo', 'DESC')
            ->orderBy('empresas.nombre', 'ASC')
            ->orderBy('sla_politicas.id_area', 'ASC')
            ->orderBy('sla_politicas.vigente_desde', 'DESC')
            ->orderBy('sla_politicas.id_politica', 'DESC')
            ->findAll();
    }

    /**
     * Política vigente para un alcance exacto (empresa + área).
     * `NULL` en empresa o área significa "sin esa dimensión".
     *
     * @return array|null
     */
    public function vigenteParaAlcance(?int $idEmpresa, ?int $idArea, string $fecha): ?array
    {
        $builder = $this->builder()
            ->where('activo', 1)
            ->where('vigente_desde <=', $fecha)
            ->groupStart()
                ->where('vigente_hasta IS NULL', null, false)
                ->orWhere('vigente_hasta >=', $fecha)
            ->groupEnd();

        if ($idEmpresa !== null) {
            $builder->where('id_empresa', $idEmpresa);
        } else {
            $builder->where('id_empresa IS NULL', null, false);
        }

        if ($idArea !== null) {
            $builder->where('id_area', $idArea);
        } else {
            $builder->where('id_area IS NULL', null, false);
        }

        return $builder
            ->orderBy('vigente_desde', 'DESC')
            ->orderBy('id_politica', 'DESC')
            ->get()->getRowArray();
    }

    /**
     * Compatibilidad: política de la matriz para un área (sin dimensión empresa).
     * La resolución multiempresa usa `vigenteParaAlcance`.
     *
     * @return array|null
     */
    public function vigenteParaArea(?int $idArea, string $fecha): ?array
    {
        return $this->vigenteParaAlcance(null, $idArea, $fecha);
    }
}
