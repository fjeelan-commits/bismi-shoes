(function () {
  var cfg = window.PURCHASE_ENTRY;
  if (!cfg) {
    return;
  }

  var masters = cfg.masters;
  var addlessBody = document.querySelector("#addlessTable tbody");
  var itemBody = document.querySelector("#itemTable tbody");
  var form = document.getElementById("purchaseForm");
  var modal = document.getElementById("lookupModal");
  var lookupTitle = document.getElementById("lookupTitle");
  var lookupFilter = document.getElementById("lookupFilter");
  var lookupResults = document.getElementById("lookupResults");
  var lookupTimer = null;
  var lookupState = null;
  var addlessIndex = 0;
  var itemIndex = 0;
  var importButton = document.getElementById("importItems");
  var importFile = document.getElementById("importFile");
  var importStatus = document.getElementById("importStatus");
  var pictureFile = document.getElementById("pictureFile");
  var pictureTarget = null;
  var imported = null;
  var busy = 0;

  function money(value) {
    var number = parseFloat(value);
    if (isNaN(number)) {
      return 0;
    }
    return Math.round(number * 100) / 100;
  }

  function moneyText(value) {
    return money(value).toFixed(2);
  }

  function fieldName(group, index, name) {
    return group + "[" + index + "][" + name + "]";
  }

  function input(className, name, value, options) {
    var el = document.createElement("input");
    el.className = "form-control form-control-sm " + className;
    el.name = name;
    el.value = value == null ? "" : value;
    if (options && options.readOnly) {
      el.readOnly = true;
      el.tabIndex = -1;
    }
    if (options && options.type) {
      el.type = options.type;
      if (options.type === "number") {
        el.step = options.step || "0.01";
        el.min = "0";
      }
    }
    return el;
  }

  function addAddlessRow(data) {
    data = data || {};
    var index = addlessIndex++;
    var tr = document.createElement("tr");
    tr.innerHTML = "<td class=\"sno\"></td>";
    var description = input("js-description", fieldName("addless", index, "description"), data.description || "");
    var addAmount = input("js-add text-end", fieldName("addless", index, "add_amount"), data.add_amount || "", { type: "number" });
    var lessAmount = input("js-less text-end", fieldName("addless", index, "less_amount"), data.less_amount || "", { type: "number" });
    var idInput = input("js-addless-id", fieldName("addless", index, "addless_id"), data.addless_id || "", { readOnly: true });
    var typeInput = input("", fieldName("addless", index, "ledger_type"), data.ledger_type || "");
    typeInput.type = "hidden";
    typeInput.className = "js-ledger-type";
    appendCell(tr, description);
    appendCell(tr, addAmount);
    appendCell(tr, lessAmount);
    appendCell(tr, idInput);
    tr.appendChild(typeInput);
    appendRemove(tr);
    addlessBody.appendChild(tr);
    renumber(addlessBody);
    return tr;
  }

  function hiddenInput(className, name, value) {
    var el = document.createElement("input");
    el.type = "hidden";
    el.className = className;
    el.name = name;
    el.value = value == null ? "" : value;
    return el;
  }

  function appendPicture(tr, index, data) {
    var td = document.createElement("td");
    td.className = "item-picture-cell";
    var button = document.createElement("button");
    button.type = "button";
    button.tabIndex = -1;
    button.className = "item-picture-pick js-picture-pick";
    td.appendChild(button);
    td.appendChild(hiddenInput("js-picture", fieldName("items", index, "picture"), ""));
    td.appendChild(hiddenInput("js-picture-removed", fieldName("items", index, "picture_removed"), data.picture_removed === "1" ? "1" : ""));
    tr.appendChild(td);
    setPicture(tr, data.picture || "", data.picture_source || "auto");
  }

  // source: "user" (uploaded, imported or kept from a failed save) or "auto" (from the item master or the previous line).
  function setPicture(tr, name, source) {
    tr.querySelector(".js-picture").value = name || "";
    tr._pictureSource = name ? source : "auto";
    if (name) {
      tr.querySelector(".js-picture-removed").value = "";
    }
    var button = tr.querySelector(".js-picture-pick");
    button.innerHTML = "";
    button.classList.toggle("is-empty", !name);
    var label = name ? "View or change picture" : "Upload picture";
    button.title = label;
    button.setAttribute("aria-label", label);
    if (name) {
      var img = document.createElement("img");
      img.className = "item-thumb";
      img.alt = "Item picture";
      img.src = cfg.pictureBase + encodeURIComponent(name);
      button.appendChild(img);
    } else {
      var icon = document.createElement("i");
      icon.className = "bi bi-image";
      button.appendChild(icon);
    }
  }

  function adoptSavedPicture(tr, saved) {
    if (!saved || valueOf(tr, ".js-picture-removed") === "1" || tr._pictureSource === "user") {
      return;
    }
    if (valueOf(tr, ".js-picture") !== saved) {
      setPicture(tr, saved, "auto");
    }
  }

  function sameItemRows(tr) {
    var id = valueOf(tr, ".js-item-id");
    if (!id) {
      return [tr];
    }
    return Array.prototype.filter.call(itemBody.querySelectorAll("tr"), function (other) {
      return other === tr || valueOf(other, ".js-item-id") === id;
    });
  }

  function addItemRow(data, noCopy) {
    data = data || {};
    var index = itemIndex++;
    var tr = document.createElement("tr");
    tr.innerHTML = "<td class=\"sno\"></td>";
    appendPicture(tr, index, data);
    appendCell(tr, input("js-barcode", fieldName("items", index, "barcode"), data.barcode || ""));
    masters.forEach(function (key) {
      appendCell(tr, input("js-master", fieldName("items", index, key), data[key] || "", null, key));
    });
    var masterInputs = tr.querySelectorAll(".js-master");
    masters.forEach(function (key, position) {
      masterInputs[position].setAttribute("data-master", key);
    });
    appendCell(tr, input("js-selling text-end", fieldName("items", index, "selling_price"), data.selling_price || "", { type: "number" }));
    appendCell(tr, input("js-cost text-end", fieldName("items", index, "cost"), data.cost || "", { type: "number" }));
    appendCell(tr, input("js-qty text-end", fieldName("items", index, "qty"), data.qty || "", { type: "number", step: "1" }));
    appendCell(tr, input("js-amount text-end", fieldName("items", index, "amount"), data.amount || "", { readOnly: true }));
    appendCell(tr, input("js-item-id", fieldName("items", index, "item_id"), data.item_id || "", { readOnly: true }));
    // Remembers which saved line this row came from, so an unchanged line keeps its item.
    tr.lastElementChild.appendChild(hiddenInput("js-saved-line-id", fieldName("items", index, "saved_line_id"), data.saved_line_id || ""));
    appendRemove(tr);
    if (noCopy !== true) {
      copyPreviousItem(tr);
    }
    itemBody.appendChild(tr);
    if (noCopy !== true) {
      renumber(itemBody);
    }
    return tr;
  }

  function copyIfEmpty(row, selector, value) {
    var el = row.querySelector(selector);
    if (!el || el.value.trim() !== "" || value == null || String(value).trim() === "") {
      return;
    }
    el.value = value;
  }

  function copyPreviousItem(row) {
    var previous = itemBody.lastElementChild;
    if (!previous) {
      return;
    }
    copyIfEmpty(row, ".js-barcode", valueOf(previous, ".js-barcode"));
    masters.forEach(function (key) {
      copyIfEmpty(row, ".js-master[data-master='" + key + "']", valueOf(previous, ".js-master[data-master='" + key + "']"));
    });
    copyIfEmpty(row, ".js-selling", valueOf(previous, ".js-selling"));
    copyIfEmpty(row, ".js-cost", valueOf(previous, ".js-cost"));
    copyIfEmpty(row, ".js-qty", valueOf(previous, ".js-qty"));
    if (valueOf(previous, ".js-picture") !== "") {
      setPicture(row, valueOf(previous, ".js-picture"), "auto");
    }
  }

  function appendCell(tr, el) {
    var td = document.createElement("td");
    td.appendChild(el);
    tr.appendChild(td);
  }

  function appendRemove(tr) {
    var td = document.createElement("td");
    var button = document.createElement("button");
    button.type = "button";
    button.className = "btn btn-sm btn-outline-danger js-remove";
    button.textContent = "x";
    td.appendChild(button);
    tr.appendChild(td);
  }

  function renumber(body) {
    var rows = body.querySelectorAll("tr");
    for (var i = 0; i < rows.length; i++) {
      rows[i].querySelector(".sno").textContent = String(i + 1);
    }
  }

  function rowOf(el) {
    return el.closest("tr");
  }

  function valueOf(row, selector) {
    var el = row.querySelector(selector);
    return el ? el.value.trim() : "";
  }

  function recalc() {
    var qty = 0;
    var amount = 0;
    var addon = 0;
    var deduction = 0;
    var itemRows = itemBody.querySelectorAll("tr");
    var hasItem = false;
    for (var i = 0; i < itemRows.length; i++) {
      var row = itemRows[i];
      var cost = money(valueOf(row, ".js-cost"));
      var lineQty = money(valueOf(row, ".js-qty"));
      var barcode = valueOf(row, ".js-barcode");
      var lineAmount = 0;
      if (valueOf(row, ".js-cost") !== "" && valueOf(row, ".js-qty") !== "") {
        lineAmount = money(cost * lineQty);
        row.querySelector(".js-amount").value = moneyText(lineAmount);
      } else {
        row.querySelector(".js-amount").value = "";
      }
      if (barcode !== "") {
        qty += lineQty;
        amount += lineAmount;
        if (lineQty > 0) {
          hasItem = true;
        }
        schedulePeek(row);
      }
    }
    var addRows = addlessBody.querySelectorAll("tr");
    for (var j = 0; j < addRows.length; j++) {
      addon += money(valueOf(addRows[j], ".js-add"));
      deduction += money(valueOf(addRows[j], ".js-less"));
    }
    var net = money(amount - deduction + addon);
    document.getElementById("totalQty").textContent = String(money(qty));
    document.getElementById("totalAmount").textContent = moneyText(amount);
    document.getElementById("totalDeduction").textContent = moneyText(deduction);
    document.getElementById("totalAddon").textContent = moneyText(addon);
    document.getElementById("netAmount").textContent = moneyText(net);
    var invoiceRaw = document.getElementById("invoice_amount").value.trim();
    var invoice = money(invoiceRaw);
    var matched = invoiceRaw !== "" && moneyText(invoice) === moneyText(net);
    var note = document.getElementById("matchNote");
    var supplierReady = document.getElementById("supplier_id").value !== "";
    if (invoiceRaw === "") {
      note.textContent = "Enter the invoice amount. Save stays off until it matches the net amount.";
      note.className = "small text-muted mb-2";
    } else if (matched) {
      note.textContent = "Invoice amount matches the net amount.";
      note.className = "small text-success mb-2";
    } else {
      note.textContent = "Invoice amount must match the net amount (" + moneyText(net) + ") before saving.";
      note.className = "small text-danger mb-2";
    }
    document.getElementById("savePurchase").disabled = !(matched && supplierReady && hasItem && busy === 0);
  }

  function peekKey(row) {
    return [valueOf(row, ".js-barcode"), valueOf(row, ".js-cost")].concat(masters.map(function (key) {
      return valueOf(row, ".js-master[data-master='" + key + "']");
    })).join("\u0001");
  }

  function schedulePeek(row) {
    if (row._peekKey === peekKey(row)) {
      return;
    }
    clearTimeout(row._peekTimer);
    row._peekTimer = setTimeout(function () {
      peekItem(row);
    }, 250);
  }

  function peekItem(row) {
    var body = new URLSearchParams();
    body.set("action", "peek");
    body.set("barcode", valueOf(row, ".js-barcode"));
    body.set("cost", valueOf(row, ".js-cost"));
    var savedLineId = valueOf(row, ".js-saved-line-id");
    if (savedLineId !== "") {
      body.set("purchase_id", cfg.state.purchase_id || "");
      body.set("saved_line_id", savedLineId);
    }
    for (var i = 0; i < masters.length; i++) {
      body.set(masters[i], valueOf(row, ".js-master[data-master='" + masters[i] + "']"));
    }
    var token = String(Date.now()) + Math.random();
    var key = peekKey(row);
    row._peekToken = token;
    row._peekKey = key;
    post(body).then(function (data) {
      if (row._peekToken !== token) {
        return;
      }
      if (!data || !data.ok) {
        row._peekKey = null;
        return;
      }
      row.querySelector(".js-item-id").value = data.id ? String(data.id) : "";
      adoptSavedPicture(row, data.picture);
    });
  }

  function postImport(body) {
    busy++;
    recalc();
    return fetch(cfg.importUrl, { method: "POST", body: body }).then(function (response) {
      return response.json();
    }).catch(function () {
      return { ok: false, error: "The server could not process this request" };
    }).then(function (data) {
      busy--;
      recalc();
      return data || { ok: false };
    });
  }

  function post(body) {
    return fetch(cfg.lookupUrl, {
      method: "POST",
      headers: { "Content-Type": "application/x-www-form-urlencoded" },
      body: body.toString()
    }).then(function (response) {
      return response.json();
    }).catch(function () {
      return { ok: false, error: "Lookup failed" };
    });
  }

  function openLookup(state) {
    lookupState = state;
    lookupTitle.textContent = state.title;
    lookupFilter.value = state.q || "";
    modal.hidden = false;
    lookupFilter.focus();
    runLookup();
  }

  function closeLookup() {
    modal.hidden = true;
    lookupState = null;
    lookupResults.innerHTML = "";
  }

  function runLookup() {
    if (!lookupState) {
      return;
    }
    var body = new URLSearchParams();
    body.set("action", lookupState.action);
    body.set("q", lookupFilter.value.trim());
    if (lookupState.ledgerType) {
      body.set("ledger_type", lookupState.ledgerType);
    }
    if (lookupState.barcode) {
      body.set("barcode", lookupState.barcode);
    }
    if (lookupState.master) {
      body.set("master", lookupState.master);
    }
    post(body).then(function (data) {
      lookupResults.innerHTML = "";
      if (!data || !data.ok) {
        lookupResults.textContent = data && data.error ? data.error : "Lookup failed";
        return;
      }
      if (!data.rows || data.rows.length === 0) {
        lookupResults.textContent = "No matching records";
        return;
      }
      data.rows.forEach(function (row) {
        var button = document.createElement("button");
        button.type = "button";
        button.className = "lookup-choice";
        button.textContent = lookupState.label(row);
        button.addEventListener("click", function () {
          lookupState.onPick(row);
          closeLookup();
          recalc();
        });
        lookupResults.appendChild(button);
      });
    });
  }

  function openMaster(url) {
    window.open(url, "bismiMaster", "width=1000,height=720");
  }

  function ensureMaster(inputEl) {
    var name = inputEl.value.trim();
    if (name === "") {
      return;
    }
    var body = new URLSearchParams();
    body.set("action", "ensure");
    body.set("master", inputEl.getAttribute("data-master"));
    body.set("name", name);
    post(body).then(function (data) {
      if (!data || !data.ok) {
        window.alert(data && data.error ? data.error : "Could not save the master");
        return;
      }
      inputEl.value = data.name;
      var row = rowOf(inputEl);
      row.querySelector(".js-item-id").value = "";
      row._peekKey = null;
      focusNext(inputEl);
      recalc();
    });
  }

  function focusNext(inputEl) {
    var inputs = Array.prototype.slice.call(form.querySelectorAll("input:not([type=hidden]):not([readonly])"));
    var index = inputs.indexOf(inputEl);
    if (index >= 0 && inputs[index + 1]) {
      inputs[index + 1].focus();
    }
  }

  function lookupBarcode(inputEl) {
    var barcode = inputEl.value.trim();
    if (barcode === "") {
      return;
    }
    var body = new URLSearchParams();
    body.set("action", "items");
    body.set("barcode", barcode);
    post(body).then(function (data) {
      if (data && data.ok && data.rows && data.rows.length > 0) {
        openLookup({
          action: "items",
          title: "Item master for " + barcode,
          barcode: barcode,
          q: "",
          label: itemLabel,
          onPick: function (row) {
            fillItem(rowOf(inputEl), row);
          }
        });
        lookupFilter.value = "";
      } else {
        focusNext(inputEl);
      }
    });
  }

  function itemLabel(row) {
    return row.barcode + " / " + row.brand + " / " + row.product + " / " + row.article + " / " + row.color + " / " + row.size + " / MRP " + row.mrp + " / Cost " + row.cost + " / ID " + row.id;
  }

  function fillItem(row, data) {
    row.querySelector(".js-barcode").value = data.barcode || "";
    masters.forEach(function (key) {
      row.querySelector(".js-master[data-master='" + key + "']").value = data[key] || "";
    });
    row.querySelector(".js-selling").value = data.selling_price || "";
    row.querySelector(".js-cost").value = data.cost || "";
    row.querySelector(".js-item-id").value = data.id || "";
    row._peekKey = peekKey(row);
    row._peekToken = null;
    clearTimeout(row._peekTimer);
    row.querySelector(".js-picture-removed").value = "";
    if (data.picture || row._pictureSource !== "user") {
      setPicture(row, data.picture || "", "auto");
    }
    row.querySelector(".js-qty").focus();
  }

  function applyLedger(row, ledger) {
    row.querySelector(".js-description").value = ledger.description;
    row.querySelector(".js-addless-id").value = ledger.id;
    row.querySelector(".js-ledger-type").value = ledger.ledger_type;
    if (ledger.ledger_type === "less") {
      row.querySelector(".js-add").value = "0";
      row.querySelector(".js-less").focus();
    } else {
      row.querySelector(".js-less").value = "0";
      row.querySelector(".js-add").focus();
    }
  }

  form.addEventListener("keydown", function (event) {
    var target = event.target;
    //chat gpt
    if (
  target.classList.contains("js-qty") &&
  (event.key === "." || event.key === ",")
) {
  event.preventDefault();
  return;
}
    if (event.key === "Enter" && target.tagName === "INPUT") {
      event.preventDefault();
      if (target.classList.contains("js-qty")) {
        addItemRow();
        recalc();
        var added = itemBody.lastElementChild;
        if (added) {
          added.querySelector(".js-barcode").focus();
        }
      } else if (target.classList.contains("js-master")) {
        ensureMaster(target);
      } else if (target.classList.contains("js-barcode")) {
        lookupBarcode(target);
      } else {
        focusNext(target);
      }
    }
    if (event.key === "F2") {
      event.preventDefault();
      if (target.id === "supplier_name") {
        openLookup({
          action: "suppliers",
          title: "Suppliers",
          q: target.value.trim(),
          label: function (row) { return row.name + (row.city ? " - " + row.city : ""); },
          onPick: function (row) {
            document.getElementById("supplier_name").value = row.name;
            document.getElementById("supplier_id").value = row.id;
            refreshCharges();
          }
        });
      } else if (target.classList.contains("js-barcode")) {
        var barcodeRow = rowOf(target);
        openLookup({
          action: "itemmaster",
          title: "Item master",
          q: target.value.trim(),
          label: itemLabel,
          onPick: function (row) {
            fillItem(barcodeRow, row);
          }
        });
      } else if (target.classList.contains("js-master")) {
        var masterKey = target.getAttribute("data-master");
        var masterInput = target;
        var labels = cfg.masterLabels || {};
        var listHeaders = {
          brand: "Brands",
          product: "Products",
          article: "Articles",
          color: "Colors",
          category: "Categories",
          size: "Sizes",
          hsn: "HSN",
          tax: "Tax",
          mrp: "MRP"
        };
        openLookup({
          action: "names",
          title: listHeaders[masterKey] || labels[masterKey] || masterKey,
          master: masterKey,
          q: target.value.trim(),
          label: function (row) { return row.name; },
          onPick: function (row) {
            masterInput.value = row.name;
            rowOf(masterInput).querySelector(".js-item-id").value = "";
            rowOf(masterInput)._peekKey = null;
            masterInput.focus();
          }
        });
      } else if (target.classList.contains("js-description") || target.classList.contains("js-add") || target.classList.contains("js-less")) {
        var ledgerType = "all";
        var title = "Add / Less";
        if (target.classList.contains("js-add")) {
          ledgerType = "add";
          title = "Addition ledgers";
        } else if (target.classList.contains("js-less")) {
          ledgerType = "less";
          title = "Deduction ledgers";
        }
        var row = rowOf(target);
        openLookup({
          action: "addless",
          title: title,
          ledgerType: ledgerType,
          q: row.querySelector(".js-description").value.trim(),
          label: function (ledger) { return ledger.description + " (" + ledger.ledger_type + ") ID " + ledger.id; },
          onPick: function (ledger) { applyLedger(row, ledger); }
        });
      }
    }
    if (event.key === "F3") {
      event.preventDefault();
      if (target.id === "supplier_name") {
        openMaster(cfg.supplierForm);
      } else if (target.classList.contains("js-master")) {
        openMaster(cfg.nameForm + "?type=" + encodeURIComponent(target.getAttribute("data-master")) + "&popup=1");
      } else if (target.classList.contains("js-description") || target.classList.contains("js-add") || target.classList.contains("js-less")) {
        openMaster(cfg.addlessForm);
      }
    }
  });

  form.addEventListener("input", function (event) {
    var target = event.target;
    if (target.id === "supplier_name") {
      document.getElementById("supplier_id").value = "";
    }
    if (target.classList.contains("js-description")) {
      var row = rowOf(target);
      row.querySelector(".js-addless-id").value = "";
      row.querySelector(".js-ledger-type").value = "";
    }
    if (target.classList.contains("js-barcode") || target.classList.contains("js-master") || target.classList.contains("js-cost")) {
      var edited = rowOf(target);
      edited.querySelector(".js-item-id").value = "";
      edited._peekKey = null;
      edited._peekToken = null;
    }
    recalc();
  });

  form.addEventListener("click", function (event) {
    var button = event.target.closest(".js-remove");
    if (!button) {
      return;
    }
    var row = rowOf(button);
    var body = row.parentNode;
    if (body.querySelectorAll("tr").length === 1) {
      var inputs = row.querySelectorAll("input");
      for (var i = 0; i < inputs.length; i++) {
        inputs[i].value = "";
      }
      if (body === itemBody) {
        row._peekKey = null;
        row._peekToken = null;
        clearTimeout(row._peekTimer);
        setPicture(row, "", "auto");
      }
      row._imported = false;
    } else {
      row.remove();
    }
    renumber(body);
    recalc();
  });

  document.getElementById("addAddlessRow").addEventListener("click", function () {
    addAddlessRow();
    recalc();
  });
  document.getElementById("addItemRow").addEventListener("click", function () {
    addItemRow();
    recalc();
  });

  // ---------- Pictures ----------

  var maxPictureBytes = 5 * 1024 * 1024;

  function choosePicture(row) {
    pictureTarget = row;
    pictureFile.value = "";
    pictureFile.click();
  }

  function removePicture(row) {
    sameItemRows(row).forEach(function (other) {
      setPicture(other, "", "auto");
      other.querySelector(".js-picture-removed").value = "1";
    });
  }

  // Shrinks large photos before upload.
  function preparePicture(file) {
    var limit = 1200;
    if (file.type === "image/gif" || file.size <= 300 * 1024) {
      return Promise.resolve(file);
    }
    return new Promise(function (resolve) {
      var url = URL.createObjectURL(file);
      var img = new Image();
      img.onerror = function () {
        URL.revokeObjectURL(url);
        resolve(file);
      };
      img.onload = function () {
        URL.revokeObjectURL(url);
        var scale = Math.min(1, limit / Math.max(img.naturalWidth, img.naturalHeight));
        var canvas = document.createElement("canvas");
        canvas.width = Math.max(1, Math.round(img.naturalWidth * scale));
        canvas.height = Math.max(1, Math.round(img.naturalHeight * scale));
        var ctx = canvas.getContext("2d");
        ctx.fillStyle = "#fff";
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
        canvas.toBlob(function (blob) {
          resolve(blob && blob.size < file.size ? blob : file);
        }, "image/jpeg", 0.85);
      };
      img.src = url;
    });
  }

  itemBody.addEventListener("click", function (event) {
    var pick = event.target.closest(".js-picture-pick");
    if (!pick) {
      return;
    }
    var row = rowOf(pick);
    var name = valueOf(row, ".js-picture");
    if (!name) {
      choosePicture(row);
      return;
    }
    var barcode = valueOf(row, ".js-barcode");
    window.ItemPicture.open(cfg.pictureBase + encodeURIComponent(name), {
      title: barcode ? "Picture - " + barcode : "Item picture",
      onReplace: function () { choosePicture(row); },
      onRemove: function () { removePicture(row); }
    });
  });

  pictureFile.addEventListener("change", function () {
    var file = pictureFile.files[0];
    var row = pictureTarget;
    if (!file || !row) {
      return;
    }
    if (["image/jpeg", "image/png", "image/gif", "image/webp"].indexOf(file.type) < 0) {
      window.alert("Choose a JPG, PNG, GIF or WebP picture");
      return;
    }
    var pick = row.querySelector(".js-picture-pick");
    pick.disabled = true;
    busy++;
    recalc();
    preparePicture(file).then(function (blob) {
      busy--;
      if (blob.size > maxPictureBytes) {
        recalc();
        return { ok: false, error: "The picture must be 5 MB or smaller" };
      }
      var body = new FormData();
      body.set("action", "picture");
      body.set("picture", blob, "picture");
      return postImport(body);
    }).then(function (data) {
      pick.disabled = false;
      if (!data.ok) {
        window.alert(data.error || "Could not upload the picture");
        return;
      }
      sameItemRows(row).forEach(function (other) {
        setPicture(other, data.name, "user");
      });
    });
  });

  // ---------- Excel import ----------

  function showStatus(type, text) {
    importStatus.className = "alert alert-" + type + " py-2 small";
    importStatus.textContent = text;
    importStatus.hidden = false;
  }

  function gridHasData() {
    return Array.prototype.some.call(itemBody.querySelectorAll(".js-barcode"), function (el) { return el.value.trim() !== ""; }) ||
      Array.prototype.some.call(addlessBody.querySelectorAll(".js-description"), function (el) { return el.value.trim() !== ""; });
  }

  function addCharges(charges) {
    Array.prototype.forEach.call(addlessBody.querySelectorAll("tr"), function (row) {
      if (row._imported || (valueOf(row, ".js-description") === "" && valueOf(row, ".js-add") === "" && valueOf(row, ".js-less") === "")) {
        row.remove();
      }
    });
    charges.lines.forEach(function (line) {
      addAddlessRow(line)._imported = true;
    });
    if (!addlessBody.firstElementChild) {
      addAddlessRow();
    }
    renumber(addlessBody);
    imported.local = charges.local;
    showStatus(imported.warnings.length ? "warning" : "success",
      [imported.summary + " " + (charges.local ? "CGST/SGST" : "IGST") + " applied" +
        (document.getElementById("supplier_id").value ? "." : ". It will update once a supplier is chosen.")].concat(imported.warnings).join("\n"));
  }

  function refreshCharges() {
    if (!imported) {
      return;
    }
    var state = imported;
    var body = new FormData();
    body.set("action", "charges");
    body.set("supplier_id", document.getElementById("supplier_id").value);
    body.set("taxes", JSON.stringify(state.taxes));
    body.set("roundoff", state.roundoff);
    postImport(body).then(function (data) {
      if (state !== imported) {
        return;
      }
      if (!data.ok) {
        showStatus("danger", data.error || "Could not update the GST lines");
        return;
      }
      if (data.charges.local !== state.local) {
        addCharges(data.charges);
        recalc();
      } else {
        showStatus(state.warnings.length ? "warning" : "success",
          [state.summary + " " + (state.local ? "CGST/SGST" : "IGST") + " applied."].concat(state.warnings).join("\n"));
      }
    });
  }

  function applyImport(data) {
    itemBody.innerHTML = "";
    addlessBody.innerHTML = "";
    data.items.forEach(function (item) {
      var line = Object.assign({}, item, item.picture ? { picture_source: "user" } : { picture: item.saved_picture || "" });
      var row = addItemRow(line, true);
      row._peekKey = peekKey(row);
    });
    renumber(itemBody);
    document.getElementById("invoice_no").value = data.invoice_no;
    document.getElementById("invoice_amount").value = data.invoice_amount;
    imported = {
      taxes: data.taxes,
      roundoff: data.roundoff,
      warnings: data.warnings || [],
      summary: "Imported " + data.items.length + " item" + (data.items.length === 1 ? "" : "s") + " for invoice " + data.invoice_no + "."
    };
    addCharges(data.charges);
    recalc();
  }

  importButton.addEventListener("click", function () {
    importFile.value = "";
    importFile.click();
  });

  importFile.addEventListener("change", function () {
    var file = importFile.files[0];
    if (!file) {
      return;
    }
    if (/\.xls$/i.test(file.name)) {
      showStatus("danger", "Old .xls files are not supported. Open the file in Excel and save it as .xlsx");
      return;
    }
    if (!/\.xlsx$/i.test(file.name)) {
      showStatus("danger", "Only Excel (.xlsx) files can be imported");
      return;
    }
    if (gridHasData() && !window.confirm("Replace the current items, add/less lines and invoice details with this file?")) {
      return;
    }
    var body = new FormData();
    body.set("action", "import");
    body.set("file", file);
    body.set("supplier_id", document.getElementById("supplier_id").value);
    importButton.disabled = true;
    showStatus("info", "Importing " + file.name + "...");
    postImport(body).then(function (data) {
      importButton.disabled = false;
      if (!data.ok) {
        showStatus("danger", data.error || "Import failed");
        return;
      }
      applyImport(data);
    });
  });

  // ---------- Save ----------

  var packed = [];

  function unpack() {
    packed.forEach(function (field) {
      field.el.name = field.name;
    });
    packed = [];
  }

  // Sends each grid as one JSON field, so long bills are not cut off.
  form.addEventListener("submit", function () {
    unpack();
    [["items", itemBody], ["addless", addlessBody]].forEach(function (group) {
      var lines = Array.prototype.map.call(group[1].querySelectorAll("tr"), function (row) {
        var line = {};
        row.querySelectorAll("input[name]").forEach(function (el) {
          line[el.name.slice(el.name.lastIndexOf("[") + 1, -1)] = el.value;
          packed.push({ el: el, name: el.name });
        });
        return line;
      });
      var name = group[0] + "_json";
      var holder = form.querySelector("input[name='" + name + "']") || form.appendChild(hiddenInput("", name, ""));
      holder.value = JSON.stringify(lines);
    });
    packed.forEach(function (field) {
      field.el.removeAttribute("name");
    });
  });
  window.addEventListener("pageshow", unpack);
  document.getElementById("lookupClose").addEventListener("click", closeLookup);
  modal.addEventListener("click", function (event) {
    if (event.target === modal) {
      closeLookup();
    }
  });
  lookupFilter.addEventListener("input", function () {
    clearTimeout(lookupTimer);
    lookupTimer = setTimeout(runLookup, 200);
  });
  lookupFilter.addEventListener("keydown", function (event) {
    if (event.key === "Escape") {
      event.preventDefault();
      closeLookup();
    }
  });
  document.addEventListener("keydown", function (event) {
    if (event.key === "Escape" && !modal.hidden) {
      closeLookup();
    }
  });

  var startingAddless = cfg.state.addless || [];
  var startingItems = cfg.state.items || [];
  if (startingAddless.length === 0) {
    addAddlessRow();
  } else {
    startingAddless.forEach(addAddlessRow);
  }
  if (startingItems.length === 0) {
    addItemRow();
  } else {
    startingItems.forEach(function (item) {
      if (cfg.state.restored) {
        item.picture_source = "user";
      }
      addItemRow(item, true);
    });
    renumber(itemBody);
  }
  recalc();
})();
