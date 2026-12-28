<?php
ob_start();
include("../../config/config.php");
include(DIR_URL."database/dbConnection.php");
include(DIR_URL."includes/notification.php");
include(DIR_URL."includes/payment_lib.php");
if (!isset($_SESSION['user_name'])) {
    header("Location: ".BASE_URL);
    exit;
}

$schemaError = payment_ensure_schema($con);
$popup = (isset($_REQUEST["popup"]) && $_REQUEST["popup"] === "1");

$fields = [
    "supplier_name",
    "address1",
    "address2",
    "address3",
    "city",
    "state",
    "pincode",
    "contact",
    "email",
    "gst",
    "bank_name",
    "bank_account",
    "bank_ifsc",
    "opening_balance"
];

$form = array_fill_keys($fields, "");
$form["opening_balance"] = "0.00";
$editId = 0;
$nameError = "";
if ($nameError === "" && isset($_SESSION['nameError']) && $_SESSION['nameError'] !== "") {
    $nameError = $_SESSION['nameError'];
}

function supplier_redirect($popup, $extra) {
    $params = $extra;
    if ($popup) {
        $params["popup"] = "1";
    }
    $query = http_build_query($params);
    header("Location: ".BASE_URL."pages/masters/supplier-master.php".($query !== "" ? "?".$query : ""));
    exit;
}

if (isset($_GET['delete'])) {
    $deleteId = (int) $_GET['delete'];
    if ($deleteId > 0) {
        $stmt = $con->prepare("DELETE FROM supplier_master WHERE supp_id = ?");
        $stmt->bind_param("i", $deleteId);
        if (!$stmt->execute()) {
            $_SESSION['nameError'] = $con->errno === 1451 ? "Supplier is used on a purchase or payment and cannot be deleted" : "Could not delete supplier";
        } else {
            $_SESSION['success_notification'] = "Supplier deleted";
        }
    }
    supplier_redirect($popup, array());
}

