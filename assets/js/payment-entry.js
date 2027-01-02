(function () {
  var cfg = window.PAYMENT_ENTRY;
  if (!cfg) {
    return;
  }

  var form = document.getElementById("paymentForm");
  var grid = document.getElementById("paymentGrid");
  var tbody = grid.querySelector("tbody");
  var modal = document.getElementById("lookupModal");
  var lookupTitle = document.getElementById("lookupTitle");
  var lookupFilter = document.getElementById("lookupFilter");
  var lookupResults = document.getElementById("lookupResults");
  var lookupTimer = null;
  var lookupState = null;
  var suggestTimer = null;
  var activeRow = null;

  function money(value) {
    var number = parseFloat(value);
    if (isNaN(number)) {
      return 0;
    }
    return Math.round(number * 100) / 100;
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

  function renumber() {
    Array.prototype.forEach.call(tbody.querySelectorAll("tr.pay-line"), function (row, index) {
      row.querySelector(".sno").textContent = String(index + 1);
    });
  }

  function refreshTotal() {
    var total = 0;
    Array.prototype.forEach.call(tbody.querySelectorAll(".line-amount"), function (input) {
      total += money(input.value);
    });
    document.getElementById("gridTotal").textContent = total.toFixed(2);
  }

  function collectLines() {
    var lines = [];
    Array.prototype.forEach.call(tbody.querySelectorAll("tr.pay-line"), function (row) {
      lines.push({
        party_type: row.querySelector(".party-type").value,
        party_id: row.querySelector(".party-id").value,
        party_name: row.querySelector(".party-name").value.trim(),
        amount: row.querySelector(".line-amount").value.trim(),
        particulars: row.querySelector(".line-particulars").value.trim()
      });
    });
    return lines;
  }

  function blankRow() {
    var row = document.createElement("tr");
    row.className = "pay-line";
    row.innerHTML = '<td class="sno text-center"></td>' +
      '<td class="paid-to-cell">' +
      '<input type="hidden" class="party-type" value="">' +
      '<input type="hidden" class="party-id" value="">' +
      '<input type="text" class="form-control party-name" value="" placeholder="Type supplier or expense">' +
      '<div class="paid-to-suggest" hidden></div>' +
      '</td>' +
      '<td><input type="number" class="form-control line-amount" min="0" step="0.01" value=""></td>' +
      '<td><input type="text" class="form-control line-particulars" maxlength="255" value=""></td>';
    return row;
  }

  function hideSuggest(row) {
    var box = row ? row.querySelector(".paid-to-suggest") : null;
    if (box) {
      box.hidden = true;
      box.innerHTML = "";
    }
  }

  function hideAllSuggest() {
    Array.prototype.forEach.call(tbody.querySelectorAll(".paid-to-suggest"), function (box) {
      box.hidden = true;
      box.innerHTML = "";
    });
  }

  function pickPaidTo(row, item) {
    row.querySelector(".party-name").value = item.name;
    row.querySelector(".party-id").value = item.id;
    row.querySelector(".party-type").value = item.party_type;
    hideSuggest(row);
    row.querySelector(".line-amount").focus();
  }

  function renderSuggest(row, rows) {
    var box = row.querySelector(".paid-to-suggest");
    box.innerHTML = "";
    if (!rows || rows.length === 0) {
      box.hidden = true;
      return;
    }
    rows.forEach(function (item, index) {
      var button = document.createElement("button");
      button.type = "button";
      button.textContent = item.label || item.name;
      if (index === 0) {
        button.className = "active";
      }
      button.addEventListener("mousedown", function (event) {
        event.preventDefault();
        pickPaidTo(row, item);
      });
      button.addEventListener("click", function (event) {
        event.preventDefault();
        pickPaidTo(row, item);
      });
      box.appendChild(button);
    });
    box.hidden = false;
  }

  function searchPaidTo(row) {
    var q = row.querySelector(".party-name").value.trim();
    var body = new URLSearchParams();
    body.set("action", "paid_to");
    body.set("q", q);
    post(body).then(function (data) {
      if (document.activeElement !== row.querySelector(".party-name")) {
        return;
      }
      renderSuggest(row, data && data.ok ? data.rows : []);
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

  function refreshBalance() {
    var body = new URLSearchParams();
    body.set("action", "mode_balance");
    body.set("pay_mode", document.getElementById("pay_mode").value);
    body.set("on_date", document.getElementById("pay_date").value || "");
    body.set("exclude_payment_id", document.getElementById("payment_id").value || "0");
    post(body).then(function (data) {
      if (data && data.ok) {
        document.getElementById("balance").value = data.balance;
      }
    });
  }

  function refreshVoucherNo() {
    if ((document.getElementById("payment_id").value || "0") !== "0") {
      return;
    }
    var body = new URLSearchParams();
    body.set("action", "next_no");
    body.set("on_date", document.getElementById("pay_date").value || "");
    post(body).then(function (data) {
      if (data && data.ok) {
        document.getElementById("voucher_no").value = data.voucher_no;
      }
    });
  }

  tbody.addEventListener("input", function (event) {
    var target = event.target;
    var row = target.closest("tr.pay-line");
    if (!row) {
      return;
    }
    if (target.classList.contains("party-name")) {
      row.querySelector(".party-id").value = "";
      row.querySelector(".party-type").value = "";
      clearTimeout(suggestTimer);
      suggestTimer = setTimeout(function () {
        searchPaidTo(row);
      }, 150);
    }
    if (target.classList.contains("line-amount")) {
      refreshTotal();
    }
  });

  tbody.addEventListener("focusin", function (event) {
    if (event.target.classList.contains("party-name")) {
      activeRow = event.target.closest("tr.pay-line");
      searchPaidTo(activeRow);
    }
  });

  tbody.addEventListener("focusout", function (event) {
    var row = event.target.closest("tr.pay-line");
    if (row && event.target.classList.contains("party-name")) {
      setTimeout(function () {
        hideSuggest(row);
      }, 150);
    }
  });

  form.addEventListener("keydown", function (event) {
    var target = event.target;
    var row = target.closest("tr.pay-line");
    if (event.key === "Enter" && target.tagName === "INPUT") {
      event.preventDefault();
      if (row && target.classList.contains("party-name")) {
        var first = row.querySelector(".paid-to-suggest button");
        if (first && !row.querySelector(".paid-to-suggest").hidden) {
          first.dispatchEvent(new Event("mousedown"));
          return;
        }
      }
      var inputs = Array.prototype.slice.call(form.querySelectorAll("input:not([type=hidden]):not([readonly]), select"));
      var index = inputs.indexOf(target);
      if (index >= 0 && inputs[index + 1]) {
        inputs[index + 1].focus();
      }
    }
    if (event.key === "F2" && target.classList.contains("party-name") && row) {
      event.preventDefault();
      hideSuggest(row);
      openLookup({
        action: "paid_to",
        title: "Paid To",
        q: target.value.trim(),
        label: function (item) { return item.label || item.name; },
        onPick: function (item) { pickPaidTo(row, item); }
      });
    }
    if (event.key === "F3" && target.classList.contains("party-name") && row) {
      event.preventDefault();
      var type = row.querySelector(".party-type").value;
      window.open(type === "supplier" ? cfg.supplierForm : cfg.expenseForm, "bismiMaster", "width=1000,height=720");
    }
  });

  document.getElementById("addLine").addEventListener("click", function () {
    tbody.appendChild(blankRow());
    renumber();
    tbody.lastElementChild.querySelector(".party-name").focus();
  });

  document.getElementById("pay_mode").addEventListener("change", refreshBalance);
  document.getElementById("pay_date").addEventListener("change", function () {
    refreshBalance();
    refreshVoucherNo();
  });

  form.addEventListener("submit", function () {
    document.getElementById("lines_json").value = JSON.stringify(collectLines());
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
    if (event.key === "Escape") {
      hideAllSuggest();
      if (!modal.hidden) {
        closeLookup();
      }
    }
  });

  refreshTotal();
  refreshBalance();
})();
