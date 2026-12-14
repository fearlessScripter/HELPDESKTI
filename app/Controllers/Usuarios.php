<?php

namespace App\Controllers;

use App\Models\UsuarioModel;
use App\Models\AreaModel;
use App\Models\EmpresaModel;
use App\Models\NotificacionModel;
use App\Models\TicketModel;

class Usuarios extends BaseController
{
    protected UsuarioModel $usuarioModel;
    protected AreaModel $areaModel;
    protected NotificacionModel $notifModel;

    public function __construct()
    {
        $this->usuarioModel = new UsuarioModel();
        $this->areaModel    = new AreaModel();
        $this->notifModel   = new NotificacionModel();
    }

    /**
     * Verifica sesión de Administrador. Devuelve una redirección si no corresponde.
     */
    private function soloAdmin()
    {
        $session = session();
        if (!$session->get('isLoggedIn')) return redirect()->to('/auth');
        if ($session->get('rol') !== 'Administrador') return redirect()->to('/dashboard');
        return null;
    }

    public function index()
    {
        if ($r = $this->soloAdmin()) return $r;

        $session   = session();
        $idUsuario = (int)$session->get('id_usuario');

        $filtros = [
            'q'          => trim((string)$this->request->getGet('q')),
            'id_rol'     => (int)$this->request->getGet('id_rol'),
            'nivel'      => in_array((int)$this->request->getGet('nivel'), [1, 2, 3], true) ? (int)$this->request->getGet('nivel') : 0,
            'id_area'    => (string)$this->request->getGet('id_area'),
            'id_empresa' => (int)$this->request->getGet('id_empresa'),
            'estado'     => in_array($this->request->getGet('estado'), ['activo', 'inactivo'], true) ? $this->request->getGet('estado') : '',
            'por_pagina' => $this->porPaginaGet(),
        ];

        $query = $this->usuarioModel->select('usuarios.*, roles.nombre as rol_nombre, areas_departamentos.nombre as area_nombre, empresas.nombre as empresa_nombre')
                                    ->join('roles', 'roles.id_rol = usuarios.id_rol')
                                    ->join('areas_departamentos', 'areas_departamentos.id_area = usuarios.id_area', 'left')
                                    ->join('empresas', 'empresas.id_empresa = usuarios.id_empresa', 'left');

        if ($filtros['q'] !== '') {
            aplicar_busqueda($query, $filtros['q'], [
                'usuarios.nombre_completo',
                'usuarios.correo',
                'roles.nombre',
                'areas_departamentos.nombre',
                'empresas.nombre',
            ]);
        }
        if ($filtros['id_rol']) {
            $query->where('usuarios.id_rol', $filtros['id_rol']);
        }
        if ($filtros['nivel']) {
            $query->where('usuarios.nivel_soporte', $filtros['nivel']);
        }
        if ($filtros['id_area'] === 'sin') {
            $query->where('usuarios.id_area IS NULL');
        } elseif ((int)$filtros['id_area']) {
            $query->where('usuarios.id_area', (int)$filtros['id_area']);
        }
        if ($filtros['estado'] !== '') {
            $query->where('usuarios.estado', $filtros['estado']);
        }
        if ($filtros['id_empresa']) {
            $query->where('usuarios.id_empresa', $filtros['id_empresa']);
        }

        $usuarios = $query->orderBy('usuarios.estado', 'ASC') // activos primero
                          ->orderBy('usuarios.nombre_completo', 'ASC')
                          ->paginate($filtros['por_pagina']);

        $data = [
            'id_usuario'     => $idUsuario,
            'nombre'         => $session->get('nombre_completo'),
            'rol'            => $session->get('rol'),
            'usuarios'       => $usuarios,
            'pager'          => $this->usuarioModel->pager,
            'filtros'        => $filtros,
            'areas'          => $this->areaModel->getActivas(),
            'empresas'       => (new EmpresaModel())->getTodas(),
            'cargas'         => (new TicketModel())->cargaPorTecnico(),
            'enProceso'      => (new TicketModel())->conteoEnProcesoPorTecnico(),
            'capacidadNivel' => config(\Config\Enrutamiento::class)->capacidadPorNivel,
            'notificaciones' => $this->notifModel->getPorUsuario($idUsuario, 5),
            'conteoNoLeidas' => $this->notifModel->getConteoNoLeidas($idUsuario),
        ];

        return view('usuarios/index', $data);
    }

