<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Técnicos de demostración para probar el modelo de niveles N1-N3.
 *
 * Crea (sin duplicar) dos técnicos N1, uno N2 y uno N3. Todos usan la
 * contraseña de prueba "123456" (hash SHA-256, igual que InitialSeeder).
 *
 *   php spark db:seed TecnicosDemoSeeder
 *
 * el seeder es idempotente: si el correo ya existe, no lo vuelve a crear.
 */
class TecnicosDemoSeeder extends Seeder
{
    /** Contraseña de prueba de todos los usuarios de demostración. */
    private const PASSWORD = '123456';

    public function run()
    {
        $db = \Config\Database::connect();
        $now = date('Y-m-d H:i:s');
        $passwordHash = password_hash(self::PASSWORD, PASSWORD_DEFAULT);

        // El personal técnico pertenece a la empresa matriz HelpDesk TI.
        $matriz = $db->table('empresas')->where('nombre', 'HelpDesk TI')->get()->getRowArray();
        $idMatriz = $matriz !== null ? (int)$matriz['id_empresa'] : 1;

        // correo => [nombre, nivel, capacidad (null = la del nivel), área]
        $tecnicos = [
            'n1.paula@empresa.cl'    => ['Paula Rojas',    1, null, 1],
            'n1.diego@empresa.cl'    => ['Diego Soto',     1, null, 2],
            'n2.valentina@empresa.cl' => ['Valentina Cruz', 2, null, 2],
            'n3.marcelo@empresa.cl'  => ['Marcelo Vega',   3, null, 3],
        ];

        foreach ($tecnicos as $correo => [$nombre, $nivel, $capacidad, $area]) {
            $existe = $db->table('usuarios')->where('correo', $correo)->countAllResults();
            if ($existe > 0) {
                continue;
            }

            $db->table('usuarios')->insert([
                'id_rol'          => 2, // Técnico (el nivel NO es un rol)
                'id_empresa'      => $idMatriz,
                'id_area'         => $area,
                'nivel_soporte'   => $nivel,
                'capacidad_maxima' => $capacidad,
                'disponible'      => 1,
                'nombre_completo' => $nombre,
                'correo'          => $correo,
                'password_hash'   => $passwordHash,
                'estado'          => 'activo',
                'fecha_creacion'  => $now,
            ]);
        }
    }
}
