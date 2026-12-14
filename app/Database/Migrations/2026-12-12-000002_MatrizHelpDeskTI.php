<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * El personal (Administrador y Técnico) pertenece a la empresa matriz
 * HelpDesk TI, no a un "proveedor" externo. Se asignan a esa empresa.
 */
class MatrizHelpDeskTI extends Migration
{
    public function up()
    {
        $matriz = $this->db->table('empresas')->where('nombre', 'HelpDesk TI')->get()->getRowArray();
        if ($matriz === null) {
            return;
        }

        $this->db->table('usuarios')
            ->whereIn('id_rol', [1, 2])
            ->where('id_empresa IS NULL', null, false)
            ->update(['id_empresa' => (int)$matriz['id_empresa']]);
    }

    public function down()
    {
        $matriz = $this->db->table('empresas')->where('nombre', 'HelpDesk TI')->get()->getRowArray();
        if ($matriz === null) {
            return;
        }

        $this->db->table('usuarios')
            ->whereIn('id_rol', [1, 2])
            ->where('id_empresa', (int)$matriz['id_empresa'])
            ->update(['id_empresa' => null]);
    }
}
