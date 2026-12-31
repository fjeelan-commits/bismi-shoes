<?php
ob_start();
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/purchase_lib.php");
include(DIR_URL . "includes/report_lib.php");
purchase_require_login();

$q = isset($_GET["q"]) ? trim($_GET["q"]) : "";
$sql = "SELECT im.barcode, im.cost, im.picture, st.qty_on_hand,
    b.name AS brand, p.name AS product, a.name AS article, c.name AS color,
    cat.name AS category, s.name AS size, h.name AS hsn, t.name AS tax, m.name AS mrp
    FROM stock st
    JOIN item_master im ON im.id = st.item_id
    JOIN brand_master b ON b.id = im.brand_id
    JOIN product_master p ON p.id = im.product_id
    JOIN article_master a ON a.id = im.article_id
    JOIN color_master c ON c.id = im.color_id
    JOIN category_master cat ON cat.id = im.category_id
    JOIN size_master s ON s.id = im.size_id
    JOIN hsn_master h ON h.id = im.hsn_id
    JOIN tax_master t ON t.id = im.tax_id
    JOIN mrp_master m ON m.id = im.mrp_id";
if ($q !== "") {
    $sql .= " WHERE im.barcode LIKE ? OR b.name LIKE ? OR p.name LIKE ? OR a.name LIKE ?";
}
$sql .= " ORDER BY b.name, p.name, im.barcode, s.name, im.cost";
$stmt = $con->prepare($sql);
if ($q !== "") {
    $like = "%" . $q . "%";
    $stmt->bind_param("ssss", $like, $like, $like, $like);
}
$stmt->execute();
$list = $stmt->get_result();
if (isset($_GET["download"])) {
    $sheet = array(array("Barcode", "Brand", "Product", "Article", "Color", "Category", "Size", "HSN", "Tax", "MRP", "Cost", "Qty"));
    if ($list) {
        while ($row = $list->fetch_assoc()) {
            $sheet[] = array(
                $row["barcode"],
                $row["brand"],
                $row["product"],
                $row["article"],
                $row["color"],
                $row["category"],
                $row["size"],
                $row["hsn"],
                $row["tax"],
                $row["mrp"],
                (float) $row["cost"],
                (float) $row["qty_on_hand"],
            );
        }
    }
    report_xls("Stock.xls", array("Stock" => $sheet));
}
$excelQuery = http_build_query(array("q" => $q, "download" => "1"));

include(DIR_URL . "includes/header.php");
include(DIR_URL . "includes/navbar.php");
include(DIR_URL . "includes/sidebar.php");
?>

<main id="main" class="main">
  <div class="pagetitle">
    <h1>Stock</h1>
    <nav>
      <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>dashboard.php">Home</a></li>
        <li class="breadcrumb-item active">Stock</li>
      </ol>
    </nav>
  </div>
  <section class="section">
    <div class="card">
      <div class="card-body">
        <h5 class="card-title">On hand</h5>
        <form class="row g-2 mb-3" method="get" action="stock-report.php">
          <div class="col-md-4">
            <input type="text" class="form-control" name="q" value="<?php echo purchase_h($q); ?>" placeholder="Barcode, brand, product, or article">
          </div>
          <div class="col-md-3 d-flex align-items-end gap-2">
            <button class="btn btn-primary" type="submit">Search</button>
            <a class="btn btn-outline-primary" href="stock-report.php?<?php echo purchase_h($excelQuery); ?>">Excel</a>
          </div>
        </form>
        <div class="table-responsive">
          <table class="table table-striped table-hover">
            <thead>
              <tr>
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
                <th class="text-end">Cost</th>
                <th class="text-end">Qty</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($list && $list->num_rows > 0) { while ($row = $list->fetch_assoc()) { ?>
                <tr>
                  <td class="item-picture-cell" style="width:1%"><?php echo item_picture_thumb($row["picture"]); ?></td>
                  <td><?php echo purchase_h($row["barcode"]); ?></td>
                  <td><?php echo purchase_h($row["brand"]); ?></td>
                  <td><?php echo purchase_h($row["product"]); ?></td>
                  <td><?php echo purchase_h($row["article"]); ?></td>
                  <td><?php echo purchase_h($row["color"]); ?></td>
                  <td><?php echo purchase_h($row["category"]); ?></td>
                  <td><?php echo purchase_h($row["size"]); ?></td>
                  <td><?php echo purchase_h($row["hsn"]); ?></td>
                  <td><?php echo purchase_h($row["tax"]); ?></td>
                  <td><?php echo purchase_h($row["mrp"]); ?></td>
                  <td class="text-end"><?php echo purchase_h($row["cost"]); ?></td>
                  <td class="text-end"><?php echo purchase_h($row["qty_on_hand"]); ?></td>
                </tr>
              <?php } } else { ?>
                <tr><td colspan="13" class="text-center">No stock yet</td></tr>
              <?php } ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </section>
</main>

<script src="<?php echo BASE_URL; ?>assets/js/item-picture.js?v=2"></script>

<?php include(DIR_URL . "includes/footer.php"); ob_end_flush(); ?>
