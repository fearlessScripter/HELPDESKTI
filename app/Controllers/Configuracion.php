<?php

namespace App\Controllers;

use App\Models\AreaModel;
use App\Models\ConfiguracionHistorialModel;
use App\Models\ConfiguracionModel;
use App\Models\EmpresaModel;
use App\Models\MotivoEsperaModel;
use App\Models\PrioridadModel;
use App\Models\SlaPoliticaModel;
use App\Models\SlaPoliticaReglaModel;
use Config\Enrutamiento;

/**
 * Configuración administrable del sistema (solo Administrador).
 *
 * Aquí viven las políticas de SLA/OLA (con vigencia y alcance por área), el
 * catálogo de áreas con su puntuación, el catálogo de motivos de espera y las
 * metas de los reportes. Los parámetros de asignación (pesos de prioridad y
 * capacidad) siguen en Config\Enrutamiento; aquí solo se muestran en modo
 * lectura. El OLA ya no se calcula con porcentajes: se configura por política,
 * prioridad y nivel (N1/N2/N3).
 */
class Configuracion extends BaseController
{
    /** Tope de un plazo en horas (una semana): igual que el formulario. */
    private const MAX_HORAS = 168;

    private const MAX_MINUTOS = self::MAX_HORAS * 60;

    private function soloAdmin()
    {
        $session = session();
        if (!$session->get('isLoggedIn')) return redirect()->to('/auth');
        if ($session->get('rol') !== 'Administrador') return redirect()->to('/dashboard');
        return null;
    }

    private function fechaPost(string $clave): ?string
    {
        $valor = trim((string)$this->request->getPost($clave));
        $fecha = \DateTime::createFromFormat('Y-m-d', $valor);
        return ($fecha && $fecha->format('Y-m-d') === $valor) ? $valor : null;
    }

    /**
     * Convierte un plazo enviado como horas + minutos a minutos totales.
     *
     * Los plazos opcionales (OLA) devuelven null cuando las horas quedan
     * vacías, que es la señal de "pendiente de definición". Se acepta también
     * el formato anterior de un único campo en minutos para no romper un
     * formulario que estuviera abierto durante el despliegue.
     *
     * @param array<string, mixed>|null $fila
     */
    private function minutosRegla($fila, string $campo, bool $opcional): ?int
    {
        if (!is_array($fila)) {
            return $opcional ? null : -1;
        }

        if (array_key_exists($campo . '_h', $fila) || array_key_exists($campo . '_m', $fila)) {
            $horas   = trim((string)($fila[$campo . '_h'] ?? ''));
            $minutos = trim((string)($fila[$campo . '_m'] ?? ''));

            if ($horas === '') {
                return $opcional ? null : -1;
            }
            if (!ctype_digit($horas)) {
                return -1;
            }
            if ($minutos === '') {
                $minutos = '0';
            }
            if (!ctype_digit($minutos) || (int)$minutos > 59) {
                return -1;
            }

            $total = (int)$horas * 60 + (int)$minutos;
            return $total > self::MAX_MINUTOS ? -1 : $total;
        }

        $texto = trim((string)($fila[$campo] ?? ''));
        if ($texto === '') {
            return $opcional ? null : -1;
        }
        if (!ctype_digit($texto)) {
            return -1;
        }

        $total = (int)$texto;
        return $total > self::MAX_MINUTOS ? -1 : $total;
    }

    private function estaVigente(array $politica): bool
    {
        if ((int)($politica['activo'] ?? 0) !== 1) {
            return false;
        }
        $hoy = date('Y-m-d');
        if (!empty($politica['vigente_desde']) && $politica['vigente_desde'] > $hoy) {
            return false;
        }
        if (!empty($politica['vigente_hasta']) && $politica['vigente_hasta'] < $hoy) {
            return false;
        }
        return true;
    }

    /**
     * ¿Queda otra política activa y vigente del mismo alcance?
     * Se usa para no dejar un alcance (empresa/área) sin ninguna política.
     */
    private function hayOtraPoliticaVigente(int $excluirId, ?int $idEmpresa, ?int $idArea): bool
    {
        $hoy = date('Y-m-d');

        $builder = (new SlaPoliticaModel())
            ->where('activo', 1)
            ->where('id_politica !=', $excluirId)
            ->where('vigente_desde <=', $hoy)
            ->groupStart()
                ->where('vigente_hasta IS NULL', null, false)
                ->orWhere('vigente_hasta >=', $hoy)
            ->groupEnd();

        if ($idEmpresa !== null) {
            $builder->where('id_empresa', $idEmpresa);
        } else {
            $builder->where('id_empresa IS NULL', null, false);
        }
        if ($idArea !== null) {
            $builder->where('id_area', $idArea);
        } else {
            $builder->where('id_area IS NULL', null, false);
        }

        return $builder->countAllResults() > 0;
    }

    /**
     * Registra un cambio de configuración en la bitácora.
     *
     * @param mixed $anterior
     * @param mixed $nuevo
     */
    private function registrarHistorial(
        string $entidad,
        ?int $idEntidad,
        string $accion,
        ?string $campo,
        $anterior,
        $nuevo,
        ?string $detalle = null
    ): void {
        (new ConfiguracionHistorialModel())->registrar(
            (int)session()->get('id_usuario'),
            $entidad,
            $idEntidad,
            $accion,
            $campo,
            $anterior,
            $nuevo,
            $detalle
        );
    }

