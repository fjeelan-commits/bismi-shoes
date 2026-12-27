<?php
ob_start();
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/purchase_lib.php");
purchase_require_login();

$popup = (isset($_REQUEST["popup"]) && $_REQUEST["popup"] === "1");
$editId = 0;
$name = "";
$contact = "";
$error = "";
$success = "";

function salesman_redirect($popup, $extra) {
    $params = $extra;
    if ($popup) {
        $params["popup"] = "1";
    }
    $query = http_build_query($params);
    header("Location: " . BASE_URL . "pages/masters/salesman-master.php" . ($query === "" ? "" : "?" . $query));
    exit;
}

if (isset($_GET["delete"])) {
    $deleteId = (int) $_GET["delete"];
    if ($deleteId > 0) {
        $stmt = $con->prepare("DELETE FROM salesman_master WHERE id = ?");
        $stmt->bind_param("i", $deleteId);
        if (!$stmt->execute()) {
            $_SESSION["salesman_error"] = $con->errno === 1451 ? "Salesman is used on a bill and cannot be deleted" : "Could not delete salesman";
        } else {
            $_SESSION["salesman_success"] = "Salesman deleted";
        }
    }
    salesman_redirect($popup, array());
}

if (isset($_POST["save"])) {
    $editId = isset($_POST["id"]) ? (int) $_POST["id"] : 0;
    $name = isset($_POST["salesman_name"]) ? trim($_POST["salesman_name"]) : "";
    $contact = isset($_POST["contact"]) ? trim($_POST["contact"]) : "";
    if ($name === "") {
        $error = "Salesman name is required";
    } elseif (strlen($name) > 50) {
        $error = "Salesman name must be 50 characters or less";
    } elseif (strlen($contact) > 25) {
        $error = "Contact must be 25 characters or less";
    } else {
        $check = $con->prepare("SELECT id FROM salesman_master WHERE salesman_name = ? AND id <> ? LIMIT 1");
        $check->bind_param("si", $name, $editId);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $error = "Salesman already exists";
        } elseif ($editId > 0) {
            $stmt = $con->prepare("UPDATE salesman_master SET salesman_name = ?, contact = ? WHERE id = ?");
            $stmt->bind_param("ssi", $name, $contact, $editId);
            if (!$stmt->execute()) {
                $error = $con->errno === 1062 ? "Salesman already exists" : "Could not save salesman";
            } else {
                $_SESSION["salesman_success"] = "Salesman updated";
                salesman_redirect($popup, array("saved" => "1"));
            }
        } else {
            $stmt = $con->prepare("INSERT INTO salesman_master (salesman_name, contact) VALUES (?, ?)");
            $stmt->bind_param("ss", $name, $contact);
            if (!$stmt->execute()) {
                $error = $con->errno === 1062 ? "Salesman already exists" : "Could not save salesman";
            } else {
                $_SESSION["salesman_success"] = "Salesman saved";
                salesman_redirect($popup, array("saved" => "1"));
            }
        }
    }
} elseif (isset($_GET["edit"])) {
    $editId = (int) $_GET["edit"];
    $stmt = $con->prepare("SELECT salesman_name, contact FROM salesman_master WHERE id = ?");
    $stmt->bind_param("i", $editId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if ($row) {
        $name = $row["salesman_name"];
        $contact = $row["contact"];
    } else {
        $editId = 0;
    }
}

if (isset($_SESSION["salesman_error"])) {
    $error = $_SESSION["salesman_error"];
    unset($_SESSION["salesman_error"]);
}
if (isset($_SESSION["salesman_success"])) {
    $success = $_SESSION["salesman_success"];
    unset($_SESSION["salesman_success"]);
}

$list = $con->query("SELECT id, salesman_name, contact, crt_date FROM salesman_master ORDER BY salesman_name");
$savedFlag = isset($_GET["saved"]) ? "1" : "0";
$action = "salesman-master.php" . ($popup ? "?popup=1" : "");

include(DIR_URL . "includes/header.php");
if (!$popup) {
    include(DIR_URL . "includes/navbar.php");
    include(DIR_URL . "includes/sidebar.php");
}
?>

<main id="main" class="main" <?php echo $popup ? "style=\"margin-left:0;padding-top:20px;\"" : ""; ?>>
  <div class="pagetitle">
    <h1>Salesman Master</h1>
    <?php if (!$popup) { ?>
    <nav>
      <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>dashboard.php">Home</a></li>
        <li class="breadcrumb-item active">Salesman Master</li>
      </ol>
    </nav>
    <?php } ?>
  </div>
  <section class="section">
    <?php if ($success !== "") { ?>
      <div class="alert alert-success bg-success text-light border-0 alert-dismissible fade show" role="alert">
        <?php echo purchase_h($success); ?>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></button>
      </div>
    <?php } ?>
    <?php if ($error !== "") { ?>
      <div class="alert alert-danger bg-danger text-light border-0 alert-dismissible fade show" role="alert">
        <?php echo purchase_h($error); ?>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></button>
      </div>
    <?php } ?>

    <div class="card rounded-4">
      <div class="card-body">
        <h5 class="card-title"><?php echo $editId > 0 ? "Edit Salesman" : "Add Salesman"; ?></h5>
        <form class="row g-3" method="post" action="<?php echo purchase_h($action); ?>">
          <?php if ($popup) { ?><input type="hidden" name="popup" value="1"><?php } ?>
          <input type="hidden" name="id" value="<?php echo (int) $editId; ?>">
          <div class="col-md-6">
            <label for="salesman_name" class="form-label">Salesman Name</label>
            <input type="text" name="salesman_name" id="salesman_name" class="form-control" maxlength="50" value="<?php echo purchase_h($name); ?>" required>
          </div>
          <div class="col-md-6">
            <label for="contact" class="form-label">Contact</label>
            <input type="text" name="contact" id="contact" class="form-control" maxlength="25" value="<?php echo purchase_h($contact); ?>">
          </div>
          <div class="col-12">
            <button type="submit" name="save" class="btn btn-primary">Save</button>
            <?php if ($editId > 0) { ?>
              <a href="<?php echo purchase_h($action); ?>" class="btn btn-secondary">Cancel</a>
            <?php } ?>
          </div>
        </form>
      </div>
    </div>

    <div class="card rounded-4">
      <div class="card-body">
        <h5 class="card-title">Salesmen</h5>
        <div class="table-responsive">
          <table class="table table-striped table-hover table-bordered datatable">
            <thead>
              <tr>
                <th>S.No</th>
                <th>Name</th>
                <th>Contact</th>
                <th>Created</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($list && $list->num_rows > 0) { $i = 1; while ($row = $list->fetch_assoc()) { ?>
                <tr>
                  <td><?php echo $i++; ?></td>
                  <td><?php echo purchase_h($row["salesman_name"]); ?></td>
                  <td><?php echo purchase_h($row["contact"]); ?></td>
                  <td><?php echo purchase_h($row["crt_date"]); ?></td>
                  <td class="text-nowrap">
                    <a class="btn btn-sm btn-primary" href="salesman-master.php?edit=<?php echo (int) $row["id"]; ?><?php echo $popup ? "&popup=1" : ""; ?>">Edit</a>
                    <a class="btn btn-sm btn-danger" href="salesman-master.php?delete=<?php echo (int) $row["id"]; ?><?php echo $popup ? "&popup=1" : ""; ?>" onclick="return confirm('Delete this salesman?');">Delete</a>
                  </td>
                </tr>
              <?php } } else { ?>
                <tr><td colspan="5" class="text-center">No salesmen yet</td></tr>
              <?php } ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </section>
</main>

<?php if ($popup) { ?>
<script>
if (<?php echo $savedFlag; ?> === 1 && window.opener) {
  window.opener.postMessage({ type: "master-saved", master: "salesman" }, window.location.origin);
}
</script>
<?php } ?>

<?php include(DIR_URL . "includes/footer.php"); ob_end_flush(); ?>
