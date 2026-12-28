<?php
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/payment_lib.php");

header("Content-Type: application/json");

if (!isset($_SESSION["user_name"])) {
    echo json_encode(array("ok" => false, "error" => "Login required"));
    exit;
}

$schemaError = payment_ensure_schema($con);
if ($schemaError !== "") {
    echo json_encode(array("ok" => false, "error" => $schemaError));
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

if ($action === "expenses") {
    $q = isset($_POST["q"]) ? trim($_POST["q"]) : "";
    $like = "%" . $q . "%";
    $stmt = $con->prepare("SELECT id, name FROM expense_master WHERE name LIKE ? ORDER BY name LIMIT 30");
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

if ($action === "balance") {
    $partyType = isset($_POST["party_type"]) && $_POST["party_type"] === "expense" ? "expense" : "supplier";
    $partyId = isset($_POST["party_id"]) ? (int) $_POST["party_id"] : 0;
    $excludeId = isset($_POST["exclude_id"]) ? (int) $_POST["exclude_id"] : 0;
    $onDate = payment_valid_date(isset($_POST["on_date"]) ? $_POST["on_date"] : "");
    if ($partyType === "expense") {
        $balance = payment_expense_balance($con, $partyId, $onDate, $excludeId);
    } else {
        $balance = payment_supplier_balance($con, $partyId, $excludeId);
    }
    echo json_encode(array("ok" => true, "balance" => $balance));
    exit;
}

if ($action === "books") {
    $excludePaymentId = isset($_POST["exclude_payment_id"]) ? (int) $_POST["exclude_payment_id"] : 0;
    $excludeReceiptId = isset($_POST["exclude_receipt_id"]) ? (int) $_POST["exclude_receipt_id"] : 0;
    $books = payment_books($con, $excludePaymentId, $excludeReceiptId);
    echo json_encode(array("ok" => true, "cash" => $books["cash"], "bank" => $books["bank"]));
    exit;
}

echo json_encode(array("ok" => false, "error" => "Unknown action"));
