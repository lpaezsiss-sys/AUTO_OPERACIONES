<?php

declare(strict_types=1);

namespace Crm;

use PDO;

final class Empresas
{
    /**
     * @return array
     */
    public static function index()
    {
        $q = crm_str(isset($_GET['q']) ? $_GET['q'] : '', 120);
        $estado = crm_str(isset($_GET['estado']) ? $_GET['estado'] : '', 20);
        $origen = crm_str(isset($_GET['origen']) ? $_GET['origen'] : '', 40);
        $industria = crm_str(isset($_GET['industria']) ? $_GET['industria'] : '', 80);
        $region = crm_str(isset($_GET['region']) ? $_GET['region'] : '', 80);
        $ejecutivoId = crm_int(isset($_GET['ejecutivo_id']) ? $_GET['ejecutivo_id'] : 0, 0);
        $conOpp = crm_int(isset($_GET['con_oportunidades_abiertas']) ? $_GET['con_oportunidades_abiertas'] : 0, 0);
        $sinSeg = crm_int(isset($_GET['sin_proximo_seguimiento']) ? $_GET['sin_proximo_seguimiento'] : 0, 0);
        $sinActDias = crm_int(isset($_GET['sin_actividad_dias']) ? $_GET['sin_actividad_dias'] : 0, 0);
        $hoy = date('Y-m-d 00:00:00');

        $sql = 'SELECT e.*, u.nombre AS ejecutivo_nombre,
                       (SELECT MIN(a.fecha_programada)
                          FROM crm_actividades a
                         WHERE a.empresa_id = e.id
                           AND a.estado = \'pendiente\'
                           AND a.fecha_programada IS NOT NULL
                           AND a.fecha_programada >= ?) AS proxima_seguimiento
                FROM crm_empresas e
                LEFT JOIN crm_usuarios u ON u.id = e.ejecutivo_id
                WHERE 1=1';
        $params = array($hoy);
        if ($q !== '') {
            $sql .= ' AND (e.razon_social LIKE ? OR e.nombre_fantasia LIKE ? OR e.rut LIKE ? OR e.email LIKE ?)';
            $like = '%' . $q . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        if ($estado !== '') {
            $sql .= ' AND e.estado = ?';
            $params[] = $estado;
        }
        if ($origen !== '') {
            $sql .= ' AND e.origen = ?';
            $params[] = $origen;
        }
        if ($industria !== '') {
            $sql .= ' AND e.industria = ?';
            $params[] = $industria;
        }
        if ($region !== '') {
            $sql .= ' AND e.region = ?';
            $params[] = $region;
        }
        if ($ejecutivoId > 0) {
            $sql .= ' AND e.ejecutivo_id = ?';
            $params[] = $ejecutivoId;
        }
        if ($conOpp === 1) {
            $sql .= ' AND EXISTS (
                SELECT 1 FROM crm_oportunidades o
                 WHERE o.empresa_id = e.id
                   AND o.etapa NOT IN (\'ganada\', \'perdida\')
            )';
        }
        if ($sinSeg === 1) {
            $sql .= ' AND NOT EXISTS (
                SELECT 1 FROM crm_actividades a
                 WHERE a.empresa_id = e.id
                   AND a.estado = \'pendiente\'
                   AND a.fecha_programada IS NOT NULL
                   AND a.fecha_programada >= ?
            )';
            $params[] = $hoy;
        }
        if ($sinActDias > 0) {
            if ($sinActDias > 365) {
                $sinActDias = 365;
            }
            $corte = date('Y-m-d H:i:s', strtotime('-' . $sinActDias . ' days'));
            $sql .= ' AND NOT EXISTS (
                SELECT 1 FROM crm_actividades a
                 WHERE a.empresa_id = e.id
                   AND COALESCE(a.fecha_completada, a.fecha_programada, a.creado_en, a.created_at) >= ?
            )';
            $params[] = $corte;
        }
        $sql .= ' ORDER BY e.razon_social ASC';
        $limit = crm_int(isset($_GET['limit']) ? $_GET['limit'] : 0, 0);
        if ($limit > 0) {
            if ($limit > 50) {
                $limit = 50;
            }
            $sql .= ' LIMIT ' . $limit;
        }
        $stmt = crm_pdo()->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array('empresas' => is_array($rows) ? $rows : array());
    }

    /**
     * @param string $rut
     * @return array|null
     */
    public static function porRut($rut)
    {
        $n = Rut::normalize($rut);
        if ($n === '') {
            return null;
        }
        $fmt = Rut::isValid($n) ? Rut::format($n) : $n;
        $stmt = crm_pdo()->prepare(
            'SELECT * FROM crm_empresas
             WHERE rut = ?
                OR REPLACE(REPLACE(REPLACE(UPPER(rut), \'.\', \'\'), \'-\', \'\'), \' \', \'\') = ?
             LIMIT 1'
        );
        $stmt->execute(array($fmt, $n));
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? $row : null;
    }

    /**
     * Alta mínima de prospecto (empresa + contacto opcional).
     *
     * @param array $body
     * @param array $user
     * @return array
     */
    public static function altaProspecto(array $body, array $user)
    {
        $rut = Rut::requireValid(isset($body['rut']) ? (string) $body['rut'] : '');
        $existente = self::porRut($rut);
        if ($existente) {
            Http::fail('Ya existe una empresa con este RUT', 409, array(
                'existente' => true,
                'empresa_id' => (int) $existente['id'],
                'empresa' => $existente,
            ));
        }

        $razon = crm_str(isset($body['razon_social']) ? $body['razon_social'] : '', 220);
        if ($razon === '') {
            Http::fail('La razón social es obligatoria');
        }
        $origen = isset($body['origen']) ? (string) $body['origen'] : 'prospeccion';
        if (trim($origen) === '') {
            $origen = 'prospeccion';
        }
        $origen = Catalog::inList($origen, Catalog::origenes(), 'origen');
        $canal = isset($body['canal']) ? (string) $body['canal'] : 'telefono';
        if (trim($canal) === '') {
            $canal = 'telefono';
        }
        $canal = Catalog::inList($canal, Catalog::canales(), 'canal');
        $telefono = crm_str(isset($body['telefono']) ? $body['telefono'] : '', 40);
        $whatsapp = crm_str(isset($body['whatsapp']) ? $body['whatsapp'] : '', 40);
        if ($whatsapp === '' && $canal === 'whatsapp' && $telefono !== '') {
            $whatsapp = $telefono;
        }
        $email = crm_str(isset($body['email']) ? $body['email'] : '', 190);
        $contactoNombre = crm_str(isset($body['contacto_nombre']) ? $body['contacto_nombre'] : (isset($body['nombre']) ? $body['nombre'] : ''), 120);
        $industria = crm_str(isset($body['industria']) ? $body['industria'] : '', 80);

        $pdo = crm_pdo();
        $pdo->beginTransaction();
        try {
            $emp = self::store(array(
                'rut' => $rut,
                'razon_social' => $razon,
                'telefono' => $telefono !== '' ? $telefono : ($whatsapp !== '' ? $whatsapp : null),
                'email' => $email !== '' ? $email : null,
                'origen' => $origen,
                'industria' => $industria !== '' ? $industria : null,
                'estado' => 'prospecto',
                'ejecutivo_id' => isset($body['ejecutivo_id']) ? $body['ejecutivo_id'] : $user['id'],
            ), $user);
            $empresaId = (int) $emp['empresa']['id'];
            $contacto = null;
            if ($contactoNombre !== '') {
                $cto = Contactos::store(array(
                    'empresa_id' => $empresaId,
                    'nombre' => $contactoNombre,
                    'email' => $email,
                    'telefono' => $telefono,
                    'whatsapp' => $whatsapp,
                    'canal_preferido' => $canal,
                    'es_principal' => 1,
                ));
                $contacto = isset($cto['contacto']) ? $cto['contacto'] : $cto;
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $out = self::show($empresaId);
        $out['contacto'] = $contacto;
        return $out;
    }

    /**
     * @param int $id
     * @return array
     */
    public static function show($id)
    {
        $pdo = crm_pdo();
        $empresa = Codes::requireEmpresa($pdo, $id);
        if (!empty($empresa['lista_precio_id'])) {
            $lista = ListasPrecios::obtener((int) $empresa['lista_precio_id']);
            $empresa['lista_precio_nombre'] = $lista ? (string) $lista['nombre'] : null;
        } else {
            $def = ListasPrecios::predeterminada();
            $empresa['lista_precio_nombre'] = $def ? (string) $def['nombre'] . ' (sistema)' : null;
        }
        $c = $pdo->prepare('SELECT * FROM crm_contactos WHERE empresa_id = ? ORDER BY es_principal DESC, nombre ASC');
        $c->execute(array($id));
        $o = $pdo->prepare('SELECT * FROM crm_oportunidades WHERE empresa_id = ? ORDER BY updated_at DESC');
        $o->execute(array($id));
        $q = $pdo->prepare('SELECT * FROM crm_cotizaciones WHERE empresa_id = ? ORDER BY created_at DESC');
        $q->execute(array($id));
        $a = $pdo->prepare('SELECT * FROM crm_actividades WHERE empresa_id = ? ORDER BY COALESCE(fecha_programada, created_at) DESC');
        $a->execute(array($id));
        $u = $pdo->prepare('SELECT id, nombre, email FROM crm_usuarios WHERE id = ? LIMIT 1');
        $u->execute(array($empresa['ejecutivo_id']));
        return array(
            'empresa' => $empresa,
            'ejecutivo' => $u->fetch(PDO::FETCH_ASSOC) ?: null,
            'contactos' => $c->fetchAll(PDO::FETCH_ASSOC),
            'oportunidades' => $o->fetchAll(PDO::FETCH_ASSOC),
            'cotizaciones' => $q->fetchAll(PDO::FETCH_ASSOC),
            'actividades' => $a->fetchAll(PDO::FETCH_ASSOC),
            'skus' => Precios::historialEmpresa((int) $id),
        );
    }

    /**
     * @param array $body
     * @param array $user
     * @return array
     */
    public static function store(array $body, array $user)
    {
        $data = self::validate($body, $user, true);
        self::exigirRutLibre($data['rut'], 0);
        $pdo = crm_pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO crm_empresas (rut, razon_social, nombre_fantasia, giro, industria, region, comuna, direccion, telefono, email, sitio_web, origen, ejecutivo_id, lista_precio_id, estado, notas, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $now = crm_now();
        $stmt->execute(array(
            $data['rut'],
            $data['razon_social'],
            $data['nombre_fantasia'],
            $data['giro'],
            $data['industria'],
            $data['region'],
            $data['comuna'],
            $data['direccion'],
            $data['telefono'],
            $data['email'],
            $data['sitio_web'],
            $data['origen'],
            $data['ejecutivo_id'],
            $data['lista_precio_id'],
            $data['estado'],
            $data['notas'],
            $now,
        ));
        return self::show((int) $pdo->lastInsertId());
    }

    /**
     * @param int $id
     * @param array $body
     * @param array $user
     * @return array
     */
    public static function update($id, array $body, array $user)
    {
        $pdo = crm_pdo();
        Codes::requireEmpresa($pdo, $id);
        $data = self::validate($body, $user, false);
        self::exigirRutLibre($data['rut'], (int) $id);
        $stmt = $pdo->prepare(
            'UPDATE crm_empresas SET rut=?, razon_social=?, nombre_fantasia=?, giro=?, industria=?, region=?, comuna=?, direccion=?, telefono=?, email=?, sitio_web=?, origen=?, ejecutivo_id=?, lista_precio_id=?, estado=?, notas=?, updated_at=?
             WHERE id=?'
        );
        $stmt->execute(array(
            $data['rut'],
            $data['razon_social'],
            $data['nombre_fantasia'],
            $data['giro'],
            $data['industria'],
            $data['region'],
            $data['comuna'],
            $data['direccion'],
            $data['telefono'],
            $data['email'],
            $data['sitio_web'],
            $data['origen'],
            $data['ejecutivo_id'],
            $data['lista_precio_id'],
            $data['estado'],
            $data['notas'],
            crm_now(),
            (int) $id,
        ));
        return self::show((int) $id);
    }

    /**
     * @param int $id
     * @return array
     */
    public static function destroy($id)
    {
        $pdo = crm_pdo();
        Codes::requireEmpresa($pdo, $id);
        $n = $pdo->prepare('SELECT COUNT(*) FROM crm_cotizaciones WHERE empresa_id = ?');
        $n->execute(array((int) $id));
        if ((int) $n->fetchColumn() > 0) {
            Http::fail('No se puede eliminar la empresa: tiene cotizaciones asociadas.', 409);
        }
        $stmt = $pdo->prepare('DELETE FROM crm_empresas WHERE id = ?');
        $stmt->execute(array((int) $id));
        return array('deleted' => true, 'id' => (int) $id);
    }

    /**
     * @param array $body
     * @param array $user
     * @param bool $creating
     * @return array
     */
    private static function validate(array $body, array $user, $creating)
    {
        $razon = crm_str(isset($body['razon_social']) ? $body['razon_social'] : '', 220);
        if ($razon === '') {
            Http::fail('La razón social es obligatoria');
        }
        $rut = Rut::requireValid(isset($body['rut']) ? (string) $body['rut'] : '');
        $estado = isset($body['estado']) ? (string) $body['estado'] : 'prospecto';
        $estado = Catalog::inList($estado, array('prospecto', 'activa', 'inactiva'), 'estado');
        $origen = isset($body['origen']) ? (string) $body['origen'] : 'web';
        $origen = Catalog::inList($origen, Catalog::origenes(), 'origen');
        $ejecutivo = isset($body['ejecutivo_id']) ? crm_int($body['ejecutivo_id'], 0) : crm_int($user['id'], 0);
        if ($ejecutivo <= 0) {
            $ejecutivo = crm_int($user['id'], 0);
        }
        $listaId = crm_int(isset($body['lista_precio_id']) ? $body['lista_precio_id'] : 0, 0);
        $listaPrecioId = null;
        if ($listaId > 0) {
            if (ListasPrecios::obtener($listaId) === null) {
                Http::fail('Lista de precios no encontrada', 404);
            }
            $listaPrecioId = $listaId;
        }
        return array(
            'rut' => $rut,
            'razon_social' => $razon,
            'nombre_fantasia' => crm_str(isset($body['nombre_fantasia']) ? $body['nombre_fantasia'] : '', 220) ?: null,
            'giro' => crm_str(isset($body['giro']) ? $body['giro'] : '', 220) ?: null,
            'industria' => crm_str(isset($body['industria']) ? $body['industria'] : '', 80) ?: null,
            'region' => crm_str(isset($body['region']) ? $body['region'] : '', 80) ?: null,
            'comuna' => crm_str(isset($body['comuna']) ? $body['comuna'] : '', 80) ?: null,
            'direccion' => crm_str(isset($body['direccion']) ? $body['direccion'] : '', 400) ?: null,
            'telefono' => crm_str(isset($body['telefono']) ? $body['telefono'] : '', 40) ?: null,
            'email' => crm_str(isset($body['email']) ? $body['email'] : '', 190) ?: null,
            'sitio_web' => crm_str(isset($body['sitio_web']) ? $body['sitio_web'] : '', 250) ?: null,
            'origen' => $origen,
            'ejecutivo_id' => $ejecutivo,
            'lista_precio_id' => $listaPrecioId,
            'estado' => $estado,
            'notas' => crm_str(isset($body['notas']) ? $body['notas'] : '', 4000) ?: null,
        );
    }

    /**
     * @param string $rut
     * @param int $exceptId
     * @return void
     */
    private static function exigirRutLibre($rut, $exceptId)
    {
        $exist = self::porRut($rut);
        if ($exist && (int) $exist['id'] !== (int) $exceptId) {
            Http::fail('Ya existe una empresa con este RUT', 409, array(
                'existente' => true,
                'empresa_id' => (int) $exist['id'],
                'empresa' => $exist,
            ));
        }
    }
}
