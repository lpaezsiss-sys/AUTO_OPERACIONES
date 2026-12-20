<?php

declare(strict_types=1);

/**
 * Suite de integración PHP 7.4 (SQLite en archivo temporal).
 */
$root = dirname(__DIR__);
$tmp = $root . '/data/test-crm.sqlite';
foreach (array($tmp, $tmp . '-wal', $tmp . '-shm', $tmp . '-journal') as $f) {
    if (is_file($f)) {
        unlink($f);
    }
}

putenv('CRM_DB_DRIVER=sqlite');
putenv('CRM_SQLITE_PATH=' . $tmp);
putenv('APP_DEBUG=1');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTPS'] = 'off';
$_SERVER['SERVER_PORT'] = '80';

require $root . '/includes/bootstrap.php';

$failed = 0;
$passed = 0;

function assert_true($cond, $msg)
{
    global $failed, $passed;
    if ($cond) {
        $passed++;
        echo "OK  $msg\n";
        return;
    }
    $failed++;
    echo "FAIL  $msg\n";
}

echo "== PHP " . PHP_VERSION . " ==\n";

assert_true(\Crm\Rut::isValid('76.543.210-3'), 'RUT válido 76.543.210-3');
assert_true(!\Crm\Rut::isValid('76.543.210-K'), 'RUT inválido rechazado');
assert_true(\Crm\Rut::format('765432103') === '76.543.210-3', 'Formato RUT');

assert_true(abs(crm_float('24,38') - 24.38) < 0.0001, 'crm_float coma decimal');
assert_true(abs(crm_float('1.234,56') - 1234.56) < 0.0001, 'crm_float miles chilenos');
assert_true(abs(crm_float('24.38') - 24.38) < 0.0001, 'crm_float punto decimal');
assert_true(abs(crm_float(24.38) - 24.38) < 0.0001, 'crm_float float nativo');
assert_true(\Crm\InventarioStock::likeNeedle('12852-48') === '%12852-48%', 'likeNeedle conserva guion de SKU');
assert_true(\Crm\InventarioStock::likeNeedle('a%b_c') === '%a!%b!_c%', 'likeNeedle escapa % y _ con !');
assert_true(\Crm\InventarioStock::likeEscapeSql() === " ESCAPE '!'", 'LIKE usa ESCAPE ! (MariaDB-safe)');
$errJson = \Crm\Http::payloadFail('Incorrect decimal value for column cantidad');
assert_true($errJson['ok'] === false && $errJson['success'] === false, 'JSON de error incluye success=false');
assert_true(strpos($errJson['error'], 'cantidad') !== false, 'JSON de error expone el detalle');

$pdo = crm_pdo();
assert_true(crm_pdo_driver() === 'sqlite', 'Driver sqlite de prueba');
$prodCount = (int) $pdo->query('SELECT COUNT(*) FROM productos')->fetchColumn();
assert_true($prodCount >= 18, 'Seed de productos de inventario');

$userRow = $pdo->query("SELECT * FROM crm_usuarios WHERE email = 'ivan.p@example.net'")->fetch(PDO::FETCH_ASSOC);
assert_true(is_array($userRow), 'Usuario admin seed');

$login = \Crm\Auth::login('ivan.p@example.net', 'Lpaezsis.2026');
assert_true($login['email'] === 'ivan.p@example.net', 'Login correcto');

$loginPad = \Crm\Auth::login('ivan.p@example.net', '  Lpaezsis.2026  ');
assert_true($loginPad['email'] === 'ivan.p@example.net', 'Login recorta espacios en la clave');

try {
    \Crm\Auth::login('ivan.p@example.net', 'bad');
    assert_true(false, 'Login inválido debe fallar');
} catch (\Crm\ApiException $e) {
    assert_true($e->status === 401, 'Login inválido = 401');
}

$emp = \Crm\Empresas::store(array(
    'rut' => '76.123.456-0',
    'razon_social' => 'Packing Demo SpA',
    'industria' => 'Agroindustria',
    'region' => 'Maule',
    'origen' => 'whatsapp',
    'estado' => 'prospecto',
), $login);
$empId = (int) $emp['empresa']['id'];
assert_true($empId > 0, 'Alta de empresa');

try {
    \Crm\Empresas::store(array(
        'rut' => '11.111.111-K',
        'razon_social' => 'RUT malo',
        'origen' => 'web',
    ), $login);
    assert_true(false, 'RUT inválido en empresa debe fallar');
} catch (\Crm\ApiException $e) {
    assert_true(strpos($e->getMessage(), 'RUT') !== false, 'Error de RUT en empresa');
}

$cto = \Crm\Contactos::store(array(
    'empresa_id' => $empId,
    'nombre' => 'Ana',
    'apellido' => 'Rivas',
    'email' => 'ana.rivas@packingdemo.cl',
    'telefono' => '+56 9 5555 1212',
    'canal_preferido' => 'email',
    'es_principal' => 1,
));
assert_true((int) $cto['contacto']['id'] > 0, 'Alta de contacto');
assert_true((string) $cto['contacto']['telefono'] === '+56 9 5555 1212', 'Teléfono de contacto persistido');

$opp = \Crm\Oportunidades::store(array(
    'empresa_id' => $empId,
    'titulo' => 'Línea de soplado',
    'etapa' => 'propuesta',
    'valor_estimado' => 1500000,
    'origen_canal' => 'whatsapp',
), $login);
assert_true(strpos($opp['oportunidad']['codigo'], 'OPP-') === 0, 'Código OPP generado');

