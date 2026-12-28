<?php
ob_start();
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/payment_lib.php");
include(DIR_URL . "includes/report_lib.php");
purchase_require_login();

$schemaError = payment_ensure_schema($con);
$error = $schemaError;

$bounds = payment_fy_bounds();
$partyType = isset($_GET["party_type"]) && $_GET["party_type"] === "expense" ? "expense" : "supplier";
$partyId = isset($_GET["party_id"]) ? (int) $_GET["party_id"] : 0;
$partyName = isset($_GET["party_name"]) ? trim($_GET["party_name"]) : "";
$from = payment_valid_date(isset($_GET["from"]) ? $_GET["from"] : "");
$to = payment_valid_date(isset($_GET["to"]) ? $_GET["to"] : "");
if ($from === "") {
    $from = $bounds[0];
}
if ($to === "") {
    $to = $bounds[1];
}

if ($partyId <= 0 && $partyName !== "") {
    $partyId = $partyType === "expense" ? payment_find_named($con, "expense_master", $partyName) : payment_find_supplier($con, $partyName);
}

$ledger = null;
if ($partyId > 0) {
    $ledger = $partyType === "expense"
        ? payment_expense_ledger($con, $partyId, $from, $to)
        : payment_supplier_ledger($con, $partyId, $from, $to);
    if (!$ledger) {
        $error = $partyType === "expense" ? "Expense was not found" : "Supplier was not found";
        $partyId = 0;
    } else {
        $partyName = $ledger["name"];
    }
}

if (isset($_GET["download"]) && $ledger) {
    $title = ($partyType === "expense" ? "Expense Ledger - " : "Supplier Ledger - ") . $ledger["name"];
    report_xls(
        ($partyType === "expense" ? "ExpenseLedger_" : "SupplierLedger_") . preg_replace("/[^A-Za-z0-9_-]/", "_", $ledger["name"]) . ".xls",
        array("Ledger" => payment_ledger_sheet($title, $ledger))
    );
}

$query = http_build_query(array(
    "party_type" => $partyType,
    "party_id" => $partyId,
    "party_name" => $partyName,
    "from" => $from,
    "to" => $to,
    "download" => "1",
));

include(DIR_URL . "includes/header.php");
include(DIR_URL . "includes/navbar.php");
include(DIR_URL . "includes/sidebar.php");
?>

<main id="main" class="main">
  <div class="pagetitle">
    <h1>Payment Ledger</h1>
    <nav>
      <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>dashboard.php">Home</a></li>
        <li class="breadcrumb-item active">Ledger</li>
      </ol>
    </nav>
  </div>

  <section class="section">
    <?php if ($error !== "") { ?>
      <div class="alert alert-danger bg-danger text-light border-0" role="alert"><?php echo payment_h($error); ?></div>
    <?php } ?>

    <div class="card">
      <div class="card-body">
        <h5 class="card-title">Ledger</h5>
        <form class="row g-2" method="get" action="payment-ledger.php" id="ledgerForm" autocomplete="off">
          <input type="hidden" name="party_id" id="party_id" value="<?php echo (int) $partyId; ?>">
          <div class="col-md-3">
            <label class="form-label d-block">Party Type</label>
            <div class="form-check form-check-inline mt-2">
              <input class="form-check-input" type="radio" name="party_type" id="party_type_supplier" value="supplier" <?php echo $partyType !== "expense" ? "checked" : ""; ?>>
              <label class="form-check-label" for="party_type_supplier">Supplier</label>
            </div>
            <div class="form-check form-check-inline mt-2">
              <input class="form-check-input" type="radio" name="party_type" id="party_type_expense" value="expense" <?php echo $partyType === "expense" ? "checked" : ""; ?>>
              <label class="form-check-label" for="party_type_expense">Expense</label>
            </div>
          </div>
          <div class="col-md-3">
            <label class="form-label" for="party_name">Party / Ledger Name</label>
            <input type="text" class="form-control" name="party_name" id="party_name" value="<?php echo payment_h($partyName); ?>" placeholder="Type and press F2">
            <div class="form-text">F2 - Find party | F3 - Open master</div>
          </div>
          <div class="col-md-2">
            <label class="form-label" for="from">From</label>
            <input type="date" class="form-control" id="from" name="from" value="<?php echo payment_h($from); ?>">
          </div>
          <div class="col-md-2">
            <label class="form-label" for="to">To</label>
            <input type="date" class="form-control" id="to" name="to" value="<?php echo payment_h($to); ?>">
          </div>
          <div class="col-md-2 d-flex align-items-end gap-2">
            <button class="btn btn-primary" type="submit">Show</button>
            <?php if ($ledger) { ?>
              <a class="btn btn-outline-primary" href="payment-ledger.php?<?php echo payment_h($query); ?>">Excel</a>
            <?php } ?>
          </div>
        </form>
      </div>
    </div>

    <?php if ($ledger) { ?>
      <div class="card">
        <div class="card-body">
          <h5 class="card-title"><?php echo payment_h(($partyType === "expense" ? "Expense Ledger - " : "Supplier Ledger - ") . $ledger["name"]); ?></h5>
          <div class="table-responsive">
            <table class="table table-sm table-bordered">
              <thead>
                <tr>
                  <th>Date</th>
                  <th>Particulars</th>
                  <th>Vch Type</th>
                  <th class="text-end">Debit</th>
                  <th class="text-end">Credit</th>
                </tr>
              </thead>
              <tbody>
                <?php
                  $render = function ($line) {
                      if (!$line) {
                          return;
                      }
                      $label = trim($line["marker"] . " " . $line["particulars"]);
                      echo "<tr>";
                      echo "<td>" . payment_h($line["date"] !== "" ? payment_show_date($line["date"]) : "") . "</td>";
                      echo "<td>";
                      if ($line["href"] !== "") {
                          echo "<a href=\"" . payment_h($line["href"]) . "\">" . payment_h($label) . "</a>";
                      } else {
                          echo payment_h($label);
                      }
                      echo "</td>";
                      echo "<td>" . payment_h($line["vch_type"]) . "</td>";
                      echo "<td class=\"text-end\">" . payment_h($line["debit"]) . "</td>";
                      echo "<td class=\"text-end\">" . payment_h($line["credit"]) . "</td>";
                      echo "</tr>";
                  };
                  $render($ledger["opening"]);
                  foreach ($ledger["lines"] as $line) {
                      $render($line);
                  }
                ?>
                <tr class="fw-bold">
                  <td></td>
                  <td></td>
                  <td></td>
                  <td class="text-end"><?php echo payment_h($ledger["debit"]); ?></td>
                  <td class="text-end"><?php echo payment_h($ledger["credit"]); ?></td>
                </tr>
                <?php $render($ledger["closing"]); ?>
                <tr class="fw-bold">
                  <td></td>
                  <td></td>
                  <td></td>
                  <td class="text-end"><?php echo payment_h($ledger["debit"]); ?></td>
                  <td class="text-end"><?php echo payment_h($ledger["credit"]); ?></td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    <?php } ?>
  </section>
