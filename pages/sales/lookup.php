<?php
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/sales_lib.php");

header("Content-Type: application/json");

if (!isset($_SESSION["user_name"])) {
    echo json_encode(array("ok" => false, "error" => "Login required"));
    exit;
}

$action = isset($_POST["action"]) ? $_POST["action"] : "";

if ($action === "customers") {
    $q = isset($_POST["q"]) ? trim($_POST["q"]) : "";
    $like = "%" . $q . "%";
    $stmt = $con->prepare("SELECT cust_id, customer_name, city, state, gst, contact FROM customer_master WHERE customer_name LIKE ? ORDER BY customer_name LIMIT 30");
    $stmt->bind_param("s", $like);
    $stmt->execute();
    $rows = array();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $rows[] = array(
            "id" => (int) $row["cust_id"],
            "name" => $row["customer_name"],
            "city" => $row["city"],
            "state" => $row["state"],
            "gst" => $row["gst"],
            "contact" => $row["contact"],
        );
    }
    echo json_encode(array("ok" => true, "rows" => $rows));
    exit;
}

if ($action === "salesmen") {
    $q = isset($_POST["q"]) ? trim($_POST["q"]) : "";
    $like = "%" . $q . "%";
    $stmt = $con->prepare("SELECT id, salesman_name, contact FROM salesman_master WHERE salesman_name LIKE ? ORDER BY salesman_name LIMIT 30");
    $stmt->bind_param("s", $like);
    $stmt->execute();
    $rows = array();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $rows[] = array(
            "id" => (int) $row["id"],
            "name" => $row["salesman_name"],
            "contact" => $row["contact"],
        );
    }
    echo json_encode(array("ok" => true, "rows" => $rows));
    exit;
}

if ($action === "items") {
    $barcode = isset($_POST["barcode"]) ? trim($_POST["barcode"]) : "";
    $search = isset($_POST["search"]) ? $_POST["search"] : "";
    $mode = isset($_POST["mode"]) && $_POST["mode"] === "return" ? "return" : "sale";
    $useSearch = ($search === "barcode" || $search === "article");
    if (!$useSearch && $barcode === "") {
        echo json_encode(array("ok" => true, "rows" => array()));
        exit;
    }
    if ($useSearch) {
        $q = isset($_POST["q"]) ? trim($_POST["q"]) : "";
        $like = "%" . $q . "%";
        $column = $search === "article" ? "a.name" : "im.barcode";
        $sql = sales_item_select_sql() . " WHERE " . $column . " LIKE ?";
        if ($mode === "sale") {
            $sql .= " AND COALESCE(st.qty_on_hand, 0) > 0";
        }
        $sql .= " ORDER BY im.barcode, im.id LIMIT 30";
        $stmt = $con->prepare($sql);
        $stmt->bind_param("s", $like);
    } else {
        // $sql = sales_item_select_sql() . " WHERE im.barcode = ?";
        $sql = sales_item_select_sql() . " WHERE im.barcode LIKE ?"." OR a.name LIKE ?";
        if ($mode === "sale") {
            $sql .= " AND st.qty_on_hand > 0";
        }
        $sql .= " ORDER BY im.id LIMIT 30";
        $stmt = $con->prepare($sql);
        $like_barcode = "%" . $barcode . "%";
        $like_article = "%" . $barcode . "%";
        $stmt->bind_param("ss", $like_barcode, $like_article);
        // $stmt->bind_param("s", $barcode);
    }
    $stmt->execute();
    $rows = array();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $row["description"] = sales_describe($row);
        $row["id"] = (int) $row["id"];
        $rows[] = $row;
    }
    echo json_encode(array("ok" => true, "rows" => $rows));
    exit;
}

echo json_encode(array("ok" => false, "error" => "Unknown action"));
