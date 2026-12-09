<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Aclara el motivo de espera del usuario.
 *
 * El sistema no adjunta archivos ni imágenes: el motivo solo indica que el
 * técnico espera una respuesta o confirmación del solicitante. Se renombra para
 * no dar a entender que se trata de una carga de archivos.
 */
class RenombrarMotivoEsperaUsuario extends Migration
{
    public function up()
    {
        $this->db->table('motivos_espera')
            ->where('nombre', 'Espera de información del usuario')
            ->update(['nombre' => 'Espera de respuesta del usuario']);
    }

    public function down()
    {
        $this->db->table('motivos_espera')
            ->where('nombre', 'Espera de respuesta del usuario')
            ->update(['nombre' => 'Espera de información del usuario']);
    }
}
