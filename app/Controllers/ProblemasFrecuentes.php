<?php

namespace App\Controllers;

use App\Models\AtencionN0Model;
use App\Models\BaseConocimientoModel;
use App\Models\NotificacionModel;
use App\Models\ValoracionKbModel;

/**
 * "Problemas frecuentes": autoservicio de nivel N0.
 *
 * El solicitante busca en los artículos públicos de la base de conocimientos
 * antes de crear un ticket. Si un artículo resuelve su problema, se registra la
 * atención N0 (sin ticket) para poder medir cuánto trabajo evita el autoservicio.
 */
class ProblemasFrecuentes extends BaseController
{
    protected BaseConocimientoModel $kbModel;
    protected AtencionN0Model $atencionModel;
    protected NotificacionModel $notifModel;
    protected ValoracionKbModel $valoracionModel;

    public function __construct()
    {
        $this->kbModel      = new BaseConocimientoModel();
        $this->atencionModel = new AtencionN0Model();
        $this->notifModel   = new NotificacionModel();
        $this->valoracionModel = new ValoracionKbModel();
    }

    private function datosSesion(): ?array
    {
        $session = session();
        if (!$session->get('isLoggedIn')) {
            return null;
        }

        $idUsuario = (int)$session->get('id_usuario');

        return [
            'id_usuario'     => $idUsuario,
            'nombre'         => $session->get('nombre_completo'),
            'rol'            => $session->get('rol'),
            'notificaciones' => $this->notifModel->getPorUsuario($idUsuario, 5),
            'conteoNoLeidas' => $this->notifModel->getConteoNoLeidas($idUsuario),
        ];
    }

    /**
     * El Técnico no utiliza el autoservicio: tiene la Base de conocimientos.
     * Se le niega el acceso a toda la sección, incluso escribiendo la URL.
     */
    private function bloqueoTecnico(array $data)
    {
        if (($data['rol'] ?? '') === 'Técnico') {
            session()->setFlashdata('error', 'La sección Problemas frecuentes es de autoservicio para los solicitantes.');
            return redirect()->to('/dashboard');
        }
        return null;
    }

    /**
     * Listado de artículos públicos (N0) con búsqueda por texto.
     */
    public function index()
    {
        $data = $this->datosSesion();
        if (!$data) return redirect()->to('/auth');
        if ($r = $this->bloqueoTecnico($data)) return $r;

        $q = trim((string)$this->request->getGet('q'));

        $builder = $this->kbModel->where('es_publico', 1);
        if ($q !== '') {
            helper('busqueda');
            aplicar_busqueda($builder, $q, [
                'base_conocimientos.titulo',
                'base_conocimientos.contenido',
                'base_conocimientos.codigo_solucion',
            ]);
        }

        $data['q']        = $q;
        $data['articulos'] = $builder->orderBy('fecha_actualizacion', 'DESC')
            ->orderBy('id_solucion', 'DESC')
            ->paginate(10);
        $data['pager']    = $this->kbModel->pager;

        return view('problemas_frecuentes/index', $data);
    }

    /**
     * Detalle de un artículo. Los no públicos solo los ven Administrador y Técnico;
     * para el Solicitante responden 404 (no se revela que existen).
     */
    public function ver($id = null)
    {
        $data = $this->datosSesion();
        if (!$data) return redirect()->to('/auth');
        if ($r = $this->bloqueoTecnico($data)) return $r;

        $articulo = $this->kbModel->find((int)$id);
        if (!$articulo) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $esStaff = in_array($data['rol'], ['Administrador', 'Técnico'], true);
        if (empty($articulo['es_publico']) && !$esStaff) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $data['articulo'] = $articulo;
        $data['miValoracion'] = $this->valoracionModel
            ->where('id_articulo', (int)$articulo['id_solucion'])
            ->where('id_usuario', $data['id_usuario'])
            ->first();

        return view('problemas_frecuentes/ver', $data);
    }

