<?php
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/purchase_lib.php");

header("Content-Type: application/json");

if (!isset($_SESSION["user_name"])) {
    echo json_encode(array("ok" => false, "error" => "Login required"));
    exit;
}

$action = isset($_POST["action"]) ? $_POST["action"] : "";

if ($action === "suppliers") {
    $q = isset($_POST["q"]) ? trim($_POST["q"]) : "";
    $like = "%" . $q . "%";
    $stmt = $con->prepare("SELECT supp_id, supplier_name, city, contact FROM supplier_master WHERE supplier_name LIKE ? ORDER BY supplier_name LIMIT 30");
    $stmt->bind_param("s", $like);
    $stmt->execute();
    $rows = array();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $rows[] = array(
            "id" => (int) $row["supp_id"],
            "name" => $row["supplier_name"],
            "city" => $row["city"],
            "contact" => $row["contact"],
        );
    }
    echo json_encode(array("ok" => true, "rows" => $rows));
    exit;
}

if ($action === "addless") {
    $q = isset($_POST["q"]) ? trim($_POST["q"]) : "";
    $type = isset($_POST["ledger_type"]) ? $_POST["ledger_type"] : "all";
    $like = "%" . $q . "%";
    if ($type === "add" || $type === "less") {
        $stmt = $con->prepare("SELECT id, description, ledger_type FROM addless_master WHERE description LIKE ? AND ledger_type = ? ORDER BY description LIMIT 30");
        $stmt->bind_param("ss", $like, $type);
    } else {
        $stmt = $con->prepare("SELECT id, description, ledger_type FROM addless_master WHERE description LIKE ? ORDER BY description LIMIT 30");
        $stmt->bind_param("s", $like);
    }
    $stmt->execute();
    $rows = array();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $rows[] = array(
            "id" => (int) $row["id"],
            "description" => $row["description"],
            "ledger_type" => $row["ledger_type"],
        );
    }
    echo json_encode(array("ok" => true, "rows" => $rows));
    exit;
}

if ($action === "names") {
    $key = isset($_POST["master"]) ? $_POST["master"] : "";
    $config = name_master_config($key);
    if (!$config) {
        echo json_encode(array("ok" => false, "error" => "Unknown lookup"));
        exit;
    }
    $q = isset($_POST["q"]) ? trim($_POST["q"]) : "";
    $like = "%" . $q . "%";
    $table = $config["table"];
    $stmt = $con->prepare("SELECT id, name FROM `$table` WHERE name LIKE ? ORDER BY name LIMIT 40");
    $stmt->bind_param("s", $like);
    $stmt->execute();
    $rows = array();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $rows[] = array(
            "id" => (int) $row["id"],
            "name" => $row["name"],
        );
    }
    echo json_encode(array("ok" => true, "rows" => $rows));
    exit;
}

if ($action === "itemmaster") {
    $q = isset($_POST["q"]) ? trim($_POST["q"]) : "";
    $like = "%" . $q . "%";
    $stmt = $con->prepare(purchase_item_select_sql() . " WHERE im.barcode LIKE ? ORDER BY im.barcode, im.id LIMIT 40");
    $stmt->bind_param("s", $like);
    $stmt->execute();
    $rows = array();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $row["id"] = (int) $row["id"];
        $rows[] = $row;
    }
    echo json_encode(array("ok" => true, "rows" => $rows));
    exit;
}

if ($action === "ensure") {
    $key = isset($_POST["master"]) ? $_POST["master"] : "";
    $made = purchase_ensure_name($con, $key, isset($_POST["name"]) ? $_POST["name"] : "");
    echo json_encode($made);
    exit;
}

if ($action === "items") {
    $barcode = isset($_POST["barcode"]) ? trim($_POST["barcode"]) : "";
    if ($barcode === "") {
        echo json_encode(array("ok" => true, "rows" => array()));
        exit;
    }
    $stmt = $con->prepare(purchase_item_select_sql() . " WHERE im.barcode = ? ORDER BY im.id LIMIT 30");
    $stmt->bind_param("s", $barcode);
    $stmt->execute();
    $rows = array();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    echo json_encode(array("ok" => true, "rows" => $rows));
    exit;
}

if ($action === "peek") {
    $barcode = isset($_POST["barcode"]) ? trim($_POST["barcode"]) : "";
    $keys = array("brand", "product", "article", "color", "category", "size", "hsn", "tax", "mrp");
    $ids = array();
    foreach ($keys as $key) {
        $config = name_master_config($key);
        $name = isset($_POST[$key]) ? trim($_POST[$key]) : "";
        if ($barcode === "" || !$config || $name === "") {
            echo json_encode(array("ok" => true, "id" => null));
            exit;
        }
        $id = purchase_find_name_id($con, $config["table"], $name);
        if ($id <= 0) {
            echo json_encode(array("ok" => true, "id" => null));
            exit;
        }
        $ids[$key] = $id;
    }
    $cost = purchase_money(isset($_POST["cost"]) ? $_POST["cost"] : "");
    if ($cost === null) {
        echo json_encode(array("ok" => true, "id" => null));
        exit;
    }
    $itemId = 0;
    $purchaseId = isset($_POST["purchase_id"]) ? (int) $_POST["purchase_id"] : 0;
    $savedLineId = isset($_POST["saved_line_id"]) ? (int) $_POST["saved_line_id"] : 0;
    if ($purchaseId > 0 && $savedLineId > 0) {
        $savedLines = purchase_saved_lines($con, $purchaseId, $savedLineId);
        if (isset($savedLines[$savedLineId])) {
            $itemId = purchase_kept_item_id($savedLines[$savedLineId], $barcode, $ids, $cost);
        }
    }
    if ($itemId === 0) {
        $itemId = purchase_find_item_id($con, $barcode, $ids, $cost);
    }
    echo json_encode(array("ok" => true, "id" => $itemId > 0 ? $itemId : null, "picture" => $itemId > 0 ? purchase_item_picture($con, $itemId) : ""));
    exit;
}

echo json_encode(array("ok" => false, "error" => "Unknown action"));
