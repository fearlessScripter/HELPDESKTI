<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Limpieza única de atenciones N0 duplicadas.
 *
 * Antes cada clic en "Sí, resolvió mi problema" insertaba una fila nueva, por lo
 * que un mismo usuario podía inflar el reporte varias veces con el mismo
 * artículo el mismo día. Aquí se conserva la primera fila de cada
 * usuario/artículo/día y se eliminan las copias.
 *
 * Es una migración de datos: no se puede revertir (no se restauran duplicados).
 */
class LimpiarAtencionesN0Duplicadas extends Migration
{
    public function up()
    {
        $this->db->query(
            'DELETE n1 FROM atenciones_n0 n1
             INNER JOIN atenciones_n0 n2
                 ON n1.id_usuario = n2.id_usuario
                AND n1.id_articulo <=> n2.id_articulo
                AND DATE(n1.fecha) = DATE(n2.fecha)
                AND n1.id_atencion_n0 > n2.id_atencion_n0'
        );
    }

    public function down()
    {
        // Sin reversa: los duplicados no deben volver.
    }
}
