<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Garantiza a nivel de base que una atención N0 se cuente una sola vez por
 * usuario, artículo y día.
 *
 * La deduplicación de la aplicación (AtencionN0Model::registrarUtilHoy) cubre
 * el caso normal, pero dos peticiones simultáneas podían insertar dos filas.
 * La columna generada fecha_dia + el índice único cierran esa carrera; la
 * aplicación usa INSERT IGNORE para que el segundo intento no falle.
 */
class UnicoAtencionN0PorDia extends Migration
{
    public function up()
    {
        $this->db->query(
            'ALTER TABLE atenciones_n0
             ADD COLUMN fecha_dia DATE GENERATED ALWAYS AS (DATE(fecha)) STORED'
        );
        $this->db->query(
            'ALTER TABLE atenciones_n0
             ADD CONSTRAINT uq_atenciones_n0_dia UNIQUE (id_usuario, id_articulo, fecha_dia)'
        );
    }

    public function down()
    {
        $this->db->query('ALTER TABLE atenciones_n0 DROP INDEX uq_atenciones_n0_dia');
        $this->db->query('ALTER TABLE atenciones_n0 DROP COLUMN fecha_dia');
    }
}
