<?php
include("../config/config.php");
include(DIR_URL."database/dbConnection.php");

header("Content-Type: application/json");

if (!isset($_SESSION['user_name'])) {
    echo json_encode(["status" => "error", "message" => "Please login"]);
    exit;
}

$supplierName = isset($_POST['supplier_name']) ? trim($_POST['supplier_name']) : "";
$suppId = isset($_POST['supp_id']) ? (int) $_POST['supp_id'] : 0;

if ($supplierName === "") {
    echo json_encode([
        "status" => "empty",
        "message" => "Supplier name is required"
    ]);
    exit;
}

$stmt = $con->prepare("SELECT supp_id FROM supplier_master WHERE supplier_name = ? AND supp_id <> ? LIMIT 1");
$stmt->bind_param("si", $supplierName, $suppId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    echo json_encode([
        "status" => "exists",
        "message" => "Supplier already exists"
    ]);
    exit;
}

echo json_encode([
    "status" => "ok",
    "message" => ""
]);
