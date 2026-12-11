<?php

namespace App\Models;

use App\Models\Traits\CodigoCorrelativo;
use CodeIgniter\Model;

class BaseConocimientoModel extends Model
{
    use CodigoCorrelativo;

    protected $table            = 'base_conocimientos';
    protected $primaryKey       = 'id_solucion';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'codigo_solucion',
        'titulo',
        'contenido',
        'id_autor',
        'id_ticket_referencia',
        'es_publico',
        'fecha_creacion',
        'fecha_actualizacion',
    ];

    /**
     * Consulta de artículos con autor, ticket de origen, área, prioridad, nivel
     * de resolución y valoraciones, aplicando filtros (para paginar).
     */
    public function queryArticulos(array $f = [])
    {
        $this->select('base_conocimientos.*, usuarios.nombre_completo as autor_nombre, roles.nombre as autor_rol,
                       tickets.codigo_ticket as ticket_codigo, tickets.id_solicitante, tickets.id_tecnico_asignado,
                       tickets.id_area_afectada, tickets.id_prioridad, tickets.nivel_resolucion, tickets.fecha_cierre,
                       areas_departamentos.nombre as area_nombre,
                       prioridades.nombre as prioridad_nombre,
                       tecnico.nombre_completo as tecnico_nombre')
             ->select([
                 '(SELECT COUNT(*) FROM valoraciones_kb v WHERE v.id_articulo = base_conocimientos.id_solucion) AS votos',
                 '(SELECT COALESCE(SUM(v.util), 0) FROM valoraciones_kb v WHERE v.id_articulo = base_conocimientos.id_solucion) AS utiles',
             ], false)
             ->join('usuarios', 'usuarios.id_usuario = base_conocimientos.id_autor')
             ->join('roles', 'roles.id_rol = usuarios.id_rol')
             ->join('tickets', 'tickets.id_ticket = base_conocimientos.id_ticket_referencia', 'left')
             ->join('areas_departamentos', 'areas_departamentos.id_area = tickets.id_area_afectada', 'left')
             ->join('prioridades', 'prioridades.id_prioridad = tickets.id_prioridad', 'left')
             ->join('usuarios tecnico', 'tecnico.id_usuario = tickets.id_tecnico_asignado', 'left');

        if (!empty($f['q'])) {
            helper('busqueda');
            aplicar_busqueda($this, $f['q'], [
                'base_conocimientos.titulo',
                'base_conocimientos.contenido',
                'base_conocimientos.codigo_solucion',
                'tickets.codigo_ticket',
                'usuarios.nombre_completo',
            ]);
        }
        if (!empty($f['id_autor'])) {
            $this->where('base_conocimientos.id_autor', $f['id_autor']);
        }
        if (!empty($f['id_area'])) {
            $this->where('tickets.id_area_afectada', (int)$f['id_area']);
        }
        if (!empty($f['nivel'])) {
            $this->where('tickets.nivel_resolucion', (int)$f['nivel']);
        }
        if (($f['visibilidad'] ?? '') === 'publico') {
            $this->where('base_conocimientos.es_publico', 1);
        } elseif (($f['visibilidad'] ?? '') === 'privado') {
            $this->where('base_conocimientos.es_publico', 0);
        }
        if (($f['origen'] ?? '') === 'ticket') {
            $this->where('base_conocimientos.id_ticket_referencia IS NOT NULL');
        } elseif (($f['origen'] ?? '') === 'manual') {
            $this->where('base_conocimientos.id_ticket_referencia IS NULL');
        }
        if (!empty($f['desde'])) {
            $this->where('base_conocimientos.fecha_creacion >=', $f['desde'] . ' 00:00:00');
        }
        if (!empty($f['hasta'])) {
            $this->where('base_conocimientos.fecha_creacion <=', $f['hasta'] . ' 23:59:59');
        }

        if (($f['orden'] ?? 'recientes') === 'utiles') {
            return $this->orderBy('utiles', 'DESC')
                        ->orderBy('votos', 'DESC')
                        ->orderBy('base_conocimientos.fecha_creacion', 'DESC');
        }
        if (($f['orden'] ?? 'recientes') === 'actualizados') {
            return $this->orderBy('base_conocimientos.fecha_actualizacion', 'DESC')
                        ->orderBy('base_conocimientos.id_solucion', 'DESC');
        }

        return $this->orderBy('base_conocimientos.fecha_creacion', 'DESC')
                    ->orderBy('base_conocimientos.id_solucion', 'DESC');
    }

    /**
     * Usuarios que han escrito al menos un artículo (para el filtro por autor).
     */
    public function getAutores(): array
    {
        return $this->db->table('base_conocimientos')
                        ->select('usuarios.id_usuario, usuarios.nombre_completo')
                        ->join('usuarios', 'usuarios.id_usuario = base_conocimientos.id_autor')
                        ->groupBy('usuarios.id_usuario, usuarios.nombre_completo')
                        ->orderBy('usuarios.nombre_completo', 'ASC')
                        ->get()->getResultArray();
    }

    public function existePorTicket(int $idTicket): bool
    {
        return $this->where('id_ticket_referencia', $idTicket)->countAllResults() > 0;
    }

    /**
     * Crea el artículo asignándole el siguiente código (SOL-101, SOL-102...) sin choques entre
     * creaciones simultáneas (ej. dos tickets cerrados al mismo tiempo).
     *
     * @return array{id: int, codigo: string}
     */
    public function crearConCodigo(array $datos): array
    {
        return $this->insertarConCodigoCorrelativo($datos, 'codigo_solucion', 'SOL-', 101);
    }
}
