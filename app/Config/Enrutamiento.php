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
     * Porcentaje del tiempo total de SLA que corresponde a cada nivel.
     * El OLA de un registro de ticket_asignaciones vence en:
     *   fecha_inicio + (duración total del SLA × porcentaje / 100)
     * sin superar nunca la fecha de vencimiento del SLA.
     *
     * @var array<int, int>
     */
    public array $olaPorcentajeNivel = [
        1 => 40,
        2 => 35,
        3 => 25,
    ];

    /** Porcentaje del OLA a partir del cual se avisa "por vencer". */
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

    public function porcentajeOla(int $nivel): int
    {
        return $this->olaPorcentajeNivel[$nivel] ?? 0;
    }
}
