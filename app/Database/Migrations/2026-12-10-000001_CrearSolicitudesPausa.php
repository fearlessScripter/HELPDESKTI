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

        // En CodeIgniter 4.7.3 addForeignKey recibe primero la acción de UPDATE
        // y después la de DELETE. Se usa este orden para que las solicitudes
        // conserven su trazabilidad: si se elimina el administrador o la espera,
        // la solicitud queda con id_admin/id_espera en NULL en vez de borrarse.
        $this->forge->addForeignKey('id_ticket', 'tickets', 'id_ticket', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('id_tecnico', 'usuarios', 'id_usuario', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('id_motivo', 'motivos_espera', 'id_motivo', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('id_admin', 'usuarios', 'id_usuario', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('id_espera', 'ticket_esperas', 'id_espera', 'CASCADE', 'SET NULL');
        $this->forge->createTable('ticket_pausas_solicitudes', true);
    }

    public function down()
    {
        // Solo se elimina la tabla nueva; las esperas y el resto del ciclo de vida
        // existentes no se tocan.
        $this->forge->dropTable('ticket_pausas_solicitudes', true);
    }
}
