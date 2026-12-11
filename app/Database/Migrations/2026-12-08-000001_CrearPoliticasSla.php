<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Políticas de SLA con vigencia y alcance por servicio/área.
 *
 * El SLA deja de ser un valor global del catálogo de prioridades y pasa a
 * definirse en acuerdos con fecha de inicio y fin. Cada ticket guardará una
 * copia de las condiciones de la política y de sus plazos al crearse, buscando que asi poder:
 *  - Vencer una política solo afecta a tickets nuevos de ese alcance.
 *  - Los tickets históricos conservan sus plazos originales.
 *  - El SLA de un área no se ve afectado por el vencimiento de otra.
 *
 * La migración es aditiva: no elimina ni modifica las columnas existentes.
 */
class CrearPoliticasSla extends Migration
{
    public function up()
    {
        // 1. Políticas (acuerdos de servicio).
        $this->forge->addField([
            'id_politica' => [
                'type'           => 'INT',
                'constraint'     => 11,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'nombre' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => false,
            ],
            'id_area' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
            ],
            'vigente_desde' => [
                'type' => 'DATE',
                'null' => false,
            ],
            'vigente_hasta' => [
                'type' => 'DATE',
                'null' => true,
            ],
            'activo' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 1,
            ],
            'pausar_en_espera' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 0,
            ],
            'id_usuario_creacion' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
            ],
            'fecha_creacion' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'fecha_actualizacion' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);
        $this->forge->addKey('id_politica', true);
        $this->forge->addKey(['id_area', 'activo', 'vigente_desde'], false, false, 'idx_sla_politicas_vigencia');
        $this->forge->addForeignKey('id_area', 'areas_departamentos', 'id_area', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('id_usuario_creacion', 'usuarios', 'id_usuario', 'SET NULL', 'CASCADE');
        $this->forge->createTable('sla_politicas', true);

        // 2. Reglas por prioridad: respuesta y resolución.
        $this->forge->addField([
            'id_regla' => [
                'type'           => 'INT',
                'constraint'     => 11,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'id_politica' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => false,
            ],
            'id_prioridad' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => false,
            ],
            'minutos_respuesta' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => false,
            ],
            'minutos_resolucion' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => false,
            ],
        ]);
        $this->forge->addKey('id_regla', true);
        $this->forge->addUniqueKey(['id_politica', 'id_prioridad'], 'uq_sla_politica_prioridad');
        $this->forge->addForeignKey('id_politica', 'sla_politicas', 'id_politica', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('id_prioridad', 'prioridades', 'id_prioridad', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('sla_politica_reglas', true);

        // 3. Registro de las condiciones SLA aplicadas a cada ticket: política usada y plazo de primera respuesta.
        $this->db->query(
            'ALTER TABLE tickets
             ADD COLUMN id_sla_politica INT UNSIGNED NULL AFTER id_prioridad,
             ADD COLUMN fecha_limite_respuesta DATETIME NULL AFTER fecha_vencimiento_sla'
        );
        $this->db->query(
            'ALTER TABLE tickets
             ADD CONSTRAINT fk_tickets_sla_politica
             FOREIGN KEY (id_sla_politica) REFERENCES sla_politicas (id_politica)
             ON DELETE SET NULL ON UPDATE CASCADE'
        );

        // 4. Política general de respaldo.
        //    En una base existente se copian los plazos actuales del catálogo
        //    de prioridades. En una instalación nueva las reglas se crean en
        //    InitialSeeder, después de insertar las prioridades.
        $this->db->table('sla_politicas')->insert([
            'nombre'              => 'Acuerdo general (heredado)',
            'id_area'             => null,
            'vigente_desde'       => '2000-01-01',
            'vigente_hasta'       => null,
            'activo'              => 1,
            'pausar_en_espera'    => 0,
            'id_usuario_creacion' => null,
            'fecha_creacion'      => date('Y-m-d H:i:s'),
        ]);
        $idPolitica = (int)$this->db->insertID();

        $prioridades = $this->db->table('prioridades')->get()->getResultArray();
        foreach ($prioridades as $prioridad) {
            $minutos = (int)$prioridad['tiempo_sla_minutos'];
            $this->db->table('sla_politica_reglas')->insert([
                'id_politica'        => $idPolitica,
                'id_prioridad'       => (int)$prioridad['id_prioridad'],
                'minutos_respuesta'  => (int)round($minutos * 0.25),
                'minutos_resolucion' => $minutos,
            ]);
        }

        // Los tickets existentes se asocian a la política general solo para
        // efectos de reporte. Sus fechas de vencimiento ya están congeladas.
        $this->db->table('tickets')
            ->where('id_sla_politica', null)
            ->update(['id_sla_politica' => $idPolitica]);

        // Plazo de primera respuesta de los tickets históricos: el 25 % del
        // tiempo total que tenían entre creación y vencimiento. Es el mismo
        // criterio de la política general, y no altera su fecha de vencimiento.
        $this->db->query(
            "UPDATE tickets
             SET fecha_limite_respuesta = DATE_ADD(
                 fecha_creacion,
                 INTERVAL ROUND(TIMESTAMPDIFF(SECOND, fecha_creacion, fecha_vencimiento_sla) * 0.25) SECOND
             )
             WHERE fecha_limite_respuesta IS NULL
               AND fecha_creacion IS NOT NULL
               AND fecha_vencimiento_sla IS NOT NULL"
        );
    }

    public function down()
    {
        $this->db->query('ALTER TABLE tickets DROP FOREIGN KEY fk_tickets_sla_politica');
        $this->db->query('ALTER TABLE tickets DROP COLUMN id_sla_politica, DROP COLUMN fecha_limite_respuesta');
        $this->forge->dropTable('sla_politica_reglas', true);
        $this->forge->dropTable('sla_politicas', true);
    }
}