    /**
     * Bitácora con el diff ya calculado para mostrarlo legible en la vista.
     */
    private function historialConfiguracion(): array
    {
        $filas = (new ConfiguracionHistorialModel())->ultimos(100);
        foreach ($filas as &$fila) {
            $fila['cambios'] = $this->cambiosBitacora($fila);
        }
        unset($fila);

        return $filas;
    }

    /**
     * Lista de cambios [campo, antes, después] a partir del snapshot guardado.
     */
    private function cambiosBitacora(array $fila): array
    {
        $entidad = (string)($fila['entidad'] ?? '');
        $campo   = trim((string)($fila['campo'] ?? ''));
        $antes   = json_decode((string)($fila['valor_anterior'] ?? ''), true);
        $despues = json_decode((string)($fila['valor_nuevo'] ?? ''), true);

        if ($entidad === 'politica' && (is_array($antes) || is_array($despues))) {
            return $this->cambiosPolitica(is_array($antes) ? $antes : [], is_array($despues) ? $despues : []);
        }

        if (($entidad === 'area' || $entidad === 'motivo' || $entidad === 'empresa') && (is_array($antes) || is_array($despues))) {
            return $this->cambiosSimples(is_array($antes) ? $antes : [], is_array($despues) ? $despues : []);
        }

        // Parámetros y activaciones/desactivaciones: campo simple.
        return [[
            'campo'   => $this->etiquetaBitacora($campo),
            'antes'   => $this->valorBitacora($fila['valor_anterior'] ?? null),
            'despues' => $this->valorBitacora($fila['valor_nuevo'] ?? null),
        ]];
    }

    /**
     * @return list<array{campo:string, antes:string, despues:string}>
     */
    private function cambiosPolitica(array $antes, array $despues): array
    {
        $cambios = [];
        $agregar = function (string $campo, $a, $d) use (&$cambios): void {
            $textoA = $this->valorBitacora($a);
            $textoD = $this->valorBitacora($d);
            if ($textoA !== $textoD) {
                $cambios[] = ['campo' => $campo, 'antes' => $textoA, 'despues' => $textoD];
            }
        };

        $agregar('Nombre', $antes['nombre'] ?? null, $despues['nombre'] ?? null);
        $agregar('Vigente desde', $antes['vigente_desde'] ?? null, $despues['vigente_desde'] ?? null);
        $agregar('Vigente hasta', $antes['vigente_hasta'] ?? null, $despues['vigente_hasta'] ?? null);
        $agregar('Activa', $this->estadoPoliticaBitacora($antes['activo'] ?? 0), $this->estadoPoliticaBitacora($despues['activo'] ?? 0));

        $nombres       = [1 => 'Baja', 2 => 'Media', 3 => 'Alta', 4 => 'Urgente'];
        $reglasAntes   = is_array($antes['reglas'] ?? null) ? $antes['reglas'] : [];
        $reglasDespues = is_array($despues['reglas'] ?? null) ? $despues['reglas'] : [];
        $ids           = array_unique(array_merge(array_keys($reglasAntes), array_keys($reglasDespues)));
        sort($ids);

        foreach ($ids as $id) {
            $a      = $reglasAntes[$id] ?? [];
            $d      = $reglasDespues[$id] ?? [];
            $nombre = $nombres[(int)$id] ?? ('Prioridad ' . (int)$id);

            $agregar($nombre . ' · respuesta', $this->minutosBitacora($a['minutos_respuesta'] ?? null), $this->minutosBitacora($d['minutos_respuesta'] ?? null));
            $agregar($nombre . ' · resolución', $this->minutosBitacora($a['minutos_resolucion'] ?? null), $this->minutosBitacora($d['minutos_resolucion'] ?? null));

            foreach ([1, 2, 3] as $nivel) {
                $clave = 'minutos_ola_n' . $nivel;
                $agregar(
                    $nombre . ' · OLA N' . $nivel,
                    $this->minutosOlaBitacora($a[$clave] ?? null),
                    $this->minutosOlaBitacora($d[$clave] ?? null)
                );
            }
        }

        return $cambios;
    }

    /**
     * @return list<array{campo:string, antes:string, despues:string}>
     */
    private function cambiosSimples(array $antes, array $despues): array
    {
        $ignorar = [
            'id_politica', 'id_area', 'id_motivo', 'id_usuario_creacion',
            'fecha_creacion', 'fecha_actualizacion', 'es_sistema',
        ];

        $claves = array_unique(array_merge(array_keys($antes), array_keys($despues)));
        sort($claves);

        $cambios = [];
        foreach ($claves as $clave) {
            if (in_array($clave, $ignorar, true)) {
                continue;
            }
            $a = array_key_exists($clave, $antes) ? $antes[$clave] : null;
            $d = array_key_exists($clave, $despues) ? $despues[$clave] : null;
            if ($this->valorCampoBitacora((string)$clave, $a) === $this->valorCampoBitacora((string)$clave, $d)) {
                continue;
            }
            $cambios[] = [
                'campo'   => $this->etiquetaBitacora((string)$clave),
                'antes'   => $this->valorCampoBitacora((string)$clave, $a),
                'despues' => $this->valorCampoBitacora((string)$clave, $d),
            ];
        }

        return $cambios;
    }

