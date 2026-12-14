<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Empresas o clientes atendidos por la mesa de ayuda.
 *
 * No se eliminan: se desactivan para conservar la referencia de usuarios,
 * tickets y políticas históricas.
 */
class EmpresaModel extends Model
{
    protected $table            = 'empresas';
    protected $primaryKey       = 'id_empresa';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'nombre',
        'nombre_corto',
        'estado',
        'fecha_creacion',
        'fecha_actualizacion',
    ];

    /**
     * Todas las empresas, con las activas primero.
     *
     * @return list<array>
     */
    public function getTodas(): array
    {
        return $this->orderBy('estado', 'ASC')
            ->orderBy('nombre', 'ASC')
            ->findAll();
    }

    /**
     * @return list<array>
     */
    public function getActivas(): array
    {
        return $this->where('estado', 'activa')
            ->orderBy('nombre', 'ASC')
            ->findAll();
    }

    public function activa(int $id): bool
    {
        $empresa = $this->find($id);

        return $empresa !== null && ($empresa['estado'] ?? '') === 'activa';
    }

    /**
     * Empresa matriz del helpdesk (HelpDesk TI). El personal técnico y
     * administrativo pertenece a ella; las demás son empresas cliente.
     */
    public function idMatriz(): int
    {
        $empresa = $this->where('nombre', 'HelpDesk TI')->first();
        if ($empresa !== null) {
            return (int)$empresa['id_empresa'];
        }

        $empresa = $this->orderBy('id_empresa', 'ASC')->first();

        return $empresa !== null ? (int)$empresa['id_empresa'] : 0;
    }

    public function nombre(int $id): ?string
    {
        $empresa = $this->find($id);

        return $empresa !== null ? (string)$empresa['nombre'] : null;
    }
}
