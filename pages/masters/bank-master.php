<?php
ob_start();
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/payment_lib.php");
purchase_require_login();

$schemaError = payment_ensure_schema($con);
$popup = (isset($_REQUEST["popup"]) && $_REQUEST["popup"] === "1");
$error = "";
$success = "";
$editId = 0;
$form = array(
    "name" => "",
    "account_no" => "",
    "ifsc" => "",
    "opening_balance" => "0.00",
    "is_default" => 0,
);

function bank_redirect($popup, $extra) {
    $params = $extra;
    if ($popup) {
        $params["popup"] = "1";
    }
    $query = http_build_query($params);
    header("Location: " . BASE_URL . "pages/masters/bank-master.php" . ($query !== "" ? "?" . $query : ""));
    exit;
}

function bank_set_default($con, $bankId) {
    $con->query("UPDATE bank_master SET is_default = 0");
    $stmt = $con->prepare("UPDATE bank_master SET is_default = 1 WHERE id = ?");
    $stmt->bind_param("i", $bankId);
    $stmt->execute();
}

if (isset($_GET["delete"])) {
    $deleteId = (int) $_GET["delete"];
    if ($deleteId > 0) {
        $bank = payment_bank($con, $deleteId);
        if (!$bank) {
            $_SESSION["bank_error"] = "Bank was not found";
        } elseif (payment_bank_in_use($con, $deleteId)) {
            $_SESSION["bank_error"] = "This bank is used on a payment or receipt and cannot be deleted";
        } else {
            $count = $con->query("SELECT COUNT(*) AS c FROM bank_master");
            $countRow = $count ? $count->fetch_assoc() : null;
            if ($countRow && (int) $countRow["c"] <= 1) {
                $_SESSION["bank_error"] = "Keep at least one bank";
            } else {
                $stmt = $con->prepare("DELETE FROM bank_master WHERE id = ?");
                $stmt->bind_param("i", $deleteId);
                if (!$stmt->execute()) {
                    $_SESSION["bank_error"] = "Could not delete the bank";
                } else {
                    if ((int) $bank["is_default"] === 1) {
                        $next = $con->query("SELECT id FROM bank_master ORDER BY id LIMIT 1");
                        $nextRow = $next ? $next->fetch_assoc() : null;
                        if ($nextRow) {
                            bank_set_default($con, (int) $nextRow["id"]);
                        }
                    }
                    $_SESSION["bank_success"] = "Bank deleted";
                }
            }
        }
    }
    bank_redirect($popup, array());
}

