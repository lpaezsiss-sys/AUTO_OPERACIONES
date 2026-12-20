<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';

$user = crm_page_user();
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$folioAsignado = '';
if ($id > 0) {
    $folioStmt = crm_pdo()->prepare('SELECT folio FROM crm_cotizaciones WHERE id = ? LIMIT 1');
    $folioStmt->execute(array($id));
    $folioAsignado = (string) $folioStmt->fetchColumn();
}
$proximoFolio = $folioAsignado === '' ? \Crm\Codes::peek('crm_cotizaciones', 'folio', 'COT') : '';
crm_layout_start($folioAsignado !== '' ? $folioAsignado : 'Nueva cotización', 'cotizaciones', $user);
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <a href="cotizaciones.php" class="text-decoration-none">← Cotizaciones</a>
    <div class="d-flex gap-2 align-items-center flex-wrap">
        <h1 class="page-title h4 mb-0" id="title"><?php echo $folioAsignado !== '' ? crm_h($folioAsignado) : 'Nueva cotización'; ?></h1>
        <?php if ($folioAsignado !== '') { ?>
        <span id="folioBadge" class="badge-folio badge-folio-ok"><?php echo crm_h($folioAsignado); ?></span>
        <?php } else { ?>
        <span id="folioBadge" class="badge-folio badge-folio-new">Cotización Nueva (Próximo Nº: <?php echo crm_h($proximoFolio); ?>)</span>
        <?php } ?>
        <label class="form-check mb-0" id="wrapCosto" hidden>
            <input class="form-check-input" type="checkbox" id="chkCosto">
            <span class="form-check-label small">Mostrar costo</span>
        </label>
        <button class="btn btn-sm btn-outline-primary btn-programar-seg" type="button" id="btnProgramarSeg">Programar seguimiento</button>
        <?php if ($id) { ?>
        <a class="btn btn-sm btn-outline-primary" href="api/cotizacion_pdf.php?id=<?php echo (int) $id; ?>" target="_blank">PDF</a>
        <button class="btn btn-sm btn-outline-secondary" type="button" id="btnDuplicarCot">Duplicar</button>
        <?php if ((string) $user['rol'] === 'admin') { ?>
        <button class="btn btn-sm btn-outline-secondary" type="button" id="btnCambiarFolio" hidden>Cambiar folio</button>
        <?php } ?>
        <button class="btn btn-sm btn-outline-danger" type="button" id="btnEliminarCot">Eliminar</button>
        <?php } ?>
    </div>
