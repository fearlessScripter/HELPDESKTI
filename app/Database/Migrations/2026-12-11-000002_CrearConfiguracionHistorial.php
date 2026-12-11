<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Bitácora de cambios de configuración.
 *
 * Guarda quién cambió qué y cuándo: políticas SLA/OLA, áreas, motivos de
 * espera y parámetros generales. Es solo aditiva y no toca los datos
 * existentes; las filas históricas se conservan aunque el usuario se elimine.
 */
class CrearConfiguracionHistorial extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id_historial' => [
                'type'           => 'INT',
                'constraint'     => 11,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'id_usuario' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
            ],
            'entidad' => [
                'type'       => 'VARCHAR',
                'constraint' => 40,
                'null'       => false,
            ],
            'id_entidad' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
            ],
            'accion' => [
                'type'       => 'VARCHAR',
                'constraint' => 30,
                'null'       => false,
            ],
            'campo' => [
                'type'       => 'VARCHAR',
                'constraint' => 60,
                'null'       => true,
            ],
            'valor_anterior' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'valor_nuevo' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'detalle' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
            ],
            'fecha' => [
                'type' => 'DATETIME',
                'null' => false,
            ],
        ]);

        $this->forge->addKey('id_historial', true);
        $this->forge->addKey(['entidad', 'id_entidad'], false, false, 'idx_historial_entidad');
        $this->forge->addKey('fecha', false, false, 'idx_historial_fecha');

        // En CI 4.7.3 el orden es (UPDATE, DELETE): si se elimina el usuario,
        // la fila se conserva con id_usuario NULL.
        $this->forge->addForeignKey('id_usuario', 'usuarios', 'id_usuario', 'CASCADE', 'SET NULL');
        $this->forge->createTable('configuracion_historial', true);
    }

    public function down()
    {
        $this->forge->dropTable('configuracion_historial', true);
    }
}
