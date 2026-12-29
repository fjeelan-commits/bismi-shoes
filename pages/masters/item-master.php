<?php
ob_start();
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/purchase_lib.php");
purchase_require_login();

function item_h($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

$error = "";
$success = "";
$view = null;

if (isset($_GET["delete"])) {
    $deleteId = (int) $_GET["delete"];
    if ($deleteId > 0) {
        $used = $con->prepare("SELECT COUNT(*) AS total FROM purchase_items WHERE item_id = ?");
        $used->bind_param("i", $deleteId);
        $used->execute();
        $usedCount = (int) $used->get_result()->fetch_assoc()["total"];
        $sold = $con->prepare("SELECT COUNT(*) AS total FROM sales_lines WHERE item_id = ?");
        $sold->bind_param("i", $deleteId);
        $sold->execute();
        $soldCount = (int) $sold->get_result()->fetch_assoc()["total"];
        $stock = $con->prepare("SELECT qty_on_hand FROM stock WHERE item_id = ?");
        $stock->bind_param("i", $deleteId);
        $stock->execute();
        $stockRow = $stock->get_result()->fetch_assoc();
        $qtyOnHand = $stockRow ? (float) $stockRow["qty_on_hand"] : 0;
        if ($usedCount > 0 || $soldCount > 0 || $qtyOnHand > 0) {
            $_SESSION["item_error"] = "This item is used on a purchase or sale, or still has stock, and cannot be deleted";
        } else {
            $con->begin_transaction();
            $clearStock = $con->prepare("DELETE FROM stock WHERE item_id = ?");
            $clearStock->bind_param("i", $deleteId);
            $clearItem = $con->prepare("DELETE FROM item_master WHERE id = ?");
            $clearItem->bind_param("i", $deleteId);
            if ($clearStock->execute() && $clearItem->execute()) {
                $con->commit();
                $_SESSION["item_success"] = "Item deleted";
            } else {
                $con->rollback();
                $_SESSION["item_error"] = "Could not delete the item";
            }
        }
    }
    header("Location: " . BASE_URL . "pages/masters/item-master.php");
    exit;
}

if (isset($_GET["id"])) {
    $itemId = (int) $_GET["id"];
    $stmt = $con->prepare(purchase_item_select_sql() . " WHERE im.id = ?");
    $stmt->bind_param("i", $itemId);
    $stmt->execute();
    $view = $stmt->get_result()->fetch_assoc();
}

if (isset($_SESSION["item_error"])) {
    $error = $_SESSION["item_error"];
    unset($_SESSION["item_error"]);
}
if (isset($_SESSION["item_success"])) {
    $success = $_SESSION["item_success"];
    unset($_SESSION["item_success"]);
}

$list = $con->query(purchase_item_select_sql() . " ORDER BY b.name, p.name, im.barcode, im.id");

include(DIR_URL . "includes/header.php");
include(DIR_URL . "includes/navbar.php");
include(DIR_URL . "includes/sidebar.php");
?>

<main id="main" class="main">
  <div class="pagetitle">
    <h1>Item Master</h1>
    <nav>
      <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>dashboard.php">Home</a></li>
        <li class="breadcrumb-item active">Item Master</li>
      </ol>
    </nav>
  </div>
  <section class="section">
    <?php if ($success !== "") { ?>
      <div class="alert alert-success bg-success text-light border-0 alert-dismissible fade show" role="alert">
        <?php echo item_h($success); ?>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></button>
      </div>
    <?php } ?>
    <?php if ($error !== "") { ?>
      <div class="alert alert-danger bg-danger text-light border-0 alert-dismissible fade show" role="alert">
        <?php echo item_h($error); ?>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></button>
      </div>
    <?php } ?>

    <?php if ($view) { ?>
      <div class="card">
        <div class="card-body">
          <h5 class="card-title">Item <?php echo (int) $view["id"]; ?></h5>
          <div class="d-inline-block mb-3">
            <?php echo item_picture_url($view["picture"]) !== "" ? item_picture_thumb($view["picture"], "item-thumb-detail") : "<span class=\"text-muted small\">No picture</span>"; ?>
          </div>
          <div class="row g-2">
            <?php
            $fields = array("barcode" => "Barcode", "brand" => "Brand", "product" => "Product", "article" => "Article", "color" => "Color", "category" => "Category", "size" => "Size", "hsn" => "HSN", "tax" => "Tax", "mrp" => "MRP", "cost" => "Cost", "selling_price" => "Selling Price");
            foreach ($fields as $key => $fieldLabel) { ?>
              <div class="col-md-3"><strong><?php echo item_h($fieldLabel); ?>:</strong> <?php echo item_h($view[$key]); ?></div>
            <?php } ?>
          </div>
          <a class="btn btn-secondary mt-3" href="item-master.php">Back to list</a>
        </div>
      </div>
    <?php } ?>

    <div class="card">
      <div class="card-body">
        <h5 class="card-title">Items</h5>
        <p class="text-muted small">Items are created from Purchase Entry when a barcode and its brand, product, article, color, category, size, HSN, tax, MRP, and cost are saved together.</p>
        <div class="table-responsive">
          <table class="table table-striped table-hover table-bordered">
            <thead>
              <tr>
                <th>ID</th>
                <th>Picture</th>
                <th>Barcode</th>
                <th>Brand</th>
                <th>Product</th>
                <th>Article</th>
                <th>Color</th>
                <th>Category</th>
                <th>Size</th>
                <th>HSN</th>
                <th>Tax</th>
                <th>MRP</th>
                <th>Cost</th>
                <th>Selling Price</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($list && $list->num_rows > 0) { while ($row = $list->fetch_assoc()) { ?>
                <tr>
                  <td><?php echo (int) $row["id"]; ?></td>
                  <td class="item-picture-cell"><?php echo item_picture_thumb($row["picture"]); ?></td>
                  <td><?php echo item_h($row["barcode"]); ?></td>
                  <td><?php echo item_h($row["brand"]); ?></td>
                  <td><?php echo item_h($row["product"]); ?></td>
                  <td><?php echo item_h($row["article"]); ?></td>
                  <td><?php echo item_h($row["color"]); ?></td>
                  <td><?php echo item_h($row["category"]); ?></td>
                  <td><?php echo item_h($row["size"]); ?></td>
                  <td><?php echo item_h($row["hsn"]); ?></td>
                  <td><?php echo item_h($row["tax"]); ?></td>
                  <td><?php echo item_h($row["mrp"]); ?></td>
                  <td><?php echo item_h($row["cost"]); ?></td>
                  <td><?php echo item_h($row["selling_price"]); ?></td>
                  <td>
                    <a class="btn btn-sm btn-primary" href="item-master.php?id=<?php echo (int) $row["id"]; ?>">Open</a>
                    <a class="btn btn-sm btn-danger" href="item-master.php?delete=<?php echo (int) $row["id"]; ?>" onclick="return confirm('Delete this item?');">Delete</a>
                  </td>
                </tr>
              <?php } } else { ?>
                <tr><td colspan="15" class="text-center">No items yet</td></tr>
              <?php } ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </section>
</main>

<script src="<?php echo BASE_URL; ?>assets/js/item-picture.js?v=1"></script>

<?php include(DIR_URL . "includes/footer.php"); ob_end_flush(); ?>
