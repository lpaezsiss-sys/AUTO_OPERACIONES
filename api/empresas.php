<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

\Crm\Http::handle(static function () {
    $user = \Crm\Auth::requireUser();
    $method = \Crm\Http::method();
    $id = \Crm\Http::idParam();
    $body = \Crm\Http::body();
    if ($method === 'GET' && $id > 0) {
        return \Crm\Empresas::show($id);
    }
    if ($method === 'GET') {
        $rut = isset($_GET['rut']) ? trim((string) $_GET['rut']) : '';
        if ($rut !== '') {
            $emp = \Crm\Empresas::porRut($rut);
            return array('empresa' => $emp, 'existe' => $emp !== null);
        }
        return \Crm\Empresas::index();
    }
    if ($method === 'POST') {
        $accion = isset($body['action']) ? (string) $body['action'] : '';
        if ($accion === '' && isset($_GET['action'])) {
            $accion = (string) $_GET['action'];
        }
        $accion = crm_lower(trim($accion));
        if ($accion === 'prospecto' || $accion === 'alta_prospecto') {
            return \Crm\Empresas::altaProspecto($body, $user);
        }
        return \Crm\Empresas::store($body, $user);
    }
    if ($method === 'PUT' || $method === 'PATCH') {
        return \Crm\Empresas::update($id, \Crm\Http::body(), $user);
    }
    if ($method === 'DELETE') {
        return \Crm\Empresas::destroy($id);
    }
    \Crm\Http::fail('Método no permitido', 405);
    return array();
});
