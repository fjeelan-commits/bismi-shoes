<?php
ob_start();
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/purchase_lib.php");
purchase_require_login();

$popup = (isset($_REQUEST["popup"]) && $_REQUEST["popup"] === "1");
$fields = array(
    "customer_name", "address1", "address2", "address3", "city", "state", "pincode",
    "contact", "email", "gst", "bank_name", "bank_account", "bank_ifsc",
);
$form = array_fill_keys($fields, "");
$editId = 0;
$error = "";
$success = "";

function customer_redirect($popup, $extra) {
    $params = $extra;
    if ($popup) {
        $params["popup"] = "1";
    }
    $query = http_build_query($params);
    header("Location: " . BASE_URL . "pages/masters/customer-master.php" . ($query === "" ? "" : "?" . $query));
    exit;
}

if (isset($_GET["delete"])) {
    $deleteId = (int) $_GET["delete"];
    if ($deleteId > 0) {
        $stmt = $con->prepare("DELETE FROM customer_master WHERE cust_id = ?");
        $stmt->bind_param("i", $deleteId);
        if (!$stmt->execute()) {
            $_SESSION["customer_error"] = $con->errno === 1451 ? "Customer is used on a bill and cannot be deleted" : "Could not delete customer";
        } else {
            $_SESSION["customer_success"] = "Customer deleted";
        }
    }
    customer_redirect($popup, array());
}

