<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';

$user = crm_page_user();
crm_layout_start('Empresas', 'empresas', $user);
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <h1 class="page-title h3 mb-0">Empresas</h1>
    <div class="d-flex gap-2">
        <button class="btn" style="background:#fec001;color:#05294B;font-weight:700" id="btnProspecto">Alta rápida</button>
        <button class="btn btn-outline-primary" id="btnNuevaEmp">Nueva empresa</button>
    </div>
</div>
<div class="card card-soft p-3">
    <div class="row g-2 mb-3 align-items-end" id="filtrosEmp">
        <div class="col-md-4"><label class="form-label small mb-1">Buscar</label><input id="q" class="form-control" placeholder="Razón social, RUT o email"></div>
        <div class="col-md-2">
            <label class="form-label small mb-1">Estado</label>
            <select id="estado" class="form-select">
                <option value="">Todos</option>
                <option value="prospecto">Prospecto</option>
                <option value="activa">Activa</option>
                <option value="inactiva">Inactiva</option>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label small mb-1">Vendedor responsable</label>
            <select id="ejecutivo_id" class="form-select"><option value="">Todos</option></select>
        </div>
        <div class="col-md-3">
            <label class="form-label small mb-1">Origen</label>
            <select id="origen" class="form-select"><option value="">Todos</option></select>
        </div>
        <div class="col-md-3">
            <label class="form-label small mb-1">Área industrial</label>
            <select id="industria" class="form-select"><option value="">Todas</option></select>
        </div>
        <div class="col-md-3">
            <label class="form-label small mb-1">Región</label>
            <select id="region" class="form-select"><option value="">Todas</option></select>
        </div>
        <div class="col-md-2">
            <label class="form-label small mb-1">Sin actividad reciente</label>
            <select id="sin_actividad_dias" class="form-select">
                <option value="">No filtrar</option>
                <option value="7">7 días</option>
                <option value="14">14 días</option>
                <option value="30">30 días</option>
                <option value="60">60 días</option>
            </select>
        </div>
        <div class="col-md-4">
            <div class="form-check mt-1">
                <input class="form-check-input" type="checkbox" id="con_oportunidades_abiertas">
                <label class="form-check-label" for="con_oportunidades_abiertas">Con oportunidades abiertas</label>
            </div>
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="sin_proximo_seguimiento">
                <label class="form-check-label" for="sin_proximo_seguimiento">Sin próximo seguimiento</label>
            </div>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>RUT</th><th>Razón social</th><th>Industria</th><th>Origen</th><th>Estado</th><th>Vendedor</th><th>Próximo</th><th></th></tr></thead>
            <tbody id="rows"></tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="modalProspecto" tabindex="-1">
  <div class="modal-dialog">
    <form class="modal-content" id="formProspecto">
      <div class="modal-header"><h5 class="modal-title">Alta rápida de prospecto</h5><button class="btn-close" data-bs-dismiss="modal" type="button"></button></div>
      <div class="modal-body row g-2">
        <div class="col-md-5"><label class="form-label">RUT</label><input class="form-control" name="rut" required placeholder="12.345.678-9"></div>
        <div class="col-md-7"><label class="form-label">Razón social</label><input class="form-control" name="razon_social" required></div>
        <div class="col-md-6"><label class="form-label">Nombre de un contacto</label><input class="form-control" name="contacto_nombre"></div>
        <div class="col-md-6"><label class="form-label">Teléfono o WhatsApp</label><input class="form-control" name="telefono"></div>
        <div class="col-md-6"><label class="form-label">Correo electrónico</label><input class="form-control" name="email" type="email"></div>
        <div class="col-md-3"><label class="form-label">Canal</label><select class="form-select" name="canal" id="selCanalProspecto"></select></div>
        <div class="col-md-3"><label class="form-label">Origen</label><select class="form-select" name="origen" id="selOrigenProspecto"></select></div>
        <p class="small text-secondary mb-0">Solo lo esencial. El resto se completa después en la ficha.</p>
      </div>
      <div class="modal-footer"><button class="btn" type="submit" style="background:#fec001;color:#05294B;font-weight:700">Registrar prospecto</button></div>
    </form>
  </div>
</div>

