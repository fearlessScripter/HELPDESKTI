<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Ciclo de vida del caso con proveedor externo (N4).
 *
 * Antes el registro solo decía "se escaló". Ahora el caso se puede cerrar
 * dejando la respuesta/solución del proveedor, sin cambiar el estado del ticket
 * (el técnico sigue siendo el dueño y luego registra la solución definitiva).
 */
class AgregarCierreProveedores extends Migration
{
    public function up()
    {
        $this->forge->addColumn('ticket_proveedores', [
            'estado' => [
                'type'       => 'ENUM',
                'constraint' => ['abierto', 'cerrado'],
                'null'       => false,
                'default'    => 'abierto',
                'after'      => 'motivo',
            ],
            'fecha_cierre' => [
                'type'  => 'DATETIME',
                'null'  => true,
                'after' => 'estado',
            ],
            'solucion_proveedor' => [
                'type'  => 'TEXT',
                'null'  => true,
                'after' => 'fecha_cierre',
            ],
            'id_usuario_cierre' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'solucion_proveedor',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('ticket_proveedores', [
            'estado',
            'fecha_cierre',
            'solucion_proveedor',
            'id_usuario_cierre',
        ]);
    }
}
