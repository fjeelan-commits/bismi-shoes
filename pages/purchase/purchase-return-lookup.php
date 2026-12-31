<?php
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/purchase_return_lib.php");

header("Content-Type: application/json");

if (!isset($_SESSION["user_name"])) {
    echo json_encode(array("ok" => false, "error" => "Login required"));
    exit;
}

$schemaError = purchase_return_ensure_schema($con);
if ($schemaError !== "") {
    echo json_encode(array("ok" => false, "error" => $schemaError));
    exit;
}

$action = isset($_POST["action"]) ? $_POST["action"] : "";
$returnId = isset($_POST["return_id"]) ? (int) $_POST["return_id"] : 0;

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

if ($action === "itemmaster") {
    $q = isset($_POST["q"]) ? trim($_POST["q"]) : "";
    $search = isset($_POST["search"]) && $_POST["search"] === "article" ? "article" : "barcode";
    $rows = purchase_return_lookup_items($con, $returnId, $q, true, $search);
    echo json_encode(array("ok" => true, "rows" => $rows));
    exit;
}

if ($action === "items") {
    $barcode = isset($_POST["barcode"]) ? trim($_POST["barcode"]) : "";
    if ($barcode === "") {
        echo json_encode(array("ok" => true, "rows" => array()));
        exit;
    }
    $rows = purchase_return_lookup_items($con, $returnId, $barcode, false);
    echo json_encode(array("ok" => true, "rows" => $rows));
    exit;
}

echo json_encode(array("ok" => false, "error" => "Unknown action"));
