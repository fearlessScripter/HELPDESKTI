<?php

namespace App\Models;

use CodeIgniter\Database\BaseBuilder;

/**
 * Consultas agregadas para el módulo de Reportes.
 *
 * Todas respetan los mismos filtros: rango de fecha de creación, área, técnico y prioridad.
 *
 * Definiciones:
 *  - SLA cumplido: el técnico registró la solución antes de fecha_vencimiento_sla.
 *    Un ticket sin solución y con el plazo vencido cuenta como incumplido.
 *  - OLA (acuerdo operativo interno): el administrador debe asignar el ticket dentro del
 *    OLA_PORCENTAJE % del tiempo de SLA de su prioridad (Urgente 24 h -> 6 h, Alta 2 días -> 12 h,
 *    Media 3 días -> 18 h, Baja 5 días -> 30 h).
 *  - Escalados: tickets que subieron de nivel al menos una vez (ticket_asignaciones.tipo = 'escalamiento').
 *  - OLA por nivel: cada registro de asignación tiene su propio plazo (40/35/25 % del SLA
 *    según el nivel), con tope en el vencimiento del SLA del ticket.
 */
class ReporteModel
{
    public const OLA_PORCENTAJE = 25;

    protected $db;
    protected string $ahora;

    public function __construct()
    {
        $this->db    = \Config\Database::connect();
        $this->ahora = date('Y-m-d H:i:s'); // hora de PHP (America/Santiago), no la del servidor MySQL
    }

    /**
     * Aplica los filtros del reporte a una consulta sobre `tickets t`.
     */
    public function aplicarFiltros(BaseBuilder $b, array $f): BaseBuilder
    {
        if (!empty($f['desde'])) {
            $b->where('t.fecha_creacion >=', $f['desde'] . ' 00:00:00');
        }
        if (!empty($f['hasta'])) {
            $b->where('t.fecha_creacion <=', $f['hasta'] . ' 23:59:59');
        }
        if (!empty($f['id_area'])) {
            $b->where('t.id_area_afectada', $f['id_area']);
        }
        if (!empty($f['id_tecnico'])) {
            $b->where('t.id_tecnico_asignado', $f['id_tecnico']);
        }
        if (!empty($f['id_prioridad'])) {
            $b->where('t.id_prioridad', $f['id_prioridad']);
        }
        return $b;
    }

    /** Minutos de OLA de la prioridad del ticket (expresión SQL). */
    private function sqlMinutosOla(string $tablaPrioridades = 'p'): string
    {
        return "({$tablaPrioridades}.tiempo_sla_minutos * " . self::OLA_PORCENTAJE . ' / 100)';
    }