if (isset($_POST["save"])) {
    $editId = isset($_POST["id"]) ? (int) $_POST["id"] : 0;
    $form["name"] = isset($_POST["name"]) ? trim($_POST["name"]) : "";
    $form["account_no"] = isset($_POST["account_no"]) ? trim($_POST["account_no"]) : "";
    $form["ifsc"] = isset($_POST["ifsc"]) ? strtoupper(trim($_POST["ifsc"])) : "";
    $opening = purchase_money(isset($_POST["opening_balance"]) && $_POST["opening_balance"] !== "" ? $_POST["opening_balance"] : "0");
    $form["is_default"] = isset($_POST["is_default"]) ? 1 : 0;

    if ($form["name"] === "") {
        $error = "Bank name is required";
    } elseif (strlen($form["name"]) > 50) {
        $error = "Bank name must be 50 characters or less";
    } elseif (strlen($form["account_no"]) > 20) {
        $error = "Account number must be 20 characters or less";
    } elseif (strlen($form["ifsc"]) > 15) {
        $error = "IFSC must be 15 characters or less";
    } elseif ($opening === null) {
        $error = "Opening balance must be a number";
    } else {
        $form["opening_balance"] = $opening;
        $check = $con->prepare("SELECT id FROM bank_master WHERE name = ? AND id <> ? LIMIT 1");
        $check->bind_param("si", $form["name"], $editId);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $error = "Bank already exists";
        } else {
            $count = $con->query("SELECT COUNT(*) AS c FROM bank_master");
            $countRow = $count ? $count->fetch_assoc() : null;
            $bankCount = $countRow ? (int) $countRow["c"] : 0;
            if ($editId <= 0 && $bankCount === 0) {
                $form["is_default"] = 1;
            }
            if ($editId > 0) {
                $existing = payment_bank($con, $editId);
                if ($existing && (int) $existing["is_default"] === 1) {
                    $form["is_default"] = 1;
                }
                $stmt = $con->prepare("UPDATE bank_master SET name = ?, account_no = ?, ifsc = ?, opening_balance = ?, is_default = ? WHERE id = ?");
                $stmt->bind_param("ssssii", $form["name"], $form["account_no"], $form["ifsc"], $form["opening_balance"], $form["is_default"], $editId);
                if (!$stmt->execute()) {
                    $error = $con->errno === 1062 ? "Bank already exists" : "Could not save the bank";
                } else {
                    if ((int) $form["is_default"] === 1) {
                        bank_set_default($con, $editId);
                    }
                    $_SESSION["bank_success"] = "Bank updated";
                    bank_redirect($popup, array("saved" => "1"));
                }
            } else {
                $stmt = $con->prepare("INSERT INTO bank_master (name, account_no, ifsc, opening_balance, is_default) VALUES (?, ?, ?, ?, ?)");
                $stmt->bind_param("ssssi", $form["name"], $form["account_no"], $form["ifsc"], $form["opening_balance"], $form["is_default"]);
                if (!$stmt->execute()) {
                    $error = $con->errno === 1062 ? "Bank already exists" : "Could not save the bank";
                } else {
                    $newId = (int) $con->insert_id;
                    if ((int) $form["is_default"] === 1) {
                        bank_set_default($con, $newId);
                    }
                    $_SESSION["bank_success"] = "Bank saved";
                    bank_redirect($popup, array("saved" => "1"));
                }
            }
        }
    }
} elseif (isset($_GET["edit"])) {
    $editId = (int) $_GET["edit"];
    $row = payment_bank($con, $editId);
    if ($row) {
        $form["name"] = $row["name"];
        $form["account_no"] = $row["account_no"];
        $form["ifsc"] = $row["ifsc"];
        $form["opening_balance"] = $row["opening_balance"];
        $form["is_default"] = (int) $row["is_default"];
    } else {
        $editId = 0;
    }
}

if (isset($_SESSION["bank_error"])) {
    $error = $_SESSION["bank_error"];
    unset($_SESSION["bank_error"]);
}
if (isset($_SESSION["bank_success"])) {
    $success = $_SESSION["bank_success"];
    unset($_SESSION["bank_success"]);
}

$list = $con->query("SELECT id, name, account_no, ifsc, opening_balance, is_default, crt_date FROM bank_master ORDER BY name");
$savedFlag = isset($_GET["saved"]) ? "1" : "0";

include(DIR_URL . "includes/header.php");
if (!$popup) {
    include(DIR_URL . "includes/navbar.php");
    include(DIR_URL . "includes/sidebar.php");
}
?>

