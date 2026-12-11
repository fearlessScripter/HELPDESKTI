<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Bitácora de cambios de configuración.
 *
 * Cada fila responde a: quién, cuándo, sobre qué entidad, qué campo y qué
 * valores cambiaron. Los valores compuestos (por ejemplo, una política con
 * sus reglas) se guardan como JSON para conservar el antes/después completo.
 */
class ConfiguracionHistorialModel extends Model
{
    protected $table            = 'configuracion_historial';
    protected $primaryKey       = 'id_historial';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'id_usuario',
        'entidad',
        'id_entidad',
        'accion',
        'campo',
        'valor_anterior',
        'valor_nuevo',
        'detalle',
        'fecha',
    ];

    /**
     * Registra un cambio. Los valores complejos se serializan a JSON.
     *
     * @param mixed $anterior
     * @param mixed $nuevo
     */
    public function registrar(
        int $idUsuario,
        string $entidad,
        ?int $idEntidad,
        string $accion,
        ?string $campo,
        $anterior,
        $nuevo,
        ?string $detalle = null
    ): bool {
        $normalizar = static function ($valor): ?string {
            if ($valor === null) {
                return null;
            }
            if (is_bool($valor)) {
                return $valor ? '1' : '0';
            }
            if (is_array($valor) || is_object($valor)) {
                return json_encode($valor, JSON_UNESCAPED_UNICODE);
            }

            return (string)$valor;
        };

        return (bool)$this->insert([
            'id_usuario'     => $idUsuario > 0 ? $idUsuario : null,
            'entidad'        => mb_substr($entidad, 0, 40),
            'id_entidad'     => $idEntidad,
            'accion'         => mb_substr($accion, 0, 30),
            'campo'          => $campo !== null ? mb_substr($campo, 0, 60) : null,
            'valor_anterior' => $normalizar($anterior),
            'valor_nuevo'    => $normalizar($nuevo),
            'detalle'        => $detalle !== null ? mb_substr($detalle, 0, 255) : null,
            'fecha'          => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Últimos cambios para la pestaña "Bitácora" del administrador.
     *
     * @return list<array>
     */
    public function ultimos(int $limite = 100): array
    {
        return $this->select('configuracion_historial.*, usuarios.nombre_completo AS usuario_nombre')
            ->join('usuarios', 'usuarios.id_usuario = configuracion_historial.id_usuario', 'left')
            ->orderBy('configuracion_historial.fecha', 'DESC')
            ->orderBy('configuracion_historial.id_historial', 'DESC')
            ->findAll($limite);
    }
}
