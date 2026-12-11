<?php

namespace App\Libraries;

use Config\Enrutamiento;
use Config\Notificaciones;

/**
 * Revisa el OLA de cada visita de nivel.
 *
 * Una visita nace al entrar al nivel y conserva su propio vencimiento efectivo,
 * que ya fue calculado como mínimo entre el OLA configurado y el SLA global.
 * Reasignar un técnico dentro del mismo nivel no crea otra visita.
 *
 * Alertas separadas:
 *  - "por_vencer": se consumió el porcentaje de aviso de la visita (75 % por defecto).
 *  - "vencido":    se superó el vencimiento OLA efectivo.
 *
 * El vencimiento NO cambia el estado, no reasigna y no escala automáticamente.
 * Solo registra el incumplimiento y notifica al nivel responsable y a los
 * administradores. Nunca al solicitante.
 */
class RevisorOla
{
    private Enrutamiento $config;
    private Notificaciones $configNotificaciones;
    private Notificador $notificador;

    public function __construct(?Notificador $notificador = null)
    {
        $this->config               = config(Enrutamiento::class);
        $this->configNotificaciones = config(Notificaciones::class);
        $this->notificador          = $notificador ?? new Notificador($this->configNotificaciones);
        helper(['sla', 'formato']);
    }

    /**
     * @return array{por_vencer: int, vencido: int}
     */
    public function revisar(): array
    {
        $db       = \Config\Database::connect();
        $ahora    = time();
        $ahoraSql = date('Y-m-d H:i:s', $ahora);
        $enviadas = ['por_vencer' => 0, 'vencido' => 0];

        // Visitas abiertas de tickets aún no resueltos, con OLA configurado.
        $filas = $db->table('ticket_nivel_visitas v')
            ->select('
                v.id_visita, v.id_ticket, v.nivel, v.fecha_inicio,
                v.fecha_vencimiento_ola_teorica, v.fecha_vencimiento_ola,
                v.aviso_porcentaje, t.codigo_ticket, t.asunto,
                t.id_tecnico_asignado, t.ola_aviso_porcentaje,
                a.id_tecnico
            ')
            ->join('tickets t', 't.id_ticket = v.id_ticket')
            ->join(
                'ticket_asignaciones a',
                "a.id_visita = v.id_visita AND a.fecha_fin IS NULL",
                'left'
            )
            ->where('v.fecha_fin IS NULL', null, false)
            ->where('v.fecha_vencimiento_ola IS NOT NULL', null, false)
            ->whereIn('t.id_estado', [1, 2])
            ->where('t.fecha_resolucion IS NULL')
            ->get()->getResultArray();

        if ($filas === []) {
            return $enviadas;
        }

        $admins = $this->notificador->idsAdministradores();

        foreach ($filas as $f) {
            if (empty($f['fecha_inicio']) || empty($f['fecha_vencimiento_ola'])) {
                continue;
            }

            $inicio = strtotime((string)$f['fecha_inicio']);
            $finOla = strtotime((string)$f['fecha_vencimiento_ola']);
            if ($inicio === false || $finOla === false) {
                continue;
            }

            $aviso = $f['aviso_porcentaje'] !== null
                ? (int)$f['aviso_porcentaje']
                : (int)($f['ola_aviso_porcentaje'] ?? $this->config->olaAvisoPorcentaje);
            $aviso = max(1, min(99, $aviso));

            $vencido = $ahora >= $finOla;
            $avisoTs = $inicio + (int)round(($finOla - $inicio) * $aviso / 100);

            if ($vencido) {
                $tipo = 'vencido';
            } elseif ($ahora >= $avisoTs) {
                $tipo = 'por_vencer';
            } else {
                continue;
            }

            // Registrar primero: el único (id_visita, tipo) evita duplicados.
            $db->table('alertas_ola')->ignore(true)->insert([
                'id_asignacion' => null,
                'id_visita'     => (int)$f['id_visita'],
                'tipo'          => $tipo,
                'fecha_envio'   => $ahoraSql,
            ]);
            if ($db->affectedRows() !== 1) {
                continue;
            }

            if ($vencido) {
                // Deja constancia del incumplimiento; la visita sigue abierta
                // hasta que el ticket se resuelva o escale.
                $db->table('ticket_nivel_visitas')
                    ->where('id_visita', (int)$f['id_visita'])
                    ->where('cumplido IS NULL', null, false)
                    ->update(['cumplido' => 0]);
            }

            $destinatarios = $admins;
            $idTecnico = (int)($f['id_tecnico'] ?? $f['id_tecnico_asignado'] ?? 0);
            if ($idTecnico > 0) {
                $destinatarios[] = $idTecnico;
            }

            $nivel = 'N' . (int)$f['nivel'];
            if ($vencido) {
                $mensaje = "OLA vencido en la atención {$nivel}: el ticket #{$f['codigo_ticket']} superó el plazo efectivo de su nivel el "
                    . fecha_hora((string)$f['fecha_vencimiento_ola']) . '. El ticket continúa su curso. Asunto: ' . $f['asunto'];
                $tipoNotificacion = 'urgente';
            } else {
                $restante = max(0, (int)round(($finOla - $ahora) / 60));
                $mensaje = "OLA por vencer en la atención {$nivel}: el ticket #{$f['codigo_ticket']} vence su plazo de nivel en "
                    . formato_minutos($restante) . '. Asunto: ' . $f['asunto'];
                $tipoNotificacion = 'alerta';
            }

            $this->notificador->enviarAVarios(
                $destinatarios,
                mb_strimwidth($mensaje, 0, 255, '…'),
                $tipoNotificacion,
                (int)$f['id_ticket']
            );
            $enviadas[$tipo]++;
        }

        return $enviadas;
    }
}