<main id="main" class="main" <?php echo $popup ? "style=\"margin-left:0;padding-top:20px;\"" : ""; ?>>
  <div class="pagetitle">
    <h1>Bank Master</h1>
    <?php if (!$popup) { ?>
    <nav>
      <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>dashboard.php">Home</a></li>
        <li class="breadcrumb-item active">Bank Master</li>
      </ol>
    </nav>
    <?php } ?>
  </div>
  <section class="section">
    <div class="row">
      <div class="col-lg-12">
        <?php if ($schemaError !== "") { ?>
          <div class="alert alert-danger bg-danger text-light border-0" role="alert"><?php echo payment_h($schemaError); ?></div>
        <?php } ?>
        <?php if ($success !== "") { ?>
          <div class="alert alert-success bg-success text-light border-0 alert-dismissible fade show" role="alert">
            <?php echo payment_h($success); ?>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></button>
          </div>
        <?php } ?>
        <?php if ($error !== "") { ?>
          <div class="alert alert-danger bg-danger text-light border-0 alert-dismissible fade show" role="alert">
            <?php echo payment_h($error); ?>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></button>
          </div>
        <?php } ?>

        <div class="card rounded-4">
          <div class="card-body">
            <h5 class="card-title"><?php echo $editId > 0 ? "Edit Bank" : "Add Bank"; ?></h5>
            <form class="row g-3" method="post" action="bank-master.php<?php echo $popup ? "?popup=1" : ""; ?>">
              <?php if ($popup) { ?><input type="hidden" name="popup" value="1"><?php } ?>
              <input type="hidden" name="id" value="<?php echo (int) $editId; ?>">
              <div class="col-md-4">
                <label for="name" class="form-label">Bank Name</label>
                <input type="text" name="name" id="name" class="form-control" maxlength="50" value="<?php echo payment_h($form["name"]); ?>" required>
              </div>
              <div class="col-md-4">
                <label for="account_no" class="form-label">Account Number</label>
                <input type="text" name="account_no" id="account_no" class="form-control" maxlength="20" value="<?php echo payment_h($form["account_no"]); ?>">
              </div>
              <div class="col-md-4">
                <label for="ifsc" class="form-label">IFSC</label>
                <input type="text" name="ifsc" id="ifsc" class="form-control" maxlength="15" value="<?php echo payment_h($form["ifsc"]); ?>">
              </div>
              <div class="col-md-4">
                <label for="opening_balance" class="form-label">Opening Balance</label>
                <input type="number" step="0.01" name="opening_balance" id="opening_balance" class="form-control" value="<?php echo payment_h($form["opening_balance"]); ?>">
              </div>
              <div class="col-md-4 d-flex align-items-end">
                <div class="form-check mb-2">
                  <input class="form-check-input" type="checkbox" name="is_default" id="is_default" value="1" <?php echo (int) $form["is_default"] === 1 ? "checked" : ""; ?>>
                  <label class="form-check-label" for="is_default">Default for card / UPI sales</label>
                </div>
              </div>
              <div class="col-12">
                <button type="submit" name="save" class="btn btn-primary">Save</button>
                <?php if ($editId > 0) { ?>
                  <a class="btn btn-secondary" href="bank-master.php<?php echo $popup ? "?popup=1" : ""; ?>">Cancel</a>
                <?php } ?>
              </div>
            </form>
          </div>
        </div>

        <div class="card rounded-4">
          <div class="card-body">
            <h5 class="card-title">Banks</h5>
            <div class="table-responsive">
              <table class="table table-striped table-hover table-bordered datatable">
                <thead>
                  <tr>
                    <th>S.No</th>
                    <th>Bank Name</th>
                    <th>Account Number</th>
                    <th>IFSC</th>
                    <th class="text-end">Opening Balance</th>
                    <th>Default</th>
                    <th>Created</th>
                    <th>Action</th>
                  </tr>
                </thead>
                <tbody>
                  <?php if ($list && $list->num_rows > 0) { $i = 1; while ($row = $list->fetch_assoc()) { ?>
                    <tr>
                      <td><?php echo $i++; ?></td>
                      <td><?php echo payment_h($row["name"]); ?></td>
                      <td><?php echo $row["account_no"] !== "" ? payment_h($row["account_no"]) : "&nbsp;"; ?></td>
                      <td><?php echo $row["ifsc"] !== "" ? payment_h($row["ifsc"]) : "&nbsp;"; ?></td>
                      <td class="text-end"><?php echo payment_h($row["opening_balance"]); ?></td>
                      <td><?php echo (int) $row["is_default"] === 1 ? "Yes" : "&nbsp;"; ?></td>
                      <td><?php echo payment_h($row["crt_date"]); ?></td>
                      <td>
                        <a class="btn btn-sm btn-primary" href="bank-master.php?edit=<?php echo (int) $row["id"]; ?><?php echo $popup ? "&popup=1" : ""; ?>">Edit</a>
                        <a class="btn btn-sm btn-danger" href="bank-master.php?delete=<?php echo (int) $row["id"]; ?><?php echo $popup ? "&popup=1" : ""; ?>" onclick="return confirm('Delete this bank?');">Delete</a>
                      </td>
                    </tr>
                  <?php } } else { ?>
                    <tr><td colspan="8" class="text-center">No banks yet</td></tr>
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

<?php if ($popup) { ?>
<script>
if (<?php echo $savedFlag; ?> === 1 && window.opener) {
  window.opener.postMessage({ type: "master-saved", master: "bank" }, window.location.origin);
}
</script>
<?php } ?>

<?php include(DIR_URL . "includes/footer.php"); ob_end_flush(); ?>