    /** @param mixed $valor */
    private function valorBitacora($valor): string
    {
        if ($valor === null || $valor === '') {
            return '—';
        }
        if (is_bool($valor)) {
            return $valor ? '1' : '0';
        }
        if (is_array($valor) || is_object($valor)) {
            return json_encode($valor, JSON_UNESCAPED_UNICODE);
        }

        return (string)$valor;
    }

    /** @param mixed $valor */
    private function valorCampoBitacora(string $clave, $valor): string
    {
        if ($clave === 'activo') {
            return (int)$valor === 1 ? 'Sí' : 'No';
        }
        if ($clave === 'estado') {
            return in_array((string)$valor, ['activo', 'activa'], true) ? 'Activo' : 'Inactivo';
        }

        return $this->valorBitacora($valor);
    }

    /** @param mixed $valor */
    private function estadoPoliticaBitacora($valor): string
    {
        return (int)$valor === 1 ? 'Activa' : 'Inactiva';
    }

    /** @param mixed $valor */
    private function minutosBitacora($valor): string
    {
        if ($valor === null || $valor === '') {
            return '—';
        }

        return formato_minutos((int)$valor);
    }

    /** @param mixed $valor */
    private function minutosOlaBitacora($valor): string
    {
        if ($valor === null || $valor === '' || (int)$valor <= 0) {
            return 'No aplica';
        }

        return formato_minutos((int)$valor);
    }

    private function etiquetaBitacora(string $campo): string
    {
        return [
            'nombre'                 => 'Nombre',
            'nombre_corto'           => 'Nombre corto',
            'puntuacion'             => 'Puntuación',
            'estado'                 => 'Estado',
            'orden'                  => 'Orden',
            'activo'                 => 'Activo',
            'reportes.meta_sla'      => 'Meta de cumplimiento SLA',
            'reportes.meta_ola'      => 'Meta de cumplimiento OLA',
            'sla.aviso_porcentaje'   => 'Aviso SLA por vencer',
            'ola.aviso_porcentaje'   => 'Aviso OLA por vencer',
        ][$campo] ?? ucfirst(str_replace(['_', '.'], ' ', $campo));
    }

    public function index()
    {
        if ($r = $this->soloAdmin()) return $r;

        $session      = session();
        $politicas    = new SlaPoliticaModel();
        $reglas       = new SlaPoliticaReglaModel();
        $config       = new ConfiguracionModel();
        $prioridades  = (new PrioridadModel())->orderBy('id_prioridad', 'DESC')->findAll();

        $lista = $politicas->getConArea();
        foreach ($lista as &$politica) {
            $politica['reglas']  = $reglas->porPolitica((int)$politica['id_politica']);
            $politica['vigente'] = $this->estaVigente($politica);
        }
        unset($politica);

        return view('configuracion/index', [
            'id_usuario' => (int)$session->get('id_usuario'),
            'nombre'     => $session->get('nombre_completo'),
            'rol'        => $session->get('rol'),
            'politicas'  => $lista,
            'prioridades'=> $prioridades,
            'areas'      => (new AreaModel())->getActivas(),
            'empresas'   => (new EmpresaModel())->getTodas(),
            'motivos'    => (new MotivoEsperaModel())->getTodos(),
            'metaSla'    => $config->entero('reportes.meta_sla', 90),
            'metaOla'    => $config->entero('reportes.meta_ola', 90),
            'avisoSla'   => $config->entero('sla.aviso_porcentaje', 75),
            'avisoOla'   => $config->entero('ola.aviso_porcentaje', (int)config(Enrutamiento::class)->olaAvisoPorcentaje),
            'contacto'   => $config->valor('app.contacto', APP_CONTACTO),
            // Tope de horas compartido con el formulario de políticas.
            'maxHoras'   => self::MAX_HORAS,
            // Valores técnicos del modelo de niveles, solo para mostrarlos en modo lectura.
            'enrutamiento' => config(Enrutamiento::class),
            // Bitácora de los últimos cambios de configuración.
            'historialConfig' => $this->historialConfiguracion(),
        ]);
    }

