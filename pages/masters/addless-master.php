<?php
ob_start();
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
if (!isset($_SESSION["user_name"])) {
    header("Location: " . BASE_URL);
    exit;
}

function addless_h($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

$popup = (isset($_REQUEST["popup"]) && $_REQUEST["popup"] === "1");
$error = "";
$success = "";
$editId = 0;
$description = "";
$ledgerType = "add";

function addless_redirect($popup, $extra) {
    $params = $extra;
    if ($popup) {
        $params["popup"] = "1";
    }
    $query = http_build_query($params);
    header("Location: " . BASE_URL . "pages/masters/addless-master.php" . ($query !== "" ? "?" . $query : ""));
    exit;
}

if (isset($_GET["delete"])) {
    $deleteId = (int) $_GET["delete"];
    if ($deleteId > 0) {
        $stmt = $con->prepare("DELETE FROM addless_master WHERE id = ?");
        $stmt->bind_param("i", $deleteId);
        if (!$stmt->execute()) {
            $_SESSION["addless_error"] = $con->errno === 1451 ? "This ledger is used on a purchase and cannot be deleted" : "Could not delete the ledger";
        } else {
            $_SESSION["addless_success"] = "Ledger deleted";
        }
    }
    addless_redirect($popup, array());
}

if (isset($_POST["save"])) {
    $editId = isset($_POST["id"]) ? (int) $_POST["id"] : 0;
    $description = isset($_POST["description"]) ? trim($_POST["description"]) : "";
    $ledgerType = isset($_POST["ledger_type"]) ? $_POST["ledger_type"] : "";
    if ($description === "") {
        $error = "Description is required";
    } elseif (strlen($description) > 50) {
        $error = "Description must be 50 characters or less";
    } elseif ($ledgerType !== "add" && $ledgerType !== "less") {
        $error = "Choose Add or Less";
    } else {
        $check = $con->prepare("SELECT id FROM addless_master WHERE description = ? AND id <> ? LIMIT 1");
        $check->bind_param("si", $description, $editId);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $error = "Description already exists";
        } elseif ($editId > 0) {
            $stmt = $con->prepare("UPDATE addless_master SET description = ?, ledger_type = ? WHERE id = ?");
            $stmt->bind_param("ssi", $description, $ledgerType, $editId);
            if (!$stmt->execute()) {
                $error = $con->errno === 1062 ? "Description already exists" : "Could not save the ledger";
            } else {
                $_SESSION["addless_success"] = "Ledger updated";
                addless_redirect($popup, array("saved" => "1"));
            }
        } else {
            $stmt = $con->prepare("INSERT INTO addless_master (description, ledger_type) VALUES (?, ?)");
            $stmt->bind_param("ss", $description, $ledgerType);
            if (!$stmt->execute()) {
                $error = $con->errno === 1062 ? "Description already exists" : "Could not save the ledger";
            } else {
                $_SESSION["addless_success"] = "Ledger saved";
                addless_redirect($popup, array("saved" => "1"));
            }
        }
    }
} elseif (isset($_GET["edit"])) {
    $editId = (int) $_GET["edit"];
    $stmt = $con->prepare("SELECT description, ledger_type FROM addless_master WHERE id = ?");
    $stmt->bind_param("i", $editId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if ($row) {
        $description = $row["description"];
        $ledgerType = $row["ledger_type"];
    } else {
        $editId = 0;
    }
}

if (isset($_SESSION["addless_error"])) {
    $error = $_SESSION["addless_error"];
    unset($_SESSION["addless_error"]);
}
if (isset($_SESSION["addless_success"])) {
    $success = $_SESSION["addless_success"];
    unset($_SESSION["addless_success"]);
}

$list = $con->query("SELECT id, description, ledger_type, crt_date FROM addless_master ORDER BY description");
$savedFlag = isset($_GET["saved"]) ? "1" : "0";

include(DIR_URL . "includes/header.php");
if (!$popup) {
    include(DIR_URL . "includes/navbar.php");
    include(DIR_URL . "includes/sidebar.php");
}
?>

<main id="main" class="main" <?php echo $popup ? "style=\"margin-left:0;padding-top:20px;\"" : ""; ?>>
  <div class="pagetitle">
    <h1>Add / Less Master</h1>
  </div>
  <section class="section">
    <div class="row">
      <div class="col-lg-12">
        <?php if ($success !== "") { ?>
          <div class="alert alert-success bg-success text-light border-0 alert-dismissible fade show" role="alert">
            <?php echo addless_h($success); ?>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></button>
          </div>
        <?php } ?>
        <?php if ($error !== "") { ?>
          <div class="alert alert-danger bg-danger text-light border-0 alert-dismissible fade show" role="alert">
            <?php echo addless_h($error); ?>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></button>
          </div>
        <?php } ?>

        <div class="card">
          <div class="card-body">
            <h5 class="card-title"><?php echo $editId > 0 ? "Edit Ledger" : "Add Ledger"; ?></h5>
            <form class="row g-3" method="post" action="addless-master.php<?php echo $popup ? "?popup=1" : ""; ?>">
              <?php if ($popup) { ?><input type="hidden" name="popup" value="1"><?php } ?>
              <input type="hidden" name="id" value="<?php echo (int) $editId; ?>">
              <div class="col-md-6">
                <label for="description" class="form-label">Description</label>
                <input type="text" name="description" id="description" class="form-control" maxlength="50" value="<?php echo addless_h($description); ?>" required>
              </div>
              <div class="col-md-3">
                <label for="ledger_type" class="form-label">Type</label>
                <select name="ledger_type" id="ledger_type" class="form-select" required>
                  <option value="add" <?php echo $ledgerType === "add" ? "selected" : ""; ?>>Add</option>
                  <option value="less" <?php echo $ledgerType === "less" ? "selected" : ""; ?>>Less</option>
                </select>
              </div>
              <div class="col-12">
                <button type="submit" name="save" class="btn btn-primary">Save</button>
                <?php if ($editId > 0) { ?>
                  <a class="btn btn-secondary" href="addless-master.php<?php echo $popup ? "?popup=1" : ""; ?>">Cancel</a>
                <?php } ?>
              </div>
            </form>
          </div>
        </div>

        <div class="card">
          <div class="card-body">
            <h5 class="card-title">Ledgers</h5>
            <div class="table-responsive">
              <table class="table table-striped table-hover">
                <thead>
                  <tr>
                    <th>ID</th>
                    <th>Description</th>
                    <th>Type</th>
                    <th>Created</th>
                    <th>Action</th>
                  </tr>
                </thead>
                <tbody>
                  <?php if ($list && $list->num_rows > 0) { while ($row = $list->fetch_assoc()) { ?>
                    <tr>
                      <td><?php echo (int) $row["id"]; ?></td>
                      <td><?php echo addless_h($row["description"]); ?></td>
                      <td><?php echo $row["ledger_type"] === "less" ? "Less" : "Add"; ?></td>
                      <td><?php echo addless_h($row["crt_date"]); ?></td>
                      <td>
                        <a class="btn btn-sm btn-primary" href="addless-master.php?edit=<?php echo (int) $row["id"]; ?><?php echo $popup ? "&popup=1" : ""; ?>">Edit</a>
                        <a class="btn btn-sm btn-danger" href="addless-master.php?delete=<?php echo (int) $row["id"]; ?><?php echo $popup ? "&popup=1" : ""; ?>" onclick="return confirm('Delete this ledger?');">Delete</a>
                      </td>
                    </tr>
                  <?php } } else { ?>
                    <tr><td colspan="5" class="text-center">No ledgers yet</td></tr>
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
  window.opener.postMessage({ type: "master-saved", master: "addless" }, window.location.origin);
}
</script>
<?php } ?>

<?php include(DIR_URL . "includes/footer.php"); ob_end_flush(); ?>
