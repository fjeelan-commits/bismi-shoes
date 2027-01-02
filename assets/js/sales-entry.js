(function () {
  var cfg = window.SALES_ENTRY;
  if (!cfg) {
    return;
  }

  var form = document.getElementById("salesForm");
  var saleBody = document.querySelector("#saleTable tbody");
  var returnBody = document.querySelector("#returnTable tbody");
  var modal = document.getElementById("lookupModal");
  var lookupTitle = document.getElementById("lookupTitle");
  var lookupFilter = document.getElementById("lookupFilter");
  var lookupResults = document.getElementById("lookupResults");
  var lookupTimer = null;
  var lookupState = null;
  var saleIndex = 0;
  var returnIndex = 0;
  var upiTouched = cfg.state.locked === true || (cfg.state.hold_id && Number(cfg.state.hold_id) > 0);
  var saleDiscSource = "percent";
  var returnDiscSource = "percent";
  var lineDiscountInvalid = false;
  var saleHeaderInvalid = false;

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

  function rupee(value) {
    return Math.round(money(value));
  }

  function rupeeText(value) {
    return String(rupee(value));
  }

  function isWholeAmount(value) {
    var raw = String(value == null ? "" : value).trim();
    if (raw === "") {
      return true;
    }
    var number = parseFloat(raw);
    return !isNaN(number) && number >= 0 && Math.round(number) === number;
  }

  function fieldName(group, index, name) {
    return group + "[" + index + "][" + name + "]";
  }

  function input(className, name, value, options) {
    var el = document.createElement("input");
    el.className = "form-control form-control-sm " + className;
    if (name) {
      el.name = name;
    }
    el.value = value == null ? "" : value;
    if (options && options.readOnly) {
      el.readOnly = true;
      el.tabIndex = -1;
    }
    // if (options && options.type) {
    //   el.type = options.type;
    //   if (options.type === "number") {
    //     el.step = "0.01";
        
    //     el.min = options.min != null ? options.min : "1";
    //   }
    // }

    //chat gpt

    if (options && options.type) {
  el.type = options.type;

  if (options.type === "number") {
    el.step = options.step || "0.01";

    if (options.min != null) {
      el.min = options.min;
    }
  }
}


    return el;
  }

  function appendCell(tr, el, hidden) {
    var td = document.createElement("td");
    if (hidden) {
      td.className = "col-hidden";
    }
    td.appendChild(el);
    tr.appendChild(td);
  }

  function setPicture(row, name) {
    var cell = row.querySelector(".item-picture-cell");
    cell.innerHTML = "";
    cell.appendChild(window.ItemPicture.thumb(name ? cfg.pictureBase + encodeURIComponent(name) : ""));
  }

  function addLine(body, group, data) {
    data = data || {};
    var index = group === "returns" ? returnIndex++ : saleIndex++;
    var tr = document.createElement("tr");
    tr.innerHTML = "<td class=\"sno\"></td><td class=\"item-picture-cell\"></td>";
    setPicture(tr, data.picture);
    appendCell(tr, input("js-barcode", fieldName(group, index, "barcode"), data.barcode || ""));
    appendCell(tr, input("js-description", fieldName(group, index, "description"), data.description || "", { readOnly: true }));
    appendCell(tr, input("js-hsn", fieldName(group, index, "hsn"), data.hsn || "", { readOnly: true }), true);
    appendCell(tr, input("js-tax", fieldName(group, index, "tax"), data.tax || data.tax_name || "", { readOnly: true }), true);
    appendCell(tr, input("js-mrp", fieldName(group, index, "mrp"), data.mrp || "", { readOnly: true }));
    appendCell(tr, input("js-selling text-end", fieldName(group, index, "selling_price"), data.selling_price || "", { type: "number" }));
    appendCell(tr, input("js-land text-end", fieldName(group, index, "land_cost"), data.land_cost || "", { type: "number", readOnly: true }), true);
    // appendCell(tr, input("js-qty text-end", fieldName(group, index, "qty"), data.qty || "", { type: "number" }));
    //chat gpt
    appendCell(tr, input("js-qty text-end", fieldName(group, index, "qty"), data.qty || "", {
  type: "number",
  step: "1",
  min: "1"
}));
    appendCell(tr, input("js-amount text-end", null, data.amount || "", { readOnly: true }));
    appendCell(tr, input("js-discount text-end", fieldName(group, index, "discount_amount"), data.discount_amount != null && data.discount_amount !== "" ? rupeeText(data.discount_amount) : "0", {
      type: "number",
      step: "1",
      min: "0"
    }));
    appendCell(tr, input("js-taxable text-end", null, data.taxable || "", { readOnly: true }), true);
    appendCell(tr, input("js-cgst text-end", null, data.cgst || "", { readOnly: true }), true);
    appendCell(tr, input("js-sgst text-end", null, data.sgst || "", { readOnly: true }), true);
    appendCell(tr, input("js-igst text-end", null, data.igst || "", { readOnly: true }), true);
    appendCell(tr, input("js-profit text-end", null, data.profit_amount || "", { readOnly: true }), true);
    appendCell(tr, input("js-profit-pct text-end", null, data.profit_percent || "", { readOnly: true }), true);
    appendCell(tr, input("js-item-id", fieldName(group, index, "item_id"), data.item_id || "", { readOnly: true }), true);
    var td = document.createElement("td");
    var button = document.createElement("button");
    button.type = "button";
    button.className = "btn btn-sm btn-outline-danger js-remove";
    button.textContent = "x";
    td.appendChild(button);
    tr.appendChild(td);
    body.appendChild(tr);
    renumber(body);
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

  function setText(row, selector, value) {
    var el = row.querySelector(selector);
    if (el) {
      el.value = value;
    }
  }

  function normState(state) {
    var value = String(state || "").trim().toLowerCase().replace(/\s+/g, " ");
    if (value === "tn" || value === "tamilnadu" || value === "tamil nadu") {
      return "tamil nadu";
    }
    return value;
  }

  function isLocal() {
    var customer = normState(document.getElementById("customer_state").value);
    if (customer === "") {
      return true;
    }
    return customer === normState(cfg.shopState);
  }

  function footwearSlab(pairInclusive) {
    var inclusive = money(pairInclusive);
    var taxableAt5 = money(inclusive / 1.05);
    if (taxableAt5 <= 2500) {
      return { rate: 5, name: "G5" };
    }
    return { rate: 18, name: "G18" };
  }

  function pairInclusive(lineNet, qty) {
    var qtyValue = money(qty);
    if (qtyValue <= 0) {
      return 0;
    }
    return money(money(lineNet) / qtyValue);
  }

  function splitTax(inclusive, rate, local) {
    var net = money(inclusive);
    var taxable = money(net / (1 + (rate / 100)));
    var gst = money(net - taxable);
    if (local) {
      var cgst = money(gst / 2);
      return { taxable: taxable, cgst: cgst, sgst: money(gst - cgst), igst: 0 };
    }
    return { taxable: taxable, cgst: 0, sgst: 0, igst: gst };
  }

  function lineDiscountAmount(row) {
    var raw = valueOf(row, ".js-discount");
    if (raw === "") {
      return 0;
    }
    return rupee(raw);
  }

  function sideLines(body) {
    var rows = body.querySelectorAll("tr");
    var lines = [];
    for (var i = 0; i < rows.length; i++) {
      var row = rows[i];
      var amount = 0;
      var selling = money(valueOf(row, ".js-selling"));
      var qty = money(valueOf(row, ".js-qty"));
      var discAmt = lineDiscountAmount(row);
      var gross = money(selling * qty);
      if (valueOf(row, ".js-item-id") !== "" && (!isWholeAmount(valueOf(row, ".js-discount")) || discAmt < 0 || (discAmt >= gross && (gross > 0 || discAmt > 0)))) {
        lineDiscountInvalid = true;
      }
      if (valueOf(row, ".js-selling") !== "" && valueOf(row, ".js-qty") !== "") {
        amount = money(gross - discAmt);
        setText(row, ".js-amount", moneyText(amount));
      } else {
        setText(row, ".js-amount", "");
      }
      lines.push({ row: row, amount: amount, active: valueOf(row, ".js-item-id") !== "" && qty > 0 });
    }
    return lines;
  }

  function finishSide(lines, percentRaw, othersRaw, roundGross, maxPercent) {
    var gross = 0;
    var last = -1;
    for (var i = 0; i < lines.length; i++) {
      if (!lines[i].active) {
        continue;
      }
      gross = money(gross + lines[i].amount);
      if (lines[i].amount > 0) {
        last = i;
      }
    }
    if (roundGross) {
      gross = rupee(gross);
    }
    var percent = money(percentRaw);
    if (percent < 0) {
      percent = 0;
    }
    if (maxPercent != null && percent > maxPercent) {
      percent = maxPercent;
    }
    var discount = rupee(gross * percent / 100);
    var discountCap = roundGross ? gross : Math.floor(gross);
    if (discount > discountCap) {
      discount = discountCap;
    }
    if (discount < 0) {
      discount = 0;
    }
    var shares = [];
    var assigned = 0;
    for (var j = 0; j < lines.length; j++) {
      shares[j] = 0;
    }
    if (gross > 0 && discount > 0 && last >= 0) {
      for (var k = 0; k < lines.length; k++) {
        if (!lines[k].active || lines[k].amount <= 0) {
          continue;
        }
        if (k === last) {
          shares[k] = money(discount - assigned);
        } else {
          shares[k] = money(lines[k].amount / gross * discount);
          assigned = money(assigned + shares[k]);
        }
      }
    }
    var local = isLocal();
    for (var n = 0; n < lines.length; n++) {
      var row = lines[n].row;
      if (!lines[n].active) {
        setText(row, ".js-share", "");
        setText(row, ".js-taxable", "");
        setText(row, ".js-cgst", "");
        setText(row, ".js-sgst", "");
        setText(row, ".js-igst", "");
        continue;
      }
      var net = money(lines[n].amount - shares[n]);
      var qty = money(valueOf(row, ".js-qty"));
      var land = money(valueOf(row, ".js-land"));
      var slab = footwearSlab(pairInclusive(net, valueOf(row, ".js-qty")));
      var tax = splitTax(net, slab.rate, local);
      var profit = money(net - money(land * qty));
      var unitNet = qty > 0 ? money(net / qty) : 0;
      var profitPct = unitNet > 0 ? money(((unitNet - land) / unitNet) * 100) : 0;
      row.querySelector(".js-tax").value = slab.name;
      setText(row, ".js-share", moneyText(shares[n]));
      setText(row, ".js-taxable", moneyText(tax.taxable));
      setText(row, ".js-cgst", moneyText(tax.cgst));
      setText(row, ".js-sgst", moneyText(tax.sgst));
      setText(row, ".js-igst", moneyText(tax.igst));
      setText(row, ".js-profit", moneyText(profit));
      setText(row, ".js-profit-pct", moneyText(profitPct));
    }
    var others = money(othersRaw);
    return {
      gross: gross,
      discount: discount,
      amount: rupee(gross - discount + others),
      count: lines.filter(function (line) { return line.active; }).length
    };
  }

  function sideGross(body) {
    var rows = body.querySelectorAll("tr");
    var gross = 0;
    for (var i = 0; i < rows.length; i++) {
      var row = rows[i];
      var selling = money(valueOf(row, ".js-selling"));
      var qty = money(valueOf(row, ".js-qty"));
      if (valueOf(row, ".js-item-id") === "" || qty <= 0 || valueOf(row, ".js-selling") === "" || valueOf(row, ".js-qty") === "") {
        continue;
      }
      var discAmt = lineDiscountAmount(row);
      var lineGross = money(selling * qty);
      gross = money(gross + money(lineGross - discAmt));
    }
    return gross;
  }

  function syncHeaderDiscount(gross, percentEl, amountEl, source, maxPercent) {
    var grossVal = money(gross);
    var percent = money(percentEl.value);
    var amount = rupee(amountEl.value);
    if (percent < 0) {
      percent = 0;
    }
    if (maxPercent != null && percent > maxPercent) {
      percent = maxPercent;
    }
    if (source === "amount") {
      if (amount < 0) {
        amount = 0;
      }
      if (grossVal <= 0) {
        if (maxPercent == null && amount > 0) {
          percent = 0;
        } else {
          percent = 0;
          amount = 0;
        }
      } else if (maxPercent != null && amount > grossVal) {
        amount = rupee(grossVal * percent / 100);
        source = "percent";
      } else if (amount > grossVal) {
        percent = money(amount / grossVal * 100);
      } else {
        percent = money(amount / grossVal * 100);
        if (maxPercent != null && percent > maxPercent) {
          percent = maxPercent;
        }
      }
    }
    if (document.activeElement !== percentEl) {
      percentEl.value = moneyText(percent);
    }
    return { percent: percentEl.value, source: source };
  }

  function writeHeaderAmount(amountEl, value) {
    if (document.activeElement !== amountEl) {
      amountEl.value = rupeeText(value);
    }
  }

  function setBillNote(kind, message) {
    var note = document.getElementById("billNote");
    var iconClass = "bi-exclamation-circle-fill";
    if (!note) {
      return;
    }
    if (kind === "muted") {
      iconClass = "bi-info-circle-fill";
    } else if (kind === "success") {
      iconClass = "bi-check-circle-fill";
    }
    note.className = "bill-note bill-note-" + kind;
    note.innerHTML = '<i class="bi ' + iconClass + '" aria-hidden="true"></i><span class="bill-note-text"></span>';
    note.querySelector(".bill-note-text").textContent = message;
  }

  function recalc() {
    lineDiscountInvalid = false;
    saleHeaderInvalid = false;
    var salePercentEl = document.getElementById("sale_discount_percent");
    var saleAmountEl = document.getElementById("sale_discount_amount");
    var returnPercentEl = document.getElementById("return_discount_percent");
    var returnAmountEl = document.getElementById("return_discount_amount");
    var saleSync = syncHeaderDiscount(sideGross(saleBody), salePercentEl, saleAmountEl, saleDiscSource, null);
    var returnSync = syncHeaderDiscount(rupee(sideGross(returnBody)), returnPercentEl, returnAmountEl, returnDiscSource, 100);
    saleDiscSource = saleSync.source;
    returnDiscSource = returnSync.source;
    var sale = finishSide(sideLines(saleBody), saleSync.percent, document.getElementById("sale_others").value, false, null);
    var returned = finishSide(sideLines(returnBody), returnSync.percent, document.getElementById("return_others").value, true, 100);
    var bill = rupee(sale.amount - returned.amount);
    var salePercentVal = money(salePercentEl.value);
    var saleDiscVal = saleDiscSource === "amount" ? rupee(saleAmountEl.value) : rupee(sale.discount);
    if (salePercentVal > 99 || !isWholeAmount(saleAmountEl.value) || (saleDiscVal > 0 && saleDiscVal >= bill)) {
      saleHeaderInvalid = true;
    }
    var saleQtyTotal = 0;
    var saleRows = saleBody.querySelectorAll("tr");
    for (var q = 0; q < saleRows.length; q++) {
      var saleQty = money(valueOf(saleRows[q], ".js-qty"));
      if (valueOf(saleRows[q], ".js-item-id") !== "" && saleQty > 0) {
        saleQtyTotal += saleQty;
      }
    }
    var returnQtyTotal = 0;
    var returnRows = returnBody.querySelectorAll("tr");
    for (var r = 0; r < returnRows.length; r++) {
      var returnQty = money(valueOf(returnRows[r], ".js-qty"));
      if (valueOf(returnRows[r], ".js-item-id") !== "" && returnQty > 0) {
        returnQtyTotal += returnQty;
      }
    }
    document.getElementById("saleGross").textContent = moneyText(sale.gross);
    document.getElementById("saleQtyTotal").textContent = String(Math.round(saleQtyTotal));
    writeHeaderAmount(saleAmountEl, sale.discount);
    document.getElementById("saleAmount").textContent = rupeeText(sale.amount);
    document.getElementById("returnQtyTotal").textContent = String(Math.round(returnQtyTotal));
    document.getElementById("returnGross").textContent = rupeeText(returned.gross);
    writeHeaderAmount(returnAmountEl, returned.discount);
    document.getElementById("returnAmount").textContent = rupeeText(returned.amount);
    document.getElementById("billQtyTotal").textContent = String(Math.round(saleQtyTotal - returnQtyTotal));
    document.getElementById("billAmount").textContent = rupeeText(bill);

    var cashInput = document.getElementById("pay_cash");
    var cardInput = document.getElementById("pay_card");
    var upiInput = document.getElementById("pay_upi");
    var cash = rupee(cashInput.value);
    var card = rupee(cardInput.value);
    if (!upiTouched) {
      var remainder = bill - cash - card;
      upiInput.value = remainder >= 0 ? rupeeText(remainder) : rupeeText(0);
    }
    var payInvalid = !isWholeAmount(cashInput.value) || !isWholeAmount(cardInput.value) || !isWholeAmount(upiInput.value);
    var paid = rupee(cash + card + rupee(upiInput.value));
    var readyPeople = document.getElementById("customer_id").value !== "" && document.getElementById("salesman_id").value !== "";
    var hasLine = sale.count + returned.count > 0;
    var matched = rupeeText(paid) === rupeeText(bill);
    if (lineDiscountInvalid) {
      setBillNote("danger", "Line discount amount must be a whole number less than the selling amount.");
    } else if (saleHeaderInvalid) {
      setBillNote("danger", "Sale discount % must be 99 or less, and Sale discount must be a whole number less than Bill amount.");
    } else if (payInvalid) {
      setBillNote("danger", "Cash, card, and UPI must be whole numbers of 0 or more.");
    } else if (!hasLine) {
      setBillNote("muted", "Add a sales or sales return line.");
    } else if (!readyPeople) {
      setBillNote("danger", "Choose a customer and a salesman.");
    } else if (matched) {
      setBillNote("success", "Cash, card, and UPI match the bill amount.");
    } else {
      setBillNote("danger", "Cash, card, and UPI must add up to the bill amount (" + rupeeText(bill) + ").");
    }
    document.getElementById("saveBill").disabled = !(matched && readyPeople && hasLine && !lineDiscountInvalid && !saleHeaderInvalid && !payInvalid);
    var holdBill = document.getElementById("holdBill");
    if (holdBill) {
      holdBill.disabled = !hasLine;
    }
  }

  function formHasLines() {
    var bodies = [saleBody, returnBody];
    for (var b = 0; b < bodies.length; b++) {
      var rows = bodies[b].querySelectorAll("tr");
      for (var i = 0; i < rows.length; i++) {
        if (valueOf(rows[i], ".js-item-id") !== "") {
          return true;
        }
      }
    }
    return false;
  }

  function holdPost(body) {
    return fetch(cfg.holdUrl, {
      method: "POST",
      headers: { "Content-Type": "application/x-www-form-urlencoded" },
      body: body.toString()
    }).then(function (response) {
      return response.json();
    }).catch(function () {
      return { ok: false, error: "Held bills could not be loaded" };
    });
  }

  function closeHoldModal() {
    var holdModal = document.getElementById("holdModal");
    if (holdModal) {
      holdModal.hidden = true;
    }
  }

  function openHoldModal() {
    var holdModal = document.getElementById("holdModal");
    var holdResults = document.getElementById("holdResults");
    if (!holdModal || !holdResults) {
      return;
    }
    holdResults.innerHTML = "<div class=\"text-muted\">Loading…</div>";
    holdModal.hidden = false;
    var body = new URLSearchParams();
    body.set("action", "list");
    holdPost(body).then(function (data) {
      holdResults.innerHTML = "";
      if (!data || !data.ok) {
        holdResults.textContent = data && data.error ? data.error : "Held bills could not be loaded";
        return;
      }
      var rows = data.rows || [];
      if (rows.length === 0) {
        holdResults.textContent = "No held bills";
        return;
      }
      rows.forEach(function (row) {
        var wrap = document.createElement("div");
        wrap.className = "d-flex gap-2 mb-2";
        var button = document.createElement("button");
        button.type = "button";
        button.className = "lookup-choice flex-grow-1";
        button.textContent = row.held_at + " / " + row.customer_name + " / " + row.salesman_name + " / Qty " + row.qty_total + " / " + row.bill_amount;
        button.addEventListener("click", function () {
          if (formHasLines() && !window.confirm("Replace the current bill with this held bill?")) {
            return;
          }
          window.location.href = cfg.entryUrl + "?hold=" + encodeURIComponent(row.id);
        });
        var remove = document.createElement("button");
        remove.type = "button";
        remove.className = "btn btn-sm btn-outline-danger";
        remove.textContent = "Delete";
        remove.addEventListener("click", function () {
          if (!window.confirm("Delete this held bill?")) {
            return;
          }
          var del = new URLSearchParams();
          del.set("action", "delete");
          del.set("id", String(row.id));
          holdPost(del).then(function (result) {
            if (!result || !result.ok) {
              window.alert(result && result.error ? result.error : "Held bill could not be deleted");
              return;
            }
            openHoldModal();
          });
        });
        wrap.appendChild(button);
        wrap.appendChild(remove);
        holdResults.appendChild(wrap);
      });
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
    if (lookupState.search) {
      body.set("search", lookupState.search);
    }
    if (lookupState.barcode) {
      body.set("barcode", lookupState.barcode);
    }
    if (lookupState.mode) {
      body.set("mode", lookupState.mode);
    }
    post(body).then(function (data) {
      lookupResults.innerHTML = "";
      if (!data || !data.ok) {
        lookupResults.textContent = data && data.error ? data.error : "Lookup failed";
        return;
      }
      var rows = data.rows || [];
      var filter = lookupFilter.value.trim().toLowerCase();
      if (lookupState.action === "items" && !lookupState.search && filter !== "") {
        rows = rows.filter(function (row) {
          return String(row.description || "").toLowerCase().indexOf(filter) >= 0;
        });
      }
      if (rows.length === 0) {
        lookupResults.textContent = "No matching records";
        return;
      }
      rows.forEach(function (row) {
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

  function fillItem(row, data) {
    row.querySelector(".js-barcode").value = data.barcode || "";
    row.querySelector(".js-description").value = data.description || "";
    row.querySelector(".js-hsn").value = data.hsn || "";
    row.querySelector(".js-tax").value = data.tax || "";
    row.querySelector(".js-mrp").value = data.mrp || "";
    row.querySelector(".js-selling").value = data.selling_price || "";
    row.querySelector(".js-land").value = data.land_cost || "";
    row.querySelector(".js-item-id").value = data.id || "";
    if (row.querySelector(".js-qty").value.trim() === "") {
      row.querySelector(".js-qty").value = "1";
    }
    if (row.querySelector(".js-discount").value.trim() === "") {
      row.querySelector(".js-discount").value = "0";
    }
    setPicture(row, data.picture);
    advanceAfterItem(row);
  }

  function isEmptyLine(row) {
    return valueOf(row, ".js-item-id") === "" && valueOf(row, ".js-barcode") === "";
  }

  function focusBarcode(row) {
    if (!row) {
      return;
    }
    var barcode = row.querySelector(".js-barcode");
    if (barcode) {
      barcode.focus();
    }
  }

  function advanceAfterItem(row) {
    var body = row.parentNode;
    var next = row.nextElementSibling;
    if (next) {
      focusBarcode(next);
      return;
    }
    var group = body === returnBody ? "returns" : "sales";
    addLine(body, group);
    recalc();
    focusBarcode(body.lastElementChild);
  }

  function itemChoiceLabel(row) {
    // return row.barcode + " / " + row.article + " / " + row.color + " / " + row.size + " / MRP " + row.mrp + " / " + row.selling_price + " / On hand " + row.qty_on_hand;
    // return row.barcode + " / " + row.article + " / " + row.color + " / " + row.size + " / " + row.selling_price + " / On hand " + row.qty_on_hand;
    return row.barcode + " / " + row.article + " / " + row.color + " / " + row.size + " / " + row.selling_price + " /  " + row.qty_on_hand;
  }

  function openItemSearch(inputEl, search) {
    var mode = inputEl.closest("tbody") === returnBody ? "return" : "sale";
    openLookup({
      action: "items",
      title: mode === "return" ? "Return items" : "Stock items",
      search: search,
      mode: mode,
      q: inputEl.value.trim(),
      label: itemChoiceLabel,
      onPick: function (row) {
        fillItem(rowOf(inputEl), row);
      }
    });
  }

  function lookupBarcode(inputEl) {
    var barcode = inputEl.value.trim();
    if (barcode === "") {
      return;
    }
    var mode = inputEl.closest("tbody") === returnBody ? "return" : "sale";
    var body = new URLSearchParams();
    body.set("action", "items");
    body.set("barcode", barcode);
    body.set("mode", mode);
    post(body).then(function (data) {
      if (data && data.ok && data.rows && data.rows.length > 0) {
        openLookup({
          action: "items",
          title: (mode === "return" ? "Return items for " : "Stock items for ") + barcode,
          barcode: barcode,
          mode: mode,
          q: "",
          label: function (row) {
            // return row.description + " / HSN " + row.hsn + " / " + row.tax + " / MRP " + row.mrp + " / " + row.selling_price + " / On hand " + row.qty_on_hand + " / ID " + row.id;
            // return row.article + " / " + row.color + " / " + row.size + " / " + row.selling_price + " / On hand " + row.qty_on_hand;
            return row.article + " / " + row.color + " / " + row.size + " / " + row.selling_price + " / " + row.qty_on_hand;
          },
          onPick: function (row) {
            fillItem(rowOf(inputEl), row);
          }
        });
      } else {
        window.alert(mode === "return" ? "Item was not found" : "No stock for this barcode");
      }
    });
  }

  function focusNext(inputEl) {
    var inputs = Array.prototype.slice.call(form.querySelectorAll("input:not([type=hidden]):not([readonly])"));
    var index = inputs.indexOf(inputEl);
    if (index >= 0 && inputs[index + 1]) {
      inputs[index + 1].focus();
    }
  }

  function openMaster(url) {
    window.open(url, "bismiMaster", "width=1000,height=720");
  }

  form.addEventListener("keydown", function (event) {
    var target = event.target;
    //chat gpt
// Prevent decimal point in Qty
if (
  target.classList.contains("js-qty") &&
  (event.key === "." || event.key === ",")
) {
  event.preventDefault();
  return;
}
    if (
      (target.id === "pay_cash" || target.id === "pay_card" || target.id === "pay_upi" || target.id === "sale_discount_amount" || target.id === "return_discount_amount" || target.classList.contains("js-discount")) &&
      (event.key === "." || event.key === "," || event.key === "-" || event.key === "e" || event.key === "E")
    ) {
      event.preventDefault();
      return;
    }
    if (event.key === "Enter" && target.tagName === "INPUT") {
      event.preventDefault();
      if (target.classList.contains("js-qty")) {
        var qtyBody = target.closest("tbody");
        var qtyGroup = qtyBody === returnBody ? "returns" : "sales";
        var lastRow = qtyBody.lastElementChild;
        if (!lastRow || !isEmptyLine(lastRow)) {
          addLine(qtyBody, qtyGroup);
        }
        recalc();
        focusBarcode(qtyBody.lastElementChild);
      } else if (target.classList.contains("js-barcode")) {
        if (target.value.trim() === "" && target.closest("tbody") === saleBody) {
          document.getElementById("sale_discount_percent").focus();
        } else {
          lookupBarcode(target);
        }
      } else if (target.id === "sale_others") {
        var saveBill = document.getElementById("saveBill");
        if (!saveBill.disabled) {
          saveBill.focus();
        }
      } else if (target.id === "sale_discount_amount") {
        
        document.getElementById("pay_cash").focus().select();
      } else if (target.id === "pay_upi") {
        var saveBill = document.getElementById("saveBill");
        if (!saveBill.disabled) {
          saveBill.focus();
        }
      } else {
        focusNext(target);
      }
    }
    if (event.key === "F2") {
      event.preventDefault();
      if (target.id === "customer_name") {
        openLookup({
          action: "customers",
          title: "Customers",
          q: target.value.trim(),
          label: function (row) {
            return row.name + (row.city ? " - " + row.city : "") + (row.state ? ", " + row.state : "");
          },
          onPick: function (row) {
            document.getElementById("customer_name").value = row.name;
            document.getElementById("customer_id").value = row.id;
            document.getElementById("customer_state").value = row.state || "";
          }
        });
      } else if (target.id === "salesman_name") {
        openLookup({
          action: "salesmen",
          title: "Salesmen",
          q: target.value.trim(),
          label: function (row) { return row.name + (row.contact ? " - " + row.contact : ""); },
          onPick: function (row) {
            document.getElementById("salesman_name").value = row.name;
            document.getElementById("salesman_id").value = row.id;
          }
        });
      } else if (target.classList.contains("js-barcode")) {
        openItemSearch(target, "barcode");
      }
    }
    if (event.key === "F3") {
      event.preventDefault();
      if (target.id === "customer_name") {
        openMaster(cfg.customerForm);
      } else if (target.id === "salesman_name") {
        openMaster(cfg.salesmanForm);
      } else if (target.classList.contains("js-barcode")) {
        openItemSearch(target, "article");
      }
    }
  });

  form.addEventListener("input", function (event) {
    var target = event.target;
    if (target.id === "customer_name") {
      document.getElementById("customer_id").value = "";
      document.getElementById("customer_state").value = "";
    }
    if (target.id === "salesman_name") {
      document.getElementById("salesman_id").value = "";
    }
    if (target.classList.contains("js-barcode")) {
      var row = rowOf(target);
      row.querySelector(".js-item-id").value = "";
      row.querySelector(".js-description").value = "";
      row.querySelector(".js-hsn").value = "";
      row.querySelector(".js-tax").value = "";
      row.querySelector(".js-mrp").value = "";
      row.querySelector(".js-land").value = "";
      setPicture(row, "");
    }
    if (target.id === "sale_discount_percent") {
      saleDiscSource = "percent";
    }
    if (target.id === "sale_discount_amount") {
      saleDiscSource = "amount";
    }
    if (target.id === "return_discount_percent") {
      returnDiscSource = "percent";
    }
    if (target.id === "return_discount_amount") {
      returnDiscSource = "amount";
    }
    if (target.id === "pay_upi") {
      upiTouched = true;
    }
    if (target.id === "pay_cash" || target.id === "pay_card") {
      upiTouched = false;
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
      setPicture(row, "");
    } else {
      row.remove();
    }
    renumber(body);
    recalc();
  });

  document.getElementById("addSaleRow").addEventListener("click", function () {
    addLine(saleBody, "sales");
    recalc();
  });
  document.getElementById("addReturnRow").addEventListener("click", function () {
    addLine(returnBody, "returns");
    recalc();
  });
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
    var holdModal = document.getElementById("holdModal");
    if (event.key === "Escape" && holdModal && !holdModal.hidden) {
      closeHoldModal();
    }
  });
  var retrieveHold = document.getElementById("retrieveHold");
  var holdClose = document.getElementById("holdClose");
  var holdModalEl = document.getElementById("holdModal");
  if (retrieveHold) {
    retrieveHold.addEventListener("click", openHoldModal);
  }
  if (holdClose) {
    holdClose.addEventListener("click", closeHoldModal);
  }
  if (holdModalEl) {
    holdModalEl.addEventListener("click", function (event) {
      if (event.target === holdModalEl) {
        closeHoldModal();
      }
    });
  }

  var startingSales = cfg.state.sales || [];
  var startingReturns = cfg.state.returns || [];
  if (startingSales.length === 0) {
    addLine(saleBody, "sales");
  } else {
    startingSales.forEach(function (line) { addLine(saleBody, "sales", line); });
  }
  if (startingReturns.length === 0) {
    addLine(returnBody, "returns");
  } else {
    startingReturns.forEach(function (line) { addLine(returnBody, "returns", line); });
  }
  recalc();

  if (!cfg.state.sales_id) {
    var firstBarcode = saleBody.querySelector(".js-barcode");
    if (firstBarcode) {
      firstBarcode.focus();
    }
  }

  if (cfg.printId) {
    window.location.href = cfg.printUrl + "?id=" + encodeURIComponent(cfg.printId) + "&back=entry";
  }
})();