    public function crear()
    {
        if ($r = $this->soloAdmin()) return $r;
        $session = session();

        $nombreCompleto = trim((string)$this->request->getPost('nombre_completo'));
        $correo         = trim((string)$this->request->getPost('correo'));
        $password       = (string)$this->request->getPost('password');
        $idRol          = (int)$this->request->getPost('id_rol');
        $idArea         = (int)$this->request->getPost('id_area');
        $idEmpresa      = (int)$this->request->getPost('id_empresa');
        $nivelSoporte   = (int)$this->request->getPost('nivel_soporte');
        $capacidadRaw   = trim((string)$this->request->getPost('capacidad_maxima'));
        $disponible     = (string)$this->request->getPost('disponible') === '0' ? 0 : 1;

        if (empty($nombreCompleto) || empty($correo) || empty($password) || empty($idRol)) {
            $session->setFlashdata('error', 'Todos los campos obligatorios deben ser completados.');
            return redirect()->back();
        }

        if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || !in_array($idRol, [1, 2, 3], true)) {
            $session->setFlashdata('error', 'El correo o el rol indicado no es válido.');
            return redirect()->back();
        }

        if ($idRol === 3) {
            if ($idEmpresa <= 0 || !(new EmpresaModel())->activa($idEmpresa)) {
                $session->setFlashdata('error', 'Selecciona una empresa activa para el solicitante.');
                return redirect()->back();
            }
        } else {
            $idEmpresa = (new EmpresaModel())->idMatriz();
        }

        if ($idArea > 0) {
            $areaUsuario = $this->areaModel->where('id_area', $idArea)->where('estado', 'activo')->first();
            if ($areaUsuario === null || (int)($areaUsuario['id_empresa'] ?? 0) !== $idEmpresa) {
                $session->setFlashdata('error', 'El área seleccionada no es válida para la empresa del usuario.');
                return redirect()->back();
            }
        }

        if ($idRol === 2) {
            if (!in_array($nivelSoporte, [1, 2, 3], true)) {
                $session->setFlashdata('error', 'El nivel de soporte del técnico debe ser N1, N2 o N3.');
                return redirect()->back();
            }
            if ($capacidadRaw !== '' && (!ctype_digit($capacidadRaw) || (int)$capacidadRaw < 1 || (int)$capacidadRaw > 255)) {
                $session->setFlashdata('error', 'La capacidad máxima debe ser un número entre 1 y 255, o quedar vacía para usar la del nivel.');
                return redirect()->back();
            }
        } else {
            $nivelSoporte = 1;
            $capacidadRaw = '';
            $disponible   = 1;
        }

        if (strlen($password) < 6) {
            $session->setFlashdata('error', 'La contraseña debe tener al menos 6 caracteres.');
            return redirect()->back();
        }

        // Verificar correo duplicado
        if ($this->usuarioModel->where('correo', $correo)->first()) {
            $session->setFlashdata('error', 'El correo ya se encuentra registrado en el sistema.');
            return redirect()->back();
        }

        $now = date('Y-m-d H:i:s');
        $this->usuarioModel->insert([
            'id_rol'           => $idRol,
            'id_area'          => !empty($idArea) ? $idArea : null,
            'id_empresa'       => $idEmpresa,
            'nivel_soporte'    => $nivelSoporte,
            'capacidad_maxima' => $capacidadRaw !== '' ? (int)$capacidadRaw : null,
            'disponible'       => $disponible,
            'nombre_completo'  => $nombreCompleto,
            'correo'           => $correo,
            'password_hash'    => password_hash($password, PASSWORD_DEFAULT),
            'estado'           => 'activo',
            'fecha_creacion'   => $now,
        ]);

