<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Parámetros de configuración administrables.
 *
 * Se leen con caché en memoria para no consultar la base en cada petición.
 * Si la tabla todavía no existe (por ejemplo, durante una migración), se
 * devuelve el valor por defecto indicado por el llamador.
 */
class ConfiguracionModel extends Model
{
    protected $table            = 'configuracion';
    protected $primaryKey       = 'id_configuracion';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'clave',
        'valor',
        'tipo',
        'grupo',
        'descripcion',
        'fecha_actualizacion',
    ];

    /** @var array<string, array>|null */
    private static ?array $cache = null;

    /**
     * @return array<string, array>
     */
    private function cargar(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $db = \Config\Database::connect();
        if (!$db->tableExists('configuracion')) {
            return self::$cache = [];
        }

        $filas = $db->table('configuracion')->get()->getResultArray();
        $cache = [];
        foreach ($filas as $fila) {
            $cache[$fila['clave']] = $fila;
        }

        return self::$cache = $cache;
    }

    /**
     * Valor tipado de una clave, o el valor por defecto si no existe.
     *
     * @return mixed
     */
    public function valor(string $clave, $defecto = null)
    {
        $filas = $this->cargar();
        if (!isset($filas[$clave])) {
            return $defecto;
        }

        $fila = $filas[$clave];
        $valor = (string)$fila['valor'];

        switch ($fila['tipo']) {
            case 'entero':
                return (int)$valor;
            case 'decimal':
                return (float)$valor;
            case 'booleano':
                return in_array(strtolower($valor), ['1', 'true', 'si', 'sí', 'on'], true);
            default:
                return $valor;
        }
    }

    public function entero(string $clave, int $defecto = 0): int
    {
        return (int)$this->valor($clave, $defecto);
    }

    public function decimal(string $clave, float $defecto = 0.0): float
    {
        return (float)$this->valor($clave, $defecto);
    }

    public function booleano(string $clave, bool $defecto = false): bool
    {
        return (bool)$this->valor($clave, $defecto);
    }

    /**
     * Crea o actualiza un valor. El tipo se conserva si la clave ya existía;
     * si es nueva, se infiere como entero o texto.
     */
    public function actualizarValor(string $clave, string $valor, string $grupo = 'general', ?string $descripcion = null): bool
    {
        $existe = $this->where('clave', $clave)->first();
        $datos  = [
            'valor'               => mb_substr($valor, 0, 255),
            'fecha_actualizacion' => date('Y-m-d H:i:s'),
        ];

        if ($existe !== null) {
            $ok = (bool)$this->update((int)$existe['id_configuracion'], $datos);
        } else {
            $ok = (bool)$this->insert($datos + [
                'clave'       => $clave,
                'tipo'        => ctype_digit($valor) ? 'entero' : 'texto',
                'grupo'       => $grupo,
                'descripcion' => $descripcion,
            ]);
        }

        self::$cache = null;
        return $ok;
    }

    /**
     * Parámetros de un grupo (para pintar el formulario de configuración).
     *
     * @return list<array>
     */
    public function porGrupo(string $grupo): array
    {
        $filas = array_values(array_filter(
            $this->cargar(),
            static fn (array $f): bool => ($f['grupo'] ?? '') === $grupo
        ));

        usort($filas, static fn (array $a, array $b): int => strcmp($a['clave'], $b['clave']));
        return $filas;
    }
}
