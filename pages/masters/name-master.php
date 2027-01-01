<?php
ob_start();
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/name_masters.php");
if (!isset($_SESSION["user_name"])) {
    header("Location: " . BASE_URL);
    exit;
}

$typemaster = isset($_REQUEST["type"]) ? $_REQUEST["type"] : "";
$config = name_master_config($typemaster);
$popup = (isset($_REQUEST["popup"]) && $_REQUEST["popup"] === "1");
$error = "";
$editId = 0;
$name = "";

if (!$config) {
    include(DIR_URL . "includes/header.php");
    if (!$popup) {
        include(DIR_URL . "includes/navbar.php");
        include(DIR_URL . "includes/sidebar.php");
    }
    echo "<main id=\"main\" class=\"main\"><div class=\"alert alert-danger\">Unknown master</div></main>";
    include(DIR_URL . "includes/footer.php");
    ob_end_flush();
    exit;
}

$table = $config["table"];
$label = $config["label"];

function name_master_redirect($typemaster, $popup, $extra) {
    $params = array("type" => $typemaster);
    if ($popup) {
        $params["popup"] = "1";
    }
    foreach ($extra as $key => $value) {
        $params[$key] = $value;
    }
    header("Location: " . BASE_URL . "pages/masters/name-master.php?" . http_build_query($params));
    exit;
}

if (isset($_GET["delete"])) {
    $deleteId = (int) $_GET["delete"];
    if ($deleteId > 0) {
        $stmt = $con->prepare("DELETE FROM `$table` WHERE id = ?");
        $stmt->bind_param("i", $deleteId);
        if (!$stmt->execute()) {
            $_SESSION["master_error"] = $con->errno === 1451 ? $label . " is used on an item and cannot be deleted" : "Could not delete " . $label;
        } else {
            $_SESSION["master_success"] = $label . " deleted";
        }
    }
    name_master_redirect($typemaster, $popup, array());
}

