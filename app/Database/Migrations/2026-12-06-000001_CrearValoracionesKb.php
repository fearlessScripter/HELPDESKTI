<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Valoraciones de los artículos de "Problemas frecuentes" (autoservicio N0).
 *
 * Una fila por usuario y artículo: si vuelve a valorar, se actualiza en vez de
 * duplicar. Es independiente de atenciones_n0: "no me sirvió" también se guarda
 * para poder medir la calidad de la base de conocimientos.
 */
class CrearValoracionesKb extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id_valoracion' => [
                'type'           => 'INT',
                'constraint'     => 11,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'id_articulo' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => false,
            ],
            'id_usuario' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => false,
            ],
            'util' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'null'       => false,
            ],
            'fecha' => [
                'type' => 'DATETIME',
                'null' => false,
            ],
        ]);
        $this->forge->addKey('id_valoracion', true);
        $this->forge->addUniqueKey(['id_articulo', 'id_usuario'], 'uk_valoracion_articulo_usuario');
        $this->forge->addKey('fecha', false, false, 'idx_valoraciones_fecha');
        $this->forge->addForeignKey('id_articulo', 'base_conocimientos', 'id_solucion', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('id_usuario', 'usuarios', 'id_usuario', 'CASCADE', 'CASCADE');
        $this->forge->createTable('valoraciones_kb', true);
    }

    public function down()
    {
        $this->forge->dropTable('valoraciones_kb', true);
    }
}
