<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Puntuación (peso) de cada área en el cálculo de prioridad.
 *
 * El cálculo de prioridad suma impacto + urgencia + peso del área. Antes ese
 * peso estaba fijo en el código (1, 2 y 3 para las tres áreas iniciales), por
 * lo que un área nueva siempre caía en 1. Ahora el peso se administra desde
 * Configuración y queda disponible para cualquier área.
 *
 * La migración es aditiva y conserva el comportamiento histórico: las áreas
 * existentes 2 y 3 reciben 2 y 3 respectivamente; el resto queda en 1.
 */
class AgregarPuntuacionArea extends Migration
{
    public function up()
    {
        $this->forge->addColumn('areas_departamentos', [
            'puntuacion' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'unsigned'   => true,
                'null'       => false,
                'default'    => 1,
                'comment'    => 'Peso del área en el cálculo de prioridad (1-3)',
            ],
        ]);

        // Mantener los pesos que tenía el código antes de esta migración.
        $this->db->table('areas_departamentos')->where('id_area', 2)->update(['puntuacion' => 2]);
        $this->db->table('areas_departamentos')->where('id_area', 3)->update(['puntuacion' => 3]);
    }

    public function down()
    {
        $this->forge->dropColumn('areas_departamentos', 'puntuacion');
    }
}