if (isset($_POST["save"])) {
    $editId = isset($_POST["id"]) ? (int) $_POST["id"] : 0;
    $name = isset($_POST["name"]) ? trim($_POST["name"]) : "";
    if ($name === "") {
        $error = $label . " is required";
    } elseif (strlen($name) > 50) {
        $error = $label . " must be 50 characters or less";
    } else {
        $check = $con->prepare("SELECT id FROM `$table` WHERE name = ? AND id <> ? LIMIT 1");
        $check->bind_param("si", $name, $editId);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $error = $label . " already exists";
        } elseif ($editId > 0) {
            $stmt = $con->prepare("UPDATE `$table` SET name = ? WHERE id = ?");
            $stmt->bind_param("si", $name, $editId);
            if (!$stmt->execute()) {
                $error = $con->errno === 1062 ? $label . " already exists" : "Could not save " . $label;
            } else {
                $_SESSION["master_success"] = $label . " updated";
                name_master_redirect($typemaster, $popup, array("saved" => "1"));
            }
        } else {
            $stmt = $con->prepare("INSERT INTO `$table` (name) VALUES (?)");
            $stmt->bind_param("s", $name);
            if (!$stmt->execute()) {
                $error = $con->errno === 1062 ? $label . " already exists" : "Could not save " . $label;
            } else {
                $_SESSION["master_success"] = $label . " saved";
                name_master_redirect($typemaster, $popup, array("saved" => "1"));
            }
        }
    }
} elseif (isset($_GET["edit"])) {
    $editId = (int) $_GET["edit"];
    $stmt = $con->prepare("SELECT name FROM `$table` WHERE id = ?");
    $stmt->bind_param("i", $editId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if ($row) {
        $name = $row["name"];
    } else {
        $editId = 0;
    }
}

if (isset($_SESSION["master_error"])) {
    $error = $_SESSION["master_error"];
    unset($_SESSION["master_error"]);
}
$success = "";
if (isset($_SESSION["master_success"])) {
    $success = $_SESSION["master_success"];
    unset($_SESSION["master_success"]);
}

$list = $con->query("SELECT id, name, crt_date FROM `$table` ORDER BY name");
$savedFlag = isset($_GET["saved"]) ? "1" : "0";

include(DIR_URL . "includes/header.php");
if (!$popup) {
    include(DIR_URL . "includes/navbar.php");
    include(DIR_URL . "includes/sidebar.php");
}
?>

<main id="main" class="main" <?php echo $popup ? "style=\"margin-left:0;padding-top:20px;\"" : ""; ?>>
  <div class="pagetitle">
    <h1><?php echo purchase_safe($label); ?> Master</h1>
  </div>
  <section class="section">
    <div class="row">
      <div class="col-lg-12">
        <?php if ($success !== "") { ?>
          <div class="alert alert-success bg-success text-light border-0 alert-dismissible fade show" role="alert">
            <?php echo purchase_safe($success); ?>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></button>
          </div>
        <?php } ?>
        <?php if ($error !== "") { ?>
          <div class="alert alert-danger bg-danger text-light border-0 alert-dismissible fade show" role="alert">
            <?php echo purchase_safe($error); ?>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></button>
          </div>
        <?php } ?>

        <div class="card rounded-4">
          <div class="card-body">
            <h5 class="card-title"><?php echo $editId > 0 ? "Edit " . purchase_safe($label) : "Add " . purchase_safe($label); ?></h5>
            <form class="row g-3" method="post" action="name-master.php?type=<?php echo urlencode($typemaster); ?><?php echo $popup ? "&popup=1" : ""; ?>">
              <input type="hidden" name="type" value="<?php echo purchase_safe($typemaster); ?>">
              <?php if ($popup) { ?><input type="hidden" name="popup" value="1"><?php } ?>
              <input type="hidden" name="id" value="<?php echo (int) $editId; ?>">
              <div class="col-md-6">
                <label for="name" class="form-label"><?php echo purchase_safe($label); ?></label>
                <input type="text" name="name" id="name" class="form-control" maxlength="50" value="<?php echo purchase_safe($name); ?>" required>
              </div>
              <div class="col-12">
                <button type="submit" name="save" class="btn btn-primary">Save</button>
                <?php if ($editId > 0) { ?>
                  <a class="btn btn-secondary" href="name-master.php?type=<?php echo urlencode($typemaster); ?><?php echo $popup ? "&popup=1" : ""; ?>">Cancel</a>
                <?php } ?>
              </div>
            </form>
          </div>
        </div>

        <div class="card rounded-4">
          <div class="card-body">
            <h5 class="card-title"><?php echo purchase_safe($label); ?> List</h5>
            <div class="table-responsive">
              <table class="table table-striped table-hover table-bordered datatable">
                <thead>
                  <tr>
                    <th>S.No</th>
                    <th><?php echo purchase_safe($label); ?></th>
                    <th>Created</th>
                    <th>Action</th>
                  </tr>
                </thead>
                <tbody>
                  <?php if ($list && $list->num_rows > 0) { $i = 1; while ($row = $list->fetch_assoc()) { ?>
                    <tr>
                      <td><?php echo $i++; ?></td>
                      <td><?php echo purchase_safe($row["name"]); ?></td>
                      <td><?php echo purchase_safe($row["crt_date"]); ?></td>
                      <td>
                        <a class="btn btn-sm btn-primary" href="name-master.php?type=<?php echo urlencode($typemaster); ?>&edit=<?php echo (int) $row["id"]; ?><?php echo $popup ? "&popup=1" : ""; ?>">Edit</a>
                        <a class="btn btn-sm btn-danger" href="name-master.php?type=<?php echo urlencode($typemaster); ?>&delete=<?php echo (int) $row["id"]; ?><?php echo $popup ? "&popup=1" : ""; ?>" onclick="return confirm('Delete this <?php echo purchase_safe($row['name']); ?> <?php echo purchase_safe($label); ?> ?');">Delete</a>
                      </td>
                    </tr>
                  <?php } } else { ?>
                    <tr><td colspan="4" class="text-center">No records yet</td></tr>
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
  window.opener.postMessage({ type: "master-saved", master: <?php echo json_encode($typemaster); ?> }, window.location.origin);
}
</script>
<?php } ?>

<?php
function purchase_safe($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}
include(DIR_URL . "includes/footer.php");
ob_end_flush();
?>
