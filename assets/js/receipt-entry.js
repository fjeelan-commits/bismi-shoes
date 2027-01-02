(function () {
  var cfg = window.RECEIPT_ENTRY;
  if (!cfg) {
    return;
  }

  var form = document.getElementById("receiptForm");
  var modal = document.getElementById("lookupModal");
  var lookupTitle = document.getElementById("lookupTitle");
  var lookupFilter = document.getElementById("lookupFilter");
  var lookupResults = document.getElementById("lookupResults");
  var lookupTimer = null;
  var lookupState = null;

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

  function refreshAvailable() {
    var body = new URLSearchParams();
    body.set("action", "mode_balance");
    body.set("receive_mode", document.getElementById("receive_mode").value);
    body.set("on_date", document.getElementById("receipt_date").value || "");
    body.set("exclude_receipt_id", document.getElementById("receipt_id").value || "0");
    post(body).then(function (data) {
      if (data && data.ok) {
        document.getElementById("available").value = data.balance;
      }
    });
  }

  function refreshBalance() {
    var ledgerId = document.getElementById("ledger_id").value;
    if (!ledgerId) {
      document.getElementById("balance").value = "";
      return;
    }
    var body = new URLSearchParams();
    body.set("action", "balance");
    body.set("ledger_id", ledgerId);
    body.set("exclude_id", document.getElementById("receipt_id").value || "0");
    body.set("on_date", document.getElementById("receipt_date").value || "");
    post(body).then(function (data) {
      if (data && data.ok) {
        document.getElementById("balance").value = data.balance;
      }
    });
  }

  function pickLedger(row) {
    document.getElementById("ledger_name").value = row.name;
    document.getElementById("ledger_id").value = row.id;
    refreshBalance();
    document.getElementById("amount").focus();
  }

  form.addEventListener("keydown", function (event) {
    var target = event.target;
    if (event.key === "Enter" && (target.tagName === "INPUT" || target.tagName === "SELECT")) {
      event.preventDefault();
      var inputs = Array.prototype.slice.call(form.querySelectorAll("input:not([type=hidden]):not([readonly]), select"));
      var index = inputs.indexOf(target);
      if (index >= 0 && inputs[index + 1]) {
        inputs[index + 1].focus();
      }
    }
    if (event.key === "F2" && target.id === "ledger_name") {
      event.preventDefault();
      openLookup({
        action: "ledgers",
        title: "Receipt ledgers",
        q: target.value.trim(),
        label: function (row) { return row.name; },
        onPick: pickLedger
      });
    }
    if (event.key === "F3" && target.id === "ledger_name") {
      event.preventDefault();
      window.open(cfg.receiptForm, "bismiMaster", "width=1000,height=720");
    }
  });

  form.addEventListener("input", function (event) {
    if (event.target.id === "ledger_name") {
      document.getElementById("ledger_id").value = "";
      document.getElementById("balance").value = "";
    }
  });

  document.getElementById("receive_mode").addEventListener("change", refreshAvailable);
  document.getElementById("receipt_date").addEventListener("change", function () {
    refreshBalance();
    refreshAvailable();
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
  });

  refreshAvailable();
  if (document.getElementById("ledger_id").value) {
    refreshBalance();
  }
})();
