<?php

namespace App\Models;

use CodeIgniter\Model;

class UsuarioModel extends Model
{
    protected $table            = 'usuarios';
    protected $primaryKey       = 'id_usuario';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    
    protected $allowedFields = [
        'id_rol',
        'id_area',
        'id_empresa',
        'nivel_soporte',
        'capacidad_maxima',
        'disponible',
        'nombre_completo',
        'correo',
        'password_hash',
        'estado',
        'tema',
        'fecha_creacion',
    ];

    /**
     * Valida login del usuario por correo y contraseña.
     *
     * Acepta el formato nuevo (password_hash/argon2 o bcrypt) y, por
     * compatibilidad con las bases ya existentes, el SHA-256 sin sal antiguo.
     * Cuando un usuario entra con un hash SHA-256 se rehashea de inmediato,
     * de modo que la migración es transparente y no requiere cambiar todas
     * las claves a la vez.
     */
    public function validarLogin(string $correo, string $password)
    {
        $usuario = $this->select('usuarios.*, roles.nombre as rol, areas_departamentos.nombre as area, empresas.nombre as empresa')
                        ->join('roles', 'roles.id_rol = usuarios.id_rol')
                        ->join('areas_departamentos', 'areas_departamentos.id_area = usuarios.id_area', 'left')
                        ->join('empresas', 'empresas.id_empresa = usuarios.id_empresa', 'left')
                        ->where('usuarios.correo', $correo)
                        ->where('usuarios.estado', 'activo')
                        ->first();

        if (!$usuario) {
            return false;
        }

        $hash = (string)$usuario['password_hash'];
        $ok   = false;

        if (preg_match('/^[a-f0-9]{64}$/i', $hash) === 1) {
            // Hash legado: SHA-256 sin sal.
            $ok = hash_equals(strtolower($hash), hash('sha256', $password));

            if ($ok) {
                $this->update((int)$usuario['id_usuario'], [
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                ]);
            }
        } else {
            $ok = password_verify($password, $hash);

            if ($ok && password_needs_rehash($hash, PASSWORD_DEFAULT)) {
                $this->update((int)$usuario['id_usuario'], [
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                ]);
            }
        }

        return $ok ? $usuario : false;
    }

    /**
     * Obtiene los técnicos activos (id_rol = 2) con su nivel, capacidad y carga actual.
     *
     * Los parámetros son opcionales: las llamadas existentes siguen recibiendo
     * exactamente el mismo arreglo, con los campos nuevos agregados.
     *
     * @param bool     $soloDisponibles Excluir a los técnicos marcados como no disponibles
     * @param int|null $nivel           Limitar a un nivel de soporte (1-3)
     */
    public function getTecnicos(bool $soloDisponibles = false, ?int $nivel = null): array
    {
        $builder = $this->select('usuarios.*, areas_departamentos.nombre as area')
                        ->join('areas_departamentos', 'areas_departamentos.id_area = usuarios.id_area', 'left')
                        ->where('usuarios.id_rol', 2)
                        ->where('usuarios.estado', 'activo');

        if ($soloDisponibles) {
            $builder->where('usuarios.disponible', 1);
        }
        if ($nivel !== null) {
            $builder->where('usuarios.nivel_soporte', $nivel);
        }

        $tecnicos = $builder->findAll();

        // Carga y última asignación: dos consultas agregadas para todos los técnicos, sin N+1
        $ticketModel = new TicketModel();
        $cargas      = $ticketModel->cargaPorTecnico();
        $ultimas     = $ticketModel->ultimaAsignacionPorTecnico();
        $config      = config(\Config\Enrutamiento::class);

        foreach ($tecnicos as &$tecnico) {
            $idTecnico = (int)$tecnico['id_usuario'];
            $nivelTec  = (int)($tecnico['nivel_soporte'] ?? 1);
            $capacidad = $config->capacidadTecnico(
                $nivelTec,
                isset($tecnico['capacidad_maxima']) && $tecnico['capacidad_maxima'] !== null
                    ? (int)$tecnico['capacidad_maxima']
                    : null
            );
            $carga = $cargas[$idTecnico] ?? 0;

            $tecnico['carga_actual']       = $carga;
            $tecnico['capacidad_efectiva'] = $capacidad;
            $tecnico['ocupacion']          = $capacidad > 0 ? $carga / $capacidad : 1.0;
            $tecnico['ultima_asignacion']  = $ultimas[$idTecnico] ?? null;
        }
        unset($tecnico);

        return $tecnicos;
    }
}