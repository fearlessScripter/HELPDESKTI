<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Períodos de espera de un ticket.
 *
 * Una espera es un subregistro de "En Proceso": no cambia el estado principal.
 * Al cerrarla se calculan sus minutos y, si la política del ticket pausa en
 * espera, se extiende su fecha de vencimiento de SLA.
 */
class TicketEsperaModel extends Model
{
    protected $table            = 'ticket_esperas';
    protected $primaryKey       = 'id_espera';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'id_ticket',
        'id_motivo',
        'detalle',
        'fecha_inicio',
        'fecha_fin',
        'minutos',
        'id_usuario_inicio',
        'id_usuario_fin',
        'aplicado_sla',
    ];

    /**
     * Espera abierta del ticket (solo puede haber una a la vez).
     */
    public function abiertaPorTicket(int $idTicket): ?array
    {
        return $this->select('ticket_esperas.*, motivos_espera.nombre AS motivo_nombre, motivos_espera.es_sistema')
            ->join('motivos_espera', 'motivos_espera.id_motivo = ticket_esperas.id_motivo', 'left')
            ->where('ticket_esperas.id_ticket', $idTicket)
            ->where('ticket_esperas.fecha_fin IS NULL', null, false)
            ->orderBy('ticket_esperas.id_espera', 'DESC')
            ->first();
    }

    /**
     * Historial de esperas con motivo y usuarios.
     *
     * @return list<array>
     */
    public function porTicket(int $idTicket): array
    {
        return $this->select('
                ticket_esperas.*,
                motivos_espera.nombre AS motivo_nombre,
                motivos_espera.es_sistema,
                ini.nombre_completo AS usuario_inicio,
                fin.nombre_completo AS usuario_fin
            ')
            ->join('motivos_espera', 'motivos_espera.id_motivo = ticket_esperas.id_motivo')
            ->join('usuarios ini', 'ini.id_usuario = ticket_esperas.id_usuario_inicio', 'left')
            ->join('usuarios fin', 'fin.id_usuario = ticket_esperas.id_usuario_fin', 'left')
            ->where('ticket_esperas.id_ticket', $idTicket)
            ->orderBy('ticket_esperas.fecha_inicio', 'ASC')
            ->orderBy('ticket_esperas.id_espera', 'ASC')
            ->findAll();
    }
}