$prod = $pdo->query("SELECT * FROM productos WHERE codigo = '13451' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
assert_true(is_array($prod), 'Producto inventario 13451');

$cot = \Crm\Cotizaciones::store(array(
    'empresa_id' => $empId,
    'estado' => 'borrador',
    'descuento' => 0,
    'items' => array(
        array(
            'producto_id' => (int) $prod['id'],
            'cantidad' => 2,
        ),
    ),
), $login);
$cotId = (int) $cot['cotizacion']['id'];
$yearFolio = date('Y');
assert_true($cot['cotizacion']['folio'] === 'COT-' . $yearFolio . '-0354', 'Folio COT generado en 354');
$peekA = \Crm\Codes::peek('crm_cotizaciones', 'folio', 'COT');
$peekB = \Crm\Codes::peek('crm_cotizaciones', 'folio', 'COT');
assert_true($peekA === $peekB, 'Peek no consume el correlativo');
assert_true($peekA === 'COT-' . $yearFolio . '-0355', 'Peek siguiente es 355');
assert_true($peekA === \Crm\Codes::next('crm_cotizaciones', 'folio', 'COT'), 'Peek coincide con next');
$proximoApi = \Crm\Cotizaciones::proximoFolio();
assert_true($proximoApi['proximo_folio'] === $peekA, 'API próximo folio coincide con peek');
$countPeek = (int) $pdo->query('SELECT COUNT(*) FROM crm_cotizaciones')->fetchColumn();
\Crm\Codes::peek('crm_cotizaciones', 'folio', 'COT');
assert_true((int) $pdo->query('SELECT COUNT(*) FROM crm_cotizaciones')->fetchColumn() === $countPeek, 'Peek no inserta cotización');

$hist = \Crm\Cotizaciones::actualizarFolio($cotId, array('nuevo_numero' => '100'));
assert_true($hist['cotizacion']['folio'] === 'COT-' . $yearFolio . '-0100', 'Permite folio histórico menor a 354');
assert_true(\Crm\Codes::peek('crm_cotizaciones', 'folio', 'COT') === 'COT-' . $yearFolio . '-0354', 'Histórico no consume ni baja el 354');
$cotAuto = \Crm\Cotizaciones::store(array(
    'empresa_id' => $empId,
    'estado' => 'borrador',
    'descuento' => 0,
    'items' => array(array('producto_id' => (int) $prod['id'], 'cantidad' => 1)),
), $login);
assert_true($cotAuto['cotizacion']['folio'] === 'COT-' . $yearFolio . '-0354', 'Siguiente automática es 354 con 100 ocupado');
try {
    \Crm\Cotizaciones::actualizarFolio((int) $cotAuto['cotizacion']['id'], array('nuevo_numero' => '100'));
    assert_true(false, 'Histórico duplicado debe fallar');
} catch (\Crm\ApiException $e) {
    assert_true($e->status === 409, 'Folio histórico duplicado = 409');
}
$seqRow = $pdo->query("SELECT siguiente FROM crm_secuencias WHERE codigo = 'COT'")->fetch(PDO::FETCH_ASSOC);
assert_true(is_array($seqRow) && (int) $seqRow['siguiente'] === 354, 'Tabla crm_secuencias piso 354');

assert_true((float) $cot['cotizacion']['items'][0]['stock_al_cotizar'] === (float) $prod['stock'], 'Snapshot de stock desde productos');
$neto = (float) $cot['cotizacion']['subtotal'];
$iva = (float) $cot['cotizacion']['iva'];
assert_true(abs($iva - round($neto * 0.19, 2)) < 0.001, 'IVA 19%');

$beforeCots = (int) $pdo->query('SELECT COUNT(*) FROM crm_cotizaciones')->fetchColumn();
$beforeItems = (int) $pdo->query('SELECT COUNT(*) FROM crm_cotizacion_items')->fetchColumn();
try {
    \Crm\Cotizaciones::store(array(
        'empresa_id' => $empId,
        'items' => array(
            array('producto_id' => 999999, 'cantidad' => 1, 'codigo' => 'X', 'descripcion' => 'X'),
        ),
    ), $login);
    assert_true(false, 'Producto inexistente debe fallar');
} catch (\Crm\ApiException $e) {
    assert_true(strpos($e->getMessage(), 'inventario') !== false, 'Error de producto inventario');
}
$afterCots = (int) $pdo->query('SELECT COUNT(*) FROM crm_cotizaciones')->fetchColumn();
$afterItems = (int) $pdo->query('SELECT COUNT(*) FROM crm_cotizacion_items')->fetchColumn();
assert_true($beforeCots === $afterCots && $beforeItems === $afterItems, 'Rollback de cotización + ítems');

$stockBefore = (float) $pdo->query("SELECT stock FROM productos WHERE codigo = '13451'")->fetchColumn();
\Crm\Cotizaciones::update($cotId, array(
    'empresa_id' => $empId,
    'estado' => 'enviada',
    'items' => array(
        array('producto_id' => (int) $prod['id'], 'cantidad' => 2),
    ),
), $login);
$stockAfter = (float) $pdo->query("SELECT stock FROM productos WHERE codigo = '13451'")->fetchColumn();
assert_true($stockBefore === $stockAfter, 'CRM no modifica stock de productos');

$cotComma = \Crm\Cotizaciones::store(array(
    'empresa_id' => $empId,
    'estado' => 'borrador',
    'descuento' => '1.000,50',
    'items' => array(
        array(
            'producto_id' => (int) $prod['id'],
            'cantidad' => '24,38',
            'precio_unitario' => '1.234,56',
        ),
    ),
), $login);
$itComma = $cotComma['cotizacion']['items'][0];
assert_true(abs((float) $itComma['cantidad'] - 24.38) < 0.001, 'Guarda cantidad 24,38 como DECIMAL');
assert_true(abs((float) $itComma['precio_unitario'] - 1234.56) < 0.001, 'Guarda precio 1.234,56');
assert_true(abs((float) $cotComma['cotizacion']['descuento'] - 1000.50) < 0.001, 'Guarda descuento 1.000,50');

$cotPedComma = \Crm\Cotizaciones::store(array(
    'empresa_id' => $empId,
    'estado' => 'borrador',
    'descuento' => 0,
    'items' => array(
        array(
            'tipo_item' => 'a_pedido',
            'descripcion' => 'Item con coma decimal',
            'cantidad' => '18,29',
            'precio_unitario' => '100,5',
            'costo_unitario' => '80,25',
        ),
    ),
), $login);
$itPedComma = $cotPedComma['cotizacion']['items'][0];
assert_true(abs((float) $itPedComma['cantidad'] - 18.29) < 0.001, 'A pedido cantidad 18,29');
assert_true(abs((float) $itPedComma['costo_unitario'] - 80.25) < 0.001, 'A pedido costo 80,25');

$act = \Crm\Actividades::store(array(
    'empresa_id' => $empId,
    'titulo' => 'WhatsApp de seguimiento',
    'tipo' => 'whatsapp',
    'canal' => 'whatsapp',
), $login);
assert_true($act['actividad']['canal'] === 'whatsapp', 'Actividad omnicanal');

$dash = \Crm\Dashboard::stats();
assert_true($dash['kpis']['empresas'] >= 4, 'Dashboard cuenta empresas');

$readonly = \Crm\Productos::index();
assert_true(count($readonly['productos']) >= 18, 'Listado read-only de productos');

$cfg = \Crm\ConfiguracionEmpresa::obtener($pdo);
assert_true((int) $cfg['id'] === 1, 'Configuración empresa singleton id=1');
assert_true(strpos((string) $cfg['razon_social'], 'LPAEZsis') !== false, 'Seed empresa emisora LPAEZsis');

$cfgSaved = \Crm\ConfiguracionEmpresa::guardar(array(
    'rut' => '76.987.654-5',
    'razon_social' => 'LPAEZsis-Soluciones Industriales SpA',
    'nombre_fantasia' => 'LPAEZsis',
    'giro' => 'Maquinaria industrial',
    'direccion' => 'Santiago, Chile',
    'ciudad' => 'Santiago',
    'email' => 'ventas@lpaezsis.cl',
), $pdo);
assert_true((int) $cfgSaved['configuracion']['id'] === 1, 'Guardar configuración mantiene id=1');
$cfgCount = (int) $pdo->query('SELECT COUNT(*) FROM crm_configuracion_empresa')->fetchColumn();
assert_true($cfgCount === 1, 'Una sola fila de configuración');

$singletonRejected = false;
try {
    $pdo->exec("INSERT INTO crm_configuracion_empresa (id, rut, razon_social, direccion) VALUES (2, '1-9', 'Otra', 'X')");
} catch (PDOException $e) {
    $singletonRejected = true;
}
assert_true($singletonRejected, 'CHECK/PK impide segunda fila de configuración');

$vendRows = $pdo->query('SELECT * FROM crm_vendedores ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
assert_true(count($vendRows) >= 2, 'Seed de vendedores desde usuarios');
$adminVend = \Crm\Vendedores::porUsuario($pdo, (int) $login['id']);
assert_true(is_array($adminVend), 'Vendedor vinculado al usuario admin');
assert_true(abs((float) $adminVend['comision_porcentaje'] - 2.50) < 0.001, 'Comisión admin 2.50%');
assert_true(abs(\Crm\Comisiones::calcularMonto(1000, 3.5) - 35.0) < 0.001, 'Cálculo comisión 3.5% de 1000');

$acept = \Crm\Cotizaciones::store(array(
    'empresa_id' => $empId,
    'contacto_id' => (int) $cto['contacto']['id'],
    'estado' => 'aceptada',
    'descuento' => 100,
    'items' => array(
        array(
            'producto_id' => (int) $prod['id'],
            'cantidad' => 2,
        ),
    ),
), $login);
$aceptId = (int) $acept['cotizacion']['id'];
$netoAcept = (float) $acept['cotizacion']['subtotal'] - (float) $acept['cotizacion']['descuento'];
$comRow = $pdo->prepare('SELECT * FROM crm_comisiones WHERE cotizacion_id = ? LIMIT 1');
$comRow->execute(array($aceptId));
$comision = $comRow->fetch(PDO::FETCH_ASSOC);
assert_true(is_array($comision), 'Comisión creada al aceptar cotización');
$esperado = \Crm\Comisiones::calcularMonto($netoAcept, $adminVend['comision_porcentaje']);
assert_true(abs((float) $comision['monto_comision'] - $esperado) < 0.001, 'Monto comisión = neto × %');
assert_true((string) $comision['estado'] === 'pendiente', 'Comisión inicial pendiente');
assert_true((int) $acept['cotizacion']['vendedor_id'] === (int) $adminVend['id'], 'Cotización guarda vendedor_id');
assert_true(is_array($acept['cotizacion']['vendedor']), 'Ficha de vendedor en cotización');
assert_true(is_array($acept['cotizacion']['emisora']), 'Datos empresa emisora en cotización');

$htmlPdf = \Crm\CotizacionPdf::html($acept['cotizacion']);
$pdf = \Crm\CotizacionPdf::generar($acept['cotizacion']);
assert_true(strpos($pdf, '%PDF') === 0, 'PDF de cotización válido');
assert_true(strpos($htmlPdf, '76.987.654-5') !== false, 'PDF incluye RUT de empresa emisora');
assert_true(strpos($htmlPdf, 'LPAEZsis') !== false, 'PDF incluye razón social emisora');
assert_true(strpos($htmlPdf, 'Luis') !== false, 'PDF incluye nombre del vendedor');
assert_true(strpos($htmlPdf, 'MARCAS REPRESENTADAS') !== false, 'PDF incluye sección de marcas');
assert_true(strpos($htmlPdf, 'banner_marcas.png') === false, 'PDF no usa banner fijo de marcas');
assert_true(strpos($htmlPdf, 'sonic.png') !== false, 'PDF incluye logo de marca desde disco');
assert_true(strpos($htmlPdf, 'Ana Rivas') !== false, 'PDF incluye nombre del contacto');
assert_true(strpos($htmlPdf, 'ana.rivas@packingdemo.cl') !== false, 'PDF incluye email del contacto');
assert_true(strpos($htmlPdf, '+56 9 5555 1212') !== false, 'PDF incluye teléfono del contacto');
assert_true(strpos($htmlPdf, '>Nombre<') !== false || strpos($htmlPdf, 'Nombre') !== false, 'PDF etiqueta Nombre del contacto');
assert_true(strpos($htmlPdf, 'Teléfono') !== false, 'PDF etiqueta Teléfono del contacto');
assert_true(strpos($htmlPdf, 'Banco Estado') !== false, 'PDF incluye datos bancarios');
assert_true(strpos($htmlPdf, '35171442603') !== false, 'PDF incluye número de cuenta vista');
$posPago = strpos($htmlPdf, 'Forma de pago');
$posBanco = strpos($htmlPdf, 'Banco Estado');
assert_true($posPago !== false && $posBanco !== false && $posPago < $posBanco, 'Condiciones comerciales van antes de datos bancarios');
assert_true(strpos($htmlPdf, 'logo.png') !== false || strpos($htmlPdf, 'logo.svg') !== false, 'PDF referencia logo corporativo');

$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
$tmpPng = sys_get_temp_dir() . '/crm-logo-test.png';
file_put_contents($tmpPng, $png);
$logoRel = \Crm\ConfiguracionEmpresa::guardarArchivoLogo(array(
    'tmp_name' => $tmpPng,
    'size' => strlen($png),
    'error' => 0,
    'name' => 'logo.png',
    'type' => 'image/png',
), false);
assert_true($logoRel === 'uploads/logo.png', 'Logo se guarda en uploads/logo.png');
assert_true(is_file(dirname(__DIR__) . '/uploads/logo.png'), 'Archivo logo.png existe');

$gifRejected = false;
$tmpGif = sys_get_temp_dir() . '/crm-logo-test.gif';
file_put_contents($tmpGif, 'GIF89a');
try {
    \Crm\ConfiguracionEmpresa::guardarArchivoLogo(array(
        'tmp_name' => $tmpGif,
        'size' => 6,
        'error' => 0,
        'name' => 'x.gif',
        'type' => 'image/gif',
    ), false);
} catch (\Crm\ApiException $e) {
    $gifRejected = strpos($e->getMessage(), 'PNG') !== false || strpos($e->getMessage(), 'imagen') !== false;
}
assert_true($gifRejected, 'Logo GIF/no PNG-JPG rechazado');

\Crm\Cotizaciones::update($aceptId, array(
    'empresa_id' => $empId,
    'estado' => 'rechazada',
    'items' => array(
        array('producto_id' => (int) $prod['id'], 'cantidad' => 2),
    ),
), $login);
$comRow->execute(array($aceptId));
$comision2 = $comRow->fetch(PDO::FETCH_ASSOC);
assert_true(is_array($comision2) && (string) $comision2['estado'] === 'anulada', 'Rechazo anula comisión pendiente');

$serv = \Crm\Cotizaciones::store(array(
    'empresa_id' => $empId,
    'estado' => 'borrador',
    'items' => array(
        array(
            'tipo_item' => 'servicio',
            'descripcion' => 'Instalación y puesta en marcha',
            'cantidad' => 1,
            'precio_unitario' => 150000,
        ),
        array(
            'tipo_item' => 'producto',
            'producto_id' => (int) $prod['id'],
            'cantidad' => 1,
        ),
    ),
), $login);
$servItems = $serv['cotizacion']['items'];
assert_true(count($servItems) === 2, 'Cotización mixta producto + servicio');
assert_true((string) $servItems[0]['tipo_item'] === 'servicio', 'Primer ítem es servicio');
assert_true($servItems[0]['producto_id'] === null || $servItems[0]['producto_id'] === '', 'Servicio deja producto_id NULL');
assert_true((string) $servItems[0]['codigo'] === 'SERV', 'Código por defecto SERV');
assert_true((string) $servItems[1]['tipo_item'] === 'producto', 'Segundo ítem es producto');
assert_true((int) $servItems[1]['producto_id'] === (int) $prod['id'], 'Producto mantiene FK de inventario');

$servFail = false;
try {
    \Crm\Cotizaciones::store(array(
        'empresa_id' => $empId,
        'items' => array(
            array('tipo_item' => 'servicio', 'cantidad' => 1, 'precio_unitario' => 10),
        ),
    ), $login);
} catch (\Crm\ApiException $e) {
    $servFail = strpos($e->getMessage(), 'descripción') !== false;
}
assert_true($servFail, 'Servicio sin descripción se rechaza');

$pdfServ = \Crm\CotizacionPdf::generar($serv['cotizacion']);
$htmlServ = \Crm\CotizacionPdf::html($serv['cotizacion']);
assert_true(strpos($pdfServ, '%PDF') === 0, 'PDF de servicio válido');
assert_true(strpos($htmlServ, '[Servicio]') !== false, 'PDF marca ítems de servicio');

$com = \Crm\Cotizaciones::store(array(
    'empresa_id' => $empId,
    'estado' => 'enviada',
    'moneda' => 'USD',
    'validez_oferta' => '30 días',
    'condiciones_pago' => '50% anticipo, 50% contra entrega',
    'plazo_entrega' => '15 días hábiles',
    'lugar_entrega' => 'Planta cliente, Talca',
    'items' => array(
        array(
            'producto_id' => (int) $prod['id'],
            'cantidad' => 1,
        ),
    ),
), $login);
$ccom = $com['cotizacion'];
assert_true((string) $ccom['moneda'] === 'USD', 'Moneda USD persistida');
assert_true((string) $ccom['validez_oferta'] === '30 días', 'Validez de oferta persistida');
assert_true(strpos((string) $ccom['condiciones_pago'], 'anticipo') !== false, 'Condiciones de pago persistidas');
assert_true((string) $ccom['plazo_entrega'] === '15 días hábiles', 'Plazo de entrega persistido');
assert_true(strpos((string) $ccom['lugar_entrega'], 'Talca') !== false, 'Lugar de entrega persistido');
$pdfCom = \Crm\CotizacionPdf::generar($ccom);
$htmlCom = \Crm\CotizacionPdf::html($ccom);
assert_true(strpos($pdfCom, '%PDF') === 0, 'PDF comercial válido');
assert_true(strpos($htmlCom, 'USD') !== false, 'PDF incluye moneda');
assert_true(strpos($htmlCom, 'Validez') !== false || strpos($htmlCom, 'validez') !== false, 'PDF incluye validez de oferta');

$monedaFail = false;
try {
    \Crm\Cotizaciones::store(array(
        'empresa_id' => $empId,
        'moneda' => 'XXX',
        'items' => array(
            array('producto_id' => (int) $prod['id'], 'cantidad' => 1),
        ),
    ), $login);
} catch (\Crm\ApiException $e) {
    $monedaFail = strpos($e->getMessage(), 'Moneda') !== false;
}
assert_true($monedaFail, 'Moneda inválida se rechaza');

$def = \Crm\Cotizaciones::store(array(
    'empresa_id' => $empId,
    'items' => array(
        array('producto_id' => (int) $prod['id'], 'cantidad' => 1),
    ),
), $login);
assert_true((string) $def['cotizacion']['moneda'] === 'CLP', 'Moneda por defecto CLP');

$beforeCom = (int) $pdo->query('SELECT COUNT(*) FROM crm_comisiones')->fetchColumn();
$pdo->beginTransaction();
\Crm\Comisiones::registrarDesdeCotizacion($pdo, $cotId, (int) $adminVend['id'], 9999.00);
$pdo->rollBack();
$afterCom = (int) $pdo->query('SELECT COUNT(*) FROM crm_comisiones')->fetchColumn();
assert_true($beforeCom === $afterCom, 'Rollback de comisión en la misma transacción');

foreach (array('prospecto', 'negociacion', 'ganada', 'perdida') as $etReporte) {
    $oppRep = \Crm\Oportunidades::store(array(
        'empresa_id' => $empId,
        'titulo' => 'Pipeline ' . $etReporte,
        'etapa' => $etReporte,
        'valor_estimado' => 250000,
        'origen_canal' => 'web',
        'motivo_perdida' => $etReporte === 'perdida' ? 'Precio / presupuesto' : '',
    ), $login);
    assert_true((string) $oppRep['oportunidad']['etapa'] === $etReporte, 'Oportunidad etapa ' . $etReporte);
}

$filtroMes = array(
    'desde' => date('Y-m-01'),
    'hasta' => date('Y-m-d'),
);

$kpis = \Crm\Reportes::obtener('resumen_kpis', $filtroMes);
$kpisJson = json_encode($kpis);
assert_true(is_string($kpisJson) && json_last_error() === JSON_ERROR_NONE, 'JSON válido resumen_kpis');
$kpisDec = json_decode($kpisJson, true);
assert_true(is_array($kpisDec) && isset($kpisDec['kpis']['monto_cotizado']), 'KPI monto_cotizado');
assert_true(isset($kpisDec['kpis']['ventas_ganadas'], $kpisDec['kpis']['conversion_pct'], $kpisDec['kpis']['comisiones']), 'KPIs ventas, conversión y comisiones');
assert_true((float) $kpisDec['kpis']['monto_cotizado'] > 0, 'Monto cotizado del mes > 0');
assert_true((float) $kpisDec['kpis']['conversion_pct'] >= 0 && (float) $kpisDec['kpis']['conversion_pct'] <= 100, 'Conversión entre 0 y 100');

$pipe = \Crm\Reportes::obtener('pipeline', $filtroMes);
$pipeJson = json_encode($pipe);
assert_true(is_string($pipeJson) && json_last_error() === JSON_ERROR_NONE, 'JSON válido pipeline');
$pipeDec = json_decode($pipeJson, true);
assert_true(is_array($pipeDec) && isset($pipeDec['etapas']) && count($pipeDec['etapas']) === 5, 'Pipeline tiene 5 etapas');
$etapasKeys = array();
foreach ($pipeDec['etapas'] as $et) {
    $etapasKeys[] = (string) $et['etapa'];
    assert_true(isset($et['label'], $et['cantidad'], $et['monto']), 'Etapa pipeline con cantidad y monto');
}
assert_true($etapasKeys === array('lead', 'cotizacion', 'negociacion', 'ganado', 'perdido'), 'Orden de etapas del pipeline');
assert_true((int) $pipeDec['etapas'][0]['cantidad'] >= 1, 'Pipeline lead con oportunidades');
assert_true((int) $pipeDec['etapas'][1]['cantidad'] >= 1, 'Pipeline cotización con oportunidades');

$rank = \Crm\Reportes::obtener('vendedores', $filtroMes);
$rankJson = json_encode($rank);
assert_true(is_string($rankJson) && json_last_error() === JSON_ERROR_NONE, 'JSON válido vendedores');
$rankDec = json_decode($rankJson, true);
assert_true(is_array($rankDec) && isset($rankDec['vendedores']) && count($rankDec['vendedores']) >= 2, 'Ranking de vendedores');
$rank0 = $rankDec['vendedores'][0];
assert_true(isset($rank0['total_cotizado'], $rank0['total_cerrado'], $rank0['tasa_cierre_pct'], $rank0['comisiones']), 'Ranking con cotizado, cerrado, tasa y comisión');

$top = \Crm\Reportes::obtener('productos_top', $filtroMes);
$topJson = json_encode($top);
assert_true(is_string($topJson) && json_last_error() === JSON_ERROR_NONE, 'JSON válido productos_top');
$topDec = json_decode($topJson, true);
assert_true(is_array($topDec) && isset($topDec['items']), 'Top productos/servicios');
assert_true(count($topDec['items']) <= 10, 'Top 10 como máximo');
assert_true(count($topDec['items']) >= 1, 'Al menos un ítem cotizado en el top');
assert_true(isset($topDec['proporcion']['producto'], $topDec['proporcion']['servicio']), 'Proporción producto vs servicio');

$filtroVend = $filtroMes;
$filtroVend['vendedor_id'] = (int) $adminVend['id'];
$kpisVend = \Crm\Reportes::obtener('resumen_kpis', $filtroVend);
assert_true((int) $kpisVend['filtros']['vendedor_id'] === (int) $adminVend['id'], 'Filtro vendedor_id en KPIs');
$rankVend = \Crm\Reportes::obtener('vendedores', $filtroVend);
assert_true(count($rankVend['vendedores']) === 1, 'Ranking filtrado a un vendedor');

$tipoInvalido = false;
try {
    \Crm\Reportes::obtener('no_existe', $filtroMes);
} catch (\Crm\ApiException $e) {
    $tipoInvalido = strpos($e->getMessage(), 'Tipo') !== false;
}
assert_true($tipoInvalido, 'Tipo de reporte inválido se rechaza');

$ayer = date('Y-m-d', time() - 86400) . ' 09:00:00';
$seg = \Crm\Actividades::crear(array(
    'titulo' => 'Llamada postventa secador',
    'tipo' => 'llamada',
    'fecha_programada' => $ayer,
    'empresa_id' => $empId,
    'cotizacion_id' => $cotId,
    'vendedor_id' => (int) $adminVend['id'],
    'descripcion' => 'Confirmar instalación',
), $login);
$segAct = $seg['actividad'];
assert_true((int) $segAct['id'] > 0, 'Crear actividad de seguimiento');
assert_true((string) $segAct['tipo'] === 'llamada', 'Tipo llamada');
assert_true((string) $segAct['estado'] === 'pendiente', 'Estado inicial pendiente');
assert_true((int) $segAct['vendedor_id'] === (int) $adminVend['id'], 'Actividad asignada al vendedor');
assert_true((int) $segAct['cotizacion_id'] === $cotId, 'Actividad vinculada a cotización');
assert_true(!empty($segAct['creado_en']), 'Campo creado_en poblado');
assert_true(!empty($segAct['vencida']), 'Actividad de ayer queda vencida');

$correoAct = \Crm\Actividades::crear(array(
    'titulo' => 'Correo de seguimiento',
    'tipo' => 'correo',
    'vendedor_id' => (int) $adminVend['id'],
    'empresa_id' => $empId,
), $login);
assert_true((string) $correoAct['actividad']['tipo'] === 'correo', 'Tipo correo');
assert_true((string) $correoAct['actividad']['canal'] === 'email', 'Canal email para correo');

$hoyAct = \Crm\Actividades::crear(array(
    'titulo' => 'Reunión de cierre',
    'tipo' => 'reunion',
    'fecha_programada' => date('Y-m-d') . ' 16:00:00',
    'vendedor_id' => (int) $adminVend['id'],
), $login);
assert_true(!empty($hoyAct['actividad']['es_hoy']), 'Reunión de hoy marcada es_hoy');

$done = \Crm\Actividades::completar((int) $segAct['id'], array('resultado' => 'Cliente confirma'), $login);
assert_true((string) $done['actividad']['estado'] === 'realizada', 'Completar pasa estado a realizada');
assert_true(!empty($done['actividad']['fecha_completada']), 'Fecha de completado al realizar');

$listReal = \Crm\Actividades::index(array(
    'vendedor_id' => (int) $adminVend['id'],
    'estado' => 'realizada',
));
$foundReal = false;
foreach ($listReal['actividades'] as $aRow) {
    if ((int) $aRow['id'] === (int) $segAct['id']) {
        $foundReal = true;
        break;
    }
}
assert_true($foundReal, 'GET filtra actividades realizadas por vendedor');
assert_true(isset($listReal['resumen']['realizadas']), 'Resumen de agenda en el listado');

$listRango = \Crm\Actividades::index(array(
    'desde' => date('Y-m-d', time() - 86400),
    'hasta' => date('Y-m-d'),
    'estado' => 'pendiente',
));
assert_true(isset($listRango['actividades']), 'GET con rango de fechas');

$listPendKpi = \Crm\Actividades::index(array(
    'vendedor_id' => (int) $adminVend['id'],
    'estado' => 'pendiente',
));
assert_true((int) $listPendKpi['resumen']['realizadas'] >= 1, 'KPI realizadas no se anula al filtrar pendientes');

$marcasSeed = \Crm\Marcas::index();
assert_true(count($marcasSeed['marcas']) >= 10, 'Seed de marcas representadas');
$marcaIdsGlobales = array();
foreach ($marcasSeed['marcas'] as $mRow) {
    if ((int) $mRow['incluir_global'] === 1 && (int) $mRow['activa'] === 1) {
        $marcaIdsGlobales[] = (int) $mRow['id'];
    }
}
assert_true(count($marcaIdsGlobales) >= 1, 'Hay marcas globales para el PDF');
assert_true((int) $acept['cotizacion']['contacto_id'] === (int) $cto['contacto']['id'], 'Cotización guarda contacto_id');
assert_true(is_array($acept['cotizacion']['marca_ids']), 'Cotización expone marca_ids');
assert_true(count($acept['cotizacion']['marcas']) >= 1, 'Cotización resuelve marcas del PDF');

$pngMarca = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
$tmpMarca = sys_get_temp_dir() . '/crm-marca-test.png';
file_put_contents($tmpMarca, $pngMarca);
$marcaNueva = \Crm\Marcas::store(array(
    'nombre' => 'Marca Test Local',
    'activa' => 1,
    'incluir_global' => 0,
    'orden' => 999,
), array(
    'tmp_name' => $tmpMarca,
    'size' => strlen($pngMarca),
    'error' => 0,
    'name' => 'test.png',
    'type' => 'image/png',
));
$marcaNuevaId = (int) $marcaNueva['marca']['id'];
assert_true($marcaNuevaId > 0, 'Alta de marca con logo');
assert_true(strpos((string) $marcaNueva['marca']['archivo'], 'marca_upl_') === 0, 'Archivo de marca subida con prefijo propio');
assert_true(is_file(dirname(__DIR__) . '/assets/img/marcas/' . $marcaNueva['marca']['archivo']), 'Logo de marca existe en disco');

$cotMarca = \Crm\Cotizaciones::store(array(
    'empresa_id' => $empId,
    'contacto_id' => (int) $cto['contacto']['id'],
    'estado' => 'borrador',
    'marca_ids' => array($marcaNuevaId),
    'items' => array(
        array('producto_id' => (int) $prod['id'], 'cantidad' => 1),
    ),
), $login);
assert_true($cotMarca['cotizacion']['marca_ids'] === array($marcaNuevaId), 'Selección de marcas persistida en cotización');
$htmlMarcaSel = \Crm\CotizacionPdf::html($cotMarca['cotizacion']);
assert_true(strpos($htmlMarcaSel, $marcaNueva['marca']['archivo']) !== false, 'PDF usa logo de marca seleccionada');
assert_true(strpos($htmlMarcaSel, 'banner_marcas.png') === false, 'PDF seleccionado no usa banner fijo');

$empUpd = \Crm\Empresas::update($empId, array(
    'rut' => '76.123.456-0',
    'razon_social' => 'Packing Demo SpA',
    'direccion' => 'Camino Industrial 450',
    'industria' => 'Agroindustria',
    'region' => 'Maule',
    'origen' => 'whatsapp',
    'estado' => 'activa',
), $login);
assert_true((string) $empUpd['empresa']['direccion'] === 'Camino Industrial 450', 'Editar empresa persiste dirección');
assert_true((string) $empUpd['empresa']['estado'] === 'activa', 'Editar empresa persiste estado');

$ctoUpd = \Crm\Contactos::update((int) $cto['contacto']['id'], array(
    'empresa_id' => $empId,
    'nombre' => 'Ana',
    'apellido' => 'Rivas',
    'cargo' => 'Jefa de Compras',
    'email' => 'ana.rivas@packingdemo.cl',
    'telefono' => '+56 9 5555 9999',
    'canal_preferido' => 'email',
));
assert_true((string) $ctoUpd['contacto']['telefono'] === '+56 9 5555 9999', 'Editar contacto persiste teléfono');
assert_true((string) $ctoUpd['contacto']['cargo'] === 'Jefa de Compras', 'Editar contacto persiste cargo');

$delCtoBlocked = false;
try {
    \Crm\Contactos::destroy((int) $cto['contacto']['id']);
} catch (\Crm\ApiException $e) {
    $delCtoBlocked = $e->status === 409 || strpos($e->getMessage(), 'cotizaciones') !== false;
}
assert_true($delCtoBlocked, 'No se elimina contacto con cotizaciones');

$delEmpBlocked = false;
try {
    \Crm\Empresas::destroy($empId);
} catch (\Crm\ApiException $e) {
    $delEmpBlocked = $e->status === 409 || strpos($e->getMessage(), 'cotizaciones') !== false;
}
assert_true($delEmpBlocked, 'No se elimina empresa con cotizaciones');

$empLibre = \Crm\Empresas::store(array(
    'rut' => '77.888.111-K',
    'razon_social' => 'Empresa Sin Cotizaciones Ltda.',
    'origen' => 'web',
    'estado' => 'prospecto',
), $login);
$ctoLibre = \Crm\Contactos::store(array(
    'empresa_id' => (int) $empLibre['empresa']['id'],
    'nombre' => 'Pedro',
    'apellido' => 'Libre',
    'telefono' => '+56 9 1111 2222',
    'canal_preferido' => 'telefono',
));
$delCtoOk = \Crm\Contactos::destroy((int) $ctoLibre['contacto']['id']);
assert_true(!empty($delCtoOk['deleted']), 'Se elimina contacto sin cotizaciones');
$delEmpOk = \Crm\Empresas::destroy((int) $empLibre['empresa']['id']);
assert_true(!empty($delEmpOk['deleted']), 'Se elimina empresa sin cotizaciones');

$delCot = \Crm\Cotizaciones::destroy((int) $cotMarca['cotizacion']['id']);
assert_true(!empty($delCot['deleted']), 'Se elimina cotización');
$gone = $pdo->prepare('SELECT id FROM crm_cotizaciones WHERE id = ?');
$gone->execute(array((int) $cotMarca['cotizacion']['id']));
assert_true($gone->fetch() === false, 'Cotización eliminada de la base');
$pivotGone = (int) $pdo->query(
    'SELECT COUNT(*) FROM crm_cotizacion_marcas WHERE cotizacion_id = ' . (int) $cotMarca['cotizacion']['id']
)->fetchColumn();
assert_true($pivotGone === 0, 'Pivote de marcas de cotización eliminado');

$archivoMarca = (string) $marcaNueva['marca']['archivo'];
$delMarca = \Crm\Marcas::destroy($marcaNuevaId);
assert_true(!empty($delMarca['deleted']), 'Se elimina marca');
assert_true(!is_file(dirname(__DIR__) . '/assets/img/marcas/' . $archivoMarca), 'Archivo de marca subida se borra del disco');

$marcaCat = \Crm\Marcas::index();
$marcaSeedId = (int) $marcaCat['marcas'][0]['id'];
$marcaSeedNom = (string) $marcaCat['marcas'][0]['nombre'];
$pedido1 = \Crm\Cotizaciones::store(array(
    'empresa_id' => $empId,
    'estado' => 'aceptada',
    'items' => array(
        array(
            'tipo_item' => 'a_pedido',
            'descripcion' => 'Soplador X200 a pedido',
            'marca_id' => $marcaSeedId,
            'cantidad' => 2,
            'precio_unitario' => 100000,
            'costo_unitario' => 60000,
        ),
    ),
), $login);
$itPed = $pedido1['cotizacion']['items'][0];
assert_true((string) $itPed['tipo_item'] === 'a_pedido', 'Ítem tipo a_pedido');
assert_true((int) $itPed['es_a_pedido'] === 1, 'Flag es_a_pedido = 1');
assert_true($itPed['producto_id'] === null || $itPed['producto_id'] === '', 'A pedido deja producto_id NULL');
assert_true((int) $itPed['marca_id'] === $marcaSeedId, 'A pedido guarda marca_id de catálogo');
assert_true((string) $itPed['marca_nombre'] === $marcaSeedNom, 'A pedido copia nombre de marca');
assert_true(abs((float) $itPed['costo_unitario'] - 60000) < 0.001, 'Costo unitario persistido');
$htmlPed = \Crm\CotizacionPdf::html($pedido1['cotizacion']);
assert_true(strpos($htmlPed, '[A pedido]') === false, 'PDF no imprime etiqueta A pedido');
assert_true(strpos($htmlPed, (string) $itPed['descripcion']) !== false, 'PDF muestra descripción a pedido');
assert_true(strpos($htmlPed, $marcaSeedNom) !== false, 'PDF incluye marca del ítem a pedido');
assert_true(strpos($htmlPed, '2,00') !== false, 'PDF cantidad con 2 decimales');

$pedidoLibre = \Crm\Cotizaciones::store(array(
    'empresa_id' => $empId,
    'estado' => 'enviada',
    'items' => array(
        array(
            'tipo_item' => 'a_pedido',
            'descripcion' => 'Filtro especial no catálogo',
            'marca_nombre' => 'Marca Libre XYZ',
            'cantidad' => 1,
            'precio_unitario' => 50000,
            'costo_unitario' => 0,
        ),
    ),
), $login);
assert_true($pedidoLibre['cotizacion']['items'][0]['marca_id'] === null || $pedidoLibre['cotizacion']['items'][0]['marca_id'] === '', 'Marca texto libre sin marca_id');
assert_true((string) $pedidoLibre['cotizacion']['items'][0]['marca_nombre'] === 'Marca Libre XYZ', 'Marca texto libre persistida');

\Crm\Cotizaciones::store(array(
    'empresa_id' => $empId,
    'estado' => 'borrador',
    'items' => array(
        array(
            'tipo_item' => 'a_pedido',
            'descripcion' => 'Soplador X200 a pedido',
            'marca_id' => $marcaSeedId,
            'cantidad' => 1,
            'precio_unitario' => 100000,
            'costo_unitario' => 60000,
        ),
    ),
), $login);

$pedidoFail = false;
try {
    \Crm\Cotizaciones::store(array(
        'empresa_id' => $empId,
        'items' => array(
            array('tipo_item' => 'a_pedido', 'cantidad' => 1, 'precio_unitario' => 10),
        ),
    ), $login);
} catch (\Crm\ApiException $e) {
    $pedidoFail = strpos($e->getMessage(), 'descripción') !== false;
}
assert_true($pedidoFail, 'A pedido sin descripción se rechaza');

$colsItems = array();
foreach ($pdo->query('PRAGMA table_info(crm_cotizacion_items)') as $col) {
    $colsItems[] = (string) $col['name'];
}
assert_true(in_array('descripcion_detallada', $colsItems, true), 'Columna descripcion_detallada en ítems');
assert_true(in_array('imagen_url', $colsItems, true), 'Columna imagen_url en ítems');

$png1 = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
$prodDir = dirname(__DIR__) . '/uploads/productos';
if (!is_dir($prodDir)) {
    mkdir($prodDir, 0775, true);
}
$invImg = $prodDir . '/13451.png';
file_put_contents($invImg, $png1);
$prod13451 = (int) $pdo->query("SELECT id FROM productos WHERE codigo = '13451' LIMIT 1")->fetchColumn();
$cotImgCat = \Crm\Cotizaciones::store(array(
    'empresa_id' => $empId,
    'estado' => 'enviada',
    'items' => array(
        array(
            'tipo_item' => 'producto',
            'producto_id' => $prod13451,
            'cantidad' => 1,
            'descripcion_detallada' => 'Eje 25 mm, material AISI 304, largo 1200 mm.',
        ),
    ),
), $login);
$itCat = $cotImgCat['cotizacion']['items'][0];
assert_true(strpos((string) $itCat['descripcion_detallada'], 'AISI 304') !== false, 'Descripción detallada persistida en producto');
assert_true((string) $itCat['imagen_url'] === 'uploads/productos/13451.png', 'Imagen de inventario por archivo SKU');

$tmpPng = sys_get_temp_dir() . '/crm-item-test.png';
file_put_contents($tmpPng, $png1);
$up = \Crm\ItemImagen::guardarUpload(array(
    'name' => 'pieza.png',
    'type' => 'image/png',
    'tmp_name' => $tmpPng,
    'error' => UPLOAD_ERR_OK,
    'size' => filesize($tmpPng),
));
assert_true(strpos($up, 'uploads/cotizacion_items/') === 0 && is_file(dirname(__DIR__) . '/' . $up), 'Upload PNG de ítem a pedido');

$cotPedidoImg = \Crm\Cotizaciones::store(array(
    'empresa_id' => $empId,
    'estado' => 'enviada',
    'items' => array(
        array(
            'tipo_item' => 'a_pedido',
            'descripcion' => 'Carcasa especial soplador',
            'descripcion_detallada' => 'Pintura epoxy RAL 5010. Incluye brida.',
            'imagen_url' => $up,
            'cantidad' => 1,
            'precio_unitario' => 220000,
        ),
    ),
), $login);
$itPedImg = $cotPedidoImg['cotizacion']['items'][0];
assert_true((string) $itPedImg['imagen_url'] === $up, 'A pedido guarda ruta de imagen subida');
$htmlDet = \Crm\CotizacionPdf::html($cotPedidoImg['cotizacion']);
assert_true(strpos($htmlDet, 'Pintura epoxy RAL 5010') !== false, 'PDF imprime descripción detallada');
assert_true(strpos($htmlDet, 'item-thumb') !== false, 'PDF incluye miniatura del ítem');
assert_true(strpos($htmlDet, 'Total línea') !== false, 'PDF mantiene columna de total de línea');

$trav = \Crm\Cotizaciones::store(array(
    'empresa_id' => $empId,
    'estado' => 'borrador',
    'items' => array(
        array(
            'tipo_item' => 'a_pedido',
            'descripcion' => 'Ítem sin foto válida',
            'imagen_url' => '../.env',
            'cantidad' => 1,
            'precio_unitario' => 10,
        ),
    ),
), $login);
assert_true((string) $trav['cotizacion']['items'][0]['imagen_url'] === '', 'Ruta de imagen con .. se descarta');

$gifFail = false;
$tmpGif = sys_get_temp_dir() . '/crm-item-test.gif';
file_put_contents($tmpGif, base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'));
try {
    \Crm\ItemImagen::guardarUpload(array(
        'name' => 'x.gif',
        'type' => 'image/gif',
        'tmp_name' => $tmpGif,
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($tmpGif),
    ));
} catch (\Crm\ApiException $e) {
    $gifFail = strpos($e->getMessage(), 'PNG') !== false || strpos($e->getMessage(), 'JPG') !== false;
}
assert_true($gifFail, 'GIF de ítem se rechaza');
if (is_file($tmpGif)) {
    unlink($tmpGif);
}
if (is_file($tmpPng)) {
    unlink($tmpPng);
}

$statsPed = \Crm\EstadisticasAPedido::obtener(array('periodo' => 'anio'));
assert_true((int) $statsPed['kpis']['n_cotizados'] >= 3, 'KPI ítems a pedido cotizados');
assert_true((int) $statsPed['kpis']['n_ganados'] >= 1, 'KPI ítems a pedido ganados');
assert_true((float) $statsPed['kpis']['monto_ganado'] > 0, 'Monto ganado a pedido > 0');
assert_true($statsPed['kpis']['margen_pct'] !== null && (float) $statsPed['kpis']['margen_pct'] > 0, 'Margen promedio con costo informado');
assert_true(count($statsPed['por_marca']) >= 1, 'Análisis por marca');
$libreMarca = false;
foreach ($statsPed['por_marca'] as $pm) {
    if ((string) $pm['marca'] === 'Marca Libre XYZ' && (int) $pm['en_catalogo'] === 0) {
        $libreMarca = true;
    }
}
assert_true($libreMarca, 'Marca fuera de catálogo identificada');
assert_true(count($statsPed['sugerencias']) >= 1, 'Sugerencia de alta por recurrencia');

$stockAntes = (float) $pdo->query("SELECT stock FROM productos WHERE codigo = '13451' LIMIT 1")->fetchColumn();
$alta = \Crm\Productos::altaCatalogo(array(
    'nombre' => 'Soplador X200 a pedido',
    'descripcion' => 'Soplador X200 a pedido',
    'marca_nombre' => $marcaSeedNom,
    'precio_unitario' => 100000,
));
assert_true(strpos((string) $alta['producto']['codigo'], 'APD-') === 0, 'Código APD generado en alta a catálogo');
assert_true((float) $alta['producto']['stock'] === 0.0, 'Alta a catálogo con stock 0');
$stockDespues = (float) $pdo->query("SELECT stock FROM productos WHERE codigo = '13451' LIMIT 1")->fetchColumn();
assert_true($stockAntes === $stockDespues, 'Alta a catálogo no altera stock existente');
$dupAlta = false;
try {
    \Crm\Productos::altaCatalogo(array(
        'nombre' => 'Otro',
        'codigo' => $alta['producto']['codigo'],
        'precio_unitario' => 1,
    ));
} catch (\Crm\ApiException $e) {
    $dupAlta = strpos($e->getMessage(), 'Ya existe') !== false;
}
assert_true($dupAlta, 'Alta duplicada por código se rechaza');

$cotizadorSrc = (string) file_get_contents($root . '/cotizador.php');
assert_true(strpos($cotizadorSrc, 'folioBadge') !== false, 'Cotizador tiene badge de folio');
assert_true(strpos($cotizadorSrc, 'api/cotizaciones.php?proximo=1') !== false, 'Cotizador pide próximo folio');
$cotFormSrc = (string) file_get_contents($root . '/cotizacion.php');
assert_true(strpos($cotFormSrc, 'folioBadge') !== false, 'Formulario de cotización tiene badge de folio');
$layoutSrc = (string) file_get_contents($root . '/includes/layout.php');
assert_true(strpos($layoutSrc, 'usuarios.php') !== false, 'Menú incluye Usuarios');
assert_true(strpos($layoutSrc, "rol'] === 'admin'") !== false, 'Menú Usuarios restringido a admin');

$listaUsers = \Crm\Usuarios::index();
assert_true(count($listaUsers['usuarios']) >= 2, 'Listado de usuarios seed');
foreach ($listaUsers['usuarios'] as $uRow) {
    assert_true(!isset($uRow['password_hash']), 'Listado no expone password_hash');
}

$altaUser = \Crm\Usuarios::guardar(array(
    'nombre' => 'Ana Cotizaciones',
    'email' => 'ana.cotizaciones@lpaezsis.cl',
    'password' => 'ClaveUser.2026',
    'rol' => 'vendedor',
    'activo' => 1,
));
$nuevoUserId = (int) $altaUser['usuario']['id'];
assert_true($nuevoUserId > 0, 'Alta de usuario');
assert_true($altaUser['usuario']['email'] === 'ana.cotizaciones@lpaezsis.cl', 'Email de usuario persistido');
assert_true($altaUser['usuario']['rol'] === 'vendedor', 'Rol vendedor persistido');
assert_true(!isset($altaUser['usuario']['password_hash']), 'Alta no expone password_hash');
$hashNuevo = (string) $pdo->query('SELECT password_hash FROM crm_usuarios WHERE id = ' . $nuevoUserId)->fetchColumn();
assert_true(password_verify('ClaveUser.2026', $hashNuevo), 'Contraseña con password_hash');

$loginNuevo = \Crm\Auth::login('ana.cotizaciones@lpaezsis.cl', 'ClaveUser.2026');
assert_true((int) $loginNuevo['id'] === $nuevoUserId, 'Login del usuario nuevo');

$forbidAdmin = false;
try {
    \Crm\Auth::requireAdmin();
} catch (\Crm\ApiException $e) {
    $forbidAdmin = $e->status === 403;
}
assert_true($forbidAdmin, 'Vendedor no accede a requireAdmin');

$login = \Crm\Auth::login('ivan.p@example.net', 'Lpaezsis.2026');
assert_true((string) $login['rol'] === 'admin', 'Reingreso admin para CRUD');
assert_true(is_array(\Crm\Auth::requireAdmin()), 'Admin pasa requireAdmin');

$editUser = \Crm\Usuarios::guardar(array(
    'nombre' => 'Ana Editada',
    'email' => 'ana.cotizaciones@lpaezsis.cl',
    'rol' => 'vendedor',
    'activo' => 1,
), $nuevoUserId);
assert_true($editUser['usuario']['nombre'] === 'Ana Editada', 'Edición de nombre de usuario');

\Crm\Usuarios::cambiarPassword($nuevoUserId, 'OtraClave.2026');
$loginCambio = \Crm\Auth::login('ana.cotizaciones@lpaezsis.cl', 'OtraClave.2026');
assert_true((int) $loginCambio['id'] === $nuevoUserId, 'Cambio de contraseña válido');

$dupMail = false;
try {
    \Crm\Usuarios::guardar(array(
        'nombre' => 'Copia',
        'email' => 'ivan.p@example.net',
        'password' => 'ClaveUser.2026',
        'rol' => 'vendedor',
    ));
} catch (\Crm\ApiException $e) {
    $dupMail = strpos($e->getMessage(), 'Ya existe') !== false;
}
assert_true($dupMail, 'Email duplicado se rechaza');

$corta = false;
try {
    \Crm\Usuarios::guardar(array(
        'nombre' => 'Corta',
        'email' => 'corta@lpaezsis.cl',
        'password' => '123',
        'rol' => 'vendedor',
    ));
} catch (\Crm\ApiException $e) {
    $corta = strpos($e->getMessage(), '8 caracteres') !== false;
}
assert_true($corta, 'Contraseña corta se rechaza');

$login = \Crm\Auth::login('ivan.p@example.net', 'Lpaezsis.2026');
$sinAdmin = false;
try {
    \Crm\Usuarios::guardar(array(
        'nombre' => $login['nombre'],
        'email' => $login['email'],
        'rol' => 'vendedor',
        'activo' => 1,
    ), (int) $login['id']);
} catch (\Crm\ApiException $e) {
    $sinAdmin = strpos($e->getMessage(), 'sin un administrador') !== false;
}
assert_true($sinAdmin, 'No se degrada el último admin');

$inactivo = \Crm\Usuarios::guardar(array(
    'nombre' => 'Ana Editada',
    'email' => 'ana.cotizaciones@lpaezsis.cl',
    'rol' => 'vendedor',
    'activo' => 0,
), $nuevoUserId);
assert_true((int) $inactivo['usuario']['activo'] === 0, 'Usuario se puede inactivar');
$loginInact = false;
try {
    \Crm\Auth::login('ana.cotizaciones@lpaezsis.cl', 'OtraClave.2026');
} catch (\Crm\ApiException $e) {
    $loginInact = $e->status === 401;
}
assert_true($loginInact, 'Usuario inactivo no inicia sesión');

$login = \Crm\Auth::login('ivan.p@example.net', 'Lpaezsis.2026');
$colsEmp = $pdo->query('PRAGMA table_info(crm_empresas)')->fetchAll(PDO::FETCH_ASSOC);
$colsCot = $pdo->query('PRAGMA table_info(crm_cotizaciones)')->fetchAll(PDO::FETCH_ASSOC);
$nombresEmp = array();
foreach ($colsEmp as $c) {
    $nombresEmp[] = $c['name'];
}
$nombresCot = array();
foreach ($colsCot as $c) {
    $nombresCot[] = $c['name'];
}
assert_true(in_array('lista_precio_id', $nombresEmp, true), 'Columna lista_precio_id en empresas');
assert_true(in_array('lista_precio_id', $nombresCot, true), 'Columna lista_precio_id en cotizaciones');
$idxCot = $pdo->query('PRAGMA index_list(crm_cotizaciones)')->fetchAll(PDO::FETCH_ASSOC);
$idxItems = $pdo->query('PRAGMA index_list(crm_cotizacion_items)')->fetchAll(PDO::FETCH_ASSOC);
$idxCotN = array();
foreach ($idxCot as $i) {
    $idxCotN[] = $i['name'];
}
$idxItemN = array();
foreach ($idxItems as $i) {
    $idxItemN[] = $i['name'];
}
assert_true(in_array('ix_crm_cot_empresa_id', $idxCotN, true), 'Índice compuesto empresa_id,id');
assert_true(in_array('ix_crm_cot_items_prod_cot', $idxItemN, true), 'Índice compuesto producto_id,cotizacion_id');

$listasSeed = \Crm\ListasPrecios::index();
assert_true(count($listasSeed['listas']) >= 1, 'Seed de lista de precios');
$defLista = \Crm\ListasPrecios::predeterminada();
assert_true(is_array($defLista) && (int) $defLista['es_default'] === 1, 'Hay lista predeterminada');

assert_true(\Crm\Precios::aplicarAjuste(1000, 5) === 1050.0, 'Ajuste +5%');
assert_true(\Crm\Precios::aplicarAjuste(1000, -10) === 900.0, 'Ajuste -10%');

$listaDesc = \Crm\ListasPrecios::guardar(array(
    'nombre' => 'Mayorista -10',
    'porcentaje_ajuste' => -10,
    'es_default' => 0,
    'estado' => 'activa',
));
$listaDescId = (int) $listaDesc['lista']['id'];
assert_true($listaDescId > 0, 'Alta de lista de precios');

$otraDefault = \Crm\ListasPrecios::guardar(array(
    'nombre' => 'Otra default',
    'porcentaje_ajuste' => 0,
    'es_default' => 1,
    'estado' => 'activa',
));
$nDefault = (int) $pdo->query('SELECT COUNT(*) FROM crm_listas_precios WHERE es_default = 1')->fetchColumn();
assert_true($nDefault === 1, 'Solo una lista predeterminada');
assert_true((int) $otraDefault['lista']['es_default'] === 1, 'Nueva lista queda como default');

$empLista = \Crm\Empresas::store(array(
    'rut' => '76.222.333-3',
    'razon_social' => 'Cliente Lista Precios SpA',
    'industria' => 'Agroindustria',
    'region' => 'Maule',
    'origen' => 'web',
    'estado' => 'activa',
    'lista_precio_id' => $listaDescId,
), $login);
$empListaId = (int) $empLista['empresa']['id'];
assert_true((int) $empLista['empresa']['lista_precio_id'] === $listaDescId, 'Empresa guarda lista_precio_id');

$prodLista = $pdo->query("SELECT * FROM productos WHERE codigo = '13451' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$prodAlt = $pdo->query("SELECT * FROM productos WHERE codigo = '13514' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$base13451 = (float) $prodLista['precio_unitario'];
$stockListaAntes = (float) $prodLista['stock'];
$resLista = \Crm\Precios::resolver($empListaId, (int) $prodLista['id'], $listaDescId);
assert_true($resLista['origen'] === 'lista', 'Sin historial usa lista de precios');
assert_true(abs($resLista['precio_unitario'] - \Crm\Precios::aplicarAjuste($base13451, -10)) < 0.001, 'Precio con -10% sobre base');

$cotHist = \Crm\Cotizaciones::store(array(
    'empresa_id' => $empListaId,
    'lista_precio_id' => $listaDescId,
    'estado' => 'enviada',
    'descuento' => 0,
    'items' => array(
        array(
            'producto_id' => (int) $prodLista['id'],
            'cantidad' => 1,
            'precio_unitario' => 55555,
        ),
    ),
), $login);
assert_true((int) $cotHist['cotizacion']['lista_precio_id'] === $listaDescId, 'Cotización guarda lista_precio_id');
assert_true((float) $cotHist['cotizacion']['items'][0]['precio_unitario'] === 55555.0, 'Precio histórico persistido');

$resHist = \Crm\Precios::resolver($empListaId, (int) $prodLista['id'], $listaDescId);
assert_true($resHist['origen'] === 'historial', 'Prioridad 1 historial del cliente');
assert_true((float) $resHist['precio_unitario'] === 55555.0, 'Precio histórico precargado');
assert_true(strpos((string) $resHist['badge'], 'Último precio cliente') !== false, 'Badge de último precio');

$resAlt = \Crm\Precios::resolver($empListaId, (int) $prodAlt['id'], $listaDescId);
assert_true($resAlt['origen'] === 'lista', 'SKU sin historial sigue en lista');

\Crm\Cotizaciones::store(array(
    'empresa_id' => $empListaId,
    'estado' => 'rechazada',
    'descuento' => 0,
    'items' => array(
        array(
            'producto_id' => (int) $prodLista['id'],
            'cantidad' => 1,
            'precio_unitario' => 1,
        ),
    ),
), $login);
$resSkip = \Crm\Precios::resolver($empListaId, (int) $prodLista['id'], $listaDescId);
assert_true((float) $resSkip['precio_unitario'] === 55555.0, 'Rechazada no pisa el último precio');

$cotPedPrecio = \Crm\Cotizaciones::store(array(
    'empresa_id' => $empListaId,
    'estado' => 'borrador',
    'descuento' => 0,
    'items' => array(
        array(
            'tipo_item' => 'a_pedido',
            'descripcion' => 'Carcasa sin ajuste automático',
            'cantidad' => 1,
            'precio_unitario' => 220000,
            'costo_unitario' => 100000,
        ),
    ),
), $login);
assert_true((float) $cotPedPrecio['cotizacion']['items'][0]['precio_unitario'] === 220000.0, 'A pedido no aplica lista');

$stockListaDespues = (float) $pdo->query("SELECT stock FROM productos WHERE codigo = '13451'")->fetchColumn();
$precioInv = (float) $pdo->query("SELECT precio_unitario FROM productos WHERE codigo = '13451'")->fetchColumn();
assert_true($stockListaAntes === $stockListaDespues, 'Lista de precios no altera stock');
assert_true($precioInv === $base13451, 'Lista de precios no altera precio de inventario');

$layoutSrc2 = (string) file_get_contents($root . '/includes/layout.php');
assert_true(strpos($layoutSrc2, 'listas_precios.php') !== false, 'Menú incluye Listas de precios');
$cotizadorSrc2 = (string) file_get_contents($root . '/cotizador.php');
assert_true(strpos($cotizadorSrc2, 'lista_precio_id') !== false, 'Cotizador selector de lista');
assert_true(strpos($cotizadorSrc2, 'api/precios.php') !== false, 'Cotizador consulta jerarquía de precios');
assert_true(strpos($cotizadorSrc2, 'var marcasCatalogo') !== false, 'Cotizador declara marcasCatalogo');
$posNotas = strpos($cotizadorSrc2, 'id="notas"');
$posMarcasPdf = strpos($cotizadorSrc2, 'id="marcasBox"');
$posGuardar = strpos($cotizadorSrc2, 'id="btnGuardar"');
assert_true($posNotas !== false && $posMarcasPdf !== false && $posGuardar !== false && $posNotas < $posMarcasPdf && $posMarcasPdf < $posGuardar, 'Marcas PDF van entre notas y guardar');
$appJsSrc = (string) file_get_contents($root . '/assets/js/app.js');
assert_true(strpos($appJsSrc, 'window.crmParseNum') !== false && strpos($appJsSrc, 'replace(/,/g, ".")') !== false, 'crmParseNum convierte coma a punto');
assert_true(strpos($cotizadorSrc2, 'crmParseNum') !== false, 'Cotizador usa crmParseNum');
assert_true(strpos($cotizadorSrc2, 'inputmode="decimal"') !== false && strpos($cotizadorSrc2, 'sanitizeItems') !== false, 'Cotizador cantidad admite decimales con coma');
$crearSrc = (string) file_get_contents($root . '/api/crear_cotizacion.php');
assert_true(strpos($crearSrc, 'crm_float(') !== false, 'crear_cotizacion sanitiza descuento con crm_float');
assert_true(strpos($crearSrc, 'payloadFail') !== false && strpos($crearSrc, 'catch (\\Throwable') !== false, 'crear_cotizacion JSON de error y Throwable');
$httpSrc = (string) file_get_contents($root . '/src/Http.php');
assert_true(strpos($httpSrc, 'catch (\\Throwable') !== false, 'Http captura Throwable');
assert_true(strpos($httpSrc, 'success') !== false && strpos($httpSrc, 'payloadFail') !== false, 'Http JSON incluye success');
assert_true(strpos($httpSrc, 'noCacheHeaders') !== false && strpos($httpSrc, 'Pragma: no-cache') !== false, 'Http envía cabeceras no-cache');
assert_true(strpos($crearSrc, 'Pragma: no-cache') !== false && strpos($crearSrc, 'buscarParaCotizador') !== false, 'buscar_producto no-cache y cruza inventario');
assert_true(strpos($appJsSrc, 'cache: "no-store"') !== false && strpos($appJsSrc, 'window.crmStockFromApi') !== false, 'crmApi no-store y crmStockFromApi');
assert_true(strpos($cotizadorSrc2, 'crmStockFromApi(p, pr)') !== false, 'Cotizador usa stock fresco de precios+búsqueda');
$preciosSrc = (string) file_get_contents($root . '/src/Precios.php');
assert_true(strpos($preciosSrc, 'InventarioStock::stockPorCodigo') !== false, 'Precios::pack prioriza stock de inventario SQLite');

$prod13555 = $pdo->query("SELECT id, stock FROM productos WHERE codigo = '13555' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
assert_true(is_array($prod13555), 'Producto inventario 13555');
$id13555 = (int) $prod13555['id'];
$stock13555Orig = (float) $prod13555['stock'];
$pdo->prepare('UPDATE productos SET stock = ? WHERE id = ?')->execute(array(77.5, $id13555));
$precioConStock = \Crm\Precios::resolver(0, $id13555, 0);
assert_true(isset($precioConStock['stock']) && (float) $precioConStock['stock'] === 77.5, 'Precios::resolver expone stock actualizado');
$_GET['q'] = '13555';
$idx13555 = \Crm\Productos::index();
unset($_GET['q']);
$hit13555 = null;
foreach ($idx13555['productos'] as $pIdx) {
    if ((string) $pIdx['codigo'] === '13555') {
        $hit13555 = $pIdx;
        break;
    }
}
assert_true(is_array($hit13555) && (float) $hit13555['stock'] === 77.5, 'Productos::index lee stock actualizado');
$like13555 = '%13555%';
$buscarStmt = $pdo->prepare(
    'SELECT id, codigo, codigo AS sku, nombre, descripcion, stock, precio_unitario, unidad
     FROM productos
     WHERE activo = 1 AND (nombre LIKE ? OR codigo LIKE ?)
     ORDER BY nombre ASC LIMIT 20'
);
$buscarStmt->execute(array($like13555, $like13555));
$buscar13555 = $buscarStmt->fetch(PDO::FETCH_ASSOC);
assert_true(is_array($buscar13555) && (float) $buscar13555['stock'] === 77.5, 'SQL buscar_producto lee stock actualizado');
$pdo->prepare('UPDATE productos SET stock = ? WHERE id = ?')->execute(array($stock13555Orig, $id13555));
$stock13555Back = (float) $pdo->query("SELECT stock FROM productos WHERE codigo = '13555' LIMIT 1")->fetchColumn();
assert_true($stock13555Back === $stock13555Orig, 'Test restaura stock 13555');

$invDb = $root . '/data/test-inv-stock.sqlite';
foreach (array($invDb, $invDb . '-wal', $invDb . '-shm', $invDb . '-journal') as $f) {
    if (is_file($f)) {
        unlink($f);
    }
}
$invPdo = new PDO('sqlite:' . $invDb);
$invPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$invPdo->exec(
    'CREATE TABLE Product (
        id TEXT PRIMARY KEY,
        code TEXT UNIQUE,
        name TEXT,
        description TEXT,
        stock REAL,
        averageUnitCost REAL
    )'
);
$invPdo->prepare('INSERT INTO Product (id, code, name, description, stock, averageUnitCost) VALUES (?, ?, ?, ?, ?, ?)')->execute(
    array('inv-13555', '13555', 'Correa Sonic 16 GRV 13555', 'Correa', 2, 1000)
);
putenv('INV_SQLITE_PATH=' . $invDb);
\Crm\InventarioStock::reset();
$crmStock = (float) $pdo->query("SELECT stock FROM productos WHERE codigo = '13555'")->fetchColumn();
assert_true($crmStock === $stock13555Orig, 'CRM productos.stock no se altera al leer inventario');
assert_true(\Crm\InventarioStock::stockPorCodigo('13555') === 2.0, 'InventarioStock lee Product.stock=2');
$precioInvLive = \Crm\Precios::resolver(0, $id13555, 0);
assert_true((float) $precioInvLive['stock'] === 2.0, 'Precios usa stock 2 del SQLite aunque CRM tenga 5');
$filaBuscar = \Crm\InventarioStock::aplicarAFila($buscar13555);
assert_true((float) $filaBuscar['stock'] === 2.0, 'buscar_producto overlay stock de inventario');
$sinSku = \Crm\InventarioStock::stockPorCodigo('NO-EXISTE');
assert_true($sinSku === null, 'SKU ausente en inventario no pisa el fallback');

$antes12852 = $pdo->prepare("SELECT id FROM productos WHERE codigo = '12852-48' LIMIT 1");
$antes12852->execute();
assert_true($antes12852->fetchColumn() === false, 'SKU 12852-48 no está en catálogo CRM');
$stock13451AntesInv = (float) $pdo->query("SELECT stock FROM productos WHERE codigo = '13451' LIMIT 1")->fetchColumn();
$invPdo->prepare('INSERT INTO Product (id, code, name, description, stock, averageUnitCost) VALUES (?, ?, ?, ?, ?, ?)')->execute(
    array('inv-12852-48', '12852-48', '3x48 P AIR KNIFE SONIC XE', 'Cuchillo de aire Sonic XE 3x48', 8, 15490)
);
\Crm\InventarioStock::reset();
$hitsInvOnly = \Crm\InventarioStock::buscar('12852-48', 20);
assert_true(count($hitsInvOnly) === 1 && (string) $hitsInvOnly[0]['code'] === '12852-48', 'InventarioStock::buscar encuentra 12852-48');
$porNombre = \Crm\InventarioStock::buscar('AIR KNIFE', 20);
$hitNombre = false;
foreach ($porNombre as $hInv) {
    if ((string) $hInv['code'] === '12852-48') {
        $hitNombre = true;
    }
}
assert_true($hitNombre, 'InventarioStock::buscar por nombre halla 12852-48');

$cotizHits = \Crm\Productos::buscarParaCotizador('12852-48', 20);
$hit12852 = null;
foreach ($cotizHits as $pHit) {
    if ((string) $pHit['codigo'] === '12852-48' || (string) $pHit['sku'] === '12852-48') {
        $hit12852 = $pHit;
        break;
    }
}
assert_true(is_array($hit12852), 'Cotizador encuentra SKU solo de inventario');
assert_true((int) $hit12852['id'] > 0, 'SKU de inventario tiene id CRM');
assert_true((float) $hit12852['stock'] === 8.0, 'Cotizador muestra stock vivo 8 de SQLite');
assert_true((float) $hit12852['precio_unitario'] === 15490.0, 'Precio inicial desde averageUnitCost');
assert_true(strpos((string) $hit12852['nombre'], 'AIR KNIFE') !== false, 'Nombre copiado de inventario');
$crm12852 = $pdo->query("SELECT id, stock, precio_unitario FROM productos WHERE codigo = '12852-48' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
assert_true(is_array($crm12852), 'SKU 12852-48 quedó en productos');
assert_true((float) $crm12852['stock'] === 0.0, 'Alta desde inventario deja productos.stock = 0');
assert_true((int) $crm12852['id'] === (int) $hit12852['id'], 'id CRM coincide con búsqueda');

$segunda = \Crm\Productos::buscarParaCotizador('12852-48', 20);
assert_true(count($segunda) >= 1, 'Segunda búsqueda sigue encontrando 12852-48');
$dupCount = (int) $pdo->query("SELECT COUNT(*) FROM productos WHERE codigo = '12852-48'")->fetchColumn();
assert_true($dupCount === 1, 'No duplica el SKU en catálogo CRM');
$crmStock12852b = (float) $pdo->query("SELECT stock FROM productos WHERE codigo = '12852-48'")->fetchColumn();
assert_true($crmStock12852b === 0.0, 'Rebuscar no actualiza productos.stock');

$_GET['q'] = '12852';
$idx12852 = \Crm\Productos::index();
unset($_GET['q']);
$idxHit = null;
foreach ($idx12852['productos'] as $pIdx2) {
    if ((string) $pIdx2['codigo'] === '12852-48') {
        $idxHit = $pIdx2;
        break;
    }
}
assert_true(is_array($idxHit) && (float) $idxHit['stock'] === 8.0, 'Productos::index fusiona SKU de inventario');

$stock13451DespInv = (float) $pdo->query("SELECT stock FROM productos WHERE codigo = '13451' LIMIT 1")->fetchColumn();
assert_true($stock13451AntesInv === $stock13451DespInv, 'Alta de SKU inventario no altera stock de SKUs existentes');
$crmStock13555 = (float) $pdo->query("SELECT stock FROM productos WHERE codigo = '13555' LIMIT 1")->fetchColumn();
assert_true($crmStock13555 === $stock13555Orig, 'Overlay/alta no altera productos.stock de 13555');

putenv('INV_SQLITE_PATH=');
\Crm\InventarioStock::reset();
$precioFallback = \Crm\Precios::resolver(0, $id13555, 0);
assert_true((float) $precioFallback['stock'] === $stock13555Orig, 'Sin INV_SQLITE_PATH vuelve a productos.stock');
if (is_file($invDb)) {
    unlink($invDb);
}

assert_true(is_file($root . '/MANUAL_USUARIO.md'), 'Existe MANUAL_USUARIO.md');
$manualMd = (string) file_get_contents($root . '/MANUAL_USUARIO.md');
assert_true(strpos($manualMd, '```mermaid') !== false, 'Manual incluye diagrama Mermaid');
assert_true(strpos($manualMd, 'artifacts/cotizador_ultimo_precio_cliente.webp') !== false, 'Manual referencia badge de último precio');
assert_true(strpos($manualMd, 'artifacts/listas_precios_listado.webp') !== false, 'Manual referencia listas de precios');
assert_true(strpos($manualMd, 'artifacts/usuarios_listado.webp') !== false, 'Manual referencia usuarios');
assert_true(strpos($manualMd, '[0:00') !== false && strpos($manualMd, 'inversionistas') !== false, 'Manual incluye guion para inversionistas');
$layoutSrc3 = (string) file_get_contents($root . '/includes/layout.php');
assert_true(strpos($layoutSrc3, 'manual.php') !== false, 'Menú incluye Manual');
$htmlManual = \Crm\Manual::html(false);
assert_true(strpos($htmlManual, 'class="mermaid"') !== false, 'HTML del manual conserva Mermaid');
assert_true(strpos($htmlManual, 'manual-img') !== false, 'HTML del manual incluye imágenes demo');
$htmlPdf = \Crm\Manual::html(true);
assert_true(strpos($htmlPdf, 'flow-step') !== false, 'PDF del manual usa diagrama estático');
$pdfManual = \Crm\Manual::generarPdf();
assert_true(strpos($pdfManual, '%PDF') === 0, 'PDF del manual comienza con %PDF');
assert_true(strlen($pdfManual) > 20000, 'PDF del manual tiene contenido');

assert_true(\Crm\Cotizaciones::normalizarFolio('99') === 'COT-' . date('Y') . '-0099', 'Normaliza correlativo a COT-YYYY-NNNN');
assert_true(\Crm\Cotizaciones::normalizarFolio('cot-2026-7') === 'COT-2026-0007', 'Normaliza folio con padding');

$cotFolioA = \Crm\Cotizaciones::store(array(
    'empresa_id' => $empId,
    'estado' => 'borrador',
    'descuento' => 0,
    'items' => array(array('producto_id' => (int) $prod['id'], 'cantidad' => 1)),
), $login);
$cotFolioB = \Crm\Cotizaciones::store(array(
    'empresa_id' => $empId,
    'estado' => 'borrador',
    'descuento' => 0,
    'items' => array(array('producto_id' => (int) $prod['id'], 'cantidad' => 1)),
), $login);
$idFolioA = (int) $cotFolioA['cotizacion']['id'];
$folioB = (string) $cotFolioB['cotizacion']['folio'];
assert_true($cotFolioA['cotizacion']['folio_editable'] === true, 'Borrador permite cambiar folio');

$nuevoFolio = 'COT-' . date('Y') . '-8801';
$ren = \Crm\Cotizaciones::actualizarFolio($idFolioA, array('nuevo_numero' => $nuevoFolio));
assert_true($ren['cotizacion']['folio'] === $nuevoFolio, 'Admin cambia folio de cotización libre');
$same = \Crm\Cotizaciones::actualizarFolio($idFolioA, array('folio' => $nuevoFolio));
assert_true($same['cotizacion']['folio'] === $nuevoFolio, 'Mismo folio no falla');

try {
    \Crm\Cotizaciones::actualizarFolio($idFolioA, array('nuevo_numero' => $folioB));
    assert_true(false, 'Folio duplicado debe fallar');
} catch (\Crm\ApiException $e) {
    assert_true($e->status === 409, 'Folio duplicado = 409');
}

try {
    \Crm\Cotizaciones::actualizarFolio($idFolioA, array('nuevo_numero' => 'FOO-1'));
    assert_true(false, 'Folio inválido debe fallar');
} catch (\Crm\ApiException $e) {
    assert_true($e->status === 400, 'Folio inválido = 400');
}

$cotAcept = \Crm\Cotizaciones::store(array(
    'empresa_id' => $empId,
    'estado' => 'aceptada',
    'descuento' => 0,
    'items' => array(array('producto_id' => (int) $prod['id'], 'cantidad' => 1)),
), $login);
assert_true($cotAcept['cotizacion']['folio_editable'] === false, 'Aceptada no es editable');
try {
    \Crm\Cotizaciones::actualizarFolio((int) $cotAcept['cotizacion']['id'], array('nuevo_numero' => 'COT-' . date('Y') . '-9901'));
    assert_true(false, 'Aceptada no debe cambiar folio');
} catch (\Crm\ApiException $e) {
    assert_true($e->status === 403, 'Folio usado = 403');
}

$vendLogin = \Crm\Auth::login('nathan.k@example.net', 'Lpaezsis.2026');
assert_true($vendLogin['rol'] === 'vendedor', 'Login vendedor para folio');
try {
    \Crm\Cotizaciones::actualizarFolio($idFolioA, array('nuevo_numero' => 'COT-' . date('Y') . '-8803'));
    assert_true(false, 'Vendedor no cambia folio');
} catch (\Crm\ApiException $e) {
    assert_true($e->status === 403, 'Vendedor folio = 403');
}
\Crm\Auth::login('ivan.p@example.net', 'Lpaezsis.2026');

$apiFolioSrc = (string) file_get_contents($root . '/api/cotizacion_folio.php');
assert_true(strpos($apiFolioSrc, 'actualizarFolio') !== false, 'Endpoint dedicado de folio');
$apiCotSrc = (string) file_get_contents($root . '/api/cotizaciones.php');
assert_true(strpos($apiCotSrc, "action === 'folio'") !== false, 'PUT cotizaciones action=folio');
$uiCot = (string) file_get_contents($root . '/cotizacion.php');
assert_true(strpos($uiCot, 'btnCambiarFolio') !== false, 'UI Cambiar folio en ficha');
assert_true(strpos($uiCot, 'inputmode="decimal"') !== false && strpos($uiCot, 'sanitizeItems') !== false, 'Ficha cantidad admite decimales con coma');
assert_true(strpos($uiCot, 'crmParseNum') !== false, 'Ficha parsea coma y punto');
assert_true(strpos($uiCot, 'function aplicarCotizacion') !== false, 'Ficha aplica payload GET de cotización');
assert_true(strpos($uiCot, 'crmSettle') !== false, 'Ficha no bloquea si un catálogo falla');
assert_true(strpos($uiCot, 'api/cotizaciones.php?id=') !== false, 'Ficha pide GET cotización por id');
$showEdit = \Crm\Cotizaciones::show($idFolioA);
$cEdit = $showEdit['cotizacion'];
foreach (array('empresa_id', 'contacto_id', 'vendedor_id', 'condiciones_pago', 'plazo_entrega', 'lugar_entrega', 'descuento', 'notas', 'items') as $kShow) {
    assert_true(array_key_exists($kShow, $cEdit), 'show() expone ' . $kShow);
}
assert_true(is_array($cEdit['items']) && count($cEdit['items']) >= 1, 'show() incluye ítems');
$prodSrc = (string) file_get_contents($root . '/src/Productos.php');
assert_true(strpos($prodSrc, 'tablaTieneUpdatedAt()') !== false, 'Productos::index tolera productos sin updated_at');
$uiList = (string) file_get_contents($root . '/cotizaciones.php');
assert_true(strpos($uiList, 'data-folio') !== false, 'UI Cambiar folio en listado');
assert_true(strpos($uiList, 'id="fEstado"') !== false, 'Listado filtra por estado');
assert_true(strpos($uiList, 'crmEmpresaPicker') !== false, 'Listado filtra empresa con typeahead');
assert_true(strpos($uiList, 'dropdown-toggle') !== false && strpos($uiList, 'data-del') !== false, 'Eliminar va en menú Más');

$layoutP0 = (string) file_get_contents($root . '/includes/layout.php');
assert_true(strpos($layoutP0, 'nav-group-label') !== false, 'Menú agrupado por secciones');
assert_true(strpos($layoutP0, 'nav-link-muted') !== false, 'Contactos/Manual/Marcas con peso menor');
$cssP0 = (string) file_get_contents($root . '/assets/css/app.css');
assert_true(strpos($cssP0, 'flex-wrap: nowrap') !== false, 'Sidebar nav no se parte en dos columnas');

$cotizadorP0 = (string) file_get_contents($root . '/cotizador.php');
assert_true(strpos($cotizadorP0, 'empresa_q') !== false && strpos($cotizadorP0, 'crmEmpresaPicker') !== false, 'Cotizador busca empresa por typeahead');
assert_true(strpos($cotizadorP0, "\$_GET['empresa_id']") !== false, 'Cotizador acepta empresa_id en URL');

$fichaP0 = (string) file_get_contents($root . '/empresa.php');
assert_true(strpos($fichaP0, 'btnCotizar') !== false, 'Ficha tiene CTA Cotizar');
assert_true(strpos($fichaP0, 'btnWhatsapp') !== false && strpos($fichaP0, 'crmWhatsAppUrl') !== false, 'Ficha tiene CTA WhatsApp');

$dashSrc = (string) file_get_contents($root . '/index.php');
assert_true(strpos($dashSrc, '<h2 class="h6"') !== false, 'Dashboard H2 de actividades está bien formado');
assert_true(strpos($dashSrc, 'actividades.php?estado=pendiente&agenda=hoy') !== false, 'KPI hoy enlaza a agenda');
assert_true(strpos($dashSrc, 'agenda=vencidas') !== false, 'KPI vencidas enlaza a agenda');

$_GET = array();
$dashP0 = \Crm\Dashboard::stats();
assert_true(isset($dashP0['kpis']['actividades_hoy'], $dashP0['kpis']['actividades_vencidas']), 'Dashboard expone KPIs de agenda hoy/vencidas');

$_GET = array('estado' => 'enviada', 'empresa_id' => (string) $empId);
$filtradas = \Crm\Cotizaciones::index();
assert_true(isset($filtradas['cotizaciones']) && is_array($filtradas['cotizaciones']), 'Cotizaciones::index acepta estado y empresa_id');
foreach ($filtradas['cotizaciones'] as $rowF) {
    assert_true((string) $rowF['estado'] === 'enviada', 'Filtro estado=enviada');
    assert_true((int) $rowF['empresa_id'] === (int) $empId, 'Filtro empresa_id');
}
$_GET = array();

$_GET = array('q' => 'a', 'limit' => '2');
$empLim = \Crm\Empresas::index();
assert_true(count($empLim['empresas']) <= 2, 'Empresas::index respeta limit de typeahead');
$_GET = array();

$srcP1 = \Crm\Cotizaciones::store(array(
    'empresa_id' => $empId,
    'contacto_id' => (int) $cto['contacto']['id'],
    'oportunidad_id' => (int) $opp['oportunidad']['id'],
    'estado' => 'enviada',
    'descuento' => 500,
    'notas' => 'Origen P1',
    'validez_oferta' => '15 días',
    'items' => array(array('producto_id' => (int) $prod['id'], 'cantidad' => 2)),
), $login);
assert_true((int) $srcP1['cotizacion']['oportunidad_id'] === (int) $opp['oportunidad']['id'], 'Alta vincula oportunidad');
$dupP1 = \Crm\Cotizaciones::duplicar((int) $srcP1['cotizacion']['id'], $login);
assert_true((int) $dupP1['cotizacion']['id'] !== (int) $srcP1['cotizacion']['id'], 'Duplicar crea id nuevo');
assert_true($dupP1['cotizacion']['folio'] !== $srcP1['cotizacion']['folio'], 'Duplicar asigna folio nuevo');
assert_true((string) $dupP1['cotizacion']['estado'] === 'borrador', 'Duplicado nace en borrador');
assert_true((int) $dupP1['cotizacion']['empresa_id'] === (int) $empId, 'Duplicado conserva empresa');
assert_true((int) $dupP1['cotizacion']['contacto_id'] === (int) $cto['contacto']['id'], 'Duplicado conserva contacto');
assert_true((int) $dupP1['cotizacion']['oportunidad_id'] === (int) $opp['oportunidad']['id'], 'Duplicado conserva oportunidad');
assert_true(count($dupP1['cotizacion']['items']) === 1, 'Duplicado copia ítems');
assert_true((string) $dupP1['cotizacion']['notas'] === 'Origen P1', 'Duplicado copia notas');
$keepOpp = \Crm\Cotizaciones::update((int) $dupP1['cotizacion']['id'], array(
    'empresa_id' => $empId,
    'estado' => 'borrador',
    'descuento' => 0,
    'items' => array(array('producto_id' => (int) $prod['id'], 'cantidad' => 1)),
), $login);
assert_true((int) $keepOpp['cotizacion']['oportunidad_id'] === (int) $opp['oportunidad']['id'], 'Update sin oportunidad_id conserva el vínculo');
try {
    \Crm\Cotizaciones::store(array(
        'empresa_id' => $empId,
        'oportunidad_id' => 999999,
        'estado' => 'borrador',
        'items' => array(array('producto_id' => (int) $prod['id'], 'cantidad' => 1)),
    ), $login);
    assert_true(false, 'Oportunidad inexistente debe fallar');
} catch (\Crm\ApiException $e) {
    assert_true($e->status === 404, 'Oportunidad inexistente = 404');
}

$apiCotSrcP1 = (string) file_get_contents($root . '/api/cotizaciones.php');
assert_true(strpos($apiCotSrcP1, "action === 'duplicar'") !== false, 'POST cotizaciones action=duplicar');
$uiListP1 = (string) file_get_contents($root . '/cotizaciones.php');
assert_true(strpos($uiListP1, 'data-dup') !== false, 'Listado tiene Duplicar');
$uiCotP1 = (string) file_get_contents($root . '/cotizacion.php');
assert_true(strpos($uiCotP1, 'btnDuplicarCot') !== false, 'Ficha tiene Duplicar');
assert_true(strpos($uiCotP1, 'crm-save-bar') !== false, 'Ficha tiene barra fija Guardar');
assert_true(strpos($uiCotP1, 'chkCosto') !== false && strpos($uiCotP1, 'col-costo') !== false, 'Ficha puede ocultar costo');
$uiAltaP1 = (string) file_get_contents($root . '/cotizador.php');
assert_true(strpos($uiAltaP1, "\$_GET['oportunidad_id']") !== false, 'Cotizador acepta oportunidad_id en URL');
assert_true(strpos($uiAltaP1, 'crm-save-bar') !== false, 'Cotizador tiene barra fija Guardar');
assert_true(strpos($uiAltaP1, 'chkCosto') !== false, 'Cotizador tiene toggle de costo');
$uiOppP1 = (string) file_get_contents($root . '/oportunidades.php');
assert_true(strpos($uiOppP1, 'btn-cotizar-opp') !== false, 'Kanban tiene Cotizar desde oportunidad');
$uiEmpP1 = (string) file_get_contents($root . '/empresa.php');
assert_true(strpos($uiEmpP1, 'oportunidad_id=') !== false, 'Ficha empresa cotiza desde oportunidad');
$jsP1 = (string) file_get_contents($root . '/assets/js/app.js');
assert_true(strpos($jsP1, 'crmInitCostoToggle') !== false && strpos($jsP1, 'crmBusyButton') !== false, 'JS comparte toggle de costo y busy button');
$cssP1 = (string) file_get_contents($root . '/assets/css/app.css');
assert_true(strpos($cssP1, 'crm-hide-cost') !== false && strpos($cssP1, '.crm-save-bar') !== false, 'CSS de costo oculto y barra fija');

$histEmp = \Crm\Precios::historialEmpresa((int) $empId);
assert_true(is_array($histEmp) && count($histEmp) >= 1, 'Historial SKU de empresa reusa Precios');
$skuHit = false;
foreach ($histEmp as $skuRow) {
    if ((int) $skuRow['producto_id'] === (int) $prod['id']) {
        $skuHit = true;
        assert_true(isset($skuRow['badge'], $skuRow['folio'], $skuRow['precio_unitario']), 'SKU expone badge folio y precio');
    }
}
assert_true($skuHit, 'Historial incluye el SKU cotizado');
$fichaP2 = \Crm\Empresas::show((int) $empId);
assert_true(isset($fichaP2['skus']) && is_array($fichaP2['skus']) && count($fichaP2['skus']) >= 1, 'Ficha empresa expone skus');

assert_true(\Crm\Catalog::etiquetaEtapa('calificacion') === 'Calificación', 'Etiqueta humana Calificación');
assert_true(\Crm\Catalog::etiquetaEtapa('negociacion') === 'Negociación', 'Etiqueta humana Negociación');
$catAll = \Crm\Catalog::all();
assert_true(isset($catAll['etapa_etiquetas']['propuesta']) && $catAll['etapa_etiquetas']['propuesta'] === 'Propuesta', 'Catálogo expone etapa_etiquetas');

try {
    \Crm\Oportunidades::store(array(
        'empresa_id' => $empId,
        'titulo' => 'Sin motivo',
        'etapa' => 'perdida',
        'valor_estimado' => 1000,
        'origen_canal' => 'web',
    ), $login);
    assert_true(false, 'Pérdida sin motivo debe fallar');
} catch (\Crm\ApiException $e) {
    assert_true(strpos($e->getMessage(), 'motivo') !== false, 'Pérdida exige motivo');
}
$oppPerdida = \Crm\Oportunidades::store(array(
    'empresa_id' => $empId,
    'titulo' => 'Perdida con motivo',
    'etapa' => 'perdida',
    'valor_estimado' => 1000,
    'origen_canal' => 'web',
    'motivo_perdida' => 'Eligió competencia',
), $login);
assert_true((string) $oppPerdida['oportunidad']['motivo_perdida'] === 'Eligió competencia', 'Motivo de pérdida persistido');
$showOpp = \Crm\Oportunidades::show((int) $opp['oportunidad']['id']);
assert_true(array_key_exists('proxima_actividad', $showOpp['oportunidad']), 'show() expone proxima_actividad');
assert_true($showOpp['oportunidad']['etapa_etiqueta'] !== '', 'show() expone etapa_etiqueta');

$_GET = array('mias' => '1');
$miasAdmin = \Crm\Oportunidades::index($login);
assert_true(isset($miasAdmin['oportunidades']), 'index acepta mias=1');
foreach ($miasAdmin['oportunidades'] as $rowM) {
    assert_true((int) $rowM['ejecutivo_id'] === (int) $login['id'], 'mias=1 filtra por ejecutivo');
}
$_GET = array();
$todas = \Crm\Oportunidades::index($login);
assert_true(count($todas['oportunidades']) >= count($miasAdmin['oportunidades']), 'Sin mias lista todas');

$uiOppP2 = (string) file_get_contents($root . '/oportunidades.php');
assert_true(strpos($uiOppP2, 'fMias') !== false, 'UI Mis oportunidades');
assert_true(strpos($uiOppP2, 'drawerOpp') !== false, 'UI drawer de oportunidad');
assert_true(strpos($uiOppP2, 'modalPerdida') !== false, 'UI pide motivo de pérdida');
assert_true(strpos($uiOppP2, 'etapa_etiquetas') !== false, 'UI usa etiquetas humanas de etapa');
$uiFichaP2 = (string) file_get_contents($root . '/empresa.php');
assert_true(strpos($uiFichaP2, 'data-tab="skus"') !== false && strpos($uiFichaP2, 'Equipos / SKU') !== false, 'Ficha tiene pestaña Equipos/SKU');
assert_true(strpos($uiFichaP2, 'ficha-tabs') !== false, 'Ficha usa pestañas Resumen/SKU/Cotizaciones/Actividad');

$inds = \Crm\Catalog::industrias();
assert_true(in_array('Packing de frutas', $inds, true), 'Catálogo incluye Packing de frutas');
assert_true(in_array('Envasado y embalaje', $inds, true), 'Catálogo conserva industria legacy');
$origs = \Crm\Catalog::origenes();
assert_true(in_array('prospeccion', $origs, true) && in_array('feria', $origs, true), 'Orígenes Tanda 1');
assert_true(\Crm\Catalog::etiquetaOrigen('web') === 'Página web', 'Etiqueta origen página web');
$catAllT1 = \Crm\Catalog::all();
assert_true(isset($catAllT1['origen_etiquetas']['prospeccion']), 'Catálogo expone origen_etiquetas');
assert_true(isset($catAllT1['industrias_comerciales']) && in_array('Viñas y bodegas', $catAllT1['industrias_comerciales'], true), 'industrias comerciales en all()');

$sug = \Crm\Actividades::sugerenciasPostEnvio();
assert_true(count($sug) === 3 && (int) $sug[0]['dias'] === 1 && (int) $sug[2]['dias'] === 7, 'Sugerencias 1/3/7 días');

$altaP = \Crm\Empresas::altaProspecto(array(
    'rut' => '78.123.456-7',
    'razon_social' => 'Prospecto Rápido SpA',
    'contacto_nombre' => 'Luis Soto',
    'telefono' => '+56 9 8765 4321',
    'email' => 'luis@prospecto.cl',
    'canal' => 'whatsapp',
    'origen' => 'feria',
), $login);
assert_true((int) $altaP['empresa']['id'] > 0, 'Alta rápida crea empresa');
assert_true((string) $altaP['empresa']['estado'] === 'prospecto', 'Alta rápida nace como prospecto');
assert_true((string) $altaP['empresa']['origen'] === 'feria', 'Alta rápida guarda origen');
assert_true(is_array($altaP['contacto']) && (string) $altaP['contacto']['nombre'] === 'Luis Soto', 'Alta rápida crea contacto');
$foundRut = \Crm\Empresas::porRut('781234567');
assert_true($foundRut && (int) $foundRut['id'] === (int) $altaP['empresa']['id'], 'porRut encuentra el prospecto');

$dupRut = false;
try {
    \Crm\Empresas::altaProspecto(array(
        'rut' => '78.123.456-7',
        'razon_social' => 'Otra razón',
        'origen' => 'web',
        'canal' => 'email',
    ), $login);
    assert_true(false, 'RUT duplicado en alta rápida debe fallar');
} catch (\Crm\ApiException $e) {
    $dupRut = $e->status === 409 && !empty($e->extra['existente']) && (int) $e->extra['empresa_id'] === (int) $altaP['empresa']['id'];
}
assert_true($dupRut, 'RUT duplicado abre ficha existente (409)');

$_GET = array('origen' => 'feria', 'estado' => 'prospecto');
$filOrigen = \Crm\Empresas::index();
$hitFeria = false;
foreach ($filOrigen['empresas'] as $rowF) {
    if ((int) $rowF['id'] === (int) $altaP['empresa']['id']) {
        $hitFeria = true;
    }
    assert_true((string) $rowF['origen'] === 'feria', 'Filtro origen feria');
    assert_true((string) $rowF['estado'] === 'prospecto', 'Filtro estado prospecto');
}
assert_true($hitFeria, 'Filtro combinado incluye el prospecto de feria');
$_GET = array('con_oportunidades_abiertas' => '1');
$filOpp = \Crm\Empresas::index();
foreach ($filOpp['empresas'] as $rowO) {
    assert_true((int) $rowO['id'] !== (int) $altaP['empresa']['id'], 'Prospecto sin opp no aparece en abiertas');
}
$_GET = array('sin_proximo_seguimiento' => '1');
$filSeg = \Crm\Empresas::index();
$hitSinSeg = false;
foreach ($filSeg['empresas'] as $rowS) {
    if ((int) $rowS['id'] === (int) $altaP['empresa']['id']) {
        $hitSinSeg = true;
    }
}
assert_true($hitSinSeg, 'Empresa sin actividad entra en sin próximo seguimiento');
$_GET = array();

$cotBorr = \Crm\Cotizaciones::store(array(
    'empresa_id' => $empId,
    'contacto_id' => (int) $cto['contacto']['id'],
    'oportunidad_id' => (int) $opp['oportunidad']['id'],
    'estado' => 'borrador',
    'items' => array(array('producto_id' => (int) $prod['id'], 'cantidad' => 1)),
), $login);
assert_true(empty($cotBorr['pedir_seguimiento']), 'Borrador no pide seguimiento');
$cotEnv = \Crm\Cotizaciones::update((int) $cotBorr['cotizacion']['id'], array(
    'empresa_id' => $empId,
    'contacto_id' => (int) $cto['contacto']['id'],
    'oportunidad_id' => (int) $opp['oportunidad']['id'],
    'estado' => 'enviada',
    'items' => array(array('producto_id' => (int) $prod['id'], 'cantidad' => 1)),
), $login);
assert_true(!empty($cotEnv['pedir_seguimiento']), 'Transición a enviada pide seguimiento');
assert_true(count($cotEnv['sugerencias_seguimiento']) === 3, 'Sugerencias adjuntas al enviar');
$cotReenv = \Crm\Cotizaciones::update((int) $cotBorr['cotizacion']['id'], array(
    'empresa_id' => $empId,
    'contacto_id' => (int) $cto['contacto']['id'],
    'oportunidad_id' => (int) $opp['oportunidad']['id'],
    'estado' => 'enviada',
    'items' => array(array('producto_id' => (int) $prod['id'], 'cantidad' => 1)),
), $login);
assert_true(empty($cotReenv['pedir_seguimiento']), 'Reabrir enviada no vuelve a pedir seguimiento');

$actSeg = \Crm\Actividades::store(array(
    'empresa_id' => $empId,
    'contacto_id' => (int) $cto['contacto']['id'],
    'oportunidad_id' => (int) $opp['oportunidad']['id'],
    'cotizacion_id' => (int) $cotBorr['cotizacion']['id'],
    'tipo' => 'llamada',
    'canal' => 'telefono',
    'titulo' => 'Primer seguimiento',
    'proximo_paso' => 'Llamar',
    'fecha_programada' => date('Y-m-d H:i:s', strtotime('+1 day')),
    'estado' => 'pendiente',
), $login);
assert_true((int) $actSeg['actividad']['cotizacion_id'] === (int) $cotBorr['cotizacion']['id'], 'Seguimiento ligado a cotización');
assert_true(\Crm\Actividades::hayPendienteCotizacion((int) $cotBorr['cotizacion']['id']), 'Hay pendiente por cotización');
$dupAct = false;
try {
    \Crm\Actividades::store(array(
        'empresa_id' => $empId,
        'cotizacion_id' => (int) $cotBorr['cotizacion']['id'],
        'tipo' => 'whatsapp',
        'canal' => 'whatsapp',
        'titulo' => 'Duplicado',
        'fecha_programada' => date('Y-m-d H:i:s', strtotime('+3 day')),
        'estado' => 'pendiente',
    ), $login);
} catch (\Crm\ApiException $e) {
    $dupAct = $e->status === 409 && !empty($e->extra['existente']);
}
assert_true($dupAct, 'No duplica seguimiento pendiente de la misma cotización');

$_GET = array('cotizacion_id' => (int) $cotBorr['cotizacion']['id'], 'estado' => 'pendiente');
$filAct = \Crm\Actividades::index();
assert_true(count($filAct['actividades']) >= 1, 'Filtro actividades por cotizacion_id');
$_GET = array();

$uiEmpT1 = (string) file_get_contents($root . '/empresas.php');
assert_true(strpos($uiEmpT1, 'formProspecto') !== false && strpos($uiEmpT1, 'Alta rápida') !== false, 'UI alta rápida de prospecto');
assert_true(strpos($uiEmpT1, 'con_oportunidades_abiertas') !== false && strpos($uiEmpT1, 'sin_proximo_seguimiento') !== false, 'UI filtros comerciales');
assert_true(strpos($uiEmpT1, 'sin_actividad_dias') !== false, 'UI filtro sin actividad reciente');
$uiFichaT1 = (string) file_get_contents($root . '/empresa.php');
assert_true(strpos($uiFichaT1, 'Programar seguimiento') !== false, 'Ficha empresa tiene Programar seguimiento');
$uiOppT1 = (string) file_get_contents($root . '/oportunidades.php');
assert_true(strpos($uiOppT1, 'Programar seguimiento') !== false, 'Drawer tiene Programar seguimiento');
$uiCotT1 = (string) file_get_contents($root . '/cotizacion.php');
assert_true(strpos($uiCotT1, 'Programar seguimiento') !== false && strpos($uiCotT1, 'pedir_seguimiento') !== false, 'Cotización pide y programa seguimiento');
$uiLayT1 = (string) file_get_contents($root . '/includes/layout.php');
assert_true(strpos($uiLayT1, 'modalSeguimiento') !== false, 'Modal compartido de seguimiento');
$jsT1 = (string) file_get_contents($root . '/assets/js/app.js');
assert_true(strpos($jsT1, 'crmAbrirSeguimiento') !== false, 'JS comparte crmAbrirSeguimiento');

echo "\n$passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
