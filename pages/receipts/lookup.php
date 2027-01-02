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

if ($action === "ledgers") {
    $q = isset($_POST["q"]) ? trim($_POST["q"]) : "";
    $like = "%" . $q . "%";
    $stmt = $con->prepare("SELECT id, name FROM receipt_master WHERE name LIKE ? ORDER BY name LIMIT 30");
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
    $ledgerId = isset($_POST["ledger_id"]) ? (int) $_POST["ledger_id"] : 0;
    $excludeId = isset($_POST["exclude_id"]) ? (int) $_POST["exclude_id"] : 0;
    $onDate = payment_valid_date(isset($_POST["on_date"]) ? $_POST["on_date"] : "");
    echo json_encode(array("ok" => true, "balance" => payment_receipt_balance($con, $ledgerId, $onDate, $excludeId)));
    exit;
}

if ($action === "mode_balance") {
    $mode = payment_parse_mode(isset($_POST["receive_mode"]) ? $_POST["receive_mode"] : (isset($_POST["pay_mode"]) ? $_POST["pay_mode"] : ""));
    $onDate = payment_valid_date(isset($_POST["on_date"]) ? $_POST["on_date"] : "");
    $excludeReceiptId = isset($_POST["exclude_receipt_id"]) ? (int) $_POST["exclude_receipt_id"] : 0;
    if ($mode["through"] === "") {
        echo json_encode(array("ok" => false, "error" => "Choose Cash or a bank"));
        exit;
    }
    $balance = payment_mode_balance($con, $mode["through"], $mode["bank_id"], $onDate, 0, $excludeReceiptId);
    echo json_encode(array("ok" => true, "balance" => $balance));
    exit;
}

if ($action === "books") {
    $excludeReceiptId = isset($_POST["exclude_receipt_id"]) ? (int) $_POST["exclude_receipt_id"] : 0;
    $onDate = payment_valid_date(isset($_POST["on_date"]) ? $_POST["on_date"] : "");
    $books = payment_books($con, 0, $excludeReceiptId, $onDate);
    echo json_encode(array("ok" => true, "cash" => $books["cash"], "bank" => $books["bank"]));
    exit;
}

echo json_encode(array("ok" => false, "error" => "Unknown action"));
