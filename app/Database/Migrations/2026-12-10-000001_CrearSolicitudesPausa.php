<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Solicitudes de pausa solicitadas por el técnico y resueltas por el administrador.
 *
 * La pausa real sigue viviendo en `ticket_esperas`: aquí solo se conserva la
 * solicitud, su estado y el vínculo con la espera creada al aprobarla. No se
 * agrega ningún estado nuevo al ticket ni se modifica la lógica del SLA/OLA.
 */
class CrearSolicitudesPausa extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id_solicitud' => [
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
            'id_tecnico' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => false,
            ],
            'id_motivo' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => false,
            ],
            'detalle' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'estado' => [
                'type'       => 'ENUM',
                'constraint' => ['pendiente', 'aprobada', 'rechazada'],
                'default'    => 'pendiente',
            ],
            'fecha_solicitud' => [
                'type' => 'DATETIME',
                'null' => false,
            ],
            'id_admin' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
            ],
            'fecha_resolucion' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'motivo_rechazo' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'id_espera' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
            ],
        ]);

        $this->forge->addKey('id_solicitud', true);
        $this->forge->addKey(['id_ticket', 'estado'], false, false, 'idx_pausas_ticket_estado');
        $this->forge->addKey('estado', false, false, 'idx_pausas_estado');
        $this->forge->addForeignKey('id_ticket', 'tickets', 'id_ticket', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('id_tecnico', 'usuarios', 'id_usuario', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('id_motivo', 'motivos_espera', 'id_motivo', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('id_admin', 'usuarios', 'id_usuario', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('id_espera', 'ticket_esperas', 'id_espera', 'SET NULL', 'CASCADE');
        $this->forge->createTable('ticket_pausas_solicitudes', true);
    }

    public function down()
    {
        // Solo se elimina la tabla nueva; las esperas y el resto del ciclo de vida
        // existentes no se tocan.
        $this->forge->dropTable('ticket_pausas_solicitudes', true);
    }
}
