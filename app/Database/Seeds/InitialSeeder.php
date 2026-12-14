<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Datos iniciales para una instalación nueva.
 *
 * Es idempotente: usa IGNORE y comprobaciones para poder ejecutarse más de una
 * vez sin duplicar. Prepara el modelo multiempresa (Opción B):
 *
 *   - Empresas: HelpDesk TI (matriz), Cliente A y Cliente B.
 *   - Áreas propias por empresa.
 *   - Política SLA/OLA general y una por empresa.
 *   - Usuarios base y dos solicitantes de empresa cliente.
 *
 * Contraseña de todos los usuarios de prueba: 123456.
 */
class InitialSeeder extends Seeder
{
    public function run()
    {
        $db = \Config\Database::connect();

        // 1. Catálogo: roles
        $roles = [
            ['id_rol' => 1, 'nombre' => 'Administrador'],
            ['id_rol' => 2, 'nombre' => 'Técnico'],
            ['id_rol' => 3, 'nombre' => 'Solicitante'],
        ];
        $db->table('roles')->ignore(true)->insertBatch($roles);

        // 2. Catálogo: estados_ticket
        $estados = [
            ['id_estado' => 1, 'nombre' => 'Pendiente'],
            ['id_estado' => 2, 'nombre' => 'En Proceso'],
            ['id_estado' => 3, 'nombre' => 'Resuelto'],
            ['id_estado' => 4, 'nombre' => 'Cerrado'],
        ];
        $db->table('estados_ticket')->ignore(true)->insertBatch($estados);

        // 3. Catálogo: prioridades (el tiempo_sla_minutos es solo respaldo heredado;
        //    el SLA real sale de las políticas).
        $prioridades = [
            ['id_prioridad' => 1, 'nombre' => 'Baja',    'tiempo_sla_minutos' => 7200], // 120 h
            ['id_prioridad' => 2, 'nombre' => 'Media',   'tiempo_sla_minutos' => 4320], // 72 h
            ['id_prioridad' => 3, 'nombre' => 'Alta',    'tiempo_sla_minutos' => 2880], // 48 h
            ['id_prioridad' => 4, 'nombre' => 'Urgente', 'tiempo_sla_minutos' => 1440], // 24 h
        ];
        $db->table('prioridades')->ignore(true)->insertBatch($prioridades);

        // 4. Empresas (multiempresa). "HelpDesk TI" es la matriz; el personal
        //    técnico y administrativo pertenece a ella, no a un proveedor externo.
        $ahora = date('Y-m-d H:i:s');
        $empresas = [
            ['nombre' => 'HelpDesk TI', 'nombre_corto' => 'HDTI', 'estado' => 'activa', 'fecha_creacion' => $ahora, 'fecha_actualizacion' => $ahora],
            ['nombre' => 'Cliente A',   'nombre_corto' => 'CLIA', 'estado' => 'activa', 'fecha_creacion' => $ahora, 'fecha_actualizacion' => $ahora],
            ['nombre' => 'Cliente B',   'nombre_corto' => 'CLIB', 'estado' => 'activa', 'fecha_creacion' => $ahora, 'fecha_actualizacion' => $ahora],
        ];
        $db->table('empresas')->ignore(true)->insertBatch($empresas);

        $idMatriz = (int)$db->table('empresas')->where('nombre', 'HelpDesk TI')->get()->getRow()->id_empresa;
        $idCliA   = (int)$db->table('empresas')->where('nombre', 'Cliente A')->get()->getRow()->id_empresa;
        $idCliB   = (int)$db->table('empresas')->where('nombre', 'Cliente B')->get()->getRow()->id_empresa;

        // 5. Áreas por empresa.
        $areas = [
            ['id_area' => 1, 'id_empresa' => $idMatriz, 'nombre' => 'Soporte TI (Equipos y Hardware)',       'estado' => 'activo', 'puntuacion' => 1],
            ['id_area' => 2, 'id_empresa' => $idMatriz, 'nombre' => 'Redes y Conectividad (Internet/WiFi)', 'estado' => 'activo', 'puntuacion' => 2],
            ['id_area' => 3, 'id_empresa' => $idMatriz, 'nombre' => 'Sistemas ERP (Cuentas y Software)',    'estado' => 'activo', 'puntuacion' => 3],
            ['id_area' => 4, 'id_empresa' => $idCliA,   'nombre' => 'ERP A (Finanzas y RRHH)',              'estado' => 'activo', 'puntuacion' => 3],
            ['id_area' => 5, 'id_empresa' => $idCliA,   'nombre' => 'Red A (Conectividad y WiFi)',          'estado' => 'activo', 'puntuacion' => 2],
            ['id_area' => 6, 'id_empresa' => $idCliB,   'nombre' => 'ERP B (Ventas y Bodega)',              'estado' => 'activo', 'puntuacion' => 3],
            ['id_area' => 7, 'id_empresa' => $idCliB,   'nombre' => 'Correo B (Buzones corporativos)',      'estado' => 'activo', 'puntuacion' => 2],
        ];
        $db->table('areas_departamentos')->ignore(true)->insertBatch($areas);

        // 6. Políticas SLA/OLA. Resolución en horas por prioridad (id: 1 Baja, 2 Media, 3 Alta, 4 Urgente).
        $slaMatriz = [1 => 120, 2 => 72, 3 => 48, 4 => 24]; // 120/72/48/24 h
        $slaCliA   = [1 => 48,  2 => 24, 3 => 8,  4 => 4];  // 48/24/8/4 h
        $slaCliB   = [1 => 96,  2 => 48, 3 => 24, 4 => 12]; // 96/48/24/12 h

        $asegurarPolitica = function (string $nombre, ?int $idEmpresa, array $slaHoras, array $olaN1Horas = []) use ($db) {
            $builder = $db->table('sla_politicas')->where('activo', 1);
            if ($idEmpresa === null) {
                $builder->where('id_empresa IS NULL', null, false);
            } else {
                $builder->where('id_empresa', $idEmpresa);
            }
            $builder->where('id_area IS NULL', null, false);
            $politica = $builder->orderBy('id_politica', 'ASC')->get()->getRowArray();

            if ($politica === null) {
                $db->table('sla_politicas')->insert([
                    'nombre'           => $nombre,
                    'id_empresa'       => $idEmpresa,
                    'id_area'          => null,
                    'vigente_desde'    => '2000-01-01',
                    'vigente_hasta'    => null,
                    'activo'           => 1,
                    'pausar_en_espera' => 0,
                    'fecha_creacion'   => date('Y-m-d H:i:s'),
                ]);
                $id = (int)$db->insertID();
            } else {
                $id = (int)$politica['id_politica'];
            }

            foreach ($slaHoras as $idPrioridad => $horas) {
                $existe = $db->table('sla_politica_reglas')
                    ->where('id_politica', $id)
                    ->where('id_prioridad', $idPrioridad)
                    ->countAllResults();
                if ($existe > 0) {
                    continue;
                }

                $resolucion = $horas * 60;
                $n1 = isset($olaN1Horas[$idPrioridad]) ? ($olaN1Horas[$idPrioridad] * 60) : null;
                $db->table('sla_politica_reglas')->insert([
                    'id_politica'        => $id,
                    'id_prioridad'       => $idPrioridad,
                    'minutos_respuesta'  => max(1, (int)round($resolucion * 0.25)),
                    'minutos_resolucion' => $resolucion,
                    'minutos_ola_n1'     => $n1,
                    'minutos_ola_n2'     => null,
                    'minutos_ola_n3'     => null,
                ]);
            }

            return $id;
        };

        $idPoliticaMatriz = $asegurarPolitica('Contrato HelpDesk TI', $idMatriz, $slaMatriz);
        $asegurarPolitica('Respaldo general (matriz)', null, $slaMatriz);
        // OLA N1 de demo: Cliente A 2 h (120 min), Cliente B 6 h (360 min).
        $asegurarPolitica('Contrato Cliente A', $idCliA, $slaCliA, [1 => 2, 2 => 2, 3 => 2, 4 => 2]);
        $asegurarPolitica('Contrato Cliente B', $idCliB, $slaCliB, [1 => 6, 2 => 6, 3 => 6, 4 => 6]);

        // 7. Usuarios iniciales (password "123456").
        $passwordHash = password_hash('123456', PASSWORD_DEFAULT);

        $usuarios = [
            [
                'id_usuario'      => 1,
                'id_rol'          => 1, // Administrador
                'id_empresa'      => $idMatriz,
                'id_area'         => 1,
                'nombre_completo' => 'Carlos Muñoz',
                'correo'          => 'admin@empresa.cl',
                'password_hash'   => $passwordHash,
                'estado'          => 'activo',
                'fecha_creacion'  => $ahora,
            ],
            [
                'id_usuario'      => 2,
                'id_rol'          => 2, // Técnico
                'id_empresa'      => $idMatriz,
                'id_area'         => 1,
                'nombre_completo' => 'Luis Fuentes',
                'correo'          => 'tecnico@empresa.cl',
                'password_hash'   => $passwordHash,
                'estado'          => 'activo',
                'fecha_creacion'  => $ahora,
            ],
            [
                'id_usuario'      => 3,
                'id_rol'          => 3, // Solicitante
                'id_empresa'      => $idMatriz,
                'id_area'         => 3,
                'nombre_completo' => 'Ana Torres',
                'correo'          => 'usuario@empresa.cl',
                'password_hash'   => $passwordHash,
                'estado'          => 'activo',
                'fecha_creacion'  => $ahora,
            ],
            [
                'id_usuario'      => null,
                'id_rol'          => 3, // Solicitante Cliente A
                'id_empresa'      => $idCliA,
                'id_area'         => 4,
                'nombre_completo' => 'Rosa Martínez',
                'correo'          => 'clientea@empresa.cl',
                'password_hash'   => $passwordHash,
                'estado'          => 'activo',
                'fecha_creacion'  => $ahora,
            ],
            [
                'id_usuario'      => null,
                'id_rol'          => 3, // Solicitante Cliente B
                'id_empresa'      => $idCliB,
                'id_area'         => 6,
                'nombre_completo' => 'Jorge Salinas',
                'correo'          => 'clienteb@empresa.cl',
                'password_hash'   => $passwordHash,
                'estado'          => 'activo',
                'fecha_creacion'  => $ahora,
            ],
        ];
        $db->table('usuarios')->ignore(true)->insertBatch($usuarios);

        // 8. Tickets de ejemplo para probar todos los estados y la interfaz.
        $tickets = [
            [
                'id_ticket'             => 1,
                'codigo_ticket'         => 'TK-1001',
                'id_solicitante'        => 3, // Ana
                'id_tecnico_asignado'   => null,
                'id_empresa'            => $idMatriz,
                'id_area_afectada'      => 2, // Redes
                'nivel_impacto'         => 'medio',
                'nivel_urgencia'        => 'alta',
                'id_prioridad'          => 3, // Alta
                'id_sla_politica'       => $idPoliticaMatriz,
                'fecha_limite_respuesta' => date('Y-m-d H:i:s', strtotime('-150 minutes')),
                'id_estado'             => 1, // Pendiente
                'asunto'                => 'Sin conexión a internet en oficina 204',
                'descripcion'           => 'Desde esta mañana ningún equipo del departamento de contabilidad tiene acceso a internet por cable ni WiFi.',
                'solucion_aplicada'     => null,
                'fecha_creacion'        => date('Y-m-d H:i:s', strtotime('-3 hours')),
                'fecha_asignacion'      => null,
                'fecha_resolucion'      => null,
                'fecha_cierre'          => null,
                'fecha_vencimiento_sla' => date('Y-m-d H:i:s', strtotime('-1 hour')),
            ],
            [
                'id_ticket'             => 2,
                'codigo_ticket'         => 'TK-1002',
                'id_solicitante'        => 3, // Ana
                'id_tecnico_asignado'   => 2, // Luis Técnico
                'id_empresa'            => $idMatriz,
                'id_area_afectada'      => 1, // Soporte TI
                'nivel_impacto'         => 'bajo',
                'nivel_urgencia'        => 'media',
                'id_prioridad'          => 2, // Media
                'id_sla_politica'       => $idPoliticaMatriz,
                'fecha_limite_respuesta' => date('Y-m-d H:i:s', strtotime('-1 hour')),
                'id_estado'             => 2, // En Proceso
                'asunto'                => 'Monitor parpadea y no enciende correctamente',
                'descripcion'           => 'El monitor secundario se apaga cada 5 minutos y muestra líneas horizontales.',
                'solucion_aplicada'     => null,
                'fecha_creacion'        => date('Y-m-d H:i:s', strtotime('-2 hours')),
                'fecha_asignacion'      => date('Y-m-d H:i:s', strtotime('-1 hour')),
                'fecha_resolucion'      => null,
                'fecha_cierre'          => null,
                'fecha_vencimiento_sla' => date('Y-m-d H:i:s', strtotime('+2 hours')),
            ],
            [
                'id_ticket'             => 3,
                'codigo_ticket'         => 'TK-1003',
                'id_solicitante'        => 3, // Ana
                'id_tecnico_asignado'   => 2, // Luis Técnico
                'id_empresa'            => $idMatriz,
                'id_area_afectada'      => 3, // ERP
                'nivel_impacto'         => 'medio',
                'nivel_urgencia'        => 'baja',
                'id_prioridad'          => 1, // Baja
                'id_sla_politica'       => $idPoliticaMatriz,
                'fecha_limite_respuesta' => date('Y-m-d H:i:s', strtotime('-4 hours')),
                'id_estado'             => 3, // Resuelto (esperando validación del solicitante)
                'asunto'                => 'Restablecer contraseña ERP módulo compras',
                'descripcion'           => 'Olvidé mi clave de acceso al ERP tras regresar de vacaciones.',
                'solucion_aplicada'     => 'Se generó contraseña temporal y se activó el doble factor de autenticación en su cuenta.',
                'fecha_creacion'        => date('Y-m-d H:i:s', strtotime('-10 hours')),
                'fecha_asignacion'      => date('Y-m-d H:i:s', strtotime('-9 hours')),
                'fecha_resolucion'      => date('Y-m-d H:i:s', strtotime('-1 hour')),
                'fecha_cierre'          => null,
                'fecha_vencimiento_sla' => date('Y-m-d H:i:s', strtotime('+14 hours')),
            ],
        ];
        $db->table('tickets')->ignore(true)->insertBatch($tickets);

        // 8.b Ciclo de vida de los tickets de ejemplo (segmentos por estado).
        $segmentosEjemplo = [
            ['id_ticket' => 1, 'id_estado' => 1, 'fecha_inicio' => date('Y-m-d H:i:s', strtotime('-3 hours')), 'fecha_fin' => null],
            ['id_ticket' => 2, 'id_estado' => 1, 'fecha_inicio' => date('Y-m-d H:i:s', strtotime('-2 hours')), 'fecha_fin' => date('Y-m-d H:i:s', strtotime('-1 hour'))],
            ['id_ticket' => 2, 'id_estado' => 2, 'fecha_inicio' => date('Y-m-d H:i:s', strtotime('-1 hour')), 'fecha_fin' => null],
            ['id_ticket' => 3, 'id_estado' => 1, 'fecha_inicio' => date('Y-m-d H:i:s', strtotime('-10 hours')), 'fecha_fin' => date('Y-m-d H:i:s', strtotime('-9 hours'))],
            ['id_ticket' => 3, 'id_estado' => 2, 'fecha_inicio' => date('Y-m-d H:i:s', strtotime('-9 hours')), 'fecha_fin' => date('Y-m-d H:i:s', strtotime('-1 hour'))],
            ['id_ticket' => 3, 'id_estado' => 3, 'fecha_inicio' => date('Y-m-d H:i:s', strtotime('-1 hour')), 'fecha_fin' => null],
        ];
        $ticketsConHistorial = [];
        foreach ($segmentosEjemplo as $segmento) {
            $idTicketSegmento = (int)$segmento['id_ticket'];
            if (!array_key_exists($idTicketSegmento, $ticketsConHistorial)) {
                $ticketsConHistorial[$idTicketSegmento] = $db->table('ticket_estado_historial')
                    ->where('id_ticket', $idTicketSegmento)
                    ->countAllResults() > 0;
            }
            if ($ticketsConHistorial[$idTicketSegmento]) {
                continue;
            }
            $segmento['id_usuario_accion'] = null;
            $segmento['motivo']            = 'Datos de ejemplo';
            $db->table('ticket_estado_historial')->insert($segmento);
        }

        // 9. Historial de los tickets
        $historial = [
            [
                'id_ticket'          => 1,
                'id_usuario_accion'  => 3,
                'accion'             => 'Ticket Creado',
                'descripcion'        => 'Ticket registrado en estado Pendiente por el solicitante.',
                'fecha_registro'     => date('Y-m-d H:i:s', strtotime('-3 hours')),
            ],
            [
                'id_ticket'          => 2,
                'id_usuario_accion'  => 3,
                'accion'             => 'Ticket Creado',
                'descripcion'        => 'Ticket registrado en estado Pendiente por el solicitante.',
                'fecha_registro'     => date('Y-m-d H:i:s', strtotime('-2 hours')),
            ],
            [
                'id_ticket'          => 2,
                'id_usuario_accion'  => 1,
                'accion'             => 'Ticket Asignado',
                'descripcion'        => 'Asignado al técnico Luis Técnico por el administrador.',
                'fecha_registro'     => date('Y-m-d H:i:s', strtotime('-1 hour')),
            ],
            [
                'id_ticket'          => 3,
                'id_usuario_accion'  => 2,
                'accion'             => 'Solución Aplicada',
                'descripcion'        => 'El técnico marcó el ticket como Resuelto. Solución: Se generó contraseña temporal.',
                'fecha_registro'     => date('Y-m-d H:i:s', strtotime('-1 hour')),
            ],
        ];
        $db->table('historial_tickets')->ignore(true)->insertBatch($historial);

        // 10. Artículos iniciales de base de conocimientos
        $baseConocimientos = [
            [
                'codigo_solucion'      => 'SOL-101',
                'titulo'               => 'Pantalla negra o sin señal en estación de trabajo',
                'contenido'            => "1. Verificar la conexión del cable de video (HDMI/DisplayPort).\n2. Probar desconectando la fuente de poder por 30 segundos.\n3. Reasentar las tarjetas de memoria RAM si persiste.",
                'id_autor'             => 2, // Luis Técnico
                'id_ticket_referencia' => null,
                'fecha_creacion'       => date('Y-m-d H:i:s', strtotime('-2 days')),
                'fecha_actualizacion'  => date('Y-m-d H:i:s', strtotime('-2 days')),
            ],
            [
                'codigo_solucion'      => 'SOL-102',
                'titulo'               => 'Reinicio y actualización de credenciales ERP',
                'contenido'            => "1. Ingresar a la consola de administración del ERP.\n2. Buscar el usuario afectado y seleccionar 'Reset Password'.\n3. Notificar la contraseña provisoria válida por 24 horas.",
                'id_autor'             => 1, // Carlos Admin
                'id_ticket_referencia' => 3,
                'fecha_creacion'       => date('Y-m-d H:i:s', strtotime('-1 day')),
                'fecha_actualizacion'  => date('Y-m-d H:i:s', strtotime('-1 day')),
            ],
        ];
        $db->table('base_conocimientos')->ignore(true)->insertBatch($baseConocimientos);

        // 11. Notificaciones iniciales
        $notificaciones = [
            [
                'id_usuario'           => 1, // Admin
                'id_ticket_referencia' => 1,
                'tipo_alerta'          => 'alerta',
                'mensaje'              => 'Nuevo ticket en cola pendiente: #TK-1001',
                'leida'                => 0,
                'fecha_creacion'       => date('Y-m-d H:i:s', strtotime('-3 hours')),
            ],
            [
                'id_usuario'           => 2, // Técnico
                'id_ticket_referencia' => 2,
                'tipo_alerta'          => 'asignacion',
                'mensaje'              => 'Se te ha asignado el ticket #TK-1002',
                'leida'                => 0,
                'fecha_creacion'       => date('Y-m-d H:i:s', strtotime('-1 hour')),
            ],
            [
                'id_usuario'           => 3, // Solicitante
                'id_ticket_referencia' => 3,
                'tipo_alerta'          => 'resolucion',
                'mensaje'              => 'Tu ticket #TK-1003 ha sido resuelto. Por favor valida la solución.',
                'leida'                => 0,
                'fecha_creacion'       => date('Y-m-d H:i:s', strtotime('-1 hour')),
            ],
        ];
        $db->table('notificaciones')->ignore(true)->insertBatch($notificaciones);
    }
}
