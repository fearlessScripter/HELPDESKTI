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
        'vigente_desde',
        'vigente_hasta',
        'activo',
        'pausar_en_espera',
        'id_usuario_creacion',
        'fecha_creacion',
        'fecha_actualizacion',
    ];

    /**
     * Políticas con el nombre del área resuelto (null = general).
     *
     * @return list<array>
     */
    public function getConArea(): array
    {
        return $this->select('sla_politicas.*, areas_departamentos.nombre AS area_nombre')
            ->join('areas_departamentos', 'areas_departamentos.id_area = sla_politicas.id_area', 'left')
            ->orderBy('sla_politicas.activo', 'DESC')
            ->orderBy('sla_politicas.id_area', 'ASC')
            ->orderBy('sla_politicas.vigente_desde', 'DESC')
            ->orderBy('sla_politicas.id_politica', 'DESC')
            ->findAll();
    }

    /**
     * Política vigente para un área y una fecha. Si el área no tiene una
     * política propia vigente, se usa la general vigente.
     *
     * @return array|null
     */
    public function vigenteParaArea(?int $idArea, string $fecha): ?array
    {
        $base = static function ($builder) use ($fecha) {
            return $builder
                ->where('activo', 1)
                ->where('vigente_desde <=', $fecha)
                ->groupStart()
                    ->where('vigente_hasta IS NULL', null, false)
                    ->orWhere('vigente_hasta >=', $fecha)
                ->groupEnd();
        };

        if ($idArea !== null && $idArea > 0) {
            $propia = $base($this->builder())
                ->where('id_area', $idArea)
                ->orderBy('vigente_desde', 'DESC')
                ->orderBy('id_politica', 'DESC')
                ->get()->getRowArray();
            if ($propia !== null) {
                return $propia;
            }
        }

        return $base($this->builder())
            ->where('id_area IS NULL', null, false)
            ->orderBy('vigente_desde', 'DESC')
            ->orderBy('id_politica', 'DESC')
            ->get()->getRowArray();
    }
}
