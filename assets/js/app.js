(function () {
  "use strict";

  window.crmApi = async function (path, options) {
    options = options || {};
    var isForm = typeof FormData !== "undefined" && options.body instanceof FormData;
    var headers = {
      Accept: "application/json",
      "Cache-Control": "no-cache",
      Pragma: "no-cache",
    };
    if (options.body && !isForm) {
      headers["Content-Type"] = "application/json";
    }
    var res = await fetch(path, {
      credentials: "same-origin",
      cache: "no-store",
      method: options.method || "GET",
      headers: Object.assign(headers, options.headers || {}),
      body: options.body ? (isForm ? options.body : JSON.stringify(options.body)) : undefined,
    });
    var data = {};
    try {
      data = await res.json();
    } catch (e) {
      data = { ok: false, success: false, error: "Respuesta inválida (HTTP " + res.status + ")" };
    }
    if (!res.ok || data.ok === false || data.success === false) {
      var err = new Error(data.error || "Error de API");
      err.status = res.status;
      err.data = data;
      if (data && data.empresa_id) {
        err.empresa_id = data.empresa_id;
      }
      throw err;
    }
    return data;
  };

  window.crmEsc = function (s) {
    return String(s == null ? "" : s)
      .replace(/&/g, "&amp;")
      .replace(/"/g, "&quot;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;");
  };

  window.crmClp = function (n) {
    return new Intl.NumberFormat("es-CL", {
      style: "currency",
      currency: "CLP",
      maximumFractionDigits: 0,
    }).format(Number(n || 0));
  };

  /**
   * Stock fresco: respuesta de api/precios.php, si no el ítem de búsqueda.
   * 0 es stock válido; null/undefined/"" se tratan como ausente.
   */
  window.crmStockFromApi = function (item, precio) {
    if (precio && precio.stock != null && precio.stock !== "") {
      return precio.stock;
    }
    if (item && item.stock != null && item.stock !== "") {
      return item.stock;
    }
    return null;
  };

  /**
   * Alineado con crm_float(): 24.38, 24,38 y 1.234,56.
   */
  window.crmParseNum = function (v) {
    if (typeof v === "number") {
      return isFinite(v) ? v : 0;
    }
    if (v == null) {
      return 0;
    }
    var s = String(v).trim();
    if (s === "") {
      return 0;
    }
    if (/^-?\d+(\.\d+)?$/.test(s)) {
      var direct = parseFloat(s);
      return isFinite(direct) ? direct : 0;
    }
    var stripped = s.replace(/[^\d,.\-]/g, "");
    var normalized = stripped.replace(/\./g, "").replace(/,/g, ".");
    var n = parseFloat(normalized);
    return isFinite(n) ? n : 0;
  };

  window.crmToast = function (msg, danger) {
    var el = document.getElementById("crmToast");
    var body = document.getElementById("crmToastBody");
    if (!el || !body) {
      window.alert(msg);
      return;
    }
    body.textContent = msg;
    el.classList.toggle("text-bg-danger", !!danger);
    el.classList.toggle("text-bg-dark", !danger);
    bootstrap.Toast.getOrCreateInstance(el, { delay: 3200 }).show();
  };

  window.crmWhatsAppUrl = function (raw) {
    var d = String(raw == null ? "" : raw).replace(/\D/g, "");
    if (d.length === 9 && d.charAt(0) === "9") {
      d = "56" + d;
    }
    if (d.length === 8) {
      d = "569" + d;
    }
    if (d.length < 10) {
      return "";
    }
    return "https://wa.me/" + d;
  };

  /**
   * Typeahead de empresa (RUT / razón social) sobre api/empresas.php.
   * cfg: { inputId, hiddenId, listId, onSelect }
   */
  window.crmEmpresaPicker = function (cfg) {
    var input = document.getElementById(cfg.inputId);
    var hidden = document.getElementById(cfg.hiddenId);
    var list = document.getElementById(cfg.listId);
    var timer = null;
    var lastList = [];
    if (!input || !hidden || !list) {
      return null;
    }
    function labelOf(e) {
      if (!e) {
        return "";
      }
      return (e.razon_social || "") + (e.rut ? " · " + e.rut : "");
    }
    function setEmpresa(e) {
      hidden.value = e && e.id ? String(e.id) : "";
      input.value = e ? labelOf(e) : "";
      list.style.display = "none";
      if (typeof cfg.onSelect === "function") {
        cfg.onSelect(e || null);
      }
    }
    function search(q) {
      var url = "api/empresas.php?limit=25";
      if (q) {
        url += "&q=" + encodeURIComponent(q);
      }
      crmApi(url).then(function (d) {
        lastList = d.empresas || [];
        if (!lastList.length) {
          list.innerHTML = '<div class="list-group-item small text-secondary">Sin empresas</div>';
          list.style.display = "block";
          return;
        }
        list.innerHTML = lastList.map(function (e, i) {
          return '<button type="button" class="list-group-item list-group-item-action" data-idx="' + i + '">' +
            crmEsc(e.razon_social) +
            '<div class="small text-secondary">' + crmEsc(e.rut || "") + "</div></button>";
        }).join("");
        list.style.display = "block";
        list.querySelectorAll("button").forEach(function (btn) {
          btn.addEventListener("click", function () {
            setEmpresa(lastList[Number(btn.getAttribute("data-idx"))]);
          });
        });
      }).catch(function (e) {
        crmToast(e.message, true);
      });
    }
    input.addEventListener("input", function () {
      hidden.value = "";
      if (timer) {
        clearTimeout(timer);
      }
      timer = setTimeout(function () {
        search(input.value);
      }, 220);
    });
    input.addEventListener("focus", function () {
      search(input.value);
    });
    document.addEventListener("click", function (ev) {
      if (ev.target === input || list.contains(ev.target)) {
        return;
      }
      list.style.display = "none";
    });
    return {
      setEmpresa: setEmpresa,
      loadById: function (id) {
        if (!id) {
          setEmpresa(null);
          return Promise.resolve(null);
        }
        return crmApi("api/empresas.php?id=" + encodeURIComponent(id)).then(function (d) {
          var e = d.empresa || null;
          if (e) {
            setEmpresa(e);
          }
          return e;
        });
      }
    };
  };

  window.crmBusyButton = function (btn, work) {
    if (!btn) {
      return Promise.resolve().then(work);
    }
    if (btn.getAttribute("data-busy") === "1") {
      return Promise.resolve();
    }
    var prev = btn.textContent;
    btn.setAttribute("data-busy", "1");
    btn.disabled = true;
    btn.textContent = "Guardando…";
    return Promise.resolve()
      .then(work)
      .then(function (value) {
        btn.removeAttribute("data-busy");
        btn.disabled = false;
        btn.textContent = prev;
        return value;
      }, function (err) {
        btn.removeAttribute("data-busy");
        btn.disabled = false;
        btn.textContent = prev;
        throw err;
      });
  };

  /**
   * Columna Costo: oculta para vendedor. Admin puede mostrarla/ocultarla.
   */
  window.crmInitCostoToggle = function () {
    var isAdmin = window.crmRol === "admin";
    var stored = null;
    try {
      stored = window.localStorage.getItem("crmMostrarCosto");
    } catch (e) {
      stored = null;
    }
    var visible = isAdmin ? (stored === null ? true : stored === "1") : false;
    document.body.classList.toggle("crm-hide-cost", !visible);
    var wrap = document.getElementById("wrapCosto");
    var chk = document.getElementById("chkCosto");
    if (wrap) {
      wrap.hidden = !isAdmin;
    }
    if (chk) {
      chk.checked = visible;
      chk.addEventListener("change", function () {
        var on = !!chk.checked;
        try {
          window.localStorage.setItem("crmMostrarCosto", on ? "1" : "0");
        } catch (e2) {}
        document.body.classList.toggle("crm-hide-cost", !on);
      });
    }
  };

  window.crmForm = function (id) {
    var form = document.getElementById(id);
    var data = {};
    if (!form) {
      return data;
    }
    new FormData(form).forEach(function (value, key) {
      if (data[key] !== undefined) {
        return;
      }
      if (form.elements[key] && form.elements[key].type === "checkbox") {
        data[key] = form.elements[key].checked;
      } else {
        data[key] = value;
      }
    });
    return data;
  };

  window.crmFillSelect = function (id, arr, first) {
    var el = document.getElementById(id);
    if (!el) return;
    el.innerHTML = (first ? '<option value="">' + first + "</option>" : "") + (arr || []).map(function (v) {
      return '<option value="' + crmEsc(v) + '">' + crmEsc(v) + "</option>";
    }).join("");
  };

  window.crmFillOrigen = function (id, origenes, etiquetas, first) {
    var el = document.getElementById(id);
    if (!el) return;
    etiquetas = etiquetas || {};
    el.innerHTML = (first ? '<option value="">' + first + "</option>" : "") + (origenes || []).map(function (v) {
      return '<option value="' + crmEsc(v) + '">' + crmEsc(etiquetas[v] || v) + "</option>";
    }).join("");
  };

  window.crmToDatetimeLocal = function (value) {
    if (!value) return "";
    var s = String(value).replace(" ", "T");
    if (s.length >= 16) return s.slice(0, 16);
    return s;
  };

  var segState = { onDone: null, onSkip: null, catalog: null, bloquear: false };

  function segEnsureCatalog(cb) {
    if (segState.catalog) {
      cb(segState.catalog);
      return;
    }
    crmApi("api/catalogos.php").then(function (c) {
      segState.catalog = c || {};
      cb(segState.catalog);
    }).catch(function (e) { crmToast(e.message, true); });
  }

  function segFillCatalog(cat) {
    var tipos = cat.actividad_tipos || ["llamada", "whatsapp", "correo", "visita", "tarea"];
    var canales = cat.canales || ["telefono", "whatsapp", "email", "visita"];
    var tipoEl = document.getElementById("segTipo");
    var canalEl = document.getElementById("segCanal");
    if (tipoEl) {
      tipoEl.innerHTML = tipos.map(function (t) {
        return '<option value="' + crmEsc(t) + '">' + crmEsc(t) + "</option>";
      }).join("");
    }
    if (canalEl) {
      canalEl.innerHTML = canales.map(function (t) {
        return '<option value="' + crmEsc(t) + '">' + crmEsc(t) + "</option>";
      }).join("");
    }
  }

  function segLoadContactos(empresaId, selected) {
    var sel = document.getElementById("segContactoId");
    if (!sel) return Promise.resolve();
    sel.innerHTML = '<option value="">(sin contacto)</option>';
    if (!empresaId) return Promise.resolve();
    return crmApi("api/contactos.php?empresa_id=" + encodeURIComponent(empresaId)).then(function (d) {
      (d.contactos || []).forEach(function (c) {
        var opt = document.createElement("option");
        opt.value = c.id;
        opt.textContent = (c.nombre || "") + (c.apellido ? " " + c.apellido : "");
        if (String(selected) === String(c.id)) opt.selected = true;
        sel.appendChild(opt);
      });
    }).catch(function (e) { crmToast(e.message, true); });
  }

  window.crmAbrirSeguimiento = function (opts) {
    opts = opts || {};
    var modalEl = document.getElementById("modalSeguimiento");
    if (!modalEl || typeof bootstrap === "undefined") {
      crmToast("No se pudo abrir el seguimiento", true);
      return;
    }
    segState.onDone = typeof opts.onDone === "function" ? opts.onDone : null;
    segState.onSkip = typeof opts.onSkip === "function" ? opts.onSkip : null;
    segState.bloquear = false;
    document.getElementById("formSeguimiento").reset();
    document.getElementById("segEmpresaId").value = opts.empresa_id || "";
    document.getElementById("segOportunidadId").value = opts.oportunidad_id || "";
    document.getElementById("segCotizacionId").value = opts.cotizacion_id || "";
    document.getElementById("segTitulo").value = opts.titulo || "Seguimiento comercial";
    document.getElementById("segDesc").value = opts.descripcion || "";
    var wrapSug = document.getElementById("segSugerencias");
    var btns = document.getElementById("segSugerenciasBtns");
    var sugerencias = opts.sugerencias || [];
    if (sugerencias.length) {
      wrapSug.hidden = false;
      btns.innerHTML = sugerencias.map(function (s) {
        return '<button type="button" class="btn btn-sm btn-outline-primary" data-sug="1" data-fecha="' + crmEsc(s.fecha_programada) + '">' + crmEsc(s.etiqueta) + "</button>";
      }).join("");
      document.getElementById("segFecha").value = crmToDatetimeLocal(sugerencias[0].fecha_programada);
    } else {
      wrapSug.hidden = true;
      btns.innerHTML = "";
      var def = new Date();
      def.setDate(def.getDate() + 1);
      def.setHours(9, 0, 0, 0);
      var iso = def.getFullYear() + "-" + String(def.getMonth() + 1).padStart(2, "0") + "-" + String(def.getDate()).padStart(2, "0") + "T09:00";
      document.getElementById("segFecha").value = iso;
    }
    var alertEl = document.getElementById("segAlertPendiente");
    var alertTxt = document.getElementById("segAlertPendienteTxt");
    alertEl.hidden = true;
    var submitBtn = document.querySelector("#formSeguimiento button[type=submit]");
    if (submitBtn) submitBtn.disabled = false;

    function showModal() {
      bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }

    segEnsureCatalog(function (cat) {
      segFillCatalog(cat);
      if (opts.tipo && document.getElementById("segTipo")) document.getElementById("segTipo").value = opts.tipo;
      if (opts.canal && document.getElementById("segCanal")) document.getElementById("segCanal").value = opts.canal;
      var loadPend = opts.cotizacion_id
        ? crmApi("api/actividades.php?cotizacion_id=" + encodeURIComponent(opts.cotizacion_id) + "&estado=pendiente")
        : Promise.resolve({ actividades: [] });
      Promise.all([
        segLoadContactos(opts.empresa_id, opts.contacto_id),
        loadPend
      ]).then(function (arr) {
        var pend = ((arr[1] && arr[1].actividades) || [])[0];
        if (pend) {
          segState.bloquear = true;
          alertEl.hidden = false;
          alertTxt.textContent = "Ya hay un seguimiento pendiente" + (pend.fecha_programada ? " (" + pend.fecha_programada + ")" : "") + ". No se creará otro al reabrir la cotización.";
          if (submitBtn) submitBtn.disabled = true;
          if (pend.fecha_programada) document.getElementById("segFecha").value = crmToDatetimeLocal(pend.fecha_programada);
          if (pend.titulo) document.getElementById("segTitulo").value = pend.titulo;
        }
        showModal();
      }).catch(function () { showModal(); });
    });
  };

  document.addEventListener("DOMContentLoaded", function () {
    var formSeg = document.getElementById("formSeguimiento");
    if (!formSeg) return;
    var sugBox = document.getElementById("segSugerenciasBtns");
    if (sugBox) {
      sugBox.addEventListener("click", function (ev) {
        var btn = ev.target.closest("[data-sug]");
        if (!btn) return;
        var fecha = btn.getAttribute("data-fecha");
        if (fecha) document.getElementById("segFecha").value = crmToDatetimeLocal(fecha);
      });
    }
    var skip = document.getElementById("btnSegSkip");
    if (skip) {
      skip.addEventListener("click", function () {
        var modal = bootstrap.Modal.getInstance(document.getElementById("modalSeguimiento"));
        if (modal) modal.hide();
        if (segState.onSkip) segState.onSkip();
        else if (segState.onDone) segState.onDone({ skipped: true });
      });
    }
    formSeg.addEventListener("submit", function (ev) {
      ev.preventDefault();
      if (segState.bloquear) {
        crmToast("Ya existe un seguimiento pendiente");
        return;
      }
      var body = crmForm("formSeguimiento");
      var btn = formSeg.querySelector('button[type="submit"]');
      var run = function () {
        return crmApi("api/actividades.php", { method: "POST", body: body }).then(function (d) {
          var modal = bootstrap.Modal.getInstance(document.getElementById("modalSeguimiento"));
          if (modal) modal.hide();
          crmToast("Seguimiento programado");
          if (segState.onDone) segState.onDone(d);
        }).catch(function (e) {
          if (e.status === 409 && e.data && e.data.existente) {
            crmToast("Ya hay un seguimiento pendiente para esta cotización", true);
            var modal = bootstrap.Modal.getInstance(document.getElementById("modalSeguimiento"));
            if (modal) modal.hide();
            if (segState.onDone) segState.onDone({ existente: true, actividad: e.data.actividad });
            return;
          }
          crmToast(e.message, true);
          throw e;
        });
      };
      if (window.crmBusyButton && btn) crmBusyButton(btn, run);
      else run();
    });
  });

  document.addEventListener("click", function (ev) {
    if (ev.target && ev.target.id === "btnLogout") {
      crmApi("api/auth.php", { method: "POST", body: { action: "logout" } })
        .then(function () {
          window.location.href = "login.php";
        })
        .catch(function () {
          window.location.href = "login.php";
        });
    }
  });
})();
