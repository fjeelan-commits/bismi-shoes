(function () {
  var modal = document.getElementById("lookupModal");
  if (!modal || !window.REPORT_LOOKUP) {
    return;
  }
  var title = document.getElementById("lookupTitle");
  var filter = document.getElementById("lookupFilter");
  var results = document.getElementById("lookupResults");
  var activeInput = null;
  var rows = [];

  function closeLookup() {
    modal.hidden = true;
    activeInput = null;
  }

  function paint() {
    var needle = filter.value.trim().toLowerCase();
    results.innerHTML = "";
    var shown = 0;
    rows.forEach(function (row) {
      var text = (row.name + " " + (row.detail || "")).toLowerCase();
      if (needle && text.indexOf(needle) === -1) {
        return;
      }
      shown++;
      var button = document.createElement("button");
      button.type = "button";
      button.className = "lookup-choice";
      button.textContent = row.detail ? row.name + " — " + row.detail : row.name;
      button.addEventListener("click", function () {
        choose(row);
      });
      results.appendChild(button);
    });
    if (shown === 0) {
      var empty = document.createElement("div");
      empty.className = "text-muted";
      empty.textContent = "No matches";
      results.appendChild(empty);
    }
  }

  function choose(row) {
    if (!activeInput) {
      return;
    }
    activeInput.value = row.name;
    var idName = activeInput.getAttribute("data-id-target");
    if (idName) {
      var hidden = document.getElementById(idName);
      if (hidden) {
        hidden.value = String(row.id);
      }
    }
    closeLookup();
    activeInput.focus();
  }

  function openLookup(input) {
    activeInput = input;
    title.textContent = input.getAttribute("data-lookup-label") || "Lookup";
    filter.value = input.value || "";
    results.innerHTML = "<div class=\"text-muted\">Loading…</div>";
    modal.hidden = false;
    filter.focus();
    var body = new URLSearchParams();
    body.set("type", input.getAttribute("data-lookup"));
    body.set("q", input.value || "");
    fetch(window.REPORT_LOOKUP, {
      method: "POST",
      headers: { "Content-Type": "application/x-www-form-urlencoded" },
      body: body.toString()
    }).then(function (response) {
      return response.json();
    }).then(function (data) {
      rows = data && data.ok ? data.rows : [];
      paint();
    }).catch(function () {
      results.innerHTML = "<div class=\"text-danger\">Could not load the list</div>";
    });
  }

  document.addEventListener("keydown", function (event) {
    if (event.key !== "F2") {
      return;
    }
    var input = document.activeElement;
    if (!input || !input.getAttribute || !input.getAttribute("data-lookup")) {
      return;
    }
    event.preventDefault();
    openLookup(input);
  });

  document.querySelectorAll("[data-id-target]").forEach(function (input) {
    input.addEventListener("input", function () {
      var hidden = document.getElementById(input.getAttribute("data-id-target"));
      if (hidden) {
        hidden.value = "0";
      }
    });
  });

  filter.addEventListener("input", paint);
  document.getElementById("lookupClose").addEventListener("click", closeLookup);
  modal.addEventListener("click", function (event) {
    if (event.target === modal) {
      closeLookup();
    }
  });
  document.addEventListener("keydown", function (event) {
    if (event.key === "Escape" && !modal.hidden) {
      closeLookup();
    }
  });
})();