    public function actualizar()
    {
        if ($r = $this->soloAdmin()) return $r;

        $metaSla  = (int)$this->request->getPost('meta_sla');
        $metaOla  = (int)$this->request->getPost('meta_ola');
        $avisoSla = (int)$this->request->getPost('aviso_sla');
        $avisoOla = (int)$this->request->getPost('aviso_ola');
        $contacto = trim((string)$this->request->getPost('contacto'));

        if ($metaSla < 1 || $metaSla > 100 || $metaOla < 1 || $metaOla > 100) {
            session()->setFlashdata('error', 'Las metas deben estar entre 1 y 100 %.');
            return redirect()->to('/configuracion');
        }
        if ($avisoSla < 1 || $avisoSla > 99) {
            session()->setFlashdata('error', 'El aviso de SLA debe estar entre 1 y 99 %.');
            return redirect()->to('/configuracion');
        }
        if ($avisoOla < 1 || $avisoOla > 99) {
            session()->setFlashdata('error', 'El aviso de OLA debe estar entre 1 y 99 %.');
            return redirect()->to('/configuracion');
        }
        if ($contacto === '' || !filter_var($contacto, FILTER_VALIDATE_EMAIL)) {
            session()->setFlashdata('error', 'El correo de contacto debe ser una dirección válida.');
            return redirect()->to('/configuracion');
        }

        $config = new ConfiguracionModel();
        $antes = [
            'reportes.meta_sla'       => $config->entero('reportes.meta_sla', 90),
            'reportes.meta_ola'       => $config->entero('reportes.meta_ola', 90),
            'sla.aviso_porcentaje'    => $config->entero('sla.aviso_porcentaje', 75),
            'ola.aviso_porcentaje'    => $config->entero('ola.aviso_porcentaje', (int)config(Enrutamiento::class)->olaAvisoPorcentaje),
        ];

        $config->actualizarValor('reportes.meta_sla', (string)$metaSla, 'reportes', 'Meta de cumplimiento del SLA (%)');
        $config->actualizarValor('reportes.meta_ola', (string)$metaOla, 'reportes', 'Meta de cumplimiento del OLA (%)');
        $config->actualizarValor('sla.aviso_porcentaje', (string)$avisoSla, 'sla', 'Porcentaje del plazo consumido para avisar "SLA por vencer"');
        $config->actualizarValor('ola.aviso_porcentaje', (string)$avisoOla, 'sla', 'Porcentaje del OLA consumido para avisar "OLA por vencer"');

        $contactoAntes = $config->valor('app.contacto', APP_CONTACTO);
        $config->actualizarValor('app.contacto', $contacto, 'app', 'Correo de contacto (Acerca de)');

        $nuevos = [
            'reportes.meta_sla'       => $metaSla,
            'reportes.meta_ola'       => $metaOla,
            'sla.aviso_porcentaje'    => $avisoSla,
            'ola.aviso_porcentaje'    => $avisoOla,
        ];
        foreach ($nuevos as $clave => $valor) {
            if ((int)$antes[$clave] !== (int)$valor) {
                $this->registrarHistorial('parametro', null, 'editar', $clave, $antes[$clave], $valor, 'Parámetro general');
            }
        }
        if ((string)$contactoAntes !== $contacto) {
            $this->registrarHistorial('parametro', null, 'editar', 'app.contacto', $contactoAntes, $contacto, 'Correo de contacto');
        }

        session()->setFlashdata('success', 'Parámetros actualizados correctamente.');
        return redirect()->to('/configuracion');
    }

