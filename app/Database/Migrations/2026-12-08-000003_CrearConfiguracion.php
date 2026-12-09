<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Parámetros administrables del sistema.
 *
 * Solo se guardan valores de gestión (metas de reporte y porcentaje de aviso
 * del SLA). Los parámetros que afectan directamente la asignación (pesos,
 * capacidad y porcentaje de OLA) siguen en Config\Enrutamiento para evitar que
 * una edición accidental rompa el motor de asignación.
 */
class CrearConfiguracion extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id_configuracion' => [
                'type'           => 'INT',
                'constraint'     => 11,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'clave' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => false,
            ],
            'valor' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => false,
            ],
            'tipo' => [
                'type'       => 'ENUM',
                'constraint' => ['entero', 'decimal', 'texto', 'booleano'],
                'default'    => 'texto',
            ],
            'grupo' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
                'default'    => 'general',
            ],
            'descripcion' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
            ],
            'fecha_actualizacion' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);
        $this->forge->addKey('id_configuracion', true);
        $this->forge->addUniqueKey('clave', 'uq_configuracion_clave');
        $this->forge->createTable('configuracion', true);

        $now = date('Y-m-d H:i:s');
        $this->db->table('configuracion')->insertBatch([
            [
                'clave'               => 'reportes.meta_sla',
                'valor'               => '90',
                'tipo'                => 'entero',
                'grupo'               => 'reportes',
                'descripcion'         => 'Meta de cumplimiento del SLA (%)',
                'fecha_actualizacion' => $now,
            ],
            [
                'clave'               => 'reportes.meta_ola',
                'valor'               => '90',
                'tipo'                => 'entero',
                'grupo'               => 'reportes',
                'descripcion'         => 'Meta de cumplimiento del OLA (%)',
                'fecha_actualizacion' => $now,
            ],
            [
                'clave'               => 'sla.aviso_porcentaje',
                'valor'               => '75',
                'tipo'                => 'entero',
                'grupo'               => 'sla',
                'descripcion'         => 'Porcentaje del plazo consumido para avisar "SLA por vencer"',
                'fecha_actualizacion' => $now,
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropTable('configuracion', true);
    }
}