        $session->setFlashdata('success', "Usuario {$nombreCompleto} creado exitosamente.");
        return redirect()->to('/usuarios');
    }

    /**
     * Editar datos del usuario (nombre, correo, rol y área).
     */
    public function actualizar()
    {
        if ($r = $this->soloAdmin()) return $r;
        $session = session();

        $id             = (int)$this->request->getPost('id_usuario');
        $nombreCompleto = trim((string)$this->request->getPost('nombre_completo'));
        $correo         = trim((string)$this->request->getPost('correo'));
        $idRol          = (int)$this->request->getPost('id_rol');
        $idArea         = (int)$this->request->getPost('id_area');
        $idEmpresa      = (int)$this->request->getPost('id_empresa');
        $nivelSoporte   = (int)$this->request->getPost('nivel_soporte');
        $capacidadRaw   = trim((string)$this->request->getPost('capacidad_maxima'));
        $disponible     = (string)$this->request->getPost('disponible') === '0' ? 0 : 1;

        $usuario = $this->usuarioModel->find($id);
        if (!$usuario) {
            $session->setFlashdata('error', 'El usuario no existe.');
            return redirect()->back();
        }

        if (empty($nombreCompleto) || !filter_var($correo, FILTER_VALIDATE_EMAIL) || !in_array($idRol, [1, 2, 3], true)) {
            $session->setFlashdata('error', 'Revisa los datos: nombre, correo y rol son obligatorios y deben ser válidos.');
            return redirect()->back();
        }

        if ($idRol === 3) {
            if ($idEmpresa <= 0 || !(new EmpresaModel())->activa($idEmpresa)) {
                $session->setFlashdata('error', 'Selecciona una empresa activa para el solicitante.');
                return redirect()->back();
            }
        } else {
            $idEmpresa = (new EmpresaModel())->idMatriz();
        }

        if ($idArea > 0) {
            $areaUsuario = $this->areaModel->where('id_area', $idArea)->where('estado', 'activo')->first();
            if ($areaUsuario === null || (int)($areaUsuario['id_empresa'] ?? 0) !== $idEmpresa) {
                $session->setFlashdata('error', 'El área seleccionada no es válida para la empresa del usuario.');
                return redirect()->back();
            }
        }

        if ($this->usuarioModel->where('correo', $correo)->where('id_usuario !=', $id)->first()) {
            $session->setFlashdata('error', 'El correo ya pertenece a otro usuario.');
            return redirect()->back();
        }

        // El administrador no puede quitarse su propio rol (evita quedar sin acceso)
        if ($id === (int)$session->get('id_usuario') && $idRol !== (int)$usuario['id_rol']) {
            $session->setFlashdata('error', 'No puedes cambiar tu propio rol.');
            return redirect()->back();
        }

        // Un técnico con tickets en proceso no puede dejar de ser técnico
        if ((int)$usuario['id_rol'] === 2 && $idRol !== 2 && ($pendientes = $this->ticketsEnProceso($id)) > 0) {
            $session->setFlashdata('error', "No se puede cambiar el rol: el técnico tiene {$pendientes} ticket(s) En Proceso. Reasígnalos primero.");
            return redirect()->back();
        }

        if ($idRol === 2) {
            if (!in_array($nivelSoporte, [1, 2, 3], true)) {
                $session->setFlashdata('error', 'El nivel de soporte del técnico debe ser N1, N2 o N3.');
                return redirect()->back();
            }
            if ($capacidadRaw !== '' && (!ctype_digit($capacidadRaw) || (int)$capacidadRaw < 1 || (int)$capacidadRaw > 255)) {
                $session->setFlashdata('error', 'La capacidad máxima debe ser un número entre 1 y 255, o quedar vacía para usar la del nivel.');
                return redirect()->back();
            }

            // El nivel no puede cambiar mientras el técnico tenga tickets En Proceso:
            // quedaría un ticket asignado a un técnico de otro nivel.
            $nivelActual = (int)($usuario['nivel_soporte'] ?? 1);
            if ($nivelSoporte !== $nivelActual && ($pendientes = $this->ticketsEnProceso($id)) > 0) {
                $session->setFlashdata('error', "No se puede cambiar el nivel de {$nombreCompleto}: tiene {$pendientes} ticket(s) En Proceso en N{$nivelActual}. Escálalos o reasígnalos primero.");
                return redirect()->back();
            }
        } else {
            $nivelSoporte = 1;
            $capacidadRaw = '';
            $disponible   = 1;
        }

        $this->usuarioModel->update($id, [
            'nombre_completo'  => $nombreCompleto,
            'correo'           => $correo,
            'id_rol'           => $idRol,
            'id_area'          => $idArea ?: null,
            'id_empresa'       => $idEmpresa,
            'nivel_soporte'    => $nivelSoporte,
            'capacidad_maxima' => $capacidadRaw !== '' ? (int)$capacidadRaw : null,
            'disponible'       => $disponible,
        ]);

        $mensaje = "Datos de {$nombreCompleto} actualizados correctamente.";
        if ($idRol === 2 && $disponible === 0 && ($pendientes = $this->ticketsEnProceso($id)) > 0) {
            $mensaje .= " Quedó marcado como No disponible con {$pendientes} ticket(s) En Proceso: reasígnalos con el botón \"Asignar\".";
        }
        $session->setFlashdata('success', $mensaje);
        return redirect()->back();
    }

    /**
     * Activar / desactivar un usuario. Un usuario inactivo no puede iniciar sesión.
     */
    public function cambiarEstado()
    {
        if ($r = $this->soloAdmin()) return $r;
        $session = session();

        $id      = (int)$this->request->getPost('id_usuario');
        $accion  = (string)$this->request->getPost('accion');
        $usuario = $this->usuarioModel->find($id);

        if (!$usuario) {
            $session->setFlashdata('error', 'El usuario no existe.');
            return redirect()->back();
        }

        if ($id === (int)$session->get('id_usuario')) {
            $session->setFlashdata('error', 'No puedes deshabilitar tu propia cuenta.');
            return redirect()->back();
        }

        // El formulario indica el estado que se quiere, no "invertir el actual": así, si el envío
        // llega dos veces (doble clic, Atrás y reenviar), el segundo no deshace al primero.
        if (!in_array($accion, ['habilitar', 'deshabilitar'], true)) {
            $session->setFlashdata('error', 'Acción no válida. Vuelve a intentarlo desde la lista de usuarios.');
            return redirect()->back();
        }

        $nuevoEstado  = $accion === 'deshabilitar' ? 'inactivo' : 'activo';
        $mensajeExito = "Usuario {$usuario['nombre_completo']} " . ($nuevoEstado === 'activo' ? 'habilitado' : 'deshabilitado') . ' correctamente.';

        // Ya estaba en ese estado (envío repetido): no se cambia nada y se confirma igual
        if ($usuario['estado'] === $nuevoEstado) {
            $session->setFlashdata('success', $mensajeExito);
            return redirect()->back();
        }

        if ($nuevoEstado === 'inactivo' && (int)$usuario['id_rol'] === 2 && ($pendientes = $this->ticketsEnProceso($id)) > 0) {
            $session->setFlashdata('error', "No se puede deshabilitar a {$usuario['nombre_completo']}: tiene {$pendientes} ticket(s) En Proceso. Reasígnalos primero.");
            return redirect()->back();
        }

        $this->usuarioModel->update($id, ['estado' => $nuevoEstado]);

        $session->setFlashdata('success', $mensajeExito);
        return redirect()->back();
    }

    /**
     * El administrador asigna una nueva contraseña al usuario.
     */
    public function restablecerPassword()
    {
        if ($r = $this->soloAdmin()) return $r;
        $session = session();

        $id        = (int)$this->request->getPost('id_usuario');
        $password  = (string)$this->request->getPost('password');
        $confirmar = (string)$this->request->getPost('password_confirmar');

        $usuario = $this->usuarioModel->find($id);
        if (!$usuario) {
            $session->setFlashdata('error', 'El usuario no existe.');
            return redirect()->back();
        }

        if (strlen($password) < 6) {
            $session->setFlashdata('error', 'La nueva contraseña debe tener al menos 6 caracteres.');
            return redirect()->back();
        }

        if ($password !== $confirmar) {
            $session->setFlashdata('error', 'Las contraseñas no coinciden.');
            return redirect()->back();
        }

        $this->usuarioModel->update($id, ['password_hash' => password_hash($password, PASSWORD_DEFAULT)]);

        $session->setFlashdata('success', "Contraseña de {$usuario['nombre_completo']} restablecida correctamente.");
        return redirect()->back();
    }

    private function ticketsEnProceso(int $idTecnico): int
    {
        return (new TicketModel())->where('id_tecnico_asignado', $idTecnico)
                                  ->where('id_estado', 2)
                                  ->countAllResults();
    }
}
