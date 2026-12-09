<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * La pausa del SLA queda desactivada por defecto.
 *
 * El cliente definió que el SLA no debe detenerse. Por eso las políticas nuevas
 * nacen con `pausar_en_espera = 0` y la política general existente se ajusta a
 * ese mismo criterio. La pausa sigue disponible, pero solo si una política la
 * activa de forma explícita; no se fuerza el cambio en políticas de área que
 * pudieran tener una condición contractual distinta.
 */
class PausaSlaPorDefecto extends Migration
{
    public function up()
    {
        $this->forge->modifyColumn('sla_politicas', [
            'pausar_en_espera' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'null'       => false,
                'default'    => 0,
            ],
        ]);

        // La política general heredada se creó con la pausa activa; se alinea
        // con la decisión del cliente de que el SLA no se detenga.
        $this->db->table('sla_politicas')
            ->where('id_area', null)
            ->update(['pausar_en_espera' => 0]);
    }

    public function down()
    {
        $this->forge->modifyColumn('sla_politicas', [
            'pausar_en_espera' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'null'       => false,
                'default'    => 1,
            ],
        ]);
    }
}
