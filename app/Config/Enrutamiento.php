<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Reglas del modelo de soporte por niveles (N1-N3).
 *
 * Aquí viven los valores que el administrador puede ajustar sin tocar el código:
 * peso de cada prioridad para la carga, capacidad por nivel y porcentaje del SLA
 * que corresponde a cada nivel para el OLA.
 *
 * El nivel NO define la prioridad ni el SLA: son conceptos independientes.
 */
class Enrutamiento extends BaseConfig
{
    /**
     * Peso de cada prioridad en la carga ponderada del técnico.
     * Se usa para calcular la ocupación: suma de pesos de sus tickets En Proceso.
     *
     * @var array<int, int>
     */
    public array $pesosPrioridad = [
        4 => 4, // Urgente
        3 => 3, // Alta
        2 => 2, // Media
        1 => 1, // Baja
    ];

    /**
     * Capacidad por nivel, en unidades de carga ponderada.
     * Se usa cuando el técnico no tiene una capacidad propia definida.
     *
     * @var array<int, int>
     */
    public array $capacidadPorNivel = [
        1 => 20,
        2 => 12,
        3 => 8,
    ];

    /**
     * Porcentaje del OLA a partir del cual se avisa "por vencer".
     *
     * El OLA ya no se calcula con porcentajes del SLA: sus minutos se
     * configuran por política, prioridad y nivel en `sla_politica_reglas`.
     * Este valor solo define el umbral de aviso de cada visita.
     */
    public int $olaAvisoPorcentaje = 75;

    /** Si un ticket Urgente entra a N1, avisar de inmediato a los técnicos N2. */
    public bool $notificarUrgenteN2 = true;

    public function pesoPrioridad(?int $idPrioridad): int
    {
        return $this->pesosPrioridad[(int)$idPrioridad] ?? 1;
    }

    /**
     * Capacidad efectiva del técnico: la suya si está definida; si no, la del nivel.
     */
    public function capacidadTecnico(int $nivel, ?int $capacidad): int
    {
        if ($capacidad !== null && $capacidad > 0) {
            return $capacidad;
        }

        return $this->capacidadPorNivel[$nivel] ?? $this->capacidadPorNivel[1] ?? 20;
    }
}
