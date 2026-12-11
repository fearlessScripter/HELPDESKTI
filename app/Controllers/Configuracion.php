<?php

namespace App\Controllers;

use App\Models\AreaModel;
use App\Models\ConfiguracionModel;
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
            'areas'      => (new AreaModel())->orderBy('nombre', 'ASC')->findAll(),
            'motivos'    => (new MotivoEsperaModel())->getTodos(),
            'metaSla'    => $config->entero('reportes.meta_sla', 90),
            'metaOla'    => $config->entero('reportes.meta_ola', 90),
            'avisoSla'   => $config->entero('sla.aviso_porcentaje', 75),
            'avisoOla'   => $config->entero('ola.aviso_porcentaje', (int)config(Enrutamiento::class)->olaAvisoPorcentaje),
            // Tope de horas compartido con el formulario de políticas.
            'maxHoras'   => self::MAX_HORAS,
            // Valores técnicos del modelo de niveles, solo para mostrarlos en modo lectura.
            'enrutamiento' => config(Enrutamiento::class),
        ]);
    }

    public function actualizar()
    {
        if ($r = $this->soloAdmin()) return $r;

        $metaSla  = (int)$this->request->getPost('meta_sla');
        $metaOla  = (int)$this->request->getPost('meta_ola');
        $avisoSla = (int)$this->request->getPost('aviso_sla');
        $avisoOla = (int)$this->request->getPost('aviso_ola');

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

        $config = new ConfiguracionModel();
        $config->actualizarValor('reportes.meta_sla', (string)$metaSla, 'reportes', 'Meta de cumplimiento del SLA (%)');
        $config->actualizarValor('reportes.meta_ola', (string)$metaOla, 'reportes', 'Meta de cumplimiento del OLA (%)');
        $config->actualizarValor('sla.aviso_porcentaje', (string)$avisoSla, 'sla', 'Porcentaje del plazo consumido para avisar "SLA por vencer"');
        $config->actualizarValor('ola.aviso_porcentaje', (string)$avisoOla, 'sla', 'Porcentaje del OLA consumido para avisar "OLA por vencer"');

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
        $desde      = $this->fechaPost('vigente_desde');
        $hasta      = $this->fechaPost('vigente_hasta');
        $hastaRaw   = trim((string)$this->request->getPost('vigente_hasta'));
        $activo     = (int)$this->request->getPost('activo') === 1 ? 1 : 0;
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

        // Dos políticas activas del mismo alcance con fechas superpuestas harían
        // ambiguo el SLA del ticket. Se rechaza antes de escribir nada.
        if ($activo === 1) {
            $conflicto = \Config\Database::connect()->query(
                'SELECT nombre FROM sla_politicas
                 WHERE activo = 1 AND id_politica <> ?
                   AND id_area <=> ?
                   AND (vigente_hasta IS NULL OR vigente_hasta >= ?)
                   AND vigente_desde <= ?
                 LIMIT 1',
                [$idPolitica, $idArea, $desde, $hasta ?? '9999-12-31']
            )->getRowArray();

            if ($conflicto !== null) {
                session()->setFlashdata('error', 'Ya existe una política activa para el mismo alcance con fechas superpuestas («' . $conflicto['nombre'] . '»). Desactívala o ajusta la vigencia.');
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

        $modelo = new SlaPoliticaModel();
        $datos  = [
            'nombre'           => $nombre,
            'id_area'          => $idArea,
            'vigente_desde'    => $desde,
            'vigente_hasta'    => $hasta,
            'activo'           => $activo,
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

                // El alcance (área) no se cambia: los reportes históricos dejarían
                // de ser confiables si una política cambiara de área.
                $datos['id_area'] = $actual['id_area'];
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

            $reglasModel = new SlaPoliticaReglaModel();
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

        session()->setFlashdata('success', 'Política de SLA/OLA guardada. Los tickets nuevos conservan su configuración original; los históricos no se modifican.');
        return redirect()->to('/configuracion');
    }

    public function estadoSla()
    {
        if ($r = $this->soloAdmin()) return $r;

        $id     = (int)$this->request->getPost('id_politica');
        $activo = (int)$this->request->getPost('activo') === 1 ? 1 : 0;
        $modelo = new SlaPoliticaModel();

        if ($modelo->find($id) === null) {
            session()->setFlashdata('error', 'La política indicada no existe.');
            return redirect()->to('/configuracion');
        }

        $modelo->update($id, ['activo' => $activo, 'fecha_actualizacion' => date('Y-m-d H:i:s')]);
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

        $duplicada = $modelo->where('nombre', $nombre)->where('id_area !=', $id)->first();
        if ($duplicada !== null) {
            session()->setFlashdata('error', 'Ya existe un área con ese nombre.');
            return redirect()->to('/configuracion#tab-areas');
        }

        if ($id > 0) {
            $actual = $modelo->find($id);
            if ($actual === null) {
                session()->setFlashdata('error', 'El área indicada no existe.');
                return redirect()->to('/configuracion#tab-areas');
            }
            if ($estado === 'inactivo' && $actual['estado'] === 'activo'
                && $modelo->where('estado', 'activo')->countAllResults() <= 1) {
                session()->setFlashdata('error', 'No puedes desactivar la última área activa: los solicitantes no podrían crear tickets.');
                return redirect()->to('/configuracion#tab-areas');
            }
            $modelo->update($id, ['nombre' => $nombre, 'puntuacion' => $puntuacion, 'estado' => $estado]);
        } else {
            $modelo->insert(['nombre' => $nombre, 'puntuacion' => $puntuacion, 'estado' => $estado]);
        }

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
        session()->setFlashdata('success', $nuevo === 'activo'
            ? 'Área activada.'
            : 'Área desactivada. Los tickets y políticas históricas se conservan.');
        return redirect()->to('/configuracion#tab-areas');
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
            $modelo->update($id, ['nombre' => $nombre, 'orden' => $orden, 'activo' => $activo]);
        } else {
            $modelo->insert(['nombre' => $nombre, 'orden' => $orden, 'activo' => $activo, 'es_sistema' => 0]);
        }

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
        session()->setFlashdata('success', $activo ? 'Motivo activado.' : 'Motivo desactivado. Los registros históricos se conservan.');
        return redirect()->to('/configuracion');
    }
}
