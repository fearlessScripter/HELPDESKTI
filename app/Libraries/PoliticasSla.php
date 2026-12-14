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
 *
 * El SLA es global para el ticket. El OLA es independiente por nivel y se
 * resuelve aquí junto con la política; NULL significa pendiente de definición.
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
     * Resuelve la política aplicable a un ticket.
     *
     * Orden multiempresa:
     *  1. Empresa + área.
     *  2. Empresa (general de la empresa).
     *  3. Respaldo general de la matriz (empresa NULL, área NULL).
     *  4. Catálogo heredado de prioridades.
     *
     * @return array{id_politica:?int, id_area:?int, id_empresa:?int, politica_nombre:string,
     *               minutos_respuesta:int, minutos_resolucion:int,
     *               ola_minutos_n1:?int, ola_minutos_n2:?int, ola_minutos_n3:?int,
     *               pausar_en_espera:bool, origen:string}
     */
    public function resolver(int $idEmpresa, int $idArea, int $idPrioridad, ?string $fecha = null): array
    {
        $fecha     = $fecha ?: date('Y-m-d H:i:s');
        $dia       = substr($fecha, 0, 10);
        $idEmpresa = $idEmpresa > 0 ? $idEmpresa : null;
        $idArea    = $idArea > 0 ? $idArea : null;

        $candidatas = [];
        if ($idEmpresa !== null) {
            if ($idArea !== null) {
                $candidatas[] = $this->politicas->vigenteParaAlcance($idEmpresa, $idArea, $dia);
            }
            $candidatas[] = $this->politicas->vigenteParaAlcance($idEmpresa, null, $dia);
        }
        $candidatas[] = $this->politicas->vigenteParaAlcance(null, null, $dia);

        foreach ($candidatas as $politica) {
            if ($politica === null) {
                continue;
            }

            $reglas = $this->reglas->porPolitica((int)$politica['id_politica']);
            $regla  = $reglas[$idPrioridad] ?? null;
            if ($regla === null) {
                continue;
            }

            return [
                'id_politica'        => (int)$politica['id_politica'],
                'id_area'            => $politica['id_area'] !== null ? (int)$politica['id_area'] : null,
                'id_empresa'         => $politica['id_empresa'] !== null ? (int)$politica['id_empresa'] : null,
                'politica_nombre'    => (string)$politica['nombre'],
                'minutos_respuesta'  => max(0, (int)$regla['minutos_respuesta']),
                'minutos_resolucion' => max(1, (int)$regla['minutos_resolucion']),
                'ola_minutos_n1'     => $this->minutosOla($regla['minutos_ola_n1'] ?? null),
                'ola_minutos_n2'     => $this->minutosOla($regla['minutos_ola_n2'] ?? null),
                'ola_minutos_n3'     => $this->minutosOla($regla['minutos_ola_n3'] ?? null),
                'pausar_en_espera'   => (int)($politica['pausar_en_espera'] ?? 0) === 1,
                'origen'             => 'politica',
            ];
        }

        // Respaldo: catálogo de prioridades.
        $prioridad = $this->prioridades->find($idPrioridad);
        $minutos   = max(1, (int)($prioridad['tiempo_sla_minutos'] ?? 7200));

        return [
            'id_politica'        => null,
            'id_area'            => null,
            'id_empresa'         => $idEmpresa,
            'politica_nombre'    => 'Catálogo de prioridades (heredado)',
            'minutos_respuesta'  => max(1, (int)round($minutos * 0.25)),
            'minutos_resolucion' => $minutos,
            'ola_minutos_n1'     => null,
            'ola_minutos_n2'     => null,
            'ola_minutos_n3'     => null,
            'pausar_en_espera'   => false,
            'origen'             => 'catalogo',
        ];
    }

    /**
     * Normaliza un OLA configurado. 0, null o valores inválidos = pendiente.
     */
    private function minutosOla($valor): ?int
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        $minutos = (int)$valor;
        return $minutos > 0 ? $minutos : null;
    }

    /**
     * La pausa operativa ya no detiene el SLA ni el OLA.
     *
     * Se conserva el método por compatibilidad con llamadas antiguas, pero
     * siempre devuelve false: la aprobación de pausa solo deja trazabilidad
     * operativa y no extiende ningún plazo.
     */
    public function pausaEnEspera(?int $idPolitica): bool
    {
        return false;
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
