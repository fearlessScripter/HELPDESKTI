<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Catálogo de motivos de espera.
 *
 * Los motivos no se eliminan: se desactivan para no perder la trazabilidad de
 * los tickets que los usaron. `es_sistema = 1` marca los motivos que crea el
 * propio flujo (por ejemplo, el caso con proveedor) y no deben desactivarse.
 */
class MotivoEsperaModel extends Model
{
    protected $table            = 'motivos_espera';
    protected $primaryKey       = 'id_motivo';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = ['nombre', 'es_sistema', 'activo', 'orden'];

    /**
     * Motivos disponibles para elegir manualmente (excluye los de sistema).
     *
     * @return list<array>
     */
    public function getManuales(): array
    {
        return $this->where('activo', 1)
            ->where('es_sistema', 0)
            ->orderBy('orden', 'ASC')
            ->orderBy('nombre', 'ASC')
            ->findAll();
    }

    /**
     * Todos los motivos, incluidos los de sistema, para el reporte.
     *
     * @return list<array>
     */
    public function getTodos(): array
    {
        return $this->orderBy('orden', 'ASC')->orderBy('nombre', 'ASC')->findAll();
    }

    /**
     * Id del motivo de sistema "proveedor".
     */
    public function idProveedor(): ?int
    {
        $fila = $this->where('es_sistema', 1)->orderBy('id_motivo', 'ASC')->first();
        return $fila ? (int)$fila['id_motivo'] : null;
    }
}
