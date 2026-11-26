<?php

namespace App\Libraries;

use Config\Enrutamiento;
use Config\Notificaciones;

/**
 * Revisa el OLA (acuerdo operativo interno) de cada registro de asignación.
 *
 * Cada paso de un ticket por un nivel tiene su propio plazo:
 *   vencimiento OLA = fecha_inicio + (SLA total × % del nivel / 100),
 * sin superar nunca la fecha de vencimiento del SLA del ticket.
 *
 * A diferencia del OLA histórico del reporte (25 % desde la creación hasta la
 * primera asignación), este OLA se mide por asignación y por nivel (40/35/25 %).
 *
 * Alertas:
 *  - "por_vencer": se consumió el % de aviso configurado del plazo del nivel.
 *  - "vencido":    se superó el plazo del nivel sin cerrar la asignación.
 *
 * Destinatarios: técnico del registro + administradores. Nunca el solicitante.
 * Cada alerta se registra en `alertas_ola` (único asignación+tipo) ANTES de
 * notificar, por lo que se envía una sola vez aunque la revisión corra en paralelo.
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
        $aviso    = max(1, min(99, $this->config->olaAvisoPorcentaje));
        $enviadas = ['por_vencer' => 0, 'vencido' => 0];

        // Asignaciones abiertas de tickets aún no resueltos.
        $filas = $db->table('ticket_asignaciones a')
            ->select('a.id_asignacion, a.id_ticket, a.id_tecnico, a.nivel, a.fecha_inicio,
                      t.codigo_ticket, t.asunto, t.fecha_vencimiento_sla,
                      p.tiempo_sla_minutos')
            ->join('tickets t', 't.id_ticket = a.id_ticket')
            ->join('prioridades p', 'p.id_prioridad = t.id_prioridad', 'left')
            ->where('a.fecha_fin IS NULL', null, false)
            ->whereIn('t.id_estado', [1, 2])
            ->where('t.fecha_resolucion IS NULL')
            ->get()->getResultArray();

        if ($filas === []) {
            return $enviadas;
        }

        $admins = $this->notificador->idsAdministradores();

        foreach ($filas as $f) {
            $slaMin = (int)($f['tiempo_sla_minutos'] ?? 0);
            $pct    = (int)$this->config->porcentajeOla((int)$f['nivel']);
            if ($slaMin <= 0 || $pct <= 0 || empty($f['fecha_inicio'])) {
                continue;
            }

            $inicio = strtotime($f['fecha_inicio']);
            if ($inicio === false) {
                continue;
            }

            // Plazo del nivel, con tope en el vencimiento del SLA del ticket.
            $duracionOla = (int)round($slaMin * 60 * $pct / 100);
            $finOla      = $inicio + $duracionOla;
            if (!empty($f['fecha_vencimiento_sla'])) {
                $finSla = strtotime($f['fecha_vencimiento_sla']);
                if ($finSla !== false && $finSla < $finOla) {
                    $finOla = $finSla;
                }
            }

            $vencido = $ahora >= $finOla;
            $avisoTs = $inicio + (int)round(($finOla - $inicio) * $aviso / 100);

            if ($vencido) {
                $tipo = 'vencido';
            } elseif ($ahora >= $avisoTs) {
                $tipo = 'por_vencer';
            } else {
                continue;
            }

            // Registrar primero: si ya existía (otra revisión se adelantó), no se repite.
            $db->table('alertas_ola')->ignore(true)->insert([
                'id_asignacion' => (int)$f['id_asignacion'],
                'tipo'          => $tipo,
                'fecha_envio'   => $ahoraSql,
            ]);
            if ($db->affectedRows() !== 1) {
                continue;
            }

            $destinatarios = $admins;
            if (!empty($f['id_tecnico'])) {
                $destinatarios[] = (int)$f['id_tecnico'];
            }

            $nivel = 'N' . (int)$f['nivel'];
            if ($vencido) {
                $mensaje = "OLA vencido en {$nivel}: el ticket #{$f['codigo_ticket']} superó el plazo de su nivel el "
                    . fecha_hora(date('Y-m-d H:i:s', $finOla)) . ". Asunto: {$f['asunto']}";
                $tipoNotificacion = 'urgente';
            } else {
                $restante = intdiv($finOla - $ahora, 60);
                $mensaje = "OLA por vencer en {$nivel}: el ticket #{$f['codigo_ticket']} vence su plazo de nivel en "
                    . formato_minutos($restante) . ". Asunto: {$f['asunto']}";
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
