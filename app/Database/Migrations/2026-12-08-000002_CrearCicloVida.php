<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Ciclo de vida y esperas del ticket.
 *
 * Se registra el tiempo que el ticket pasa en cada estado (segmentos) y los
 * períodos de espera por un motivo concreto (usuario, proveedor, repuestos,
 * autorización u otro). No se agrega un quinto estado principal: la espera es
 * un subregistro de "En Proceso", de modo que los filtros, la capacidad y los
 * reportes existentes siguen funcionando igual.
 *
 * La migración es aditiva y reconstruye el historial de los tickets existentes
 * a partir de sus fechas y de los casos con proveedor ya registrados.
 */
class CrearCicloVida extends Migration
{
    public function up()
    {
        // 1. Catálogo de motivos de espera.
        $this->forge->addField([
            'id_motivo' => [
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
            'es_sistema' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 0,
            ],
            'activo' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 1,
            ],
            'orden' => [
                'type'       => 'INT',
                'constraint' => 11,
                'default'    => 0,
            ],
        ]);
        $this->forge->addKey('id_motivo', true);
        $this->forge->addUniqueKey('nombre', 'uq_motivos_espera_nombre');
        $this->forge->createTable('motivos_espera', true);

        $this->db->table('motivos_espera')->insertBatch([
            ['nombre' => 'Espera de respuesta del usuario',   'es_sistema' => 0, 'activo' => 1, 'orden' => 1],
            ['nombre' => 'Espera de proveedor externo',      'es_sistema' => 1, 'activo' => 1, 'orden' => 2],
            ['nombre' => 'Espera de repuestos o equipos',     'es_sistema' => 0, 'activo' => 1, 'orden' => 3],
            ['nombre' => 'Espera de autorización',            'es_sistema' => 0, 'activo' => 1, 'orden' => 4],
            ['nombre' => 'Otra espera',                       'es_sistema' => 0, 'activo' => 1, 'orden' => 5],
        ]);
        $idMotivoProveedor = (int)$this->db->table('motivos_espera')
            ->where('es_sistema', 1)
            ->get()->getRow()->id_motivo;

