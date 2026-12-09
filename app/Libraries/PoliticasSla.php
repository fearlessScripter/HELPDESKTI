<?php

namespace App\Libraries;

use App\Models\PrioridadModel;
use App\Models\SlaPoliticaModel;
use App\Models\SlaPoliticaReglaModel;

/**
 * Resuelve la política de SLA aplicable a un ticket.
 *
 * Orden de búsqueda:
 *  1. Política activa del área del ticket, vigente a la fecha de creación.
 *  2. Política general activa, vigente a esa fecha.
 *  3. Catálogo heredado de prioridades (compatibilidad con datos antiguos).
 *
 * El resultado se guarda como snapshot en el ticket, de modo que editar o
 * vencer una política solo afecta a los tickets nuevos de ese alcance.
 */
class PoliticasSla
{
    private SlaPoliticaModel $politicas;
    private SlaPoliticaReglaModel $reglas;
    private PrioridadModel $prioridades;

    public function __construct(
        ?SlaPoliticaModel $politicas = null,
        ?SlaPoliticaReglaModel $reglas = null,
        ?PrioridadModel $prioridades = null
    ) {
        $this->politicas   = $politicas ?? new SlaPoliticaModel();
        $this->reglas      = $reglas ?? new SlaPoliticaReglaModel();
        $this->prioridades = $prioridades ?? new PrioridadModel();
    }

    /**
     * @return array{id_politica:?int, id_area:?int, politica_nombre:string,
     *               minutos_respuesta:int, minutos_resolucion:int,
     *               pausar_en_espera:bool, origen:string}
     */
    public function resolver(int $idArea, int $idPrioridad, ?string $fecha = null): array
    {
        $fecha    = $fecha ?: date('Y-m-d H:i:s');
        $dia      = substr($fecha, 0, 10);
        $politica = $this->politicas->vigenteParaArea($idArea, $dia);

        if ($politica !== null) {
            $reglas = $this->reglas->porPolitica((int)$politica['id_politica']);
            $regla  = $reglas[$idPrioridad] ?? null;

            if ($regla !== null) {
                return [
                    'id_politica'        => (int)$politica['id_politica'],
                    'id_area'            => $politica['id_area'] !== null ? (int)$politica['id_area'] : null,
                    'politica_nombre'    => (string)$politica['nombre'],
                    'minutos_respuesta'  => max(0, (int)$regla['minutos_respuesta']),
                    'minutos_resolucion' => max(1, (int)$regla['minutos_resolucion']),
                    'pausar_en_espera'   => (int)$politica['pausar_en_espera'] === 1,
                    'origen'             => 'politica',
                ];
            }
        }

        // Respaldo: catálogo de prioridades (sin pausa por espera si no hay política).
        $prioridad = $this->prioridades->find($idPrioridad);
        $minutos   = max(1, (int)($prioridad['tiempo_sla_minutos'] ?? 7200));

        return [
            'id_politica'        => $politica !== null ? (int)$politica['id_politica'] : null,
            'id_area'            => $politica !== null && $politica['id_area'] !== null ? (int)$politica['id_area'] : null,
            'politica_nombre'    => $politica !== null ? (string)$politica['nombre'] : 'Catálogo de prioridades (heredado)',
            'minutos_respuesta'  => max(1, (int)round($minutos * 0.25)),
            'minutos_resolucion' => $minutos,
            'pausar_en_espera'   => $politica !== null && (int)$politica['pausar_en_espera'] === 1,
            'origen'             => 'catalogo',
        ];
    }

    /**
     * ¿La política del ticket pausa el SLA mientras está en espera?
     */
    public function pausaEnEspera(?int $idPolitica): bool
    {
        if (empty($idPolitica)) {
            return false;
        }

        // Se respeta la política con la que nació el ticket, aunque luego se
        // desactive: el ticket conserva su snapshot.
        $politica = $this->politicas->find($idPolitica);
        return $politica !== null && (int)$politica['pausar_en_espera'] === 1;
    }

    /**
     * Reglas de una política indexadas por prioridad (para la pantalla admin).
     *
     * @return array<int, array>
     */
    public function reglasDe(int $idPolitica): array
    {
        return $this->reglas->porPolitica($idPolitica);
    }
}
