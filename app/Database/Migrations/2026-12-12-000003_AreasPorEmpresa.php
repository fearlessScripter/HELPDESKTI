<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Áreas (servicios/sistemas) por empresa.
 *
 * Las áreas actuales pertenecen a la empresa matriz HelpDesk TI; las empresas
 * cliente tendrán sus propias áreas.
 */
class AreasPorEmpresa extends Migration
{
    public function up()
    {
        $this->forge->addColumn('areas_departamentos', [
            'id_empresa' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'id_area',
            ],
        ]);

        $matriz = $this->db->table('empresas')->where('nombre', 'HelpDesk TI')->get()->getRowArray();
        if ($matriz !== null) {
            $this->db->table('areas_departamentos')
                ->where('id_empresa IS NULL', null, false)
                ->update(['id_empresa' => (int)$matriz['id_empresa']]);
        }

        $this->db->query('ALTER TABLE areas_departamentos MODIFY COLUMN id_empresa INT UNSIGNED NOT NULL');
        $this->db->query('ALTER TABLE areas_departamentos
            ADD CONSTRAINT fk_areas_empresa
            FOREIGN KEY (id_empresa) REFERENCES empresas (id_empresa)
            ON DELETE RESTRICT ON UPDATE CASCADE');
    }

    public function down()
    {
        $this->db->query('ALTER TABLE areas_departamentos DROP FOREIGN KEY fk_areas_empresa');
        $this->forge->dropColumn('areas_departamentos', 'id_empresa');
    }
}
