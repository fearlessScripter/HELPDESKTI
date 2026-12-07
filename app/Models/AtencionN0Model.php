<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Atenciones resueltas por autoservicio (N0): el solicitante encontró la solución
 * en "Problemas frecuentes" y no fue necesario crear un ticket.
 */
class AtencionN0Model extends Model
{
    protected $table            = 'atenciones_n0';
    protected $primaryKey       = 'id_atencion_n0';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'id_usuario',
        'id_articulo',
        'asunto_texto',
        'fecha',
    ];

    /**
     * Registra una atención N0 solo una vez por usuario/artículo/día.
     * Si ya existe (incluso con duplicados antiguos), conserva la primera y
     * elimina las demás para que el reporte no se infle.
     */
    public function registrarUtilHoy(int $idUsuario, int $idArticulo, ?string $asunto): void
    {
        $filas = $this->filasDelDia($idUsuario, $idArticulo);

        if ($filas !== []) {
            $sobrantes = array_column(array_slice($filas, 1), 'id_atencion_n0');
            if ($sobrantes !== []) {
                $this->db->table($this->table)->whereIn('id_atencion_n0', $sobrantes)->delete();
            }
            return;
        }

        $this->db->table($this->table)->ignore(true)->insert([
            'id_usuario'   => $idUsuario,
            'id_articulo'  => $idArticulo,
            'asunto_texto' => $asunto !== null && $asunto !== '' ? mb_substr($asunto, 0, 200) : null,
            'fecha'        => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Si el usuario cambia su respuesta a "no me sirvió", la atención N0 del
     * día deja de contar (la valoración negativa sí se guarda aparte).
     */
    public function quitarUtilHoy(int $idUsuario, int $idArticulo): void
    {
        $ids = array_column($this->filasDelDia($idUsuario, $idArticulo), 'id_atencion_n0');
        if ($ids !== []) {
            $this->db->table($this->table)->whereIn('id_atencion_n0', $ids)->delete();
        }
    }

    /**
     * Filas del usuario/artículo correspondientes al día actual.
     */
    private function filasDelDia(int $idUsuario, int $idArticulo): array
    {
        $hoy = date('Y-m-d');

        return $this->db->table($this->table)
            ->where('id_usuario', $idUsuario)
            ->where('id_articulo', $idArticulo)
            ->where('fecha >=', $hoy . ' 00:00:00')
            ->where('fecha <=', $hoy . ' 23:59:59')
            ->orderBy('id_atencion_n0', 'ASC')
            ->get()->getResultArray();
    }
}