    /**
     * Crea o edita una política de SLA con sus reglas por prioridad.
     * No se eliminan políticas: solo se activan o desactivan.
     */
    public function guardarSla()
    {
        if ($r = $this->soloAdmin()) return $r;

        $idPolitica = (int)$this->request->getPost('id_politica');
        $nombre     = trim((string)$this->request->getPost('nombre'));
        $idAreaRaw  = trim((string)$this->request->getPost('id_area'));
        $idArea     = $idAreaRaw === '' ? null : (int)$idAreaRaw;
        $idEmpresaRaw = trim((string)$this->request->getPost('id_empresa'));
        $idEmpresa    = $idEmpresaRaw === '' ? null : (int)$idEmpresaRaw;
        $desde      = $this->fechaPost('vigente_desde');
        $hasta      = $this->fechaPost('vigente_hasta');
        $hastaRaw   = trim((string)$this->request->getPost('vigente_hasta'));
        $activo     = (int)$this->request->getPost('activo') === 1 ? 1 : 0;
        $pausarSla  = (int)$this->request->getPost('pausar_en_espera') === 1 ? 1 : 0;
        $reglasPost = $this->request->getPost('reglas');

        if ($nombre === '' || mb_strlen($nombre) > 100) {
            session()->setFlashdata('error', 'El nombre de la política es obligatorio (máximo 100 caracteres).');
            return redirect()->to('/configuracion');
        }
        if ($desde === null) {
            session()->setFlashdata('error', 'La fecha "vigente desde" es obligatoria y debe ser válida.');
            return redirect()->to('/configuracion');
        }
        if ($hastaRaw !== '' && $hasta === null) {
            session()->setFlashdata('error', 'La fecha "vigente hasta" no es válida.');
            return redirect()->to('/configuracion');
        }
        if ($hasta !== null && $hasta < $desde) {
            session()->setFlashdata('error', 'La fecha "vigente hasta" no puede ser anterior a "vigente desde".');
            return redirect()->to('/configuracion');
        }
        if ($idArea !== null) {
            $area = (new AreaModel())->find($idArea);
            if ($area === null) {
                session()->setFlashdata('error', 'El área seleccionada no existe.');
                return redirect()->to('/configuracion');
            }
        }
        if ($idEmpresa !== null) {
            $empresa = (new EmpresaModel())->find($idEmpresa);
            if ($empresa === null || ($empresa['estado'] ?? '') !== 'activa') {
                session()->setFlashdata('error', 'La empresa seleccionada no existe o está inactiva.');
                return redirect()->to('/configuracion');
            }
        }

        // Dos políticas activas del mismo alcance con fechas superpuestas harían
        // ambiguo el SLA del ticket. Se rechaza antes de escribir nada.
        if ($activo === 1) {
            $conflicto = \Config\Database::connect()->query(
                'SELECT nombre FROM sla_politicas
                 WHERE activo = 1 AND id_politica <> ?
                   AND id_area <=> ?
                   AND id_empresa <=> ?
                   AND (vigente_hasta IS NULL OR vigente_hasta >= ?)
                   AND vigente_desde <= ?
                 LIMIT 1',
                [$idPolitica, $idArea, $idEmpresa, $desde, $hasta ?? '9999-12-31']
            )->getRowArray();

            if ($conflicto !== null) {
                session()->setFlashdata('error', 'Ya existe una política activa para el mismo alcance con fechas superpuestas («' . $conflicto['nombre'] . '»). Desactívala o ajusta la vigencia.');
                return redirect()->to('/configuracion');
            }
        }

        // No se puede dejar el sistema sin ninguna política vigente: una edición
        // que desactive la última (o la deje fuera de fecha) rompería el SLA.
        if ($idPolitica > 0) {
            $actualGuard = (new SlaPoliticaModel())->find($idPolitica);
            $nuevaVigencia = [
                'activo'        => $activo,
                'vigente_desde' => $desde,
                'vigente_hasta' => $hasta,
            ];
            if ($actualGuard !== null
                && $this->estaVigente($actualGuard)
                && !$this->estaVigente($nuevaVigencia)
                && !$this->hayOtraPoliticaVigente(
                    $idPolitica,
                    $actualGuard['id_empresa'] !== null ? (int)$actualGuard['id_empresa'] : null,
                    $actualGuard['id_area'] !== null ? (int)$actualGuard['id_area'] : null
                )) {
                session()->setFlashdata('error', 'No puedes dejar el sistema sin una política vigente. Activa o crea otra antes de desactivar esta o cambiar su vigencia.');
                return redirect()->to('/configuracion');
            }
        }

        // Reglas: deben existir para todas las prioridades del catálogo.
        $prioridades = (new PrioridadModel())->findAll();
        if (!is_array($reglasPost) || $prioridades === []) {
            session()->setFlashdata('error', 'Debes completar los tiempos de todas las prioridades.');
            return redirect()->to('/configuracion');
        }

        $reglas = [];
        foreach ($prioridades as $prioridad) {
            $idPrioridad = (int)$prioridad['id_prioridad'];
            $fila        = $reglasPost[$idPrioridad] ?? null;

            // Horas + minutos de los desplegables; se guardan siempre en minutos.
            $respuesta  = $this->minutosRegla($fila, 'respuesta', false);
            $resolucion = $this->minutosRegla($fila, 'resolucion', false);

            if ($respuesta === null || $respuesta < 1 || $respuesta > self::MAX_MINUTOS) {
                session()->setFlashdata('error', "Indica la respuesta de la prioridad {$prioridad['nombre']} con horas y minutos (mínimo 1 minuto, máximo " . self::MAX_HORAS . ' h).');
                return redirect()->to('/configuracion');
            }
            if ($resolucion === null || $resolucion < 1 || $resolucion > self::MAX_MINUTOS) {
                session()->setFlashdata('error', "Indica la resolución de la prioridad {$prioridad['nombre']} con horas y minutos (mínimo 1 minuto, máximo " . self::MAX_HORAS . ' h).');
                return redirect()->to('/configuracion');
            }
            if ($respuesta >= $resolucion) {
                session()->setFlashdata('error', "En la prioridad {$prioridad['nombre']}, la respuesta debe ser menor que la resolución.");
                return redirect()->to('/configuracion');
            }

            // El OLA es opcional por nivel: sin horas = pendiente de definición.
            // No se rellenan valores por defecto ni porcentajes.
            $olas = [];
            foreach ([1 => 'ola_n1', 2 => 'ola_n2', 3 => 'ola_n3'] as $nivel => $campo) {
                $minutos = $this->minutosRegla($fila, $campo, true);
                if ($minutos === null) {
                    $olas[$nivel] = null;
                    continue;
                }
                if ($minutos < 1 || $minutos > self::MAX_MINUTOS) {
                    session()->setFlashdata('error', "El OLA N{$nivel} de la prioridad {$prioridad['nombre']} debe ser mayor que 0, o quedar vacío si aún no está definido (máximo " . self::MAX_HORAS . ' h).');
                    return redirect()->to('/configuracion');
                }
                // Un OLA mayor que la resolución del SLA nunca podría cumplirse:
                // el vencimiento efectivo se recorta al SLA y el valor queda sin efecto.
                if ($minutos > $resolucion) {
                    session()->setFlashdata('error', "El OLA N{$nivel} de la prioridad {$prioridad['nombre']} (" . formato_minutos($minutos) . ') no puede superar la resolución del SLA (' . formato_minutos($resolucion) . ').');
                    return redirect()->to('/configuracion');
                }
                $olas[$nivel] = $minutos;
            }

            $reglas[] = [
                'id_prioridad'       => $idPrioridad,
                'minutos_respuesta'  => $respuesta,
                'minutos_resolucion' => $resolucion,
                'minutos_ola_n1'     => $olas[1],
                'minutos_ola_n2'     => $olas[2],
                'minutos_ola_n3'     => $olas[3],
            ];
        }

        $modelo      = new SlaPoliticaModel();
        $reglasModel = new SlaPoliticaReglaModel();
        $antesPolitica = null;
        if ($idPolitica > 0) {
            $antesPolitica = $modelo->find($idPolitica);
            if ($antesPolitica !== null) {
                $antesPolitica['reglas'] = $reglasModel->porPolitica($idPolitica);
            }
        }

        $datos  = [
            'nombre'           => $nombre,
            'id_area'          => $idArea,
            'id_empresa'       => $idEmpresa,
            'vigente_desde'    => $desde,
            'vigente_hasta'    => $hasta,
            'activo'           => $activo,
            'pausar_en_espera' => $pausarSla,
            'fecha_actualizacion' => date('Y-m-d H:i:s'),
        ];

        // La política y sus reglas se guardan juntas: si algo falla, no queda
        // una política sin plazos (lo que obligaría a usar el catálogo heredado).
        $db = \Config\Database::connect();
        $db->transBegin();

        try {
            if ($idPolitica > 0) {
                $actual = $modelo->find($idPolitica);
                if ($actual === null) {
                    $db->transRollback();
                    session()->setFlashdata('error', 'La política indicada no existe.');
                    return redirect()->to('/configuracion');
                }

                // El alcance (empresa y área) no se cambia: los reportes históricos
                // dejarían de ser confiables si una política cambiara de alcance.
                $datos['id_area'] = $actual['id_area'];
                $datos['id_empresa'] = $actual['id_empresa'];
                if ($modelo->update($idPolitica, $datos) === false) {
                    throw new \RuntimeException('No se pudo actualizar la política.');
                }
            } else {
                $datos['id_usuario_creacion'] = (int)session()->get('id_usuario');
                $datos['fecha_creacion']      = date('Y-m-d H:i:s');
                $nuevoId = $modelo->insert($datos);
                if ($nuevoId === false) {
                    throw new \RuntimeException('No se pudo crear la política.');
                }
                $idPolitica = (int)$nuevoId;
            }

            $reglasModel->where('id_politica', $idPolitica)->delete();
            foreach ($reglas as &$regla) {
                $regla['id_politica'] = $idPolitica;
            }
            unset($regla);
            if ($reglasModel->insertBatch($reglas) === false) {
                throw new \RuntimeException('No se pudieron guardar las reglas de la política.');
            }

            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'No se pudo guardar la política de SLA: ' . $e->getMessage());
            session()->setFlashdata('error', 'No se pudo guardar la política de SLA. Inténtalo nuevamente.');
            return redirect()->to('/configuracion');
        }