<div class="modal fade" id="modalEmpresa" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form class="modal-content" id="formEmpresa">
      <div class="modal-header"><h5 class="modal-title" id="titEmpresa">Nueva empresa</h5><button class="btn-close" data-bs-dismiss="modal" type="button"></button></div>
      <div class="modal-body row g-2">
        <input type="hidden" name="id" id="empresaId">
        <div class="col-md-4"><label class="form-label">RUT</label><input class="form-control" name="rut" required></div>
        <div class="col-md-8"><label class="form-label">Razón social</label><input class="form-control" name="razon_social" required></div>
        <div class="col-md-6"><label class="form-label">Nombre de fantasía</label><input class="form-control" name="nombre_fantasia"></div>
        <div class="col-md-6"><label class="form-label">Giro</label><input class="form-control" name="giro"></div>
        <div class="col-md-4"><label class="form-label">Industria</label><select class="form-select" name="industria" id="selIndustria"></select></div>
        <div class="col-md-4"><label class="form-label">Región</label><select class="form-select" name="region" id="selRegion"></select></div>
        <div class="col-md-4"><label class="form-label">Comuna</label><input class="form-control" name="comuna"></div>
        <div class="col-12"><label class="form-label">Dirección</label><input class="form-control" name="direccion"></div>
        <div class="col-md-6"><label class="form-label">Teléfono</label><input class="form-control" name="telefono"></div>
        <div class="col-md-6"><label class="form-label">Email</label><input class="form-control" name="email" type="email"></div>
        <div class="col-md-6"><label class="form-label">Sitio web</label><input class="form-control" name="sitio_web"></div>
        <div class="col-md-3"><label class="form-label">Origen</label><select class="form-select" name="origen" id="selOrigen"></select></div>
        <div class="col-md-3"><label class="form-label">Estado</label>
            <select class="form-select" name="estado">
                <option value="prospecto">Prospecto</option>
                <option value="activa">Activa</option>
                <option value="inactiva">Inactiva</option>
            </select>
        </div>
        <div class="col-md-6"><label class="form-label">Lista de precios</label>
            <select class="form-select" name="lista_precio_id" id="selListaPrecio">
                <option value="">(predeterminada del sistema)</option>
            </select>
        </div>
        <div class="col-12"><label class="form-label">Notas</label><textarea class="form-control" name="notas" rows="2"></textarea></div>
      </div>
      <div class="modal-footer"><button class="btn btn-primary" type="submit">Guardar</button></div>
    </form>
  </div>