</div>
<form id="formCot" class="card card-soft p-4">
    <input type="hidden" name="id" value="<?php echo (int) $id; ?>">
    <input type="hidden" name="oportunidad_id" id="selOportunidad" value="">
    <div class="row g-2">
        <div class="col-md-6"><label class="form-label">Empresa</label>
            <div class="crm-typeahead">
                <input type="hidden" name="empresa_id" id="selEmpresa" required>
                <input class="form-control" id="empresa_q" autocomplete="off" placeholder="Buscar razón social o RUT…">
                <div id="empresa_sug" class="list-group position-absolute w-100 shadow" style="display:none"></div>
            </div>
        </div>
        <div class="col-md-6"><label class="form-label">Contacto</label><select class="form-select" name="contacto_id" id="selContacto"><option value="">(sin contacto)</option></select></div>
        <div class="col-md-3"><label class="form-label">Vendedor</label><select class="form-select" name="vendedor_id" id="selVendedor"></select></div>
        <div class="col-md-3"><label class="form-label">Lista de precios</label>
            <select class="form-select" name="lista_precio_id" id="selListaPrecio">
                <option value="">(predeterminada)</option>
            </select>
        </div>
        <div class="col-md-3"><label class="form-label">Estado</label>
            <select class="form-select" name="estado">
                <option value="borrador">Borrador</option>
                <option value="enviada">Enviada</option>
                <option value="aceptada">Aceptada</option>
                <option value="rechazada">Rechazada</option>
                <option value="vencida">Vencida</option>
            </select>
        </div>
        <div class="col-md-3"><label class="form-label">Fecha validez</label><input class="form-control" type="date" name="fecha_validez"></div>
        <div class="col-md-3"><label class="form-label">Moneda</label>
            <select class="form-select" name="moneda">
                <option value="CLP">CLP</option>
                <option value="USD">USD</option>
                <option value="UF">UF</option>
                <option value="EUR">EUR</option>
            </select>
        </div>
        <div class="col-md-3"><label class="form-label">Validez de la oferta</label><input class="form-control" name="validez_oferta" placeholder="Ej: 30 días"></div>
        <div class="col-md-3"><label class="form-label">Condiciones de pago</label><input class="form-control" name="condiciones_pago"></div>
        <div class="col-md-3"><label class="form-label">Plazo de entrega</label><input class="form-control" name="plazo_entrega"></div>
        <div class="col-md-3"><label class="form-label">Lugar de entrega</label><input class="form-control" name="lugar_entrega"></div>
        <div class="col-md-3"><label class="form-label">Descuento global</label><input class="form-control" type="text" inputmode="decimal" lang="es" autocomplete="off" name="descuento" value="0"></div>
        <div class="col-md-6"><label class="form-label">Notas</label><input class="form-control" name="notas"></div>
        <div class="col-12">
            <label class="form-label">Marcas en el PDF</label>
            <div id="marcasBox" class="d-flex flex-wrap gap-3 border rounded p-2 bg-white"></div>
            <div class="form-text">Si no marca ninguna, el PDF usa las marcas globales activas.</div>
        </div>
    </div>
    <hr>
    <div class="d-flex justify-content-between align-items-center mb-2">
        <h2 class="h6 mb-0">Ítems (inventario, a pedido o servicio)</h2>
        <div class="d-flex gap-2">
            <input id="prodQ" class="form-control form-control-sm" placeholder="Buscar SKU">
            <button class="btn btn-sm btn-outline-primary" type="button" id="btnAddProd">Agregar producto</button>
            <button class="btn btn-sm btn-outline-warning" type="button" id="btnAddPedido">Ítem a pedido</button>
            <button class="btn btn-sm btn-outline-secondary" type="button" id="btnAddServ">Agregar servicio</button>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table" id="items">
            <thead><tr><th>Tipo</th><th>Código</th><th>Descripción</th><th>Marca</th><th>Stock</th><th>Cant.</th><th>Precio</th><th class="col-costo">Costo</th><th>% Desc.</th><th>Subtotal</th><th></th></tr></thead>
            <tbody></tbody>
        </table>
    </div>
    <div class="text-end" id="totales"></div>
    <div class="crm-save-bar">
        <div class="crm-save-bar-total" id="saveBarTotal">Total $0</div>
        <button class="btn" id="btnGuardar" style="background:#fec001;color:#05294B;font-weight:700" type="submit">Guardar cotización</button>
    </div>
