<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Alternativa D: SLA global por ticket + OLA independiente por visita de nivel.
 *
 * Cambios aditivos:
 *  - sla_politica_reglas: minutos OLA configurables para N1, N2 y N3.
 *  - tickets: condiciones SLA/OLA registradas en cada ticket y de los umbrales de aviso.
 *  - ticket_nivel_visitas: cada ingreso a un nivel tiene su propia visita OLA.
 *  - ticket_asignaciones.id_visita: une la asignación de técnico con la visita.
 *  - alertas_ola.id_visita: permite alertas 75/100 por visita, conservando las
 *    alertas históricas que apuntaban a una asignación.
 *
 * No se inventan tiempos OLA: las columnas nuevas son NULL y las visitas
 * históricas quedan sin objetivo OLA hasta que el administrador lo configure.
 */
class ImplementarOlaPorVisita extends Migration
{
    public function up()
    {
        $db = $this->db;

        // 1. OLA independiente por prioridad y nivel en cada política.
        $db->query(
            'ALTER TABLE sla_politica_reglas
             ADD COLUMN minutos_ola_n1 INT UNSIGNED NULL AFTER minutos_resolucion,
             ADD COLUMN minutos_ola_n2 INT UNSIGNED NULL AFTER minutos_ola_n1,
             ADD COLUMN minutos_ola_n3 INT UNSIGNED NULL AFTER minutos_ola_n2'
        );

        // 2. Condiciones SLA/OLA registradas en el ticket. Las fechas de SLA ya existían; aquí se
        //    conservan los minutos y los umbrales con los que nació el ticket.
        $db->query(
            'ALTER TABLE tickets
             ADD COLUMN sla_minutos_respuesta INT UNSIGNED NULL AFTER fecha_limite_respuesta,
             ADD COLUMN sla_minutos_resolucion INT UNSIGNED NULL AFTER sla_minutos_respuesta,
             ADD COLUMN ola_minutos_n1 INT UNSIGNED NULL AFTER sla_minutos_resolucion,
             ADD COLUMN ola_minutos_n2 INT UNSIGNED NULL AFTER ola_minutos_n1,
             ADD COLUMN ola_minutos_n3 INT UNSIGNED NULL AFTER ola_minutos_n2,
             ADD COLUMN sla_aviso_porcentaje TINYINT UNSIGNED NULL AFTER ola_minutos_n3,
             ADD COLUMN ola_aviso_porcentaje TINYINT UNSIGNED NULL AFTER sla_aviso_porcentaje'
        );

        // 3. Visita OLA por ingreso al nivel. Una reasignación dentro del mismo
        //    nivel conserva la visita; un escalamiento la cierra y abre otra.
        $this->forge->addField([
            'id_visita' => [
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
            'nivel' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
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
            'minutos_ola' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
            ],
            'fecha_vencimiento_ola_teorica' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'fecha_vencimiento_ola' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'aviso_porcentaje' => [
                'type'       => 'TINYINT',
                'constraint' => 3,
                'unsigned'   => true,
                'null'       => true,
            ],
            'cumplido' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'null'       => true,
            ],
            'motivo_cierre' => [
                'type'       => 'VARCHAR',
                'constraint' => 200,
                'null'       => true,
            ],
            'id_usuario_apertura' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
            ],
            'id_usuario_cierre' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
            ],
        ]);
        $this->forge->addKey('id_visita', true);
        $this->forge->addKey(['id_ticket', 'fecha_fin'], false, false, 'idx_visitas_ticket_abierta');
        $this->forge->addKey(['id_ticket', 'nivel'], false, false, 'idx_visitas_ticket_nivel');
        $this->forge->addForeignKey('id_ticket', 'tickets', 'id_ticket', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('id_usuario_apertura', 'usuarios', 'id_usuario', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('id_usuario_cierre', 'usuarios', 'id_usuario', 'CASCADE', 'SET NULL');
        $this->forge->createTable('ticket_nivel_visitas', true);

        // 4. Enlace de la asignación con su visita. Se conserva el histórico.
        $db->query(
            'ALTER TABLE ticket_asignaciones
             ADD COLUMN id_visita INT UNSIGNED NULL AFTER nivel,
             ADD KEY idx_asignaciones_visita (id_visita),
             ADD CONSTRAINT fk_asignaciones_visita
                 FOREIGN KEY (id_visita) REFERENCES ticket_nivel_visitas (id_visita)
                 ON DELETE SET NULL ON UPDATE CASCADE'
        );

        // 5. Alertas OLA por visita; las alertas antiguas por asignación siguen
        //    siendo válidas como registro histórico.
        $db->query(
            'ALTER TABLE alertas_ola
             MODIFY COLUMN id_asignacion INT UNSIGNED NULL,
             ADD COLUMN id_visita INT UNSIGNED NULL AFTER id_asignacion,
             ADD KEY idx_alertas_ola_visita (id_visita),
             ADD UNIQUE KEY uq_alertas_ola_visita_tipo (id_visita, tipo),
             ADD CONSTRAINT fk_alertas_ola_visita
                 FOREIGN KEY (id_visita) REFERENCES ticket_nivel_visitas (id_visita)
                 ON DELETE CASCADE ON UPDATE CASCADE'
        );

        // 6. Reconstrucción compatible del histórico: una visita por cada tramo
        //    de nivel detectado en las asignaciones. No se asignan minutos OLA
        //    históricos porque no existía ese compromiso aprobado.
        $this->reconstruirVisitasHistoricas();
    }

    public function down()
    {
        $db = $this->db;

        $db->query('ALTER TABLE alertas_ola DROP FOREIGN KEY fk_alertas_ola_visita');
        $db->query('ALTER TABLE alertas_ola DROP INDEX uq_alertas_ola_visita_tipo');
        $db->query('ALTER TABLE alertas_ola DROP INDEX idx_alertas_ola_visita');
        $db->query('ALTER TABLE alertas_ola DROP COLUMN id_visita');
        $db->query('ALTER TABLE alertas_ola MODIFY COLUMN id_asignacion INT UNSIGNED NOT NULL');

        $db->query('ALTER TABLE ticket_asignaciones DROP FOREIGN KEY fk_asignaciones_visita');
        $db->query('ALTER TABLE ticket_asignaciones DROP INDEX idx_asignaciones_visita');
        $db->query('ALTER TABLE ticket_asignaciones DROP COLUMN id_visita');

        $this->forge->dropTable('ticket_nivel_visitas', true);

        $db->query(
            'ALTER TABLE tickets
             DROP COLUMN ola_aviso_porcentaje,
             DROP COLUMN sla_aviso_porcentaje,
             DROP COLUMN ola_minutos_n3,
             DROP COLUMN ola_minutos_n2,
             DROP COLUMN ola_minutos_n1,
             DROP COLUMN sla_minutos_resolucion,
             DROP COLUMN sla_minutos_respuesta'
        );

        $db->query(
            'ALTER TABLE sla_politica_reglas
             DROP COLUMN minutos_ola_n3,
             DROP COLUMN minutos_ola_n2,
             DROP COLUMN minutos_ola_n1'
        );
    }

    /**
     * Crea las visitas que falten y enlaza las asignaciones existentes.
     * Para datos históricos no se inventan OLA: minutos_ola queda NULL.
     */
    private function reconstruirVisitasHistoricas(): void
    {
        $tickets = $this->db->table('tickets')
            ->select('id_ticket, nivel_actual, fecha_creacion, fecha_resolucion, fecha_cierre, id_estado')
            ->orderBy('id_ticket', 'ASC')
            ->get()->getResultArray();

        foreach ($tickets as $ticket) {
            $idTicket = (int)$ticket['id_ticket'];

            $asignaciones = $this->db->table('ticket_asignaciones')
                ->select('id_asignacion, nivel, fecha_inicio, fecha_fin')
                ->where('id_ticket', $idTicket)
                ->orderBy('fecha_inicio', 'ASC')
                ->orderBy('id_asignacion', 'ASC')
                ->get()->getResultArray();

            $tramos = [];
            $actual = null;

            foreach ($asignaciones as $asignacion) {
                $nivel = (int)$asignacion['nivel'];
                if ($actual === null || $actual['nivel'] !== $nivel) {
                    if ($actual !== null) {
                        $tramos[] = $actual;
                    }
                    $actual = [
                        'nivel'        => $nivel,
                        'inicio'       => $asignacion['fecha_inicio'],
                        'fin'          => null,
                        'asignaciones' => [],
                    ];
                }

                $actual['asignaciones'][] = (int)$asignacion['id_asignacion'];
                $actual['fin'] = !empty($asignacion['fecha_fin'])
                    ? $asignacion['fecha_fin']
                    : null;
            }

            if ($actual !== null) {
                $tramos[] = $actual;
            }

            // Tickets sin asignación (por ejemplo, en cola): el ingreso a N1
            // ocurrió en la creación. Si ya estaban resueltos, se cierra allí.
            if ($tramos === []) {
                $tramos[] = [
                    'nivel'        => max(1, min(3, (int)($ticket['nivel_actual'] ?? 1))),
                    'inicio'       => $ticket['fecha_creacion'],
                    'fin'          => null,
                    'asignaciones' => [],
                ];
            }

            // Si el escalamiento no generó asignación (no había técnico), el
            // tramo actual puede no aparecer. Se agrega desde la última transición.
            $nivelActual = max(1, min(3, (int)($ticket['nivel_actual'] ?? 1)));
            $ultimo = $tramos[count($tramos) - 1] ?? null;
            if ($ultimo !== null && (int)$ultimo['nivel'] !== $nivelActual) {
                $tramos[] = [
                    'nivel'        => $nivelActual,
                    'inicio'       => $ultimo['fin'] ?: ($ticket['fecha_creacion'] ?: date('Y-m-d H:i:s')),
                    'fin'          => null,
                    'asignaciones' => [],
                ];
            }

            $totalTramos = count($tramos);
            foreach ($tramos as $indice => $tramo) {
                $inicio = $tramo['inicio'] ?: ($ticket['fecha_creacion'] ?: date('Y-m-d H:i:s'));
                $fin    = $tramo['fin'];

                // Un tramo histórico termina cuando empieza el siguiente. El
                // último tramo permanece abierto salvo que el ticket ya terminó.
                if ($fin === null && isset($tramos[$indice + 1])) {
                    $fin = $tramos[$indice + 1]['inicio'];
                }
                if ($fin === null && in_array((int)$ticket['id_estado'], [3, 4], true)) {
                    $fin = $ticket['fecha_resolucion'] ?: $ticket['fecha_cierre'] ?: null;
                }

                $this->db->table('ticket_nivel_visitas')->insert([
                    'id_ticket'                      => $idTicket,
                    'nivel'                          => (int)$tramo['nivel'],
                    'fecha_inicio'                   => $inicio,
                    'fecha_fin'                      => $fin,
                    'minutos_ola'                    => null,
                    'fecha_vencimiento_ola_teorica'  => null,
                    'fecha_vencimiento_ola'          => null,
                    'aviso_porcentaje'               => 75,
                    'cumplido'                       => null,
                    'motivo_cierre'                  => $fin !== null ? 'Reconstrucción histórica' : null,
                    'id_usuario_apertura'            => null,
                    'id_usuario_cierre'              => null,
                ]);
                $idVisita = (int)$this->db->insertID();

                if ($tramo['asignaciones'] !== []) {
                    $this->db->table('ticket_asignaciones')
                        ->whereIn('id_asignacion', $tramo['asignaciones'])
                        ->update(['id_visita' => $idVisita]);
                }
            }
        }
    }
}
