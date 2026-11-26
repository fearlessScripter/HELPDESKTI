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
     * Valida login del usuario por correo y contraseña (SHA-256)
     * e incluye la información de su rol y área.
     */
    public function validarLogin(string $correo, string $password)
    {
        $usuario = $this->select('usuarios.*, roles.nombre as rol, areas_departamentos.nombre as area')
                        ->join('roles', 'roles.id_rol = usuarios.id_rol')
                        ->join('areas_departamentos', 'areas_departamentos.id_area = usuarios.id_area', 'left')
                        ->where('usuarios.correo', $correo)
                        ->where('usuarios.estado', 'activo')
                        ->first();

        if ($usuario && hash('sha256', $password) === $usuario['password_hash']) {
            return $usuario;
        }

        return false;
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