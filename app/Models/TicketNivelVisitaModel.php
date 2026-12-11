<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Visitas OLA por nivel de soporte.
 *
 * Una visita nace cuando el ticket ingresa a un nivel y termina cuando se
 * escala a otro nivel o cuando el ticket se resuelve. Las reasignaciones entre
 * técnicos del mismo nivel no crean una visita nueva ni reinician su reloj.
 */
class TicketNivelVisitaModel extends Model
{
    protected $table            = 'ticket_nivel_visitas';
    protected $primaryKey       = 'id_visita';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'id_ticket',
        'nivel',
        'fecha_inicio',
        'fecha_fin',
        'minutos_ola',
        'fecha_vencimiento_ola_teorica',
        'fecha_vencimiento_ola',
        'aviso_porcentaje',
        'cumplido',
        'motivo_cierre',
        'id_usuario_apertura',
        'id_usuario_cierre',
    ];

    /**
     * Visita abierta del ticket (solo puede haber una a la vez).
     */
    public function abiertaPorTicket(int $idTicket): ?array
    {
        return $this->where('id_ticket', $idTicket)
            ->where('fecha_fin IS NULL', null, false)
            ->orderBy('id_visita', 'DESC')
            ->first();
    }

    /**
     * Historial de visitas con los usuarios de apertura y cierre.
     *
     * @return list<array>
     */
    public function porTicket(int $idTicket): array
    {
        return $this->select('
                ticket_nivel_visitas.*,
                apertura.nombre_completo AS usuario_apertura,
                cierre.nombre_completo AS usuario_cierre
            ')
            ->join('usuarios apertura', 'apertura.id_usuario = ticket_nivel_visitas.id_usuario_apertura', 'left')
            ->join('usuarios cierre', 'cierre.id_usuario = ticket_nivel_visitas.id_usuario_cierre', 'left')
            ->where('ticket_nivel_visitas.id_ticket', $idTicket)
            ->orderBy('ticket_nivel_visitas.fecha_inicio', 'ASC')
            ->orderBy('ticket_nivel_visitas.id_visita', 'ASC')
            ->findAll();
    }

    /**
     * Visitas de varios tickets, agrupadas por id_ticket (para reportes).
     *
     * @param list<int> $idsTicket
     * @return array<int, list<array>>
     */
    public function porTickets(array $idsTicket): array
    {
        $idsTicket = array_values(array_unique(array_map('intval', $idsTicket)));
        if ($idsTicket === []) {
            return [];
        }

        $filas = $this->whereIn('id_ticket', $idsTicket)
            ->orderBy('id_ticket', 'ASC')
            ->orderBy('fecha_inicio', 'ASC')
            ->orderBy('id_visita', 'ASC')
            ->findAll();

        $agrupadas = [];
        foreach ($filas as $fila) {
            $agrupadas[(int)$fila['id_ticket']][] = $fila;
        }

        return $agrupadas;
    }
}