</main>

<div id="lookupModal" class="lookup-modal" hidden>
  <div class="lookup-panel">
    <div class="d-flex justify-content-between align-items-center mb-2">
      <h5 id="lookupTitle" class="mb-0">Lookup</h5>
      <button type="button" class="btn-close" id="lookupClose" aria-label="Close"></button>
    </div>
    <input type="text" id="lookupFilter" class="form-control mb-2" placeholder="Type to filter">
    <div id="lookupResults" class="lookup-results"></div>
  </div>
</div>

<script>
(function () {
  var lookupUrl = <?php echo json_encode(BASE_URL . "pages/payments/lookup.php"); ?>;
  var supplierForm = <?php echo json_encode(BASE_URL . "pages/masters/supplier-master.php?popup=1"); ?>;
  var expenseForm = <?php echo json_encode(BASE_URL . "pages/masters/expense-master.php?popup=1"); ?>;
  var form = document.getElementById("ledgerForm");
  var modal = document.getElementById("lookupModal");
  var lookupTitle = document.getElementById("lookupTitle");
  var lookupFilter = document.getElementById("lookupFilter");
  var lookupResults = document.getElementById("lookupResults");
  var lookupTimer = null;
  var lookupState = null;

  function partyType() {
    var checked = form.querySelector("input[name='party_type']:checked");
    return checked && checked.value === "expense" ? "expense" : "supplier";
  }

  function post(body) {
    return fetch(lookupUrl, {
      method: "POST",
      headers: { "Content-Type": "application/x-www-form-urlencoded" },
      body: body.toString()
    }).then(function (response) { return response.json(); }).catch(function () {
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

  form.addEventListener("keydown", function (event) {
    var target = event.target;
    if (event.key === "F2" && target.id === "party_name") {
      event.preventDefault();
      var expense = partyType() === "expense";
      openLookup({
        action: expense ? "expenses" : "suppliers",
        title: expense ? "Expenses" : "Suppliers",
        q: target.value.trim(),
        label: function (row) { return expense ? row.name : row.name + (row.city ? " - " + row.city : ""); },
        onPick: function (row) {
          document.getElementById("party_name").value = row.name;
          document.getElementById("party_id").value = row.id;
        }
      });
    }
    if (event.key === "F3" && target.id === "party_name") {
      event.preventDefault();
      window.open(partyType() === "expense" ? expenseForm : supplierForm, "bismiMaster", "width=1000,height=720");
    }
  });

  form.addEventListener("input", function (event) {
    if (event.target.id === "party_name") {
      document.getElementById("party_id").value = "";
    }
  });

  form.querySelectorAll("input[name='party_type']").forEach(function (radio) {
    radio.addEventListener("change", function () {
      document.getElementById("party_id").value = "";
      document.getElementById("party_name").value = "";
    });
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
})();
</script>

<?php include(DIR_URL . "includes/footer.php"); ob_end_flush(); ?>
