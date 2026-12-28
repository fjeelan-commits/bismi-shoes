(function () {
  var cfg = window.PAYMENT_ENTRY;
  if (!cfg) {
    return;
  }

  var form = document.getElementById("paymentForm");
  var modal = document.getElementById("lookupModal");
  var lookupTitle = document.getElementById("lookupTitle");
  var lookupFilter = document.getElementById("lookupFilter");
  var lookupResults = document.getElementById("lookupResults");
  var lookupTimer = null;
  var lookupState = null;
  var books = cfg.books || { cash: "0.00", bank: "0.00" };

  function partyType() {
    var checked = form.querySelector("input[name='party_type']:checked");
    return checked && checked.value === "expense" ? "expense" : "supplier";
  }

  function payThrough() {
    var checked = form.querySelector("input[name='pay_through']:checked");
    return checked && checked.value === "cash" ? "cash" : "bank";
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

  function refreshAvailable() {
    document.getElementById("available").value = payThrough() === "cash" ? books.cash : books.bank;
  }

  function refreshBalance() {
    var partyId = document.getElementById("party_id").value;
    if (!partyId) {
      document.getElementById("balance").value = "";
      return;
    }
    var body = new URLSearchParams();
    body.set("action", "balance");
    body.set("party_type", partyType());
    body.set("party_id", partyId);
    body.set("exclude_id", document.getElementById("payment_id").value || "0");
    body.set("on_date", document.getElementById("pay_date").value || "");
    post(body).then(function (data) {
      if (data && data.ok) {
        document.getElementById("balance").value = data.balance;
      }
    });
  }

  function clearParty() {
    document.getElementById("party_id").value = "";
    document.getElementById("party_name").value = "";
    document.getElementById("balance").value = "";
  }

  function pickParty(row) {
    document.getElementById("party_name").value = row.name;
    document.getElementById("party_id").value = row.id;
    refreshBalance();
    document.getElementById("amount").focus();
  }

  form.addEventListener("keydown", function (event) {
    var target = event.target;
    if (event.key === "Enter" && target.tagName === "INPUT") {
      event.preventDefault();
      var inputs = Array.prototype.slice.call(form.querySelectorAll("input:not([type=hidden]):not([readonly]):not([type=radio])"));
      var index = inputs.indexOf(target);
      if (index >= 0 && inputs[index + 1]) {
        inputs[index + 1].focus();
      }
    }
    if (event.key === "F2" && target.id === "party_name") {
      event.preventDefault();
      var expense = partyType() === "expense";
      openLookup({
        action: expense ? "expenses" : "suppliers",
        title: expense ? "Expenses" : "Suppliers",
        q: target.value.trim(),
        label: function (row) {
          return expense ? row.name : row.name + (row.city ? " - " + row.city : "");
        },
        onPick: pickParty
      });
    }
    if (event.key === "F3" && target.id === "party_name") {
      event.preventDefault();
      openMaster(partyType() === "expense" ? cfg.expenseForm : cfg.supplierForm);
    }
  });

  form.addEventListener("input", function (event) {
    if (event.target.id === "party_name") {
      document.getElementById("party_id").value = "";
      document.getElementById("balance").value = "";
    }
  });

  form.querySelectorAll("input[name='party_type']").forEach(function (radio) {
    radio.addEventListener("change", function () {
      clearParty();
      document.getElementById("party_name").focus();
    });
  });

  form.querySelectorAll("input[name='pay_through']").forEach(function (radio) {
    radio.addEventListener("change", refreshAvailable);
  });

  document.getElementById("pay_date").addEventListener("change", refreshBalance);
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
  if (document.getElementById("party_id").value) {
    refreshBalance();
  }
})();