</div>
<script>
var empresasCache = [];
var origenEtiquetas = {};
function fillSelect(id, arr, first) {
  if (window.crmFillSelect) { window.crmFillSelect(id, arr, first); return; }
  var el = document.getElementById(id);
  el.innerHTML = (first ? '<option value="">'+first+'</option>' : '') + (arr||[]).map(function (v) {
    return '<option value="'+v+'">'+v+'</option>';
  }).join("");
}
function etiquetaOrigen(v) {
  return origenEtiquetas[v] || v || "";
}
function resetEmpresaForm() {
  document.getElementById("formEmpresa").reset();
  document.getElementById("empresaId").value = "";
  document.getElementById("titEmpresa").textContent = "Nueva empresa";
}
function fillEmpresaForm(e) {
  var form = document.getElementById("formEmpresa");
  document.getElementById("empresaId").value = e.id;
  ["rut","razon_social","nombre_fantasia","giro","industria","region","comuna","direccion","telefono","email","sitio_web","origen","estado","notas"].forEach(function (k) {
    if (form.elements[k]) form.elements[k].value = e[k] || "";
  });
  if (form.elements.lista_precio_id) form.elements.lista_precio_id.value = e.lista_precio_id || "";
  document.getElementById("titEmpresa").textContent = "Editar empresa";
}
function irFicha(id) {
  window.location.href = "empresa.php?id=" + id;
}
function qsFiltros() {
  var p = new URLSearchParams();
  p.set("q", document.getElementById("q").value);
  p.set("estado", document.getElementById("estado").value);
  p.set("origen", document.getElementById("origen").value);
  p.set("industria", document.getElementById("industria").value);
  p.set("region", document.getElementById("region").value);
  p.set("ejecutivo_id", document.getElementById("ejecutivo_id").value);
  var dias = document.getElementById("sin_actividad_dias").value;
  if (dias) p.set("sin_actividad_dias", dias);
  if (document.getElementById("con_oportunidades_abiertas").checked) p.set("con_oportunidades_abiertas", "1");
  if (document.getElementById("sin_proximo_seguimiento").checked) p.set("sin_proximo_seguimiento", "1");
  return p.toString();
}
function loadEmpresas() {
  crmApi("api/empresas.php?"+qsFiltros()).then(function (d) {
    empresasCache = d.empresas || [];
    document.getElementById("rows").innerHTML = empresasCache.map(function (e) {
      return '<tr><td>'+crmEsc(e.rut)+'</td><td><a href="empresa.php?id='+e.id+'">'+crmEsc(e.razon_social)+'</a></td><td>'+crmEsc(e.industria||"")+'</td><td>'+crmEsc(etiquetaOrigen(e.origen))+'</td><td>'+crmEsc(e.estado)+'</td><td>'+crmEsc(e.ejecutivo_nombre||"")+'</td><td class="small">'+crmEsc(e.proxima_seguimiento||"—")+'</td>' +
        '<td><button class="btn btn-sm btn-outline-primary" type="button" data-edit="'+e.id+'">Editar</button></td></tr>';
    }).join("");
  }).catch(function (e) { crmToast(e.message, true); });
}
Promise.all([crmApi("api/catalogos.php"), crmApi("api/vendedores.php"), crmApi("api/listas_precios.php")]).then(function (arr) {
  var c = arr[0] || {};
  origenEtiquetas = c.origen_etiquetas || {};
  fillSelect("selIndustria", c.industrias, "Seleccione");
  fillSelect("industria", c.industrias, "Todas");
  fillSelect("selRegion", c.regiones, "Seleccione");
  fillSelect("region", c.regiones, "Todas");
  window.crmFillOrigen("selOrigen", c.origenes, origenEtiquetas);
  window.crmFillOrigen("origen", c.origenes, origenEtiquetas, "Todos");
  window.crmFillOrigen("selOrigenProspecto", c.origenes, origenEtiquetas);
  fillSelect("selCanalProspecto", c.canales);
  var origP = document.getElementById("selOrigenProspecto");
  if (origP) origP.value = "prospeccion";
  var canalP = document.getElementById("selCanalProspecto");
  if (canalP) canalP.value = "whatsapp";
  var usuarios = (arr[1] && arr[1].usuarios) || [];
  document.getElementById("ejecutivo_id").innerHTML = '<option value="">Todos</option>' + usuarios.map(function (u) {
    return '<option value="'+u.id+'">'+crmEsc(u.nombre)+'</option>';
  }).join("");
  var sel = document.getElementById("selListaPrecio");
  sel.innerHTML = '<option value="">(predeterminada del sistema)</option>' + (arr[2].listas || []).filter(function (l) {
    return l.estado === "activa";
  }).map(function (l) {
    var tag = Number(l.es_default) === 1 ? " · default" : "";
    return '<option value="'+l.id+'">'+l.nombre+' ('+(Number(l.porcentaje_ajuste)>0?'+':'')+Number(l.porcentaje_ajuste).toFixed(2)+'%)'+tag+'</option>';
  }).join("");
}).catch(function (e) { crmToast(e.message, true); });
["q","estado","origen","industria","region","ejecutivo_id","sin_actividad_dias"].forEach(function (id) {
  document.getElementById(id).addEventListener("input", loadEmpresas);
  document.getElementById(id).addEventListener("change", loadEmpresas);
});
["con_oportunidades_abiertas","sin_proximo_seguimiento"].forEach(function (id) {
  document.getElementById(id).addEventListener("change", loadEmpresas);
});
document.getElementById("btnNuevaEmp").addEventListener("click", function () {
  resetEmpresaForm();
  bootstrap.Modal.getOrCreateInstance(document.getElementById("modalEmpresa")).show();
});
document.getElementById("btnProspecto").addEventListener("click", function () {
  document.getElementById("formProspecto").reset();
  var origP = document.getElementById("selOrigenProspecto");
  if (origP) origP.value = "prospeccion";
  var canalP = document.getElementById("selCanalProspecto");
  if (canalP) canalP.value = "whatsapp";
  bootstrap.Modal.getOrCreateInstance(document.getElementById("modalProspecto")).show();
});
document.getElementById("rows").addEventListener("click", function (ev) {
  var id = ev.target.getAttribute("data-edit");
  if (!id) return;
  var e = empresasCache.filter(function (x) { return String(x.id) === String(id); })[0];
  if (!e) return;
  fillEmpresaForm(e);
  bootstrap.Modal.getOrCreateInstance(document.getElementById("modalEmpresa")).show();
});
document.getElementById("formEmpresa").addEventListener("submit", function (ev) {
  ev.preventDefault();
  var body = crmForm("formEmpresa");
  var id = document.getElementById("empresaId").value;
  var method = id ? "PUT" : "POST";
  var url = id ? "api/empresas.php?id="+id : "api/empresas.php";
  crmApi(url, { method: method, body: body })
    .then(function (d) {
      if (!id) { irFicha(d.empresa.id); return; }
      bootstrap.Modal.getInstance(document.getElementById("modalEmpresa")).hide();
      crmToast("Empresa actualizada");
      loadEmpresas();
    })
    .catch(function (e) {
      if (e.status === 409 && e.empresa_id) { irFicha(e.empresa_id); return; }
      crmToast(e.message, true);
    });
});
document.getElementById("formProspecto").addEventListener("submit", function (ev) {
  ev.preventDefault();
  var body = crmForm("formProspecto");
  body.action = "prospecto";
  crmApi("api/empresas.php", { method: "POST", body: body })
    .then(function (d) {
      bootstrap.Modal.getInstance(document.getElementById("modalProspecto")).hide();
      crmToast("Prospecto registrado");
      irFicha(d.empresa.id);
    })
    .catch(function (e) {
      if (e.status === 409 && e.empresa_id) {
        crmToast("La empresa ya existe. Abriendo ficha…");
        irFicha(e.empresa_id);
        return;
      }
      crmToast(e.message, true);
    });
});
loadEmpresas();
</script>
<?php crm_layout_end(); ?>
