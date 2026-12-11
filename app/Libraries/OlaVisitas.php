<?php

namespace App\Libraries;

use App\Models\HistorialTicketModel;
use App\Models\TicketModel;
use App\Models\TicketNivelVisitaModel;
use Config\Enrutamiento;

/**
 * Gestiona las visitas OLA por nivel.
 *
 * Reglas:
 *  - El reloj comienza al entrar al nivel, aunque todavía no haya técnico.
 *  - Reasignar dentro del mismo nivel NO abre una visita nueva.
 *  - Escalar cierra la visita anterior y abre una nueva en el nivel destino.
 *  - El vencimiento efectivo es el mínimo entre el OLA teórico y el SLA global.
 *  - Los minutos OLA se leen condiciones registradas en el ticket al momento de su creación, no de la política actual.
 *  - Si la política no definió OLA para el nivel, la visita queda sin plazo y
 *    sin alertas hasta que el administrador lo configure para tickets nuevos.
 */
class OlaVisitas
{
    private TicketModel $tickets;
    private TicketNivelVisitaModel $visitas;
    private HistorialTicketModel $historial;
    private Enrutamiento $config;

    public function __construct(
        ?TicketModel $tickets = null,
        ?TicketNivelVisitaModel $visitas = null,
        ?HistorialTicketModel $historial = null
    ) {
        $this->tickets   = $tickets ?? new TicketModel();
        $this->visitas   = $visitas ?? new TicketNivelVisitaModel();
        $this->historial = $historial ?? new HistorialTicketModel();
        $this->config    = config(Enrutamiento::class);
    }

    /**
     * Abre una visita para el nivel indicado. Si ya existe una abierta en ese
     * mismo nivel, la devuelve sin reiniciar el reloj.
     *
     * @return array|null La visita abierta o null si no se pudo crear.
     */
    public function abrir(
        int $idTicket,
        int $nivel,
        ?int $idUsuario = null,
        ?string $fecha = null,
        ?string $motivo = null
    ): ?array {
        $nivel = max(1, min(3, $nivel));
        $ticket = $this->tickets->find($idTicket);
        if ($ticket === null) {
            return null;
        }

        $abierta = $this->abierta($idTicket);
        if ($abierta !== null && (int)$abierta['nivel'] === $nivel) {
            return $abierta;
        }
        if ($abierta !== null) {
            $this->cerrar(
                $idTicket,
                $idUsuario,
                "Cambio de nivel: se cierra la atención N{$abierta['nivel']}",
                $fecha
            );
        }

        $inicio = $fecha !== null && $fecha !== '' ? $fecha : date('Y-m-d H:i:s');
        $minutos = $this->minutosSnapshot($ticket, $nivel);
        $teorica = null;
        $efectiva = null;

        if ($minutos !== null) {
            $inicioTs = strtotime($inicio);
            if ($inicioTs !== false) {
                $teoricaTs = $inicioTs + ($minutos * 60);
                $efectivaTs = $teoricaTs;

                if (!empty($ticket['fecha_vencimiento_sla'])) {
                    $slaTs = strtotime((string)$ticket['fecha_vencimiento_sla']);
                    if ($slaTs !== false && $slaTs < $efectivaTs) {
                        $efectivaTs = $slaTs;
                    }
                }

                $teorica  = date('Y-m-d H:i:s', $teoricaTs);
                $efectiva = date('Y-m-d H:i:s', $efectivaTs);
            }
        }

        $aviso = isset($ticket['ola_aviso_porcentaje']) && $ticket['ola_aviso_porcentaje'] !== null
            ? (int)$ticket['ola_aviso_porcentaje']
            : (int)$this->config->olaAvisoPorcentaje;
        $aviso = max(1, min(99, $aviso));

        $idVisita = $this->visitas->insert([
            'id_ticket'                      => $idTicket,
            'nivel'                          => $nivel,
            'fecha_inicio'                   => $inicio,
            'fecha_fin'                      => null,
            'minutos_ola'                    => $minutos,
            'fecha_vencimiento_ola_teorica'  => $teorica,
            'fecha_vencimiento_ola'          => $efectiva,
            'aviso_porcentaje'               => $aviso,
            'cumplido'                       => null,
            'motivo_cierre'                  => null,
            'id_usuario_apertura'            => $idUsuario,
            'id_usuario_cierre'              => null,
        ], true);

        if ($idVisita === false || $idVisita === null) {
            return null;
        }

        if ($idUsuario !== null && $idUsuario > 0) {
            $detalle = "Ingreso a N{$nivel}. Se abre la atención por nivel N{$nivel}.";
            if ($motivo !== null && $motivo !== '') {
                $detalle .= " Motivo: {$motivo}.";
            }
            if ($minutos !== null) {
                $detalle .= ' OLA configurado: ' . $minutos . ' min.';
                if ($teorica !== null && $efectiva !== null && $efectiva !== $teorica) {
                    $detalle .= ' Vencimiento efectivo limitado por el SLA global: ' . $efectiva . '.';
                } else {
                    $detalle .= ' Vence: ' . $efectiva . '.';
                }
            } else {
                $detalle .= ' Sin OLA configurado en la política para este nivel (pendiente de definición).';
            }
            $this->historial->registrarAccion($idTicket, $idUsuario, 'Atención por nivel iniciada', $detalle);
        }

        return $this->visitas->find((int)$idVisita);
    }

