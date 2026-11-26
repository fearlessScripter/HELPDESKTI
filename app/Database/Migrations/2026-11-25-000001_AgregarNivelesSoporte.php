<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Soporte por niveles (N0-N4).
 *
 * Agrega los atributos del técnico (nivel, capacidad y disponibilidad), el nivel
 * actual/resolución del ticket y la visibilidad pública de los artículos.
 *
 * Es una migración aditiva: no modifica ni elimina columnas existentes.
 * El nivel es un atributo del perfil, NO un rol del sistema.
 */
class AgregarNivelesSoporte extends Migration
{
    public function up()
    {
        $this->forge->addColumn('usuarios', [
            'nivel_soporte' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'unsigned'   => true,
                'null'       => false,
                'default'    => 1,
                'after'      => 'id_area',
            ],
            'capacidad_maxima' => [
                'type'       => 'TINYINT',
                'constraint' => 3,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'nivel_soporte',
            ],
            'disponible' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'unsigned'   => true,
                'null'       => false,
                'default'    => 1,
                'after'      => 'capacidad_maxima',
            ],
        ]);

        $this->forge->addColumn('tickets', [
            'nivel_actual' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'unsigned'   => true,
                'null'       => false,
                'default'    => 1,
                'after'      => 'id_estado',
            ],
            'nivel_resolucion' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'nivel_actual',
            ],
        ]);

        $this->forge->addColumn('base_conocimientos', [
            'es_publico' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'unsigned'   => true,
                'null'       => false,
                'default'    => 0,
                'after'      => 'id_ticket_referencia',
            ],
        ]);

        // Backfill: todo técnico existente parte en N1 y disponible.
        $this->db->query("UPDATE usuarios SET nivel_soporte = 1, disponible = 1 WHERE id_rol = 2");
        // Backfill: todo ticket existente está en N1; el registro histórico queda en ticket_asignaciones.
        $this->db->query("UPDATE tickets SET nivel_actual = 1");
    }

    public function down()
    {
        $this->forge->dropColumn('base_conocimientos', 'es_publico');
        $this->forge->dropColumn('tickets', 'nivel_resolucion');
        $this->forge->dropColumn('tickets', 'nivel_actual');
        $this->forge->dropColumn('usuarios', 'disponible');
        $this->forge->dropColumn('usuarios', 'capacidad_maxima');
        $this->forge->dropColumn('usuarios', 'nivel_soporte');
    }
}
