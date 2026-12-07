<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Valoración de utilidad de un artículo de la base de conocimientos.
 *
 * Cada usuario tiene una sola valoración por artículo; si cambia de opinión,
 * registrar() actualiza la existente.
 */
class ValoracionKbModel extends Model
{
    protected $table            = 'valoraciones_kb';
    protected $primaryKey       = 'id_valoracion';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'id_articulo',
        'id_usuario',
        'util',
        'fecha',
    ];

    /**
     * Guarda (o reemplaza) la valoración de un usuario para un artículo.
     */
    public function registrar(int $idArticulo, int $idUsuario, bool $util): void
    {
        $existente = $this->where('id_articulo', $idArticulo)
            ->where('id_usuario', $idUsuario)
            ->first();

        $datos = [
            'util'  => $util ? 1 : 0,
            'fecha' => date('Y-m-d H:i:s'),
        ];

        if ($existente !== null) {
            $this->update((int)$existente['id_valoracion'], $datos);
            return;
        }

        $this->insert($datos + [
            'id_articulo' => $idArticulo,
            'id_usuario'  => $idUsuario,
        ]);
    }
}
