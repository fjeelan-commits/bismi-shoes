<?php
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/name_masters.php");

header("Content-Type: application/json");

if (!isset($_SESSION["user_name"])) {
    echo json_encode(array("ok" => false, "error" => "Login required"));
    exit;
}

$type = isset($_POST["type"]) ? $_POST["type"] : "";
$q = isset($_POST["q"]) ? trim($_POST["q"]) : "";
$like = "%" . $q . "%";
$rows = array();

if ($type === "supplier") {
    $stmt = $con->prepare("SELECT supp_id AS id, supplier_name AS name, city FROM supplier_master WHERE supplier_name LIKE ? ORDER BY supplier_name LIMIT 40");
    $stmt->bind_param("s", $like);
} elseif ($type === "customer") {
    $stmt = $con->prepare("SELECT cust_id AS id, customer_name AS name, city, gst FROM customer_master WHERE customer_name LIKE ? ORDER BY customer_name LIMIT 40");
    $stmt->bind_param("s", $like);
} else {
    $config = name_master_config($type);
    if (!$config) {
        echo json_encode(array("ok" => false, "error" => "Unknown lookup"));
        exit;
    }
    $table = $config["table"];
    $stmt = $con->prepare("SELECT id, name FROM `$table` WHERE name LIKE ? ORDER BY name LIMIT 40");
    $stmt->bind_param("s", $like);
}

$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $rows[] = array(
        "id" => (int) $row["id"],
        "name" => $row["name"],
        "detail" => isset($row["city"]) ? trim($row["city"] . (isset($row["gst"]) && $row["gst"] !== "" ? " · " . $row["gst"] : "")) : "",
    );
}

echo json_encode(array("ok" => true, "rows" => $rows));