    /**
     * Cierra la visita abierta del ticket (o una visita concreta).
     * Calcula el cumplimiento solo si la visita tiene un vencimiento OLA.
     *
     * @return array|null
     */
    public function cerrar(
        int $idTicket,
        ?int $idUsuario = null,
        string $motivo = 'Cierre de atención',
        ?string $fecha = null,
        ?int $idVisita = null
    ): ?array {
        $visita = $idVisita !== null
            ? $this->visitas->find($idVisita)
            : $this->visitas->abiertaPorTicket($idTicket);

        if ($visita === null || !empty($visita['fecha_fin'])) {
            return null;
        }

        $fin = $fecha !== null && $fecha !== '' ? $fecha : date('Y-m-d H:i:s');
        $cumplido = null;

        if (!empty($visita['fecha_vencimiento_ola'])) {
            $finTs = strtotime($fin);
            $venceTs = strtotime((string)$visita['fecha_vencimiento_ola']);
            if ($finTs !== false && $venceTs !== false) {
                $cumplido = $finTs <= $venceTs ? 1 : 0;
            }
        }

        $this->visitas->update((int)$visita['id_visita'], [
            'fecha_fin'         => $fin,
            'cumplido'          => $cumplido,
            'motivo_cierre'     => mb_substr($motivo, 0, 200),
            'id_usuario_cierre' => $idUsuario,
        ]);

        if ($idUsuario !== null && $idUsuario > 0) {
            $detalle = 'Se cierra la atención por nivel N' . (int)$visita['nivel'] . ". Motivo: {$motivo}.";
            if ($cumplido === null) {
                $detalle .= ' Sin objetivo OLA configurado para la atención.';
            } elseif ($cumplido === 1) {
                $detalle .= ' Cumplida dentro del plazo efectivo.';
            } else {
                $detalle .= ' Incumplida: cerró después del vencimiento OLA efectivo.';
            }
            $this->historial->registrarAccion($idTicket, $idUsuario, 'Atención por nivel cerrada', $detalle);
        }

        return $this->visitas->find((int)$visita['id_visita']);
    }

    /**
     * Devuelve la visita abierta del ticket, si existe.
     */
    public function abierta(int $idTicket): ?array
    {
        return $this->visitas->abiertaPorTicket($idTicket);
    }

    /**
     * Historial de visitas de un ticket.
     *
     * @return list<array>
     */
    public function porTicket(int $idTicket): array
    {
        return $this->visitas->porTicket($idTicket);
    }

    /**
     * Asegura que una asignación tenga una visita abierta. Es una red de
     * seguridad para datos antiguos o para una asignación que llegue sin visita.
     * En tickets N1 sin visitas previas se usa la fecha de creación, porque el
     * OLA comienza al entrar al nivel y no al asignar técnico.
     */
    public function asegurarAbierta(array $ticket, int $idUsuario, ?string $fecha = null): ?array
    {
        $idTicket = (int)$ticket['id_ticket'];
        $nivel = max(1, min(3, (int)($ticket['nivel_actual'] ?? 1)));
        $abierta = $this->abierta($idTicket);
        if ($abierta !== null && (int)$abierta['nivel'] === $nivel) {
            return $abierta;
        }
        if ($abierta !== null) {
            $this->cerrar(
                $idTicket,
                $idUsuario,
                'Ajuste de atención al nivel actual del ticket',
                $fecha
            );
        }

        $inicio = $fecha !== null && $fecha !== '' ? $fecha : date('Y-m-d H:i:s');

        $tieneVisitas = $this->visitas->where('id_ticket', $idTicket)->countAllResults() > 0;
        if (!$tieneVisitas && $nivel === 1 && !empty($ticket['fecha_creacion'])) {
            $inicio = (string)$ticket['fecha_creacion'];
        }

        return $this->abrir(
            $idTicket,
            $nivel,
            $idUsuario,
            $inicio,
            'Regularización de atención por nivel'
        );
    }

    /**
     * Minutos OLA del snapshot del ticket para el nivel indicado.
     * Null significa "pendiente de configuración".
     */
    public function minutosSnapshot(array $ticket, int $nivel): ?int
    {
        $campo = [
            1 => 'ola_minutos_n1',
            2 => 'ola_minutos_n2',
            3 => 'ola_minutos_n3',
        ][$nivel] ?? null;

        if ($campo === null || !array_key_exists($campo, $ticket) || $ticket[$campo] === null) {
            return null;
        }

        $minutos = (int)$ticket[$campo];
        return $minutos > 0 ? $minutos : null;
    }
}
