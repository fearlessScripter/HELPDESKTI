<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Multiempresa (Opción B): dimensión "empresa" en usuarios, tickets y políticas.
 *
 * - Crea `empresas` y la empresa inicial con los datos actuales.
 * - Asocia solicitantes y tickets existentes a la empresa inicial.
 * - Mantiene la política general actual como respaldo y crea una copia de
 *   empresa para que los tickets nuevos de la organización inicial tengan su
 *   propio contrato.
 * - Los tickets históricos conservan su `id_sla_politica` y sus plazos.
 */
class CrearEmpresas extends Migration
{
    public function up()
    {
        $db = $this->db;

        // 1. Catálogo de empresas.
        $this->forge->addField([
            'id_empresa' => [
                'type'           => 'INT',
                'constraint'     => 11,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'nombre' => [
                'type'       => 'VARCHAR',
                'constraint' => 150,
                'null'       => false,
            ],
            'nombre_corto' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
                'null'       => true,
            ],
            'estado' => [
                'type'       => 'ENUM',
                'constraint' => ['activa', 'inactiva'],
                'default'    => 'activa',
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
        $this->forge->addKey('id_empresa', true);
        $this->forge->addUniqueKey('nombre', 'uk_empresas_nombre');
        $this->forge->createTable('empresas', true);

        // 2. Columnas id_empresa (nullable para poder hacer el backfill).
        $this->forge->addColumn('usuarios', [
            'id_empresa' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'id_area',
            ],
        ]);
        $this->forge->addColumn('tickets', [
            'id_empresa' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'id_area_afectada',
            ],
        ]);
        $this->forge->addColumn('sla_politicas', [
            'id_empresa' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'id_area',
            ],
        ]);

        // 3. Empresa inicial y backfill.
        $ahora = date('Y-m-d H:i:s');
        $db->table('empresas')->insert([
            'nombre'              => 'HelpDesk TI',
            'nombre_corto'        => 'HDTI',
            'estado'              => 'activa',
            'fecha_creacion'      => $ahora,
            'fecha_actualizacion' => $ahora,
        ]);
        $idEmpresa = (int)$db->insertID();

        // Solicitantes (rol 3) a la empresa inicial; admin/técnicos quedan como proveedor (NULL).
        $db->table('usuarios')->where('id_rol', 3)->update(['id_empresa' => $idEmpresa]);

        // Todos los tickets existentes pertenecen a la organización inicial.
        $db->table('tickets')->update(['id_empresa' => $idEmpresa]);
        $db->query('ALTER TABLE tickets MODIFY COLUMN id_empresa INT UNSIGNED NOT NULL');

        // 4. Copia del contrato general para la empresa inicial.
        $general = $db->table('sla_politicas')
            ->where('id_area IS NULL', null, false)
            ->where('id_empresa IS NULL', null, false)
            ->where('activo', 1)
            ->orderBy('vigente_desde', 'DESC')
            ->orderBy('id_politica', 'DESC')
            ->get()->getRowArray();

        if ($general !== null) {
            $db->table('sla_politicas')->insert([
                'nombre'              => 'Contrato HelpDesk TI',
                'id_area'             => null,
                'id_empresa'          => $idEmpresa,
                'vigente_desde'       => $general['vigente_desde'],
                'vigente_hasta'       => $general['vigente_hasta'],
                'activo'              => 1,
                'pausar_en_espera'    => (int)($general['pausar_en_espera'] ?? 0),
                'id_usuario_creacion' => null,
                'fecha_creacion'      => $ahora,
                'fecha_actualizacion' => $ahora,
            ]);
            $idNuevaPolitica = (int)$db->insertID();

            $reglas = $db->table('sla_politica_reglas')
                ->where('id_politica', (int)$general['id_politica'])
                ->get()->getResultArray();

            foreach ($reglas as &$regla) {
                unset($regla['id_regla']);
                $regla['id_politica'] = $idNuevaPolitica;
            }
            unset($regla);

            if ($reglas !== []) {
                $db->table('sla_politica_reglas')->insertBatch($reglas);
            }
        }

        // 5. Claves foráneas e índices.
        $db->query('ALTER TABLE usuarios
                    ADD CONSTRAINT fk_usuarios_empresa
                    FOREIGN KEY (id_empresa) REFERENCES empresas (id_empresa)
                    ON DELETE SET NULL ON UPDATE CASCADE');

        $db->query('ALTER TABLE tickets
                    ADD CONSTRAINT fk_tickets_empresa
                    FOREIGN KEY (id_empresa) REFERENCES empresas (id_empresa)
                    ON DELETE RESTRICT ON UPDATE CASCADE,
                    ADD KEY idx_tickets_empresa_fecha (id_empresa, fecha_creacion),
                    ADD KEY idx_tickets_empresa_estado (id_empresa, id_estado)');

        $db->query('ALTER TABLE sla_politicas
                    ADD CONSTRAINT fk_politicas_empresa
                    FOREIGN KEY (id_empresa) REFERENCES empresas (id_empresa)
                    ON DELETE RESTRICT ON UPDATE CASCADE');
    }

    public function down()
    {
        $db = $this->db;

        // Política de empresa creada por esta migración.
        $politica = $db->table('sla_politicas')
            ->where('nombre', 'Contrato inicial (migración)')
            ->where('id_empresa IS NOT NULL', null, false)
            ->get()->getRowArray();

        if ($politica !== null) {
            $db->table('sla_politica_reglas')->where('id_politica', (int)$politica['id_politica'])->delete();
            $db->table('sla_politicas')->where('id_politica', (int)$politica['id_politica'])->delete();
        }

        $db->query('ALTER TABLE sla_politicas DROP FOREIGN KEY fk_politicas_empresa');
        $db->query('ALTER TABLE tickets DROP FOREIGN KEY fk_tickets_empresa');
        $db->query('ALTER TABLE tickets DROP INDEX idx_tickets_empresa_fecha');
        $db->query('ALTER TABLE tickets DROP INDEX idx_tickets_empresa_estado');
        $db->query('ALTER TABLE usuarios DROP FOREIGN KEY fk_usuarios_empresa');

        $this->forge->dropColumn('sla_politicas', 'id_empresa');
        $this->forge->dropColumn('tickets', 'id_empresa');
        $this->forge->dropColumn('usuarios', 'id_empresa');

        $this->forge->dropTable('empresas', true);
    }
}