if (isset($_POST["save"])) {
    foreach ($fields as $field) {
        $form[$field] = isset($_POST[$field]) ? trim($_POST[$field]) : "";
    }
    $editId = isset($_POST["cust_id"]) ? (int) $_POST["cust_id"] : 0;
    if ($form["customer_name"] === "") {
        $error = "Customer name is required";
    } elseif (strlen($form["customer_name"]) > 50) {
        $error = "Customer name must be 50 characters or less";
    } else {
        $check = $con->prepare("SELECT cust_id FROM customer_master WHERE customer_name = ? AND cust_id <> ? LIMIT 1");
        $check->bind_param("si", $form["customer_name"], $editId);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $error = "Customer already exists";
        } elseif ($editId > 0) {
            $stmt = $con->prepare("UPDATE customer_master SET customer_name = ?, address1 = ?, address2 = ?, address3 = ?, city = ?, state = ?, pincode = ?, contact = ?, email = ?, gst = ?, bank_name = ?, bank_account = ?, bank_ifsc = ? WHERE cust_id = ?");
            $stmt->bind_param(
                "sssssssssssssi",
                $form["customer_name"], $form["address1"], $form["address2"], $form["address3"],
                $form["city"], $form["state"], $form["pincode"], $form["contact"], $form["email"],
                $form["gst"], $form["bank_name"], $form["bank_account"], $form["bank_ifsc"], $editId
            );
            if (!$stmt->execute()) {
                $error = $con->errno === 1062 ? "Customer already exists" : "Could not save customer";
            } else {
                $_SESSION["customer_success"] = "Customer updated";
                customer_redirect($popup, array("saved" => "1"));
            }
        } else {
            $stmt = $con->prepare("INSERT INTO customer_master (customer_name, address1, address2, address3, city, state, pincode, contact, email, gst, bank_name, bank_account, bank_ifsc) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param(
                "sssssssssssss",
                $form["customer_name"], $form["address1"], $form["address2"], $form["address3"],
                $form["city"], $form["state"], $form["pincode"], $form["contact"], $form["email"],
                $form["gst"], $form["bank_name"], $form["bank_account"], $form["bank_ifsc"]
            );
            if (!$stmt->execute()) {
                $error = $con->errno === 1062 ? "Customer already exists" : "Could not save customer";
            } else {
                $_SESSION["customer_success"] = "Customer saved";
                customer_redirect($popup, array("saved" => "1"));
            }
        }
    }
} elseif (isset($_GET["edit"])) {
    $editId = (int) $_GET["edit"];
    $stmt = $con->prepare("SELECT * FROM customer_master WHERE cust_id = ?");
    $stmt->bind_param("i", $editId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if ($row) {
        foreach ($fields as $field) {
            $form[$field] = $row[$field] ?? "";
        }
    } else {
        $editId = 0;
    }
}

if (isset($_SESSION["customer_error"])) {
    $error = $_SESSION["customer_error"];
    unset($_SESSION["customer_error"]);
}
if (isset($_SESSION["customer_success"])) {
    $success = $_SESSION["customer_success"];
    unset($_SESSION["customer_success"]);
}

$list = $con->query("SELECT * FROM customer_master ORDER BY customer_name");
$savedFlag = isset($_GET["saved"]) ? "1" : "0";
$action = "customer-master.php" . ($popup ? "?popup=1" : "");

include(DIR_URL . "includes/header.php");
if (!$popup) {
    include(DIR_URL . "includes/navbar.php");
    include(DIR_URL . "includes/sidebar.php");
}
?>

<main id="main" class="main" <?php echo $popup ? "style=\"margin-left:0;padding-top:20px;\"" : ""; ?>>
  <div class="pagetitle">
    <h1>Customer Master</h1>
    <?php if (!$popup) { ?>
    <nav>
      <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>dashboard.php">Home</a></li>
        <li class="breadcrumb-item active">Customer Master</li>
      </ol>
    </nav>
    <?php } ?>
  </div>

  <section class="section">
    <div class="row">
      <div class="col-lg-12">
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
            <h5 class="card-title"><?php echo $editId > 0 ? "Edit Customer" : "Add Customer"; ?></h5>
            <form class="row g-3" method="post" action="<?php echo purchase_h($action); ?>">
              <?php if ($popup) { ?><input type="hidden" name="popup" value="1"><?php } ?>
              <input type="hidden" name="cust_id" id="cust_id" value="<?php echo (int) $editId; ?>">

              <div class="col-md-6">
                <label for="customer_name" class="form-label">Customer Name</label>
                <input type="text" name="customer_name" id="customer_name" class="form-control" maxlength="50" value="<?php echo purchase_h($form["customer_name"]); ?>" required>
              </div>
              <div class="col-md-6">
                <label for="contact" class="form-label">Contact</label>
                <input type="text" name="contact" id="contact" class="form-control" maxlength="25" value="<?php echo purchase_h($form["contact"]); ?>">
              </div>
              <div class="col-md-4">
                <label for="address1" class="form-label">Address 1</label>
                <input type="text" name="address1" class="form-control" maxlength="30" value="<?php echo purchase_h($form["address1"]); ?>">
              </div>
              <div class="col-md-4">
                <label for="address2" class="form-label">Address 2</label>
                <input type="text" name="address2" class="form-control" maxlength="30" value="<?php echo purchase_h($form["address2"]); ?>">
              </div>
              <div class="col-md-4">
                <label for="address3" class="form-label">Address 3</label>
                <input type="text" name="address3" class="form-control" maxlength="30" value="<?php echo purchase_h($form["address3"]); ?>">
              </div>
              <div class="col-md-4">
                <label for="city" class="form-label">City</label>
                <input type="text" name="city" class="form-control" maxlength="20" value="<?php echo purchase_h($form["city"]); ?>">
              </div>
              <div class="col-md-4">
                <label for="state" class="form-label">State</label>
                <input type="text" name="state" class="form-control" maxlength="30" value="<?php echo purchase_h($form["state"]); ?>">
              </div>
              <div class="col-md-4">
                <label for="pincode" class="form-label">Pincode</label>
                <input type="text" name="pincode" class="form-control" maxlength="6" value="<?php echo purchase_h($form["pincode"]); ?>">
              </div>
              <div class="col-md-4">
                <label for="email" class="form-label">Email</label>
                <input type="text" name="email" class="form-control" maxlength="50" value="<?php echo purchase_h($form["email"]); ?>">
              </div>
              <div class="col-md-4">
                <label for="gst" class="form-label">GST</label>
                <input type="text" name="gst" class="form-control" maxlength="15" value="<?php echo purchase_h($form["gst"]); ?>">
              </div>
              <div class="col-md-4">
                <label for="bank_name" class="form-label">Bank Name</label>
                <input type="text" name="bank_name" class="form-control" maxlength="50" value="<?php echo purchase_h($form["bank_name"]); ?>">
              </div>
              <div class="col-md-6">
                <label for="bank_account" class="form-label">Bank Account Number</label>
                <input type="text" name="bank_account" class="form-control" maxlength="20" value="<?php echo purchase_h($form["bank_account"]); ?>">
              </div>
              <div class="col-md-6">
                <label for="bank_ifsc" class="form-label">IFSC</label>
                <input type="text" name="bank_ifsc" class="form-control" maxlength="15" value="<?php echo purchase_h($form["bank_ifsc"]); ?>">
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
            <h5 class="card-title">Customers</h5>
            <div class="table-responsive">
              <table class="table table-striped table-hover table-bordered datatable">
                <thead>
                  <tr>
                    <th>S.No</th>
                    <th>Customer Name</th>
                    <th>City</th>
                    <th>State</th>
                    <th>Contact</th>
                    <th>GST</th>
                    <th>Action</th>
                  </tr>
                </thead>
                <tbody>
                  <?php if ($list && $list->num_rows > 0) { $i = 1; while ($row = $list->fetch_assoc()) { ?>
                    <tr>
                      <td><?php echo $i++; ?></td>
                      <td><?php echo purchase_h($row["customer_name"]); ?></td>
                      <td><?php echo purchase_h($row["city"]); ?></td>
                      <td><?php echo purchase_h($row["state"]); ?></td>
                      <td><?php echo purchase_h($row["contact"]); ?></td>
                      <td><?php echo purchase_h($row["gst"]); ?></td>
                      <td class="text-nowrap">
                        <a class="btn btn-sm btn-primary" href="customer-master.php?edit=<?php echo (int) $row["cust_id"]; ?><?php echo $popup ? "&popup=1" : ""; ?>">Edit</a>
                        <a class="btn btn-sm btn-danger" href="customer-master.php?delete=<?php echo (int) $row["cust_id"]; ?><?php echo $popup ? "&popup=1" : ""; ?>" onclick="return confirm('Delete this customer?');">Delete</a>
                      </td>
                    </tr>
                  <?php } } else { ?>
                    <tr><td colspan="7" class="text-center">No customers yet</td></tr>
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
  window.opener.postMessage({ type: "master-saved", master: "customer" }, window.location.origin);
}
</script>
<?php } ?>

<?php include(DIR_URL . "includes/footer.php"); ob_end_flush(); ?>