        $despuesPolitica = $modelo->find($idPolitica);
        if ($despuesPolitica !== null) {
            $despuesPolitica['reglas'] = $reglasModel->porPolitica($idPolitica);
        }
        $this->registrarHistorial(
            'politica',
            $idPolitica,
            $antesPolitica === null ? 'crear' : 'editar',
            $antesPolitica === null ? null : 'politica',
            $antesPolitica,
            $despuesPolitica,
            $nombre
        );

        session()->setFlashdata('success', 'Política de SLA/OLA guardada. Los tickets nuevos conservan su configuración original; los históricos no se modifican.');
        return redirect()->to('/configuracion');
    }

    public function estadoSla()
    {
        if ($r = $this->soloAdmin()) return $r;

        $id     = (int)$this->request->getPost('id_politica');
        $activo = (int)$this->request->getPost('activo') === 1 ? 1 : 0;
        $modelo = new SlaPoliticaModel();
        $actual = $modelo->find($id);

        if ($actual === null) {
            session()->setFlashdata('error', 'La política indicada no existe.');
            return redirect()->to('/configuracion');
        }

        // Nunca dejar un alcance sin una política activa y vigente.
        if ($activo === 0 && $this->estaVigente($actual) && !$this->hayOtraPoliticaVigente(
            $id,
            $actual['id_empresa'] !== null ? (int)$actual['id_empresa'] : null,
            $actual['id_area'] !== null ? (int)$actual['id_area'] : null
        )) {
            session()->setFlashdata('error', 'No puedes desactivar la última política vigente de ese alcance. Activa o crea otra antes.');
            return redirect()->to('/configuracion');
        }

        $modelo->update($id, ['activo' => $activo, 'fecha_actualizacion' => date('Y-m-d H:i:s')]);
        $this->registrarHistorial(
            'politica',
            $id,
            $activo ? 'activar' : 'desactivar',
            'activo',
            (int)$actual['activo'],
            $activo,
            $actual['nombre'] ?? null
        );

        session()->setFlashdata('success', $activo ? 'Política activada.' : 'Política desactivada. Los tickets existentes no se ven afectados.');
        return redirect()->to('/configuracion');
    }

    /**
     * Crea o edita un área y su puntuación (peso) en el cálculo de prioridad.
     *
     * No se eliminan áreas: se desactivan para no romper la referencia de los
     * tickets y de las políticas de SLA históricas. La puntuación va de 1 a 3.
     */
    public function guardarArea()
    {
        if ($r = $this->soloAdmin()) return $r;

        $id         = (int)$this->request->getPost('id_area');
        $nombre     = trim((string)$this->request->getPost('nombre'));
        $puntuacion = (int)$this->request->getPost('puntuacion');
        $idEmpresa  = (int)$this->request->getPost('id_empresa');
        $estado     = (int)$this->request->getPost('activo') === 1 ? 'activo' : 'inactivo';
        $modelo     = new AreaModel();

        if ($nombre === '' || mb_strlen($nombre) > 100) {
            session()->setFlashdata('error', 'El nombre del área es obligatorio (máximo 100 caracteres).');
            return redirect()->to('/configuracion#tab-areas');
        }
        if ($puntuacion < 1 || $puntuacion > 3) {
            session()->setFlashdata('error', 'La puntuación del área debe estar entre 1 y 3.');
            return redirect()->to('/configuracion#tab-areas');
        }
        if ($idEmpresa <= 0 || !(new EmpresaModel())->activa($idEmpresa)) {
            session()->setFlashdata('error', 'Selecciona una empresa activa para el área.');
            return redirect()->to('/configuracion#tab-areas');
        }

        $duplicada = $modelo->where('nombre', $nombre)->where('id_empresa', $idEmpresa)->where('id_area !=', $id)->first();
        if ($duplicada !== null) {
            session()->setFlashdata('error', 'Ya existe un área con ese nombre.');
            return redirect()->to('/configuracion#tab-areas');
        }

        $antesArea = null;
        if ($id > 0) {
            $actual = $modelo->find($id);
            if ($actual === null) {
                session()->setFlashdata('error', 'El área indicada no existe.');
                return redirect()->to('/configuracion#tab-areas');
            }
            if ($estado === 'inactivo' && $actual['estado'] === 'activo'
                && $modelo->where('id_empresa', $idEmpresa)->where('estado', 'activo')->countAllResults() <= 1) {
                session()->setFlashdata('error', 'No puedes desactivar la última área activa de la empresa: sus solicitantes no podrían crear tickets.');
                return redirect()->to('/configuracion#tab-areas');
            }
            $antesArea = $actual;
            $modelo->update($id, ['nombre' => $nombre, 'puntuacion' => $puntuacion, 'estado' => $estado, 'id_empresa' => $idEmpresa]);
        } else {
            $id = (int)$modelo->insert(['nombre' => $nombre, 'puntuacion' => $puntuacion, 'estado' => $estado, 'id_empresa' => $idEmpresa]);
        }

        $this->registrarHistorial(
            'area',
            $id,
            $antesArea === null ? 'crear' : 'editar',
            $antesArea === null ? null : 'area',
            $antesArea,
            $modelo->find($id),
            $nombre
        );

        session()->setFlashdata('success', 'Área guardada. La puntuación se usará en la prioridad de los tickets nuevos.');
        return redirect()->to('/configuracion#tab-areas');
    }

    public function estadoArea()
    {
        if ($r = $this->soloAdmin()) return $r;

        $id     = (int)$this->request->getPost('id_area');
        $nuevo  = (int)$this->request->getPost('activo') === 1 ? 'activo' : 'inactivo';
        $modelo = new AreaModel();
        $area   = $modelo->find($id);

        if ($area === null) {
            session()->setFlashdata('error', 'El área indicada no existe.');
            return redirect()->to('/configuracion#tab-areas');
        }
        if ($nuevo === 'inactivo' && $area['estado'] === 'activo'
            && $modelo->where('estado', 'activo')->countAllResults() <= 1) {
            session()->setFlashdata('error', 'No puedes desactivar la última área activa: los solicitantes no podrían crear tickets.');
            return redirect()->to('/configuracion#tab-areas');
        }

        $modelo->update($id, ['estado' => $nuevo]);
        $this->registrarHistorial(
            'area',
            $id,
            $nuevo === 'activo' ? 'activar' : 'desactivar',
            'estado',
            $area['estado'],
            $nuevo,
            $area['nombre'] ?? null
        );

        session()->setFlashdata('success', $nuevo === 'activo'
            ? 'Área activada.'
            : 'Área desactivada. Los tickets y políticas históricas se conservan.');
        return redirect()->to('/configuracion#tab-areas');
    }

    /**
     * Crea o edita una empresa. No se eliminan: se activan o desactivan.
     */
    public function guardarEmpresa()
    {
        if ($r = $this->soloAdmin()) return $r;

        $id          = (int)$this->request->getPost('id_empresa');
        $nombre      = trim((string)$this->request->getPost('nombre'));
        $nombreCorto = trim((string)$this->request->getPost('nombre_corto'));
        $estado      = (int)$this->request->getPost('activo') === 1 ? 'activa' : 'inactiva';
        $modelo      = new EmpresaModel();

        if ($nombre === '' || mb_strlen($nombre) > 150) {
            session()->setFlashdata('error', 'El nombre de la empresa es obligatorio (máximo 150 caracteres).');
            return redirect()->to('/configuracion#tab-empresas');
        }
        if ($nombreCorto !== '' && mb_strlen($nombreCorto) > 50) {
            session()->setFlashdata('error', 'El nombre corto puede tener como máximo 50 caracteres.');
            return redirect()->to('/configuracion#tab-empresas');
        }

        $duplicada = $modelo->where('nombre', $nombre)->where('id_empresa !=', $id)->first();
        if ($duplicada !== null) {
            session()->setFlashdata('error', 'Ya existe una empresa con ese nombre.');
            return redirect()->to('/configuracion#tab-empresas');
        }

        $ahora = date('Y-m-d H:i:s');
        $antes = null;

        if ($id > 0) {
            $actual = $modelo->find($id);
            if ($actual === null) {
                session()->setFlashdata('error', 'La empresa indicada no existe.');
                return redirect()->to('/configuracion#tab-empresas');
            }
            $antes = $actual;
            $modelo->update($id, [
                'nombre'              => $nombre,
                'nombre_corto'        => $nombreCorto !== '' ? $nombreCorto : null,
                'estado'              => $estado,
                'fecha_actualizacion' => $ahora,
            ]);
        } else {
            $id = (int)$modelo->insert([
                'nombre'              => $nombre,
                'nombre_corto'        => $nombreCorto !== '' ? $nombreCorto : null,
                'estado'              => $estado,
                'fecha_creacion'      => $ahora,
                'fecha_actualizacion' => $ahora,
            ]);
        }

        $this->registrarHistorial(
            'empresa',
            $id,
            $antes === null ? 'crear' : 'editar',
            $antes === null ? null : 'empresa',
            $antes,
            $modelo->find($id),
            $nombre
        );

        session()->setFlashdata('success', 'Empresa guardada. Los usuarios y tickets nuevos usarán su contrato SLA.');
        return redirect()->to('/configuracion#tab-empresas');
    }

    public function estadoEmpresa()
    {
        if ($r = $this->soloAdmin()) return $r;

        $id     = (int)$this->request->getPost('id_empresa');
        $estado = (int)$this->request->getPost('activo') === 1 ? 'activa' : 'inactiva';
        $modelo = new EmpresaModel();
        $actual = $modelo->find($id);

        if ($actual === null) {
            session()->setFlashdata('error', 'La empresa indicada no existe.');
            return redirect()->to('/configuracion#tab-empresas');
        }

        $modelo->update($id, ['estado' => $estado, 'fecha_actualizacion' => date('Y-m-d H:i:s')]);
        $this->registrarHistorial(
            'empresa',
            $id,
            $estado === 'activa' ? 'activar' : 'desactivar',
            'estado',
            $actual['estado'],
            $estado,
            $actual['nombre'] ?? null
        );

        session()->setFlashdata('success', $estado === 'activa'
            ? 'Empresa activada.'
            : 'Empresa desactivada. No se permitirán nuevos usuarios ni tickets para ella; los existentes siguen su curso.');
        return redirect()->to('/configuracion#tab-empresas');
    }

    public function guardarMotivo()
    {
        if ($r = $this->soloAdmin()) return $r;

        $id     = (int)$this->request->getPost('id_motivo');
        $nombre = trim((string)$this->request->getPost('nombre'));
        $orden  = (int)$this->request->getPost('orden');
        $activo = (int)$this->request->getPost('activo') === 1 ? 1 : 0;
        $modelo = new MotivoEsperaModel();

        if ($nombre === '' || mb_strlen($nombre) > 100) {
            session()->setFlashdata('error', 'El nombre del motivo es obligatorio (máximo 100 caracteres).');
            return redirect()->to('/configuracion');
        }
        if ($orden < 0 || $orden > 999) {
            session()->setFlashdata('error', 'El orden del motivo debe estar entre 0 y 999.');
            return redirect()->to('/configuracion');
        }

        $duplicado = $modelo->where('nombre', $nombre)->where('id_motivo !=', $id)->first();
        if ($duplicado !== null) {
            session()->setFlashdata('error', 'Ya existe un motivo de espera con ese nombre.');
            return redirect()->to('/configuracion');
        }

        $antesMotivo = null;
        if ($id > 0) {
            $actual = $modelo->find($id);
            if ($actual === null) {
                session()->setFlashdata('error', 'El motivo indicado no existe.');
                return redirect()->to('/configuracion');
            }
            if ((int)$actual['es_sistema'] === 1) {
                session()->setFlashdata('error', 'El motivo de sistema (proveedor) no se edita ni se desactiva.');
                return redirect()->to('/configuracion');
            }
            $antesMotivo = $actual;
            $modelo->update($id, ['nombre' => $nombre, 'orden' => $orden, 'activo' => $activo]);
        } else {
            $id = (int)$modelo->insert(['nombre' => $nombre, 'orden' => $orden, 'activo' => $activo, 'es_sistema' => 0]);
        }

        $this->registrarHistorial(
            'motivo',
            $id,
            $antesMotivo === null ? 'crear' : 'editar',
            $antesMotivo === null ? null : 'motivo',
            $antesMotivo,
            $modelo->find($id),
            $nombre
        );

        session()->setFlashdata('success', 'Motivo de espera guardado.');
        return redirect()->to('/configuracion');
    }

    public function estadoMotivo()
    {
        if ($r = $this->soloAdmin()) return $r;

        $id     = (int)$this->request->getPost('id_motivo');
        $activo = (int)$this->request->getPost('activo') === 1 ? 1 : 0;
        $modelo = new MotivoEsperaModel();
        $motivo = $modelo->find($id);

        if ($motivo === null) {
            session()->setFlashdata('error', 'El motivo indicado no existe.');
            return redirect()->to('/configuracion');
        }
        if ((int)$motivo['es_sistema'] === 1 && $activo === 0) {
            session()->setFlashdata('error', 'El motivo de sistema (proveedor) no se puede desactivar.');
            return redirect()->to('/configuracion');
        }

        $modelo->update($id, ['activo' => $activo]);
        $this->registrarHistorial(
            'motivo',
            $id,
            $activo ? 'activar' : 'desactivar',
            'activo',
            (int)$motivo['activo'],
            $activo,
            $motivo['nombre'] ?? null
        );

        session()->setFlashdata('success', $activo ? 'Motivo activado.' : 'Motivo desactivado. Los registros históricos se conservan.');
        return redirect()->to('/configuracion');
    }
}