if (isset($_POST['save'])) {
    foreach ($fields as $field) {
        $form[$field] = isset($_POST[$field]) ? trim($_POST[$field]) : "";
    }
    $editId = isset($_POST['supp_id']) ? (int) $_POST['supp_id'] : 0;
    $opening = purchase_money($form["opening_balance"] === "" ? "0" : $form["opening_balance"]);
    if ($opening === null) {
        $_SESSION['nameError'] = "Opening balance must be a number";
        $nameError = $_SESSION['nameError'];
        $form["opening_balance"] = "0.00";
    } else {
        $form["opening_balance"] = $opening;
    }

    if ($nameError === "" && $form['supplier_name'] === "") {
        $_SESSION['nameError'] = "Supplier name is required";
        $nameError = $_SESSION['nameError'];
    } elseif ($nameError === "") {
        $stmt = $con->prepare("SELECT supp_id FROM supplier_master WHERE supplier_name = ? AND supp_id <> ? LIMIT 1");
        $stmt->bind_param("si", $form['supplier_name'], $editId);
        $stmt->execute();
        $existing = $stmt->get_result();
        if ($existing->num_rows > 0) {
            $_SESSION['nameError'] = "Supplier already exists";
            $nameError = $_SESSION['nameError'];
        }
    }

    if ($nameError === "") {
        if ($editId > 0) {
            $stmt = $con->prepare("UPDATE supplier_master SET supplier_name = ?, address1 = ?, address2 = ?, address3 = ?, city = ?, state = ?, pincode = ?, contact = ?, email = ?, gst = ?, bank_name = ?, bank_account = ?, bank_ifsc = ?, opening_balance = ? WHERE supp_id = ?");
            $stmt->bind_param(
                "ssssssssssssssi",
                $form['supplier_name'],
                $form['address1'],
                $form['address2'],
                $form['address3'],
                $form['city'],
                $form['state'],
                $form['pincode'],
                $form['contact'],
                $form['email'],
                $form['gst'],
                $form['bank_name'],
                $form['bank_account'],
                $form['bank_ifsc'],
                $form['opening_balance'],
                $editId
            );
            if (!$stmt->execute()) {
                $nameError = $con->errno === 1062 ? "Supplier Already Exists" : "Could Not Save supplier";
            } else {
                $_SESSION['success_notification'] = "Supplier Updated";
                supplier_redirect($popup, array("saved" => "1"));
            }
        } else {
            $stmt = $con->prepare("INSERT INTO supplier_master (supplier_name, address1, address2, address3, city, state, pincode, contact, email, gst, bank_name, bank_account, bank_ifsc, opening_balance) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param(
                "ssssssssssssss",
                $form['supplier_name'],
                $form['address1'],
                $form['address2'],
                $form['address3'],
                $form['city'],
                $form['state'],
                $form['pincode'],
                $form['contact'],
                $form['email'],
                $form['gst'],
                $form['bank_name'],
                $form['bank_account'],
                $form['bank_ifsc'],
                $form['opening_balance']
            );
            if (!$stmt->execute()) {
                $nameError = $con->errno === 1062 ? "Supplier Already Exists" : "Could Not Save supplier";
            } else {
                $_SESSION['success_notification'] = "Supplier Saved";
                supplier_redirect($popup, array("saved" => "1"));
            }
        }
    }
} elseif (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    if ($editId > 0) {
        $stmt = $con->prepare("SELECT * FROM supplier_master WHERE supp_id = ?");
        $stmt->bind_param("i", $editId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        if ($row) {
            foreach ($fields as $field) {
                $form[$field] = $row[$field] ?? "";
            }
            if ($form["opening_balance"] === "") {
                $form["opening_balance"] = "0.00";
            }
        } else {
            $editId = 0;
        }
    }
}

$list = $con->query("SELECT * FROM supplier_master ORDER BY supplier_name");
$savedFlag = isset($_GET["saved"]) ? "1" : "0";
$action = "supplier-master.php" . ($popup ? "?popup=1" : "");

function supplier_value($value) {
    return htmlspecialchars($value ?? "", ENT_QUOTES, "UTF-8");
}

include(DIR_URL."includes/header.php");
if (!$popup) {
    include(DIR_URL."includes/navbar.php");
    include(DIR_URL."includes/sidebar.php");
}
?>

<main id="main" class="main" <?php echo $popup ? "style=\"margin-left:0;padding-top:20px;\"" : ""; ?>>

  <div class="pagetitle">
    <h1>Supplier Master</h1>
    <?php if (!$popup) { ?>
    <nav>
      <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>dashboard.php">Home</a></li>
        <li class="breadcrumb-item active">Supplier Master</li>
      </ol>
    </nav>
    <?php } ?>
  </div>

  <section class="section">
    <div class="row">
      <div class="col-lg-12">

      <?php displayNotifications(); ?>

        <?php if ($schemaError !== "") { ?>
          <div class="alert alert-danger bg-danger text-light border-0" role="alert"><?php echo supplier_value($schemaError); ?></div>
        <?php } ?>

        <?php if ($nameError !== "") { ?>
          <div class="alert alert-danger bg-danger text-light border-0 alert-dismissible fade show" role="alert">
            <?php echo supplier_value($nameError); ?>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></button>
          </div>
        <?php unset($_SESSION['nameError']); } ?>

        <div class="card rounded-4">
          <div class="card-body">
            <h5 class="card-title"><?php echo $editId > 0 ? "Edit Supplier" : "Add Supplier"; ?></h5>

            <form class="row g-3" method="post" action="<?php echo supplier_value($action); ?>" id="supplierForm" novalidate>
              <?php if ($popup) { ?><input type="hidden" name="popup" value="1"><?php } ?>
              <input type="hidden" name="supp_id" id="supp_id" value="<?php echo (int) $editId; ?>">

              <div class="col-md-6">
                <label for="supplier_name" class="form-label">Supplier Name</label>
                <input type="text" name="supplier_name" id="supplier_name" class="form-control <?php echo $nameError !== '' ? 'is-invalid' : ''; ?>" maxlength="50" value="<?php echo supplier_value($form['supplier_name']); ?>" required>
                <div class="invalid-feedback" id="supplierNameError"><?php echo supplier_value($nameError); ?></div>
              </div>

              <div class="col-md-6">
                <label for="contact" class="form-label">Contact</label>
                <input type="text" name="contact" id="contact" class="form-control" maxlength="25" value="<?php echo supplier_value($form['contact']); ?>">
              </div>

              <div class="col-md-4">
                <label for="address1" class="form-label">Address 1</label>
                <input type="text" name="address1" id="address1" class="form-control" maxlength="30" value="<?php echo supplier_value($form['address1']); ?>">
              </div>
              <div class="col-md-4">
                <label for="address2" class="form-label">Address 2</label>
                <input type="text" name="address2" id="address2" class="form-control" maxlength="30" value="<?php echo supplier_value($form['address2']); ?>">
              </div>
              <div class="col-md-4">
                <label for="address3" class="form-label">Address 3</label>
                <input type="text" name="address3" id="address3" class="form-control" maxlength="30" value="<?php echo supplier_value($form['address3']); ?>">
              </div>

              <div class="col-md-4">
                <label for="city" class="form-label">City</label>
                <input type="text" name="city" id="city" class="form-control" maxlength="20" value="<?php echo supplier_value($form['city']); ?>">
              </div>
              <div class="col-md-4">
                <label for="state" class="form-label">State</label>
                <input type="text" name="state" id="state" class="form-control" maxlength="30" value="<?php echo supplier_value($form['state']); ?>">
              </div>
              <div class="col-md-4">
                <label for="pincode" class="form-label">Pincode</label>
                <input type="text" name="pincode" id="pincode" class="form-control" maxlength="6" value="<?php echo supplier_value($form['pincode']); ?>">
              </div>

              <div class="col-md-4">
                <label for="email" class="form-label">Email</label>
                <input type="text" name="email" id="email" class="form-control" maxlength="50" value="<?php echo supplier_value($form['email']); ?>">
              </div>
              <div class="col-md-4">
                <label for="gst" class="form-label">GST</label>
                <input type="text" name="gst" id="gst" class="form-control" maxlength="15" value="<?php echo supplier_value($form['gst']); ?>">
              </div>
              <div class="col-md-4">
                <label for="bank_name" class="form-label">Bank Name</label>
                <input type="text" name="bank_name" id="bank_name" class="form-control" maxlength="50" value="<?php echo supplier_value($form['bank_name']); ?>">
              </div>

              <div class="col-md-4">
                <label for="bank_account" class="form-label">Bank Account Number</label>
                <input type="text" name="bank_account" id="bank_account" class="form-control" maxlength="20" value="<?php echo supplier_value($form['bank_account']); ?>">
              </div>
              <div class="col-md-4">
                <label for="bank_ifsc" class="form-label">IFSC</label>
                <input type="text" name="bank_ifsc" id="bank_ifsc" class="form-control" maxlength="15" value="<?php echo supplier_value($form['bank_ifsc']); ?>">
              </div>
              <div class="col-md-4">
                <label for="opening_balance" class="form-label">Opening Balance</label>
                <input type="number" name="opening_balance" id="opening_balance" class="form-control" step="0.01" value="<?php echo supplier_value($form['opening_balance']); ?>">
              </div>

              <div class="col-12">
                <button type="submit" name="save" id="saveSupplier" class="btn btn-primary" <?php echo trim($form['supplier_name']) === '' ? 'disabled' : ''; ?>>Save</button>
                <?php if ($editId > 0) { ?>
                  <a href="supplier-master.php<?php echo $popup ? "?popup=1" : ""; ?>" class="btn btn-secondary">Cancel</a>
                <?php } ?>
              </div>
            </form>
          </div>
        </div>

        <div class="card rounded-4">
          <div class="card-body">
            <h5 class="card-title">Suppliers</h5>
            <div class="table-responsive">
              
              <table class="table datatable table-striped table-hover table-bordered">
                <thead>
                  <tr>
                    <th>S.No</th>
                    <th>Supplier Name</th>
                    <th>City</th>
                    <th>Contact</th> 
                    <th>GST</th>
                    <th class="text-end">Opening Balance</th>
                    <th>Created</th>
                    <th>Action</th>
                  </tr>
                </thead>
                <tbody>
                  <?php if ($list && $list->num_rows > 0) { ?>
                    <?php $i=1; while ($row = $list->fetch_assoc()) { ?>
                      <tr>
                        <td><?php echo $i++; ?></td>
                        <td><?php echo supplier_value($row['supplier_name']); ?></td>
                        <td><?php echo supplier_value($row['city']); ?></td>
                        <td><?php echo supplier_value($row['contact']); ?></td>
                        <td><?php echo supplier_value($row['gst']); ?></td>
                        <td class="text-end"><?php echo supplier_value(isset($row['opening_balance']) ? $row['opening_balance'] : "0.00"); ?></td>
                        <td><?php echo supplier_value($row['crt_date']); ?></td>
                        <td>
                          <a class="btn btn-sm btn-primary" href="supplier-master.php?edit=<?php echo (int) $row['supp_id']; ?><?php echo $popup ? "&popup=1" : ""; ?>">Edit</a>
                          <a class="btn btn-sm btn-danger" href="supplier-master.php?delete=<?php echo (int) $row['supp_id']; ?><?php echo $popup ? "&popup=1" : ""; ?>" onclick="return confirm('Delete this supplier?');">Delete</a>
                        </td>
                      </tr>
                    <?php } ?>
                  <?php } else { ?>
                    <tr>
                      <td colspan="8" class="text-center">No suppliers yet</td>
                    </tr>
                  <?php } ?>
                  
                </tbody>
              </table>

              

            </div>
          </div>
        </div>

      </div>
    </div>
  </section>

</main>

<script>
(function () {
  var nameInput = document.getElementById("supplier_name");
  var nameError = document.getElementById("supplierNameError");
  var saveButton = document.getElementById("saveSupplier");
  var suppId = document.getElementById("supp_id");
  var timer = null;
  var requestId = 0;

  function setState(invalid, message) {
    if (invalid) {
      nameInput.classList.add("is-invalid");
      nameError.textContent = message;
      saveButton.disabled = true;
    } else {
      nameInput.classList.remove("is-invalid");
      nameError.textContent = "";
      saveButton.disabled = nameInput.value.trim() === "";
    }
  }

  function checkName() {
    var name = nameInput.value.trim();
    if (name === "") {
      setState(true, "Supplier name is required");
      return;
    }

    var current = ++requestId;
    var body = new URLSearchParams();
    body.set("supplier_name", name);
    body.set("supp_id", suppId.value || "0");

    fetch("<?php echo BASE_URL; ?>pages/check-supplier-name.php", {
      method: "POST",
      headers: { "Content-Type": "application/x-www-form-urlencoded" },
      body: body.toString()
    })
      .then(function (response) { return response.json(); })
      .then(function (data) {
        if (current !== requestId) {
          return;
        }
        if (data.status === "exists") {
          setState(true, "Supplier already exists");
        } else if (data.status === "empty") {
          setState(true, "Supplier name is required");
        } else {
          setState(false, "");
        }
      })
      .catch(function () {
        if (current !== requestId) {
          return;
        }
        saveButton.disabled = nameInput.value.trim() === "";
      });
  }

  nameInput.addEventListener("input", function () {
    clearTimeout(timer);
    if (nameInput.value.trim() === "") {
      setState(true, "Supplier name is required");
      return;
    }
    saveButton.disabled = true;
    timer = setTimeout(checkName, 300);
  });

  nameInput.addEventListener("blur", checkName);

  if (nameInput.value.trim() !== "") {
    checkName();
  }
})();
</script>

<?php if ($popup) { ?>
<script>
if (<?php echo $savedFlag; ?> === 1 && window.opener) {
  window.opener.postMessage({ type: "master-saved", master: "supplier" }, window.location.origin);
}
</script>
<?php } ?>

<?php include(DIR_URL."includes/footer.php");
ob_flush();
?>