        // 2. Segmentos de estado: cuánto tiempo pasó el ticket en cada estado.
        $this->forge->addField([
            'id_segmento' => [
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
            'id_estado' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => false,
            ],
            'fecha_inicio' => [
                'type' => 'DATETIME',
                'null' => false,
            ],
            'fecha_fin' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'id_usuario_accion' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
            ],
            'motivo' => [
                'type'       => 'VARCHAR',
                'constraint' => 200,
                'null'       => true,
            ],
        ]);
        $this->forge->addKey('id_segmento', true);
        $this->forge->addKey(['id_ticket', 'fecha_inicio'], false, false, 'idx_estado_historial_ticket');
        $this->forge->addKey('id_estado', false, false, 'idx_estado_historial_estado');
        $this->forge->addForeignKey('id_ticket', 'tickets', 'id_ticket', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('id_estado', 'estados_ticket', 'id_estado', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('id_usuario_accion', 'usuarios', 'id_usuario', 'SET NULL', 'CASCADE');
        $this->forge->createTable('ticket_estado_historial', true);

        // 3. Esperas: subregistro de "En Proceso".
        $this->forge->addField([
            'id_espera' => [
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
            'id_motivo' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => false,
            ],
            'detalle' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
            ],
            'fecha_inicio' => [
                'type' => 'DATETIME',
                'null' => false,
            ],
            'fecha_fin' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'minutos' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
            ],
            'id_usuario_inicio' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
            ],
            'id_usuario_fin' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
            ],
            'aplicado_sla' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 0,
            ],
        ]);
        $this->forge->addKey('id_espera', true);
        $this->forge->addKey(['id_ticket', 'fecha_inicio'], false, false, 'idx_esperas_ticket');
        $this->forge->addKey('id_motivo', false, false, 'idx_esperas_motivo');
        $this->forge->addForeignKey('id_ticket', 'tickets', 'id_ticket', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('id_motivo', 'motivos_espera', 'id_motivo', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('id_usuario_inicio', 'usuarios', 'id_usuario', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('id_usuario_fin', 'usuarios', 'id_usuario', 'SET NULL', 'CASCADE');
        $this->forge->createTable('ticket_esperas', true);

        // 4. Vínculo entre un caso con proveedor y su espera.
        $this->forge->addColumn('ticket_proveedores', [
            'id_espera' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'id_ticket',
            ],
        ]);
        $this->db->query(
            'ALTER TABLE ticket_proveedores
             ADD CONSTRAINT fk_proveedores_espera
             FOREIGN KEY (id_espera) REFERENCES ticket_esperas (id_espera)
             ON DELETE SET NULL ON UPDATE CASCADE'
        );

        $this->reconstruirHistorial($idMotivoProveedor);
    }

    public function down()
    {
        $this->db->query('ALTER TABLE ticket_proveedores DROP FOREIGN KEY fk_proveedores_espera');
        $this->forge->dropColumn('ticket_proveedores', 'id_espera');
        $this->forge->dropTable('ticket_esperas', true);
        $this->forge->dropTable('ticket_estado_historial', true);
        $this->forge->dropTable('motivos_espera', true);
    }

    /**
     * Reconstruye los segmentos de estado y las esperas históricas.
     * Se ejecuta una sola vez (las migraciones no se repiten) y es defensivo
     * ante fechas faltantes: nunca inventa un tramo sin respaldo.
     */
    private function reconstruirHistorial(int $idMotivoProveedor): void
    {
        // ── Segmentos por estado ─────────────────────────────────────────────
        $tickets = $this->db->table('tickets')
            ->select('id_ticket, id_estado, fecha_creacion, fecha_asignacion, fecha_resolucion, fecha_cierre')
            ->orderBy('id_ticket', 'ASC')
            ->get()->getResultArray();

        foreach ($tickets as $t) {
            $creado   = $t['fecha_creacion'];
            $asignado = $t['fecha_asignacion'];
            $resuelto = $t['fecha_resolucion'];
            $cerrado  = $t['fecha_cierre'];

            if (empty($creado)) {
                continue;
            }

            // Pendiente: desde la creación hasta la asignación (o hasta el
            // siguiente hito si el ticket se resolvió sin asignación).
            $finPendiente = $asignado ?: $resuelto ?: $cerrado;
            $this->segmento((int)$t['id_ticket'], 1, $creado, $finPendiente);

            if (!empty($asignado)) {
                $finProceso = $resuelto ?: $cerrado; // null = sigue En Proceso
                $this->segmento((int)$t['id_ticket'], 2, $asignado, $finProceso);
            }

            if (!empty($resuelto)) {
                $finResuelto = $cerrado; // null = sigue Resuelto
                $this->segmento((int)$t['id_ticket'], 3, $resuelto, $finResuelto);
            }

            if (!empty($cerrado) && (int)$t['id_estado'] === 4) {
                $this->segmento((int)$t['id_ticket'], 4, $cerrado, null);
            }
        }

        // ── Esperas históricas de casos con proveedor ────────────────────────
        if ($idMotivoProveedor <= 0) {
            return;
        }

        $casos = $this->db->table('ticket_proveedores')
            ->select('id_caso_proveedor, id_ticket, proveedor, numero_caso, fecha, fecha_cierre, id_usuario, id_usuario_cierre')
            ->orderBy('id_caso_proveedor', 'ASC')
            ->get()->getResultArray();

        foreach ($casos as $caso) {
            if (empty($caso['fecha'])) {
                continue;
            }

            $fin     = $caso['fecha_cierre'] ?: null;
            $minutos = null;
            if ($fin !== null) {
                $minutos = max(0, (int)round((strtotime($fin) - strtotime($caso['fecha'])) / 60));
            }

            $this->db->table('ticket_esperas')->insert([
                'id_ticket'         => (int)$caso['id_ticket'],
                'id_motivo'         => $idMotivoProveedor,
                'detalle'           => mb_substr('Caso ' . $caso['numero_caso'] . ' con ' . $caso['proveedor'], 0, 255),
                'fecha_inicio'      => $caso['fecha'],
                'fecha_fin'         => $fin,
                'minutos'           => $minutos,
                'id_usuario_inicio' => $caso['id_usuario'] ? (int)$caso['id_usuario'] : null,
                'id_usuario_fin'    => $caso['id_usuario_cierre'] ? (int)$caso['id_usuario_cierre'] : null,
                'aplicado_sla'      => 0, // el histórico no se extiende
            ]);
            $idEspera = (int)$this->db->insertID();

            $this->db->table('ticket_proveedores')
                ->where('id_caso_proveedor', (int)$caso['id_caso_proveedor'])
                ->update(['id_espera' => $idEspera]);
        }
    }

    private function segmento(int $idTicket, int $idEstado, string $inicio, ?string $fin): void
    {
        $this->db->table('ticket_estado_historial')->insert([
            'id_ticket'         => $idTicket,
            'id_estado'         => $idEstado,
            'fecha_inicio'      => $inicio,
            'fecha_fin'         => $fin,
            'id_usuario_accion' => null,
            'motivo'            => 'Reconstruido desde las fechas del ticket',
        ]);
    }
}
