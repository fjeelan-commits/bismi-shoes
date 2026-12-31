(function () {
  var cfg = window.PURCHASE_RETURN_ENTRY;
  if (!cfg) {
    return;
  }

  var masters = cfg.masters || [];
  var addlessBody = document.querySelector("#addlessTable tbody");
  var itemBody = document.querySelector("#itemTable tbody");
  var form = document.getElementById("purchaseReturnForm");
  var modal = document.getElementById("lookupModal");
  var lookupTitle = document.getElementById("lookupTitle");
  var lookupFilter = document.getElementById("lookupFilter");
  var lookupResults = document.getElementById("lookupResults");
  var lookupTimer = null;
  var lookupState = null;
  var addlessIndex = 0;
  var itemIndex = 0;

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

  function hiddenInput(className, name, value) {
    var el = document.createElement("input");
    el.type = "hidden";
    el.className = className;
    el.name = name;
    el.value = value == null ? "" : value;
    return el;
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

  function addItemRow(data) {
    data = data || {};
    var index = itemIndex++;
    var tr = document.createElement("tr");
    tr.innerHTML = "<td class=\"sno\"></td>";
    appendCell(tr, input("js-barcode", fieldName("items", index, "barcode"), data.barcode || ""));
    masters.forEach(function (key) {
      appendCell(tr, input("js-master", fieldName("items", index, key), data[key] || "", { readOnly: true }));
    });
    appendCell(tr, input("js-selling text-end", fieldName("items", index, "selling_price"), data.selling_price || "", { readOnly: true }));
    appendCell(tr, input("js-cost text-end", fieldName("items", index, "cost"), data.cost || "", { readOnly: true }));
    appendCell(tr, input("js-stock text-end", fieldName("items", index, "qty_on_hand"), data.qty_on_hand == null ? "" : data.qty_on_hand, { readOnly: true }));
    var qtyValue = data.qty || "";
    if (qtyValue !== "" && String(qtyValue).indexOf(".") >= 0) {
      qtyValue = String(Math.round(parseFloat(qtyValue)));
    }
    appendCell(tr, input("js-qty text-end", fieldName("items", index, "qty"), qtyValue, { type: "number", step: "1" }));
    appendCell(tr, input("js-amount text-end", fieldName("items", index, "amount"), data.amount || "", { readOnly: true }));
    appendCell(tr, input("js-item-id", fieldName("items", index, "item_id"), data.item_id || "", { readOnly: true }));
    tr.lastElementChild.appendChild(hiddenInput("js-saved-line-id", fieldName("items", index, "saved_line_id"), data.saved_line_id || ""));
    appendRemove(tr);
    itemBody.appendChild(tr);
    renumber(itemBody);
    return tr;
  }

  function itemQtyMap() {
    var map = {};
    var rows = itemBody.querySelectorAll("tr");
    for (var i = 0; i < rows.length; i++) {
      var id = valueOf(rows[i], ".js-item-id");
      if (id === "") {
        continue;
      }
      if (!map[id]) {
        map[id] = 0;
      }
      map[id] += money(valueOf(rows[i], ".js-qty"));
    }
    return map;
  }

  function recalc() {
    var qty = 0;
    var amount = 0;
    var addon = 0;
    var deduction = 0;
    var itemRows = itemBody.querySelectorAll("tr");
    var hasItem = false;
    var stockOk = true;
    var qtyMap = itemQtyMap();
    for (var i = 0; i < itemRows.length; i++) {
      var row = itemRows[i];
      var cost = money(valueOf(row, ".js-cost"));
      var lineQty = money(valueOf(row, ".js-qty"));
      var barcode = valueOf(row, ".js-barcode");
      var itemId = valueOf(row, ".js-item-id");
      var lineAmount = 0;
      if (valueOf(row, ".js-cost") !== "" && valueOf(row, ".js-qty") !== "") {
        lineAmount = money(cost * lineQty);
        row.querySelector(".js-amount").value = moneyText(lineAmount);
      } else {
        row.querySelector(".js-amount").value = "";
      }
      if (itemId !== "" && lineQty > 0) {
        qty += lineQty;
        amount += lineAmount;
        hasItem = true;
        var available = money(valueOf(row, ".js-stock"));
        if (qtyMap[itemId] > available) {
          stockOk = false;
        }
        if (lineQty !== Math.round(lineQty)) {
          stockOk = false;
        }
      } else if (barcode !== "" && itemId === "") {
        stockOk = false;
      }
    }
    var addRows = addlessBody.querySelectorAll("tr");
    for (var j = 0; j < addRows.length; j++) {
      addon += money(valueOf(addRows[j], ".js-add"));
      deduction += money(valueOf(addRows[j], ".js-less"));
    }
    var net = money(amount - deduction + addon);
    document.getElementById("totalQty").textContent = String(Math.round(qty));
    document.getElementById("totalAmount").textContent = moneyText(amount);
    document.getElementById("totalDeduction").textContent = moneyText(deduction);
    document.getElementById("totalAddon").textContent = moneyText(addon);
    document.getElementById("netAmount").textContent = moneyText(net);
    var note = document.getElementById("matchNote");
    var supplierReady = document.getElementById("supplier_id").value !== "";
    if (!supplierReady) {
      note.textContent = "Choose a supplier before saving.";
      note.className = "small text-muted mb-2";
    } else if (!hasItem) {
      note.textContent = "Add at least one in-stock item.";
      note.className = "small text-muted mb-2";
    } else if (!stockOk) {
      note.textContent = "Return quantity cannot be more than the available stock.";
      note.className = "small text-danger mb-2";
    } else if (net < 0) {
      note.textContent = "Net amount cannot be less than zero.";
      note.className = "small text-danger mb-2";
    } else {
      note.textContent = "Ready to save.";
      note.className = "small text-success mb-2";
    }
    document.getElementById("saveReturn").disabled = !(supplierReady && hasItem && stockOk && net >= 0);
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
    lookupFilter.placeholder = state.search === "article" ? "Type article to filter" : "Type to filter";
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
    body.set("return_id", String(cfg.state.return_id || 0));
    if (lookupState.search) {
      body.set("search", lookupState.search);
    }
    if (lookupState.ledgerType) {
      body.set("ledger_type", lookupState.ledgerType);
    }
    if (lookupState.barcode) {
      body.set("barcode", lookupState.barcode);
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
        });
        lookupResults.appendChild(button);
      });
    });
  }

  function openMaster(url) {
    window.open(url, "bismiMaster", "width=1000,height=720");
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
    body.set("return_id", String(cfg.state.return_id || 0));
    post(body).then(function (data) {
      if (data && data.ok && data.rows && data.rows.length === 1) {
        fillItem(rowOf(inputEl), data.rows[0]);
        return;
      }
      if (data && data.ok && data.rows && data.rows.length > 1) {
        openLookup({
          action: "items",
          title: "In-stock items for barcode " + barcode,
          barcode: barcode,
          q: "",
          label: itemLabel,
          onPick: function (row) {
            fillItem(rowOf(inputEl), row);
          }
        });
        lookupFilter.value = "";
        return;
      }
      window.alert("No in-stock item found for this barcode");
    });
  }

  function itemLabel(row) {
    return row.barcode + " / " + row.brand + " / " + row.product + " / " + row.article + " / " + row.color + " / " + row.size + " / MRP " + row.mrp + " / Cost " + row.cost + " / Stock " + row.qty_on_hand + " / ID " + row.id;
  }

  function fillItem(row, data) {
    row.querySelector(".js-barcode").value = data.barcode || "";
    var masterInputs = row.querySelectorAll(".js-master");
    masters.forEach(function (key, position) {
      masterInputs[position].value = data[key] || "";
    });
    row.querySelector(".js-selling").value = data.selling_price || "";
    row.querySelector(".js-cost").value = data.cost || "";
    row.querySelector(".js-stock").value = data.qty_on_hand == null ? "" : data.qty_on_hand;
    row.querySelector(".js-item-id").value = data.id || "";
    if (valueOf(row, ".js-qty") === "") {
      row.querySelector(".js-qty").value = "1";
    }
    recalc();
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
    recalc();
  }

  form.addEventListener("keydown", function (event) {
    var target = event.target;
    if (target.classList.contains("js-qty") && (event.key === "." || event.key === ",")) {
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
            recalc();
          }
        });
      } else if (target.classList.contains("js-barcode")) {
        var barcodeRow = rowOf(target);
        openLookup({
          action: "itemmaster",
          title: "In-stock items",
          search: "barcode",
          q: target.value.trim(),
          label: itemLabel,
          onPick: function (row) {
            fillItem(barcodeRow, row);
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
      } else if (target.classList.contains("js-barcode")) {
        var articleRow = rowOf(target);
        openLookup({
          action: "itemmaster",
          title: "In-stock items by article",
          search: "article",
          q: "",
          label: itemLabel,
          onPick: function (row) {
            fillItem(articleRow, row);
          }
        });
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
    if (target.classList.contains("js-barcode")) {
      var edited = rowOf(target);
      edited.querySelector(".js-item-id").value = "";
      edited.querySelector(".js-stock").value = "";
      edited.querySelector(".js-cost").value = "";
      edited.querySelector(".js-selling").value = "";
      edited.querySelector(".js-amount").value = "";
      masters.forEach(function (key, position) {
        edited.querySelectorAll(".js-master")[position].value = "";
      });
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

  var packed = [];

  function unpack() {
    packed.forEach(function (field) {
      field.el.name = field.name;
    });
    packed = [];
  }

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
    startingItems.forEach(addItemRow);
  }
  recalc();
})();