    /**
     * Indicadores principales del período.
     */
    public function resumen(array $f): array
    {
        $ahora = $this->db->escape($this->ahora);
        $ola   = $this->sqlMinutosOla();

        $b = $this->db->table('tickets t')
            ->join('prioridades p', 'p.id_prioridad = t.id_prioridad', 'left')
            ->select("
                COUNT(*) AS total,
                SUM(t.id_estado = 1) AS pendientes,
                SUM(t.id_estado = 2) AS en_proceso,
                SUM(t.id_estado = 3) AS resueltos,
                SUM(t.id_estado = 4) AS cerrados,
                AVG(TIMESTAMPDIFF(MINUTE, t.fecha_creacion, t.fecha_asignacion)) AS min_asignacion,
                AVG(TIMESTAMPDIFF(MINUTE, t.fecha_creacion, t.fecha_resolucion)) AS min_resolucion,
                SUM(t.fecha_resolucion IS NOT NULL AND t.fecha_resolucion <= t.fecha_vencimiento_sla) AS sla_cumplidos,
                SUM(t.fecha_resolucion IS NOT NULL AND t.fecha_resolucion > t.fecha_vencimiento_sla) AS sla_resueltos_tarde,
                SUM(t.fecha_resolucion IS NULL AND t.fecha_vencimiento_sla < {$ahora}) AS sla_vencidos_abiertos,
                SUM(t.fecha_asignacion IS NOT NULL AND TIMESTAMPDIFF(MINUTE, t.fecha_creacion, t.fecha_asignacion) <= {$ola}) AS ola_cumplidos,
                SUM(t.fecha_asignacion IS NOT NULL) AS asignados,
                SUM(t.fecha_asignacion IS NULL AND TIMESTAMPDIFF(MINUTE, t.fecha_creacion, {$ahora}) > {$ola}) AS ola_sin_asignar_vencidos
            ", false);

        $r = $this->aplicarFiltros($b, $f)->get()->getRowArray() ?? [];
        $r = array_map(static fn ($v) => $v === null ? null : (float)$v, $r);

        $evaluadosSla = ($r['sla_cumplidos'] ?? 0) + ($r['sla_resueltos_tarde'] ?? 0) + ($r['sla_vencidos_abiertos'] ?? 0);
        $olaEvaluados = ($r['asignados'] ?? 0) + ($r['ola_sin_asignar_vencidos'] ?? 0);
        $total        = (int)($r['total'] ?? 0);

        return [
            'total'              => $total,
            'pendientes'         => (int)$r['pendientes'],
            'en_proceso'         => (int)$r['en_proceso'],
            'resueltos'          => (int)$r['resueltos'],
            'cerrados'           => (int)$r['cerrados'],
            'tasa_resolucion'    => $total ? round((($r['resueltos'] + $r['cerrados']) / $total) * 100) : null,
            'min_asignacion'     => $r['min_asignacion'] !== null ? (int)round($r['min_asignacion']) : null,
            'min_resolucion'     => $r['min_resolucion'] !== null ? (int)round($r['min_resolucion']) : null,
            'sla_evaluados'      => (int)$evaluadosSla,
            'sla_cumplimiento'   => $evaluadosSla ? round(($r['sla_cumplidos'] / $evaluadosSla) * 100) : null,
            'sla_incumplidos'    => (int)(($r['sla_resueltos_tarde'] ?? 0) + ($r['sla_vencidos_abiertos'] ?? 0)),
            // OLA: evaluados = ya asignados + los que siguen sin asignar pasado su plazo (igual criterio que la auditoría)
            'ola_cumplimiento'   => $olaEvaluados ? round(($r['ola_cumplidos'] / $olaEvaluados) * 100) : null,
            'ola_evaluados'      => (int)$olaEvaluados,
            'ola_incumplidos'    => (int)($olaEvaluados - ($r['ola_cumplidos'] ?? 0)),
            'asignados'          => (int)$r['asignados'],
            'escalados'          => $this->escalados($f),
        ];
    }

    /**
     * Cantidad de tickets creados en un rango (para comparar con el período anterior).
     */
    public function contarCreados(array $f): int
    {
        return (int)$this->aplicarFiltros($this->db->table('tickets t'), $f)->countAllResults();
    }

    /**
     * Tickets escalados al menos una vez (subieron de nivel).
     */
    public function escalados(array $f): int
    {
        $b = $this->db->table('tickets t')
            ->select('COUNT(DISTINCT t.id_ticket) AS n', false)
            ->join('ticket_asignaciones a', "a.id_ticket = t.id_ticket AND a.tipo = 'escalamiento'");

        return (int)($this->aplicarFiltros($b, $f)->get()->getRow()->n ?? 0);
    }

    /**
     * Distribución de tickets por nivel actual (N1-N3).
     *
     * @return list<array{nivel:int, total:int, resueltos:int, abiertos:int}>
     */
    public function porNivel(array $f): array
    {
        $b = $this->db->table('tickets t')
            ->select('t.nivel_actual AS nivel, COUNT(*) AS total,
                      SUM(t.id_estado IN (3, 4)) AS resueltos,
                      SUM(t.id_estado IN (1, 2)) AS abiertos', false)
            ->groupBy('t.nivel_actual');

        $conteos = [];
        foreach ($this->aplicarFiltros($b, $f)->get()->getResultArray() as $fila) {
            $conteos[(int)$fila['nivel']] = $fila;
        }

        $filas = [];
        foreach ([1, 2, 3] as $n) {
            $d = $conteos[$n] ?? null;
            $filas[] = [
                'nivel'     => $n,
                'total'     => (int)($d['total'] ?? 0),
                'resueltos' => (int)($d['resueltos'] ?? 0),
                'abiertos'  => (int)($d['abiertos'] ?? 0),
            ];
        }

        return $filas;
    }

    /**
     * Cumplimiento del OLA por nivel, medido en cada registro de asignación.
     *
     * Se evalúan las asignaciones cerradas y las abiertas cuyo plazo ya venció.
     *
     * @return list<array{nivel:int, evaluados:int, cumplidos:int, porcentaje:?int, porcentaje_ola:int}>
     */
    public function olaPorNivel(array $f): array
    {
        $config = config(\Config\Enrutamiento::class);
        $ahora  = time();

        $b = $this->db->table('ticket_asignaciones a')
            ->select('a.nivel, a.fecha_inicio, a.fecha_fin, t.fecha_vencimiento_sla,
                      p.tiempo_sla_minutos, t.id_area_afectada, t.id_prioridad, t.fecha_creacion')
            ->join('tickets t', 't.id_ticket = a.id_ticket')
            ->join('prioridades p', 'p.id_prioridad = t.id_prioridad', 'left');

        if (!empty($f['desde'])) {
            $b->where('t.fecha_creacion >=', $f['desde'] . ' 00:00:00');
        }
        if (!empty($f['hasta'])) {
            $b->where('t.fecha_creacion <=', $f['hasta'] . ' 23:59:59');
        }
        if (!empty($f['id_area'])) {
            $b->where('t.id_area_afectada', $f['id_area']);
        }
        if (!empty($f['id_tecnico'])) {
            $b->where('a.id_tecnico', $f['id_tecnico']);
        }
        if (!empty($f['id_prioridad'])) {
            $b->where('t.id_prioridad', $f['id_prioridad']);
        }

        $acumulado = [];
        foreach ($b->get()->getResultArray() as $fila) {
            $nivel = (int)$fila['nivel'];
            $pct   = (int)$config->porcentajeOla($nivel);
            $sla   = (int)($fila['tiempo_sla_minutos'] ?? 0);
            if ($pct <= 0 || $sla <= 0 || empty($fila['fecha_inicio'])) {
                continue;
            }

            $inicio = strtotime($fila['fecha_inicio']);
            if ($inicio === false) {
                continue;
            }

            $limite = $inicio + (int)round($sla * 60 * $pct / 100);
            if (!empty($fila['fecha_vencimiento_sla'])) {
                $finSla = strtotime($fila['fecha_vencimiento_sla']);
                if ($finSla !== false && $finSla < $limite) {
                    $limite = $finSla;
                }
            }

            if (!empty($fila['fecha_fin'])) {
                $fin        = strtotime($fila['fecha_fin']);
                $evaluado   = true;
                $cumplido   = $fin !== false && $fin <= $limite;
            } elseif ($ahora > $limite) {
                $evaluado   = true;
                $cumplido   = false;
            } else {
                continue; // asignación vigente y aún dentro de plazo
            }

            if (!$evaluado) {
                continue;
            }

            $acumulado[$nivel]['evaluados'] = ($acumulado[$nivel]['evaluados'] ?? 0) + 1;
            $acumulado[$nivel]['cumplidos'] = ($acumulado[$nivel]['cumplidos'] ?? 0) + ($cumplido ? 1 : 0);
        }

        $filas = [];
        foreach ([1, 2, 3] as $n) {
            $ev = (int)($acumulado[$n]['evaluados'] ?? 0);
            $cu = (int)($acumulado[$n]['cumplidos'] ?? 0);
            $filas[] = [
                'nivel'          => $n,
                'evaluados'      => $ev,
                'cumplidos'      => $cu,
                'porcentaje'     => $ev ? (int)round($cu / $ev * 100) : null,
                'porcentaje_ola' => (int)$config->porcentajeOla($n),
            ];
        }

        return $filas;
    }

    /**
     * Ocupación actual de los técnicos activos (carga ponderada / capacidad).
     *
     * @return list<array>
     */
    public function ocupacionTecnicos(): array
    {
        $config = config(\Config\Enrutamiento::class);

        $cargas = [];
        $filas  = $this->db->table('tickets')
            ->select('id_tecnico_asignado, id_prioridad')
            ->where('id_estado', 2) // En Proceso
            ->where('id_tecnico_asignado IS NOT NULL', null, false)
            ->get()->getResultArray();
        foreach ($filas as $fila) {
            $id = (int)$fila['id_tecnico_asignado'];
            $cargas[$id] = ($cargas[$id] ?? 0) + $config->pesoPrioridad((int)$fila['id_prioridad']);
        }

        $tecnicos = $this->db->table('usuarios')
            ->select('id_usuario, nombre_completo, nivel_soporte, capacidad_maxima, disponible')
            ->where('id_rol', 2)
            ->where('estado', 'activo')
            ->orderBy('nivel_soporte', 'ASC')
            ->orderBy('nombre_completo', 'ASC')
            ->get()->getResultArray();

        $resultado = [];
        foreach ($tecnicos as $tec) {
            $nivel     = (int)($tec['nivel_soporte'] ?? 1);
            $capacidad = $config->capacidadTecnico(
                $nivel,
                $tec['capacidad_maxima'] !== null ? (int)$tec['capacidad_maxima'] : null
            );
            $carga = $cargas[(int)$tec['id_usuario']] ?? 0;

            $resultado[] = [
                'nombre'      => $tec['nombre_completo'],
                'nivel'       => $nivel,
                'disponible'  => (int)($tec['disponible'] ?? 1) === 1,
                'carga'       => $carga,
                'capacidad'   => $capacidad,
                'ocupacion'   => $capacidad > 0 ? (int)round($carga / $capacidad * 100) : 100,
            ];
        }

        usort($resultado, static fn ($a, $b) => $b['ocupacion'] <=> $a['ocupacion']);
        return $resultado;
    }

    /**
     * Atenciones resueltas por autoservicio (N0) en el período.
     *
     * @return array{total:int, usuarios:int}
     */
    public function resumenN0(array $f): array
    {
        $b = $this->db->table('atenciones_n0 n');
        if (!empty($f['desde'])) {
            $b->where('n.fecha >=', $f['desde'] . ' 00:00:00');
        }
        if (!empty($f['hasta'])) {
            $b->where('n.fecha <=', $f['hasta'] . ' 23:59:59');
        }

        // Una atención por usuario/artículo/día (defensivo ante duplicados antiguos).
        $r = $b->select(
            'COUNT(DISTINCT n.id_usuario, n.id_articulo, DATE(n.fecha)) AS total, COUNT(DISTINCT n.id_usuario) AS usuarios',
            false
        )->get()->getRowArray() ?? [];

        // Encuesta de utilidad de los artículos (independiente de las atenciones N0).
        $v = $this->db->table('valoraciones_kb v');
        if (!empty($f['desde'])) {
            $v->where('v.fecha >=', $f['desde'] . ' 00:00:00');
        }
        if (!empty($f['hasta'])) {
            $v->where('v.fecha <=', $f['hasta'] . ' 23:59:59');
        }
        $rv = $v->select(
            'SUM(CASE WHEN v.util = 1 THEN 1 ELSE 0 END) AS utiles, SUM(CASE WHEN v.util = 0 THEN 1 ELSE 0 END) AS no_utiles',
            false
        )->get()->getRowArray() ?? [];

        return [
            'total'     => (int)($r['total'] ?? 0),
            'usuarios'  => (int)($r['usuarios'] ?? 0),
            'utiles'    => (int)($rv['utiles'] ?? 0),
            'no_utiles' => (int)($rv['no_utiles'] ?? 0),
        ];
    }

    /**
     * Tickets por área afectada (incluye áreas activas sin tickets).
     */
    public function porArea(array $f): array
    {
        $b = $this->db->table('tickets t')
            ->select('t.id_area_afectada AS id_area, COUNT(*) AS total')
            ->groupBy('t.id_area_afectada');
        $conteos = array_column($this->aplicarFiltros($b, $f)->get()->getResultArray(), 'total', 'id_area');

        $areas = $this->db->table('areas_departamentos')->where('estado', 'activo')->orderBy('nombre')->get()->getResultArray();
        $filas = array_map(static fn ($a) => [
            'nombre' => $a['nombre'],
            'total'  => (int)($conteos[$a['id_area']] ?? 0),
        ], $areas);

        usort($filas, static fn ($x, $y) => $y['total'] <=> $x['total']);
        return $filas;
    }

    /**
     * Tickets por prioridad (Alta, Media, Baja).
     */
    public function porPrioridad(array $f): array
    {
        $b = $this->db->table('tickets t')
            ->select('t.id_prioridad, COUNT(*) AS total')
            ->groupBy('t.id_prioridad');
        $conteos = array_column($this->aplicarFiltros($b, $f)->get()->getResultArray(), 'total', 'id_prioridad');

        $prioridades = $this->db->table('prioridades')->orderBy('id_prioridad', 'DESC')->get()->getResultArray();
        return array_map(static fn ($p) => [
            'nombre' => $p['nombre'],
            'sla'    => (int)$p['tiempo_sla_minutos'],
            'total'  => (int)($conteos[$p['id_prioridad']] ?? 0),
        ], $prioridades);
    }

    /**
     * Desempeño por técnico (incluye técnicos activos sin tickets en el período).
     */
    public function desempenoTecnicos(array $f): array
    {
        $ahora = $this->db->escape($this->ahora);

        $b = $this->db->table('tickets t')
            ->select("
                t.id_tecnico_asignado AS id_tecnico,
                COUNT(*) AS asignados,
                SUM(t.id_estado = 2) AS en_proceso,
                SUM(t.id_estado IN (3, 4)) AS resueltos,
                SUM(t.fecha_resolucion IS NOT NULL AND t.fecha_resolucion <= t.fecha_vencimiento_sla) AS sla_ok,
                SUM(t.fecha_resolucion IS NOT NULL AND t.fecha_resolucion > t.fecha_vencimiento_sla)
                  + SUM(t.fecha_resolucion IS NULL AND t.fecha_vencimiento_sla < {$ahora}) AS sla_mal,
                AVG(TIMESTAMPDIFF(MINUTE, t.fecha_asignacion, t.fecha_resolucion)) AS min_resolucion
            ", false)
            ->where('t.id_tecnico_asignado IS NOT NULL')
            ->groupBy('t.id_tecnico_asignado');
        $datos = [];
        foreach ($this->aplicarFiltros($b, $f)->get()->getResultArray() as $fila) {
            $datos[$fila['id_tecnico']] = $fila;
        }

        $tecnicos = $this->db->table('usuarios')->select('id_usuario, nombre_completo, estado')
            ->where('id_rol', 2)->orderBy('nombre_completo')->get()->getResultArray();

        $filas = [];
        foreach ($tecnicos as $tec) {
            $d = $datos[$tec['id_usuario']] ?? null;
            // Técnicos inactivos solo aparecen si tienen tickets en el período
            if (!$d && $tec['estado'] !== 'activo') {
                continue;
            }
            if (!empty($f['id_tecnico']) && (int)$f['id_tecnico'] !== (int)$tec['id_usuario']) {
                continue;
            }
            $evaluados = $d ? (int)$d['sla_ok'] + (int)$d['sla_mal'] : 0;
            $filas[] = [
                'nombre'         => $tec['nombre_completo'],
                'asignados'      => (int)($d['asignados'] ?? 0),
                'en_proceso'     => (int)($d['en_proceso'] ?? 0),
                'resueltos'      => (int)($d['resueltos'] ?? 0),
                'sla'            => $evaluados ? (int)round($d['sla_ok'] / $evaluados * 100) : null,
                'min_resolucion' => ($d['min_resolucion'] ?? null) !== null ? (int)round($d['min_resolucion']) : null,
            ];
        }

        usort($filas, static fn ($x, $y) => $y['resueltos'] <=> $x['resueltos'] ?: $y['asignados'] <=> $x['asignados']);
        return $filas;
    }

    /**
     * Condición SQL de "ticket con incumplimiento" (SLA o OLA), para la auditoría.
     * Se usa sobre TicketModel::getTicketsQuery() (tablas sin alias: tickets, prioridades).
     */
    public function sqlIncumplimiento(): string
    {
        $ahora = $this->db->escape($this->ahora);
        $ola   = $this->sqlMinutosOla('prioridades');

        return "(
            (tickets.fecha_resolucion IS NOT NULL AND tickets.fecha_resolucion > tickets.fecha_vencimiento_sla)
            OR (tickets.fecha_resolucion IS NULL AND tickets.fecha_vencimiento_sla < {$ahora})
            OR (tickets.fecha_asignacion IS NOT NULL AND TIMESTAMPDIFF(MINUTE, tickets.fecha_creacion, tickets.fecha_asignacion) > {$ola})
            OR (tickets.fecha_asignacion IS NULL AND TIMESTAMPDIFF(MINUTE, tickets.fecha_creacion, {$ahora}) > {$ola})
        )";
    }

    /**
     * Detalle de incumplimientos de un ticket: lista de ['tipo' => 'SLA'|'OLA', 'detalle', 'minutos'].
     */
    public static function brechas(array $t): array
    {
        $ahora    = time();
        $creado   = strtotime($t['fecha_creacion']);
        $minSla   = (int)($t['sla_minutos'] ?? 0);
        $minOla   = (int)floor($minSla * self::OLA_PORCENTAJE / 100);
        $brechas  = [];

        // SLA: resolución tardía o vencido sin resolver
        if (!empty($t['fecha_vencimiento_sla'])) {
            $vence = strtotime($t['fecha_vencimiento_sla']);
            $fin   = !empty($t['fecha_resolucion']) ? strtotime($t['fecha_resolucion']) : $ahora;
            if ($fin > $vence) {
                $brechas[] = [
                    'tipo'    => 'SLA',
                    'detalle' => !empty($t['fecha_resolucion']) ? 'Resuelto fuera de plazo' : 'Vencido sin resolver',
                    'minutos' => intdiv($fin - $vence, 60),
                ];
            }
        }

        // OLA: asignación tardía (o sigue sin asignar pasado el plazo)
        if ($minOla > 0) {
            $asignado = !empty($t['fecha_asignacion']) ? strtotime($t['fecha_asignacion']) : $ahora;
            $limite   = $creado + $minOla * 60;
            if ($asignado > $limite) {
                $brechas[] = [
                    'tipo'    => 'OLA',
                    'detalle' => !empty($t['fecha_asignacion']) ? 'Asignado fuera de plazo' : 'Sin asignar fuera de plazo',
                    'minutos' => intdiv($asignado - $limite, 60),
                ];
            }
        }

        return $brechas;
    }

    /**
     * Tiempo que los tickets pasan en cada estado (ciclo de vida).
     *
     * Suma los segmentos abiertos y cerrados de `ticket_estado_historial`.
     * Los segmentos abiertos cuentan hasta la hora actual, salvo el estado
     * final "Cerrado": ese segmento no acumula tiempo porque el ticket ya terminó.
     *
     * @return list<array{id_estado:int, nombre:string, tickets:int, segmentos:int, promedio:?int, total:int}>
     */
    public function tiempoPorEstado(array $f): array
    {
        $ahora = $this->db->escape($this->ahora);

        $b = $this->db->table('ticket_estado_historial h')
            ->select("
                h.id_estado,
                COUNT(DISTINCT h.id_ticket) AS tickets,
                COUNT(*) AS segmentos,
                AVG(TIMESTAMPDIFF(MINUTE, h.fecha_inicio, COALESCE(h.fecha_fin, IF(h.id_estado = 4, h.fecha_inicio, {$ahora})))) AS promedio,
                SUM(TIMESTAMPDIFF(MINUTE, h.fecha_inicio, COALESCE(h.fecha_fin, IF(h.id_estado = 4, h.fecha_inicio, {$ahora})))) AS total
            ", false)
            ->join('tickets t', 't.id_ticket = h.id_ticket')
            ->groupBy('h.id_estado');

        $datos = [];
        foreach ($this->aplicarFiltros($b, $f)->get()->getResultArray() as $fila) {
            $datos[(int)$fila['id_estado']] = $fila;
        }

        $estados = $this->db->table('estados_ticket')->orderBy('id_estado', 'ASC')->get()->getResultArray();
        $filas   = [];
        foreach ($estados as $estado) {
            $id = (int)$estado['id_estado'];
            $d  = $datos[$id] ?? null;
            $filas[] = [
                'id_estado' => $id,
                'nombre'    => $estado['nombre'],
                'tickets'   => (int)($d['tickets'] ?? 0),
                'segmentos' => (int)($d['segmentos'] ?? 0),
                'promedio'  => isset($d['promedio']) && $d['promedio'] !== null ? (int)round((float)$d['promedio']) : null,
                'total'     => isset($d['total']) && $d['total'] !== null ? (int)round((float)$d['total']) : 0,
            ];
        }

        return $filas;
    }

    /**
     * Tiempo de espera acumulado por motivo.
     *
     * Las esperas abiertas cuentan hasta la hora actual. El motivo de sistema
     * (proveedor) se incluye para que el reporte cuadre con el ciclo de vida.
     *
     * @return list<array{motivo:string, sistema:bool, tickets:int, esperas:int, promedio:?int, total:int}>
     */
    public function esperasPorMotivo(array $f): array
    {
        $ahora = $this->db->escape($this->ahora);

        $b = $this->db->table('ticket_esperas e')
            ->select("
                m.nombre AS motivo,
                m.es_sistema,
                COUNT(DISTINCT e.id_ticket) AS tickets,
                COUNT(*) AS esperas,
                AVG(COALESCE(e.minutos, TIMESTAMPDIFF(MINUTE, e.fecha_inicio, {$ahora}))) AS promedio,
                SUM(COALESCE(e.minutos, TIMESTAMPDIFF(MINUTE, e.fecha_inicio, {$ahora}))) AS total
            ", false)
            ->join('tickets t', 't.id_ticket = e.id_ticket')
            ->join('motivos_espera m', 'm.id_motivo = e.id_motivo', 'left')
            ->groupBy('e.id_motivo, m.nombre, m.es_sistema')
            ->orderBy('total', 'DESC');

        $filas = [];
        foreach ($this->aplicarFiltros($b, $f)->get()->getResultArray() as $fila) {
            $filas[] = [
                'motivo'    => $fila['motivo'] ?? 'Motivo eliminado',
                'sistema'   => (int)($fila['es_sistema'] ?? 0) === 1,
                'tickets'   => (int)$fila['tickets'],
                'esperas'   => (int)$fila['esperas'],
                'promedio'  => $fila['promedio'] !== null ? (int)round((float)$fila['promedio']) : null,
                'total'     => $fila['total'] !== null ? (int)round((float)$fila['total']) : 0,
            ];
        }

        return $filas;
    }

    /**
     * Cumplimiento del SLA por política (y su área), separando respuesta y resolución.
     *
     * Respuesta: hasta la primera asignación. Un ticket sin asignar cuyo plazo
     * de respuesta ya venció cuenta como incumplido.
     * Resolución: hasta que el técnico registra la solución. Un ticket abierto
     * con el plazo vencido cuenta como incumplido.
     *
     * @return list<array{politica:string, area:string, tickets:int,
     *                    resp_evaluados:int, resp_pct:?int,
     *                    res_evaluados:int, res_pct:?int}>
     */
    public function slaPorPolitica(array $f): array
    {
        $ahora = $this->db->escape($this->ahora);

        $b = $this->db->table('tickets t')
            ->select("
                t.id_sla_politica,
                sp.nombre AS politica,
                a.nombre AS area,
                COUNT(*) AS tickets,
                SUM(t.fecha_asignacion IS NOT NULL AND t.fecha_limite_respuesta IS NOT NULL) AS resp_asignados,
                SUM(t.fecha_asignacion IS NOT NULL AND t.fecha_limite_respuesta IS NOT NULL
                    AND t.fecha_asignacion <= t.fecha_limite_respuesta) AS resp_cumplidos,
                SUM(t.fecha_asignacion IS NULL AND t.fecha_limite_respuesta IS NOT NULL
                    AND t.fecha_limite_respuesta < {$ahora}) AS resp_vencidos,
                SUM(t.fecha_resolucion IS NOT NULL AND t.fecha_vencimiento_sla IS NOT NULL) AS res_resueltos,
                SUM(t.fecha_resolucion IS NOT NULL AND t.fecha_vencimiento_sla IS NOT NULL
                    AND t.fecha_resolucion <= t.fecha_vencimiento_sla) AS res_cumplidos,
                SUM(t.fecha_resolucion IS NULL AND t.fecha_vencimiento_sla IS NOT NULL
                    AND t.fecha_vencimiento_sla < {$ahora}) AS res_vencidos
            ", false)
            ->join('sla_politicas sp', 'sp.id_politica = t.id_sla_politica', 'left')
            ->join('areas_departamentos a', 'a.id_area = sp.id_area', 'left')
            ->groupBy('t.id_sla_politica, sp.nombre, a.nombre');

        $filas = [];
        foreach ($this->aplicarFiltros($b, $f)->get()->getResultArray() as $d) {
            $respEvaluados = (int)$d['resp_asignados'] + (int)$d['resp_vencidos'];
            $resEvaluados  = (int)$d['res_resueltos'] + (int)$d['res_vencidos'];

            $filas[] = [
                'politica'       => $d['politica'] ?? 'Sin política (histórico)',
                'area'           => $d['area'] ?? 'General',
                'tickets'        => (int)$d['tickets'],
                'resp_evaluados' => $respEvaluados,
                'resp_pct'       => $respEvaluados ? (int)round((int)$d['resp_cumplidos'] / $respEvaluados * 100) : null,
                'res_evaluados'  => $resEvaluados,
                'res_pct'        => $resEvaluados ? (int)round((int)$d['res_cumplidos'] / $resEvaluados * 100) : null,
            ];
        }

        usort($filas, static fn (array $x, array $y): int => $y['tickets'] <=> $x['tickets']);
        return $filas;
    }

    /**
     * Antiguedad de tickets pendientes (snapshot actual).
     *
     * No aplica el rango de fechas: muestra todos los tickets abiertos que
     * cumplen los demás filtros, porque un ticket viejo sigue siendo parte del
     * trabajo pendiente aunque se haya creado antes del período consultado.
     *
     * @return array{total:int, vencidos:int, promedio:?int, max:?int, buckets:list<array{etiqueta:string, total:int}>}
     */
    public function antiguedadAbiertos(array $f): array
    {
        $ahora = $this->db->escape($this->ahora);

        $b = $this->db->table('tickets t')
            ->select("t.fecha_creacion, t.fecha_vencimiento_sla,
                      TIMESTAMPDIFF(MINUTE, t.fecha_creacion, {$ahora}) AS minutos", false)
            ->where('t.id_estado IN (1, 2)');

        if (!empty($f['id_area']))      $b->where('t.id_area_afectada', $f['id_area']);
        if (!empty($f['id_tecnico']))   $b->where('t.id_tecnico_asignado', $f['id_tecnico']);
        if (!empty($f['id_prioridad'])) $b->where('t.id_prioridad', $f['id_prioridad']);

        $filas = $b->get()->getResultArray();

        $buckets = [
            ['etiqueta' => 'Hasta 1 día',    'total' => 0],
            ['etiqueta' => '1 a 3 días',     'total' => 0],
            ['etiqueta' => '3 a 7 días',     'total' => 0],
            ['etiqueta' => 'Más de 7 días',  'total' => 0],
        ];
        $suma     = 0;
        $max      = 0;
        $vencidos = 0;

        foreach ($filas as $fila) {
            $minutos = max(0, (int)$fila['minutos']);
            $suma   += $minutos;
            $max     = max($max, $minutos);

            if ($minutos < 1440) {
                $buckets[0]['total']++;
            } elseif ($minutos < 4320) {
                $buckets[1]['total']++;
            } elseif ($minutos < 10080) {
                $buckets[2]['total']++;
            } else {
                $buckets[3]['total']++;
            }

            if (!empty($fila['fecha_vencimiento_sla']) && $fila['fecha_vencimiento_sla'] < $this->ahora) {
                $vencidos++;
            }
        }

        $total = count($filas);

        return [
            'total'    => $total,
            'vencidos' => $vencidos,
            'promedio' => $total ? (int)round($suma / $total) : null,
            'max'      => $total ? $max : null,
            'buckets'  => $buckets,
        ];
    }

    /**
     * Tiempo que el ticket permaneció en cada nivel de soporte, medido en los
     * registros de asignación (incluye los que siguen abiertos hasta ahora).
     *
     * @return list<array{nivel:int, tickets:int, asignaciones:int, promedio:?int, total:int}>
     */
    public function tiempoPorNivel(array $f): array
    {
        $ahora = $this->db->escape($this->ahora);

        $b = $this->db->table('ticket_asignaciones a')
            ->select("
                a.nivel,
                COUNT(DISTINCT a.id_ticket) AS tickets,
                COUNT(*) AS asignaciones,
                AVG(TIMESTAMPDIFF(MINUTE, a.fecha_inicio, COALESCE(a.fecha_fin, {$ahora}))) AS promedio,
                SUM(TIMESTAMPDIFF(MINUTE, a.fecha_inicio, COALESCE(a.fecha_fin, {$ahora}))) AS total
            ", false)
            ->join('tickets t', 't.id_ticket = a.id_ticket')
            ->groupBy('a.nivel');

        if (!empty($f['desde']))        $b->where('t.fecha_creacion >=', $f['desde'] . ' 00:00:00');
        if (!empty($f['hasta']))        $b->where('t.fecha_creacion <=', $f['hasta'] . ' 23:59:59');
        if (!empty($f['id_area']))      $b->where('t.id_area_afectada', $f['id_area']);
        if (!empty($f['id_tecnico']))   $b->where('a.id_tecnico', $f['id_tecnico']);
        if (!empty($f['id_prioridad'])) $b->where('t.id_prioridad', $f['id_prioridad']);

        $datos = [];
        foreach ($b->get()->getResultArray() as $fila) {
            $datos[(int)$fila['nivel']] = $fila;
        }

        $filas = [];
        foreach ([1, 2, 3] as $nivel) {
            $d = $datos[$nivel] ?? null;
            $filas[] = [
                'nivel'        => $nivel,
                'tickets'      => (int)($d['tickets'] ?? 0),
                'asignaciones' => (int)($d['asignaciones'] ?? 0),
                'promedio'     => isset($d['promedio']) && $d['promedio'] !== null ? (int)round((float)$d['promedio']) : null,
                'total'        => isset($d['total']) && $d['total'] !== null ? (int)round((float)$d['total']) : 0,
            ];
        }

        return $filas;
    }
}