</form>
<script>
var cotId = <?php echo (int) $id; ?>;
var items = [];
var productos = [];
var marcasCatalogo = [];
var empresasCache = [];
var empPicker = null;
var listasCache = [];
var pendingContactoId = "";
function defaultListaId() {
  var d = 0;
  listasCache.forEach(function (l) {
    if (Number(l.es_default) === 1 && l.estado === "activa") d = Number(l.id);
  });
  return d;
}
function fillListasSelect(selected) {
  var sel = document.getElementById("selListaPrecio");
  if (!sel) return;
  sel.innerHTML = '<option value="">(predeterminada)</option>' + listasCache.filter(function (l) {
    return l.estado === "activa";
  }).map(function (l) {
    var tag = Number(l.es_default) === 1 ? " · default" : "";
    return '<option value="'+l.id+'">'+crmEsc(l.nombre)+' ('+(Number(l.porcentaje_ajuste)>0?'+':'')+Number(l.porcentaje_ajuste).toFixed(2)+'%)'+tag+'</option>';
  }).join("");
  if (selected) sel.value = String(selected);
}
function aplicarListaEmpresa() {
  var empId = document.getElementById("selEmpresa").value;
  var emp = null;
  empresasCache.forEach(function (e) { if (String(e.id) === String(empId)) emp = e; });
  var listaId = emp && emp.lista_precio_id ? emp.lista_precio_id : defaultListaId();
  fillListasSelect(listaId);
}
function parseNum(v) {
  return window.crmParseNum(v);
}
function sanitizeItems(list) {
  return (list || []).map(function (it) {
    var row = {};
    for (var k in it) {
      if (Object.prototype.hasOwnProperty.call(it, k)) {
        row[k] = it[k];
      }
    }
    row.cantidad = parseNum(it.cantidad);
    row.precio_unitario = parseNum(it.precio_unitario);
    row.costo_unitario = parseNum(it.costo_unitario);
    row.descuento_pct = parseNum(it.descuento_pct);
    return row;
  });
}
function lineSub(it) {
  return Math.round(parseNum(it.cantidad) * parseNum(it.precio_unitario) * (1 - parseNum(it.descuento_pct) / 100));
}
function tipoLabel(it) {
  if (it.tipo_item === "servicio") return "Servicio";
  if (it.tipo_item === "a_pedido") return "A pedido";
  return "Producto";
}
function esLibre(it) {
  return it.tipo_item === "servicio" || it.tipo_item === "a_pedido";
}
function marcaCell(it, i) {
  if (it.tipo_item !== "a_pedido") return "—";
  var opts = '<option value="">Otra / escribir</option>' + marcasCatalogo.map(function (m) {
    return '<option value="'+m.id+'"'+(Number(it.marca_id)===Number(m.id)?' selected':'')+'>'+m.nombre+'</option>';
  }).join("");
  return '<select class="form-select form-select-sm mb-1" data-i="'+i+'" data-k="marca_id">'+opts+'</select>' +
    '<input class="form-control form-control-sm" data-i="'+i+'" data-k="marca_nombre" placeholder="Marca" value="'+crmEsc(it.marca_nombre||"")+'">';
}
function thumbHtml(it) {
  if (!it.imagen_url) return '<span class="small text-secondary">Sin imagen</span>';
  return '<img src="'+crmEsc(it.imagen_url)+'" alt="" style="max-height:40px;max-width:56px;object-fit:contain">';
}
function extraRow(it, i) {
  var pedido = it.tipo_item === "a_pedido";
  var ph = pedido ? "URL https:// o suba un archivo" : "URL opcional (si el inventario no tiene foto)";
  return '<tr class="item-extra"><td></td><td colspan="9">'+
    '<div class="d-flex gap-2 align-items-start">'+
    '<div style="min-width:60px">'+thumbHtml(it)+'</div>'+
    '<div class="flex-grow-1">'+
    '<textarea class="form-control form-control-sm mb-1" rows="2" data-i="'+i+'" data-k="descripcion_detallada" placeholder="Descripción detallada / especificaciones (opcional)">'+crmEsc(it.descripcion_detallada||"")+'</textarea>'+
    (it.precio_badge ? '<div class="badge-ultimo-precio mb-1">'+crmEsc(it.precio_badge)+'</div>' : '')+
    '<input class="form-control form-control-sm mb-1" data-i="'+i+'" data-k="imagen_url" placeholder="'+ph+'" value="'+crmEsc(it.imagen_url||"")+'">'+
    '<input class="form-control form-control-sm" type="file" accept="image/png,image/jpeg" data-img="'+i+'">'+
    '</div></div></td><td></td></tr>';
}
function renderItems() {
  var tb = document.querySelector("#items tbody");
  tb.innerHTML = items.map(function (it, i) {
    var warn = !esLibre(it) && it.stock_actual != null && parseNum(it.stock_actual) < parseNum(it.cantidad);
    var libre = esLibre(it);
    var pedido = it.tipo_item === "a_pedido";
    return '<tr><td>'+tipoLabel(it)+'</td><td>'+(libre?'<input data-i="'+i+'" data-k="codigo" class="form-control form-control-sm" value="'+crmEsc(it.codigo||"")+'">':crmEsc(it.codigo||""))+'</td><td>'+(libre?'<input data-i="'+i+'" data-k="descripcion" class="form-control form-control-sm" value="'+crmEsc(it.descripcion||"")+'">':crmEsc(it.descripcion||""))+'</td><td>'+marcaCell(it,i)+'</td><td><span class="badge badge-stock '+(warn?'low':'')+'">'+(libre||it.stock_actual==null?'—':it.stock_actual)+'</span></td><td><input data-i="'+i+'" data-k="cantidad" class="form-control form-control-sm" type="text" inputmode="decimal" lang="es" autocomplete="off" value="'+crmEsc(it.cantidad)+'"></td><td><input data-i="'+i+'" data-k="precio_unitario" class="form-control form-control-sm" type="text" inputmode="decimal" lang="es" autocomplete="off" value="'+crmEsc(it.precio_unitario)+'"></td><td class="col-costo">'+(pedido?'<input data-i="'+i+'" data-k="costo_unitario" class="form-control form-control-sm" type="text" inputmode="decimal" lang="es" autocomplete="off" value="'+crmEsc(it.costo_unitario||0)+'">':'—')+'</td><td><input data-i="'+i+'" data-k="descuento_pct" class="form-control form-control-sm" type="text" inputmode="decimal" lang="es" autocomplete="off" value="'+crmEsc(it.descuento_pct)+'"></td><td class="text-end line-sub">'+crmClp(lineSub(it))+'</td><td><button type="button" class="btn btn-sm btn-outline-danger" data-del="'+i+'">x</button></td></tr>'+extraRow(it,i);
  }).join("");
  updateTotalesCot();
}
function updateTotalesCot() {
  var sub = items.reduce(function (s, it) { return s + lineSub(it); }, 0);
  var desc = parseNum(document.querySelector('[name=descuento]').value);
  var neto = Math.max(0, sub - desc);
  var iva = Math.round(neto * 0.19);
  document.getElementById("totales").innerHTML = '<div>Subtotal '+crmClp(sub)+'</div><div>IVA 19% '+crmClp(iva)+'</div><div class="fw-bold">Total '+crmClp(neto+iva)+'</div>';
  var bar = document.getElementById("saveBarTotal");
  if (bar) bar.textContent = "Total "+crmClp(neto+iva);
}
function addProducto(p) {
  var empId = Number(document.getElementById("selEmpresa").value || 0);
  var listaId = Number(document.getElementById("selListaPrecio").value || 0);
  var url = "api/precios.php?empresa_id="+encodeURIComponent(empId)+"&producto_id="+encodeURIComponent(p.id);
  if (listaId > 0) url += "&lista_precio_id="+encodeURIComponent(listaId);
  crmApi(url).then(function (d) {
    var pr = d.precio || {};
    items.push({
      tipo_item: "producto",
      producto_id: p.id,
      codigo: p.codigo,
      descripcion: p.nombre,
      descripcion_detallada: (p.descripcion && p.descripcion !== p.nombre) ? p.descripcion : "",
      imagen_url: p.imagen_url || "",
      cantidad: 1,
      precio_unitario: pr.precio_unitario != null ? pr.precio_unitario : p.precio_unitario,
      descuento_pct: 0,
      stock_actual: window.crmStockFromApi(p, pr),
      precio_origen: pr.origen || "base",
      precio_badge: pr.origen === "historial" ? (pr.badge || "") : ""
    });
    renderItems();
  }).catch(function (e) { crmToast(e.message, true); });
}
function renderMarcas(selectedIds) {
  selectedIds = selectedIds || [];
  document.getElementById("marcasBox").innerHTML = marcasCatalogo.map(function (m) {
    var chk = selectedIds.indexOf(Number(m.id)) >= 0;
    var img = m.existe_archivo ? '<img src="'+m.url+'" alt="" style="max-height:22px;max-width:70px" class="me-1">' : '';
    return '<label class="form-check d-flex align-items-center gap-1 me-2 mb-1">' +
      '<input class="form-check-input" type="checkbox" value="'+m.id+'" '+(chk?'checked':'')+'>' +
      img + '<span class="small">'+(m.nombre||m.archivo)+'</span></label>';
  }).join("") || '<span class="small text-secondary">No hay marcas cargadas.</span>';
}
var contactosSeq = 0;
function crmSettle(promise) {
  return promise.then(function (value) {
    return { ok: true, value: value };
  }).catch(function (err) {
    return { ok: false, error: err };
  });
}
function setSelectValue(sel, value, label) {
  if (!sel) return;
  var v = value == null || value === "" ? "" : String(value);
  if (v !== "" && !Array.prototype.some.call(sel.options, function (opt) { return String(opt.value) === v; })) {
    var opt = document.createElement("option");
    opt.value = v;
    opt.textContent = label || ("#" + v);
    sel.appendChild(opt);
  }
  sel.value = v;
}
function loadContactos(empresaId, selected) {
  var sel = document.getElementById("selContacto");
  var seq = ++contactosSeq;
  sel.innerHTML = '<option value="">(sin contacto)</option>';
  if (!empresaId) return Promise.resolve();
  return crmApi("api/contactos.php?empresa_id="+empresaId).then(function (d) {
    if (seq !== contactosSeq) return;
    sel.innerHTML = '<option value="">(sin contacto)</option>' + (d.contactos||[]).map(function (c) {
      return '<option value="'+c.id+'">'+c.nombre+' '+(c.apellido||"")+(c.email?' · '+c.email:'')+'</option>';
    }).join("");
    if (selected) setSelectValue(sel, selected, selected);
  }).catch(function (e) { crmToast(e.message, true); });
}
function aplicarCotizacion(payload) {
  var c = payload && (payload.cotizacion || payload);
  var listaItems = (c && c.items) || (payload && payload.items) || [];
  if (!c || !c.id) {
    crmToast("No se pudo cargar la cotización", true);
    return;
  }
  document.getElementById("title").textContent = c.folio || document.getElementById("title").textContent;
  var badge = document.getElementById("folioBadge");
  if (badge && c.folio) {
    badge.textContent = c.folio;
    badge.classList.remove("badge-folio-new");
    badge.classList.add("badge-folio-ok");
  }
  var btnFolioLoad = document.getElementById("btnCambiarFolio");
  if (btnFolioLoad) {
    btnFolioLoad.hidden = !c.folio_editable;
  }
  pendingContactoId = c.contacto_id || "";
  var afterEmp = function () {
    loadContactos(c.empresa_id, pendingContactoId);
    if (document.getElementById("selListaPrecio")) {
      fillListasSelect(c.lista_precio_id || defaultListaId());
      setSelectValue(document.getElementById("selListaPrecio"), c.lista_precio_id || "", "Lista");
    }
  };
  if (empPicker) {
    empPicker.loadById(c.empresa_id).then(afterEmp).catch(function (e) { crmToast(e.message, true); afterEmp(); });
  } else {
    document.getElementById("selEmpresa").value = c.empresa_id || "";
    document.getElementById("empresa_q").value = c.razon_social || "";
    afterEmp();
  }
  document.getElementById("selOportunidad").value = c.oportunidad_id || "";
  setSelectValue(document.querySelector('[name=vendedor_id]'), c.vendedor_id || "", c.vendedor_nombre);
  setSelectValue(document.querySelector('[name=estado]'), c.estado || "borrador");
  document.querySelector('[name=fecha_validez]').value = c.fecha_validez || "";
  setSelectValue(document.querySelector('[name=moneda]'), c.moneda || "CLP");
  document.querySelector('[name=validez_oferta]').value = c.validez_oferta || "";
  document.querySelector('[name=condiciones_pago]').value = c.condiciones_pago || "";
  document.querySelector('[name=plazo_entrega]').value = c.plazo_entrega || "";
  document.querySelector('[name=lugar_entrega]').value = c.lugar_entrega || "";
  document.querySelector('[name=descuento]').value = c.descuento != null ? c.descuento : 0;
  document.querySelector('[name=notas]').value = c.notas || "";
  items = listaItems.map(function (it) {
    return { tipo_item: it.tipo_item || "producto", es_a_pedido: it.es_a_pedido || 0, producto_id: it.producto_id, marca_id: it.marca_id || 0, marca_nombre: it.marca_nombre || "", codigo: it.codigo, descripcion: it.descripcion, descripcion_detallada: it.descripcion_detallada || "", imagen_url: it.imagen_url || "", cantidad: it.cantidad, precio_unitario: it.precio_unitario, costo_unitario: it.costo_unitario || 0, descuento_pct: it.descuento_pct, stock_actual: it.stock_actual };
  });
  renderItems();
  var marcaIds = (c.marca_ids && c.marca_ids.map) ? c.marca_ids : [];
  renderMarcas(marcaIds.map(Number));
}
Promise.all([
  crmSettle(crmApi("api/productos.php")),
  crmSettle(crmApi("api/vendedores.php")),
  crmSettle(crmApi("api/marcas.php")),
  crmSettle(crmApi("api/listas_precios.php")),
  cotId ? crmSettle(crmApi("api/cotizaciones.php?id="+cotId)) : Promise.resolve({ ok: true, value: null })
]).then(function (arr) {
  function val(i) {
    var r = arr[i];
    if (r && r.ok) return r.value || {};
    if (r && r.error && r.error.message) crmToast(r.error.message, true);
    return {};
  }
  empPicker = crmEmpresaPicker({
    inputId: "empresa_q",
    hiddenId: "selEmpresa",
    listId: "empresa_sug",
    onSelect: function (emp) {
      empresasCache = emp ? [emp] : [];
      loadContactos(emp ? emp.id : "", pendingContactoId);
      aplicarListaEmpresa();
    }
  });
  document.getElementById("selVendedor").innerHTML = '<option value="">(según usuario)</option>' +
    (val(1).vendedores||[]).filter(function (v) { return Number(v.activo) === 1; }).map(function (v) {
      return '<option value="'+v.id+'">'+v.nombre_completo+' · '+Number(v.comision_porcentaje).toFixed(2)+'%</option>';
    }).join("");
  productos = val(0).productos || [];
  marcasCatalogo = val(2).marcas || [];
  listasCache = val(3).listas || [];
  fillListasSelect(defaultListaId());
  renderMarcas([]);
  var cotRes = arr[4];
  if (cotId) {
    if (cotRes && cotRes.ok && cotRes.value) {
      aplicarCotizacion(cotRes.value);
    } else {
      crmToast((cotRes && cotRes.error && cotRes.error.message) ? cotRes.error.message : "No se pudo cargar la cotización", true);
    }
  }
}).catch(function (e) { crmToast(e.message || "Error al cargar la ficha", true); });
document.querySelector('[name=descuento]').addEventListener("input", updateTotalesCot);
document.getElementById("btnAddPedido").addEventListener("click", function () {
  items.push({ tipo_item: "a_pedido", es_a_pedido: 1, producto_id: null, marca_id: 0, marca_nombre: "", codigo: "PEDIDO", descripcion: "", descripcion_detallada: "", imagen_url: "", cantidad: 1, precio_unitario: 0, costo_unitario: 0, descuento_pct: 0, stock_actual: null });
  renderItems();
});
document.getElementById("btnAddServ").addEventListener("click", function () {
  items.push({ tipo_item: "servicio", producto_id: null, codigo: "SERV", descripcion: "", descripcion_detallada: "", imagen_url: "", cantidad: 1, precio_unitario: 0, descuento_pct: 0, stock_actual: null });
  renderItems();
});
document.getElementById("btnAddProd").addEventListener("click", function () {
  var q = document.getElementById("prodQ").value.toLowerCase();
  var p = productos.filter(function (x) { return String(x.codigo).toLowerCase()===q || String(x.nombre).toLowerCase().indexOf(q)>=0; })[0];
  if (!p) { crmToast("Producto no encontrado en inventario", true); return; }
  addProducto(p);
});
document.querySelector("#items tbody").addEventListener("input", function (ev) {
  var i = ev.target.getAttribute("data-i");
  var k = ev.target.getAttribute("data-k");
  if (i == null) return;
  items[i][k] = ev.target.value;
  if (k === "cantidad" || k === "precio_unitario" || k === "costo_unitario" || k === "descuento_pct") {
    items[i][k] = parseNum(ev.target.value);
  }
  var row = ev.target.closest("tr");
  if (k === "marca_id") {
    items[i].marca_id = Number(ev.target.value || 0);
    var opt = ev.target.options[ev.target.selectedIndex];
    if (items[i].marca_id > 0 && opt) {
      items[i].marca_nombre = opt.text;
      var nom = row ? row.querySelector('[data-k="marca_nombre"]') : null;
      if (nom) nom.value = opt.text;
    }
  }
  if (row) {
    var subCell = row.querySelector(".line-sub");
    if (subCell) subCell.textContent = crmClp(lineSub(items[i]));
  }
  updateTotalesCot();
});
document.querySelector("#items tbody").addEventListener("click", function (ev) {
  var del = ev.target.getAttribute("data-del");
  if (del == null) return;
  items.splice(Number(del), 1);
  renderItems();
});
document.querySelector("#items tbody").addEventListener("change", function (ev) {
  var idx = ev.target.getAttribute("data-img");
  if (idx == null || !ev.target.files || !ev.target.files[0]) return;
  var fd = new FormData();
  fd.append("archivo", ev.target.files[0]);
  crmApi("api/cotizacion_item_imagen.php", { method: "POST", body: fd }).then(function (d) {
    items[Number(idx)].imagen_url = d.imagen_url;
    renderItems();
  }).catch(function (e) { crmToast(e.message, true); });
});
document.getElementById("formCot").addEventListener("submit", function (ev) {
  ev.preventDefault();
  var btn = document.getElementById("btnGuardar");
  var body = crmForm("formCot");
  body.items = sanitizeItems(items);
  body.descuento = parseNum(body.descuento);
  body.marca_ids = Array.prototype.map.call(document.querySelectorAll("#marcasBox input:checked"), function (el) {
    return Number(el.value);
  });
  var method = cotId ? "PUT" : "POST";
  var url = cotId ? "api/cotizaciones.php?id="+cotId : "api/cotizaciones.php";
  crmBusyButton(btn, function () {
    return crmApi(url, { method: method, body: body })
      .then(function (d) {
        crmToast("Cotización "+d.cotizacion.folio+" guardada");
        cotId = d.cotizacion.id;
        var ir = function () { window.location.href = "cotizacion.php?id="+d.cotizacion.id; };
        if (d.pedir_seguimiento) {
          crmAbrirSeguimiento({
            empresa_id: d.cotizacion.empresa_id,
            contacto_id: d.cotizacion.contacto_id,
            oportunidad_id: d.cotizacion.oportunidad_id,
            cotizacion_id: d.cotizacion.id,
            sugerencias: d.sugerencias_seguimiento || [],
            titulo: "Seguimiento " + (d.cotizacion.folio || ""),
            descripcion: "Cotización enviada. Confirmar recepción y próximos pasos.",
            onDone: ir,
            onSkip: ir
          });
          return;
        }
        ir();
      })
      .catch(function (e) { crmToast(e.message, true); throw e; });
  });
});
function aplicarFolioEnPantalla(folio) {
  document.getElementById("title").textContent = folio;
  var badge = document.getElementById("folioBadge");
  if (badge) {
    badge.textContent = folio;
    badge.classList.remove("badge-folio-new");
    badge.classList.add("badge-folio-ok");
  }
  document.title = folio + " · CRM LPAEZsis";
}
var btnFolio = document.getElementById("btnCambiarFolio");
if (btnFolio) {
  btnFolio.addEventListener("click", function () {
    var actual = document.getElementById("folioBadge") ? document.getElementById("folioBadge").textContent : "";
    var nuevo = window.prompt("Nuevo número de cotización (COT-YYYY-NNNN o correlativo). Históricos menores a 354 se permiten si están libres.", actual);
    if (nuevo == null) return;
    crmApi("api/cotizacion_folio.php?id=" + cotId, { method: "PUT", body: { id: cotId, nuevo_numero: nuevo } })
      .then(function (d) {
        aplicarFolioEnPantalla(d.cotizacion.folio);
        if (d.cotizacion.folio_editable) {
          btnFolio.hidden = false;
        } else {
          btnFolio.hidden = true;
        }
        crmToast(d.message || ("Folio " + d.cotizacion.folio));
      })
      .catch(function (e) { crmToast(e.message, true); });
  });
}
var btnSeg = document.getElementById("btnProgramarSeg");
if (btnSeg) {
  btnSeg.addEventListener("click", function () {
    var empId = document.getElementById("selEmpresa").value;
    if (!empId) {
      crmToast("Seleccione una empresa", true);
      return;
    }
    crmAbrirSeguimiento({
      empresa_id: empId,
      contacto_id: document.getElementById("selContacto").value,
      oportunidad_id: document.getElementById("selOportunidad").value,
      cotizacion_id: cotId || "",
      titulo: "Seguimiento de cotización"
    });
  });
}
var btnDup = document.getElementById("btnDuplicarCot");
if (btnDup) {
  btnDup.addEventListener("click", function () {
    if (!window.confirm("¿Duplicar esta cotización como un borrador nuevo?")) return;
    crmApi("api/cotizaciones.php?action=duplicar", { method: "POST", body: { id: cotId } })
      .then(function (d) {
        crmToast("Duplicada " + d.cotizacion.folio);
        window.location.href = "cotizacion.php?id=" + d.cotizacion.id;
      })
      .catch(function (e) { crmToast(e.message, true); });
  });
}
var btnDel = document.getElementById("btnEliminarCot");
if (btnDel) {
  btnDel.addEventListener("click", function () {
    if (!window.confirm("¿Eliminar esta cotización y sus ítems?")) return;
    crmApi("api/cotizaciones.php?id="+cotId, { method: "DELETE" })
      .then(function () { crmToast("Cotización eliminada"); window.location.href = "cotizaciones.php"; })
      .catch(function (e) { crmToast(e.message, true); });
  });
}
crmInitCostoToggle();
renderItems();
</script>
<?php crm_layout_end(); ?>
