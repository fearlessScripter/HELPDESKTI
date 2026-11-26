<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Historial de asignaciones por nivel.
 *
 * Cada paso de un ticket por un técnico (asignación, reasignación por ausencia o
 * escalamiento) tiene su propio registro. Es la base de la trazabilidad y del OLA
 * por nivel: fecha_inicio y fecha_fin son el reloj de ese nivel.
 *
 * Al crear la tabla se reconstruye el registro inicial de los tickets que ya
 * tenían técnico, para que el historial no empiece vacío.
 */
class CrearTicketAsignaciones extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id_asignacion' => [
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
            'nivel' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'unsigned'   => true,
                'null'       => false,
                'default'    => 1,
            ],
            'fecha_inicio' => [
                'type' => 'DATETIME',
                'null' => false,
            ],
            'fecha_fin' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'tipo' => [
                'type'       => 'ENUM',
                'constraint' => ['asignacion', 'reasignacion', 'escalamiento'],
                'null'       => false,
                'default'    => 'asignacion',
            ],
            'motivo' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'automatica' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'unsigned'   => true,
                'null'       => false,
                'default'    => 0,
            ],
            'id_usuario_accion' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => false,
            ],
        ]);

        $this->forge->addKey('id_asignacion', true);
        $this->forge->addKey('id_ticket', false, false, 'idx_asignaciones_ticket');
        $this->forge->addKey('id_tecnico', false, false, 'idx_asignaciones_tecnico');
        $this->forge->addForeignKey('id_ticket', 'tickets', 'id_ticket', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('id_tecnico', 'usuarios', 'id_usuario', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('id_usuario_accion', 'usuarios', 'id_usuario', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('ticket_asignaciones', true);

        // Backfill: un registro 'asignacion' por cada ticket que ya tenía técnico.
        // fecha_fin se completa solo si el ticket ya está resuelto o cerrado.
        $this->db->query("
            INSERT INTO ticket_asignaciones
                (id_ticket, id_tecnico, nivel, fecha_inicio, fecha_fin, tipo, motivo, automatica, id_usuario_accion)
            SELECT
                t.id_ticket,
                t.id_tecnico_asignado,
                1,
                COALESCE(t.fecha_asignacion, t.fecha_creacion),
                COALESCE(t.fecha_resolucion, t.fecha_cierre),
                'asignacion',
                NULL,
                0,
                COALESCE((
                    SELECT h.id_usuario_accion
                    FROM historial_tickets h
                    WHERE h.id_ticket = t.id_ticket
                      AND h.accion IN ('Ticket Asignado', 'Ticket Reasignado')
                    ORDER BY h.id_historial DESC
                    LIMIT 1
                ), 1)
            FROM tickets t
            WHERE t.id_tecnico_asignado IS NOT NULL
        ");
    }

    public function down()
    {
        $this->forge->dropTable('ticket_asignaciones', true);
    }
}
