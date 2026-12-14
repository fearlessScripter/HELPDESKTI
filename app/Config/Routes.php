<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */

// Autenticación
$routes->get('/', 'Auth::index');
$routes->get('/auth', 'Auth::index');
$routes->post('/auth/login', 'Auth::login');
$routes->get('/logout', 'Auth::logout');

// Dashboard
$routes->get('/dashboard', 'Dashboard::index');

// Tickets: Vistas
$routes->get('/tickets/nuevo', 'Tickets::nuevo');
$routes->get('/tickets/cola', 'Tickets::cola');
$routes->get('/tickets/todos', 'Tickets::todos');
$routes->get('/tickets/mis-tickets', 'Tickets::misTickets');
$routes->get('/tickets/asignados', 'Tickets::asignados');
$routes->get('/tickets/pausas-pendientes', 'Tickets::pausasPendientes');
$routes->get('/tickets/detalles/(:segment)', 'Tickets::detalles/$1');
$routes->get('/tickets/detalles', 'Tickets::detalles');

// Tickets: Acciones del Ciclo de Vida
$routes->post('/tickets/crear', 'Tickets::crear');
$routes->post('/tickets/asignar', 'Tickets::asignar');
$routes->post('/tickets/reasignar', 'Tickets::reasignar');
$routes->post('/tickets/asignar-automatico', 'Tickets::asignarAutomatico');
$routes->get('/tickets/asignacion-automatica', 'Tickets::asignacionAutomatica');
$routes->post('/tickets/asignar-pendientes', 'Tickets::asignarPendientes');
$routes->post('/tickets/escalar', 'Tickets::escalar');
$routes->post('/tickets/escalar-proveedor', 'Tickets::escalarProveedor');
$routes->post('/tickets/cerrar-proveedor', 'Tickets::cerrarProveedor');
$routes->post('/tickets/poner-en-espera', 'Tickets::ponerEnEspera');
$routes->post('/tickets/solicitar-pausa', 'Tickets::solicitarPausa');
$routes->post('/tickets/pausa/aprobar', 'Tickets::aprobarPausa');
$routes->post('/tickets/pausa/rechazar', 'Tickets::rechazarPausa');
$routes->post('/tickets/reanudar', 'Tickets::reanudar');
$routes->post('/tickets/resolver', 'Tickets::resolver');
$routes->post('/tickets/cerrar', 'Tickets::cerrar');

// Base de Conocimientos
$routes->get('/base-conocimientos', 'BaseConocimientos::index');
$routes->post('/base-conocimientos/crear', 'BaseConocimientos::crear');
$routes->post('/base-conocimientos/actualizar', 'BaseConocimientos::actualizar');

// Problemas frecuentes (autoservicio N0)
$routes->get('/problemas-frecuentes', 'ProblemasFrecuentes::index');
$routes->get('/problemas-frecuentes/ver/(:num)', 'ProblemasFrecuentes::ver/$1');
$routes->get('/problemas-frecuentes/sugerencias', 'ProblemasFrecuentes::sugerencias');
$routes->post('/problemas-frecuentes/resuelto', 'ProblemasFrecuentes::resuelto');
$routes->post('/problemas-frecuentes/no-resuelto', 'ProblemasFrecuentes::noResuelto');

// Perfil (preferencias del usuario conectado)
$routes->post('/perfil/tema', 'Perfil::tema');

// Notificaciones
$routes->get('/notificaciones/estado', 'Notificaciones::estado');
$routes->get('/notificaciones/leer/(:num)', 'Notificaciones::leer/$1');
$routes->post('/notificaciones/leer-todas', 'Notificaciones::leerTodas');

// Usuarios y Reportes
$routes->get('/usuarios', 'Usuarios::index');
$routes->post('/usuarios/crear', 'Usuarios::crear');
$routes->post('/usuarios/actualizar', 'Usuarios::actualizar');
$routes->post('/usuarios/estado', 'Usuarios::cambiarEstado');
$routes->post('/usuarios/password', 'Usuarios::restablecerPassword');
$routes->get('/reportes', 'Reportes::index');

// Configuración (solo Administrador)
$routes->get('/configuracion', 'Configuracion::index');
$routes->post('/configuracion/actualizar', 'Configuracion::actualizar');
$routes->post('/configuracion/sla/guardar', 'Configuracion::guardarSla');
$routes->post('/configuracion/sla/estado', 'Configuracion::estadoSla');
$routes->post('/configuracion/areas/guardar', 'Configuracion::guardarArea');
$routes->post('/configuracion/areas/estado', 'Configuracion::estadoArea');
$routes->post('/configuracion/motivos/guardar', 'Configuracion::guardarMotivo');
$routes->post('/configuracion/motivos/estado', 'Configuracion::estadoMotivo');
$routes->post('/configuracion/empresas/guardar', 'Configuracion::guardarEmpresa');
$routes->post('/configuracion/empresas/estado', 'Configuracion::estadoEmpresa');
