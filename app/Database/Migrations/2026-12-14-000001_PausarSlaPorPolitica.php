<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Congela en el ticket si su política permite pausar el SLA/OLA en espera.
 *
 * El flag se copia desde la política al crear el ticket; así, cambiar la
 * política después no altera el comportamiento de los tickets históricos.
 * Por defecto es 0 (la pausa es solo trazabilidad, como hasta ahora).
 */
class PausarSlaPorPolitica extends Migration
{
    public function up()
    {
        $this->forge->addColumn('tickets', [
            'pausar_en_espera' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'unsigned'   => true,
                'null'       => false,
                'default'    => 0,
                'after'      => 'ola_aviso_porcentaje',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('tickets', 'pausar_en_espera');
    }
}
