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
$name = "";

function expense_redirect($popup, $extra) {
    $params = $extra;
    if ($popup) {
        $params["popup"] = "1";
    }
    $query = http_build_query($params);
    header("Location: " . BASE_URL . "pages/masters/expense-master.php" . ($query !== "" ? "?" . $query : ""));
    exit;
}

if (isset($_GET["delete"])) {
    $deleteId = (int) $_GET["delete"];
    if ($deleteId > 0) {
        $stmt = $con->prepare("DELETE FROM expense_master WHERE id = ?");
        $stmt->bind_param("i", $deleteId);
        if (!$stmt->execute()) {
            $_SESSION["expense_error"] = $con->errno === 1451 ? "This expense is used on a payment and cannot be deleted" : "Could not delete the expense";
        } else {
            $_SESSION["expense_success"] = "Expense deleted";
        }
    }
    expense_redirect($popup, array());
}

if (isset($_POST["save"])) {
    $editId = isset($_POST["id"]) ? (int) $_POST["id"] : 0;
    $name = isset($_POST["name"]) ? trim($_POST["name"]) : "";
    if ($name === "") {
        $error = "Expense name is required";
    } elseif (strlen($name) > 50) {
        $error = "Expense name must be 50 characters or less";
    } else {
        $check = $con->prepare("SELECT id FROM expense_master WHERE name = ? AND id <> ? LIMIT 1");
        $check->bind_param("si", $name, $editId);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $error = "Expense already exists";
        } elseif ($editId > 0) {
            $stmt = $con->prepare("UPDATE expense_master SET name = ? WHERE id = ?");
            $stmt->bind_param("si", $name, $editId);
            if (!$stmt->execute()) {
                $error = $con->errno === 1062 ? "Expense already exists" : "Could not save the expense";
            } else {
                $_SESSION["expense_success"] = "Expense updated";
                expense_redirect($popup, array("saved" => "1"));
            }
        } else {
            $stmt = $con->prepare("INSERT INTO expense_master (name) VALUES (?)");
            $stmt->bind_param("s", $name);
            if (!$stmt->execute()) {
                $error = $con->errno === 1062 ? "Expense already exists" : "Could not save the expense";
            } else {
                $_SESSION["expense_success"] = "Expense saved";
                expense_redirect($popup, array("saved" => "1"));
            }
        }
    }
} elseif (isset($_GET["edit"])) {
    $editId = (int) $_GET["edit"];
    $stmt = $con->prepare("SELECT name FROM expense_master WHERE id = ?");
    $stmt->bind_param("i", $editId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if ($row) {
        $name = $row["name"];
    } else {
        $editId = 0;
    }
}

if (isset($_SESSION["expense_error"])) {
    $error = $_SESSION["expense_error"];
    unset($_SESSION["expense_error"]);
}
if (isset($_SESSION["expense_success"])) {
    $success = $_SESSION["expense_success"];
    unset($_SESSION["expense_success"]);
}

$list = $con->query("SELECT id, name, crt_date FROM expense_master ORDER BY name");
$savedFlag = isset($_GET["saved"]) ? "1" : "0";

include(DIR_URL . "includes/header.php");
if (!$popup) {
    include(DIR_URL . "includes/navbar.php");
    include(DIR_URL . "includes/sidebar.php");
}
?>

<main id="main" class="main" <?php echo $popup ? "style=\"margin-left:0;padding-top:20px;\"" : ""; ?>>
  <div class="pagetitle">
    <h1>Expense Master</h1>
    <?php if (!$popup) { ?>
    <nav>
      <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>dashboard.php">Home</a></li>
        <li class="breadcrumb-item active">Expense Master</li>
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
            <h5 class="card-title"><?php echo $editId > 0 ? "Edit Expense" : "Add Expense"; ?></h5>
            <form class="row g-3" method="post" action="expense-master.php<?php echo $popup ? "?popup=1" : ""; ?>">
              <?php if ($popup) { ?><input type="hidden" name="popup" value="1"><?php } ?>
              <input type="hidden" name="id" value="<?php echo (int) $editId; ?>">
              <div class="col-md-6">
                <label for="name" class="form-label">Expense Name</label>
                <input type="text" name="name" id="name" class="form-control" maxlength="50" value="<?php echo payment_h($name); ?>" required>
              </div>
              <div class="col-12">
                <button type="submit" name="save" class="btn btn-primary">Save</button>
                <?php if ($editId > 0) { ?>
                  <a class="btn btn-secondary" href="expense-master.php<?php echo $popup ? "?popup=1" : ""; ?>">Cancel</a>
                <?php } ?>
              </div>
            </form>
          </div>
        </div>

        <div class="card rounded-4">
          <div class="card-body">
            <h5 class="card-title">Expenses</h5>
            <div class="table-responsive">
              <table class="table table-striped table-hover table-bordered datatable">
                <thead>
                  <tr>
                    <th>S.No</th>
                    <th>Expense Name</th>
                    <th>Created</th>
                    <th>Action</th>
                  </tr>
                </thead>
                <tbody>
                  <?php if ($list && $list->num_rows > 0) { $i = 1; while ($row = $list->fetch_assoc()) { ?>
                    <tr>
                      <td><?php echo $i++; ?></td>
                      <td><?php echo payment_h($row["name"]); ?></td>
                      <td><?php echo payment_h($row["crt_date"]); ?></td>
                      <td>
                        <a class="btn btn-sm btn-primary" href="expense-master.php?edit=<?php echo (int) $row["id"]; ?><?php echo $popup ? "&popup=1" : ""; ?>">Edit</a>
                        <a class="btn btn-sm btn-danger" href="expense-master.php?delete=<?php echo (int) $row["id"]; ?><?php echo $popup ? "&popup=1" : ""; ?>" onclick="return confirm('Delete this expense?');">Delete</a>
                      </td>
                    </tr>
                  <?php } } else { ?>
                    <tr><td colspan="4" class="text-center">No expenses yet</td></tr>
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
  window.opener.postMessage({ type: "master-saved", master: "expense" }, window.location.origin);
}
</script>
<?php } ?>

<?php include(DIR_URL . "includes/footer.php"); ob_end_flush(); ?>
