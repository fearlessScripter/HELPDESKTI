<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Tablas de soporte del modelo N0-N4.
 *
 * - atenciones_n0:      consultas resueltas por autoservicio (sin ticket).
 * - ticket_proveedores: escalamiento de un ticket a un proveedor externo (N4).
 * - alertas_ola:        alertas de OLA ya enviadas, una por registro de asignación.
 *
 * Todas son aditivas y se pueden eliminar sin afectar las tablas existentes.
 */
class CrearTablasNivel extends Migration
{
    public function up()
    {
        // 1. Atenciones resueltas por autoservicio (N0).
        $this->forge->addField([
            'id_atencion_n0' => [
                'type'           => 'INT',
                'constraint'     => 11,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'id_usuario' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => false,
            ],
            'id_articulo' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
            ],
            'asunto_texto' => [
                'type'       => 'VARCHAR',
                'constraint' => 200,
                'null'       => false,
            ],
            'fecha' => [
                'type' => 'DATETIME',
                'null' => false,
            ],
        ]);
        $this->forge->addKey('id_atencion_n0', true);
        $this->forge->addKey('fecha', false, false, 'idx_atenciones_n0_fecha');
        $this->forge->addForeignKey('id_usuario', 'usuarios', 'id_usuario', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('id_articulo', 'base_conocimientos', 'id_solucion', 'SET NULL', 'SET NULL');
        $this->forge->createTable('atenciones_n0', true);

        // 2. Escalamiento a proveedor externo (N4). No cambia nivel ni dueño del ticket.
        $this->forge->addField([
            'id_caso_proveedor' => [
                'type'           => 'INT',
                'constraint'     => 11,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'id_ticket' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => false,
            ],
            'proveedor' => [
                'type'       => 'VARCHAR',
                'constraint' => 150,
                'null'       => false,
            ],
            'numero_caso' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => false,
            ],
            'motivo' => [
                'type' => 'TEXT',
                'null' => false,
            ],
            'fecha' => [
                'type' => 'DATETIME',
                'null' => false,
            ],
            'id_usuario' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => false,
            ],
        ]);
        $this->forge->addKey('id_caso_proveedor', true);
        $this->forge->addKey('id_ticket', false, false, 'idx_proveedores_ticket');
        $this->forge->addForeignKey('id_ticket', 'tickets', 'id_ticket', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('id_usuario', 'usuarios', 'id_usuario', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('ticket_proveedores', true);

        // 3. Alertas de OLA ya enviadas (una "por_vencer" y una "vencido" por asignación).
        $this->forge->addField([
            'id_alerta_ola' => [
                'type'           => 'INT',
                'constraint'     => 11,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'id_asignacion' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => false,
            ],
            'tipo' => [
                'type'       => 'ENUM',
                'constraint' => ['por_vencer', 'vencido'],
                'null'       => false,
            ],
            'fecha_envio' => [
                'type' => 'DATETIME',
                'null' => false,
            ],
        ]);
        $this->forge->addKey('id_alerta_ola', true);
        $this->forge->addUniqueKey(['id_asignacion', 'tipo']);
        $this->forge->addForeignKey('id_asignacion', 'ticket_asignaciones', 'id_asignacion', 'CASCADE', 'CASCADE');
        $this->forge->createTable('alertas_ola', true);
    }

    public function down()
    {
        $this->forge->dropTable('alertas_ola', true);
        $this->forge->dropTable('ticket_proveedores', true);
        $this->forge->dropTable('atenciones_n0', true);
    }
}