    /**
     * Sugerencias para el formulario de nuevo ticket (JSON).
     * Solo artículos públicos: es lo que el solicitante puede resolver solo.
     */
    public function sugerencias()
    {
        $session = session();
        if (!$session->get('isLoggedIn')) {
            return $this->response->setStatusCode(401)->setJSON(['sugerencias' => []]);
        }
        // El Técnico no usa el autoservicio: no recibe sugerencias.
        if ($session->get('rol') === 'Técnico') {
            return $this->response->setJSON(['sugerencias' => []]);
        }

        $q = trim((string)$this->request->getGet('q'));
        if (mb_strlen($q) < 3) {
            return $this->response->setJSON(['sugerencias' => []]);
        }

        helper('busqueda');
        $builder = $this->kbModel->select('id_solucion, codigo_solucion, titulo')
            ->where('es_publico', 1);
        aplicar_busqueda($builder, $q, [
            'base_conocimientos.titulo',
            'base_conocimientos.contenido',
        ]);

        $filas = $builder->orderBy('fecha_actualizacion', 'DESC')
            ->limit(5)
            ->findAll();

        $sugerencias = array_map(static fn (array $a): array => [
            'id'     => (int)$a['id_solucion'],
            'codigo' => $a['codigo_solucion'],
            'titulo' => $a['titulo'],
            'url'    => base_url('/problemas-frecuentes/ver/' . (int)$a['id_solucion']),
        ], $filas);

        return $this->response->setJSON(['sugerencias' => $sugerencias]);
    }

    /**
     * Registra que un artículo resolvió el problema (atención N0, sin ticket).
     */
    public function resuelto()
    {
        $data = $this->datosSesion();
        if (!$data) return redirect()->to('/auth');
        if ($r = $this->bloqueoTecnico($data)) return $r;

        $idArticulo = (int)$this->request->getPost('id_articulo');
        $asunto     = trim((string)$this->request->getPost('asunto_texto'));

        $articulo = $this->kbModel->find($idArticulo);
        if (!$articulo) {
            session()->setFlashdata('error', 'El artículo indicado no existe.');
            return redirect()->to('/problemas-frecuentes');
        }

        $esStaff = in_array($data['rol'], ['Administrador', 'Técnico'], true);
        if (empty($articulo['es_publico']) && !$esStaff) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        // Una sola atención N0 por usuario/artículo/día; si ya existía, no se duplica.
        $this->atencionModel->registrarUtilHoy(
            $data['id_usuario'],
            $idArticulo,
            $asunto !== '' ? mb_substr($asunto, 0, 200) : null
        );

        // Encuesta de utilidad: queda registrada para medir la calidad del artículo.
        $this->valoracionModel->registrar($idArticulo, $data['id_usuario'], true);

        session()->setFlashdata('success', '¡Genial! Quedó registrado que la solución te sirvió. No necesitas crear un ticket.');
        return redirect()->to('/problemas-frecuentes');
    }

    /**
     * Registra que el artículo NO resolvió el problema y lleva al formulario de
     * ticket con el asunto del artículo precargado. La valoración negativa no
     * crea una atención N0 (no evitó trabajo), pero sí mide la calidad del KB.
     */
    public function noResuelto()
    {
        $data = $this->datosSesion();
        if (!$data) return redirect()->to('/auth');
        if ($r = $this->bloqueoTecnico($data)) return $r;

        $idArticulo = (int)$this->request->getPost('id_articulo');
        $asunto     = trim((string)$this->request->getPost('asunto_texto'));

        $articulo = $this->kbModel->find($idArticulo);
        if (!$articulo) {
            session()->setFlashdata('error', 'El artículo indicado no existe.');
            return redirect()->to('/problemas-frecuentes');
        }

        $esStaff = in_array($data['rol'], ['Administrador', 'Técnico'], true);
        if (empty($articulo['es_publico']) && !$esStaff) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $this->valoracionModel->registrar($idArticulo, $data['id_usuario'], false);
        // La última respuesta manda: si había marcado "sí" hoy, deja de contar como N0.
        $this->atencionModel->quitarUtilHoy($data['id_usuario'], $idArticulo);

        session()->setFlashdata('success', 'Gracias por tu opinión. Completa el ticket y te ayudamos a resolverlo.');
        $destino = '/tickets/nuevo';
        if ($asunto !== '') {
            $destino .= '?asunto=' . rawurlencode(mb_substr($asunto, 0, 200));
        }
        return redirect()->to($destino);
    }
}
