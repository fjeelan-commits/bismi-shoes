<?php
ob_start();
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
require_once DIR_URL . "includes/purchase_import_lib.php";

function import_reply($payload) {
    ob_clean();
    header("Content-Type: application/json");
    echo json_encode($payload);
    exit;
}

function import_uploaded($field) {
    $file = isset($_FILES[$field]) ? $_FILES[$field] : null;
    if (!$file || is_array($file["error"])) {
        throw new RuntimeException("Choose a file, or check that it is small enough to upload");
    }
    if ($file["error"] === UPLOAD_ERR_INI_SIZE || $file["error"] === UPLOAD_ERR_FORM_SIZE) {
        throw new RuntimeException("The file is too large to upload");
    }
    if ($file["error"] !== UPLOAD_ERR_OK || !is_uploaded_file($file["tmp_name"])) {
        throw new RuntimeException("The file could not be uploaded");
    }
    return $file;
}

if (!isset($_SESSION["user_name"])) {
    import_reply(array("ok" => false, "error" => "Login required"));
}
session_write_close();

$action = isset($_POST["action"]) && is_string($_POST["action"]) ? $_POST["action"] : "";
$supplierId = isset($_POST["supplier_id"]) ? (int) $_POST["supplier_id"] : 0;

try {
    if ($action === "picture") {
        $file = import_uploaded("picture");
        if ($file["size"] > ITEM_PICTURE_MAX_BYTES) {
            throw new RuntimeException("The picture must be 5 MB or smaller");
        }
        item_picture_cleanup($con);
        import_reply(item_picture_store((string) file_get_contents($file["tmp_name"])));
    }

    if ($action === "import") {
        $file = import_uploaded("file");
        $ext = strtolower(pathinfo($file["name"], PATHINFO_EXTENSION));
        if ($ext === "xls") {
            throw new RuntimeException("Old .xls files are not supported. Open the file in Excel and save it as .xlsx");
        }
        if ($ext !== "xlsx") {
            throw new RuntimeException("Only Excel (.xlsx) files can be imported");
        }
        if ($file["size"] > PURCHASE_IMPORT_MAX_FILE) {
            throw new RuntimeException("The Excel file must be 30 MB or smaller");
        }
        item_picture_cleanup($con);
        $result = purchase_import_file($con, $file["tmp_name"]);
        $result["charges"] = purchase_import_charges($con, $supplierId, $result["taxes"], $result["roundoff"]);
        import_reply($result);
    }

    if ($action === "charges") {
        $taxes = isset($_POST["taxes"]) && is_string($_POST["taxes"]) ? json_decode($_POST["taxes"], true) : array();
        $roundoff = isset($_POST["roundoff"]) && is_string($_POST["roundoff"]) ? $_POST["roundoff"] : "0";
        import_reply(array("ok" => true, "charges" => purchase_import_charges($con, $supplierId, is_array($taxes) ? $taxes : array(), $roundoff)));
    }

    import_reply(array("ok" => false, "error" => isset($_SERVER["CONTENT_LENGTH"]) && (int) $_SERVER["CONTENT_LENGTH"] > 0 ? "The file is too large to upload" : "Unknown action"));
} catch (mysqli_sql_exception $e) {
    error_log($e->getMessage());
    import_reply(array("ok" => false, "error" => "A database error stopped the import"));
} catch (RuntimeException $e) {
    import_reply(array("ok" => false, "error" => $e->getMessage()));
} catch (Throwable $e) {
    error_log($e->getMessage());
    import_reply(array("ok" => false, "error" => "This file could not be processed"));
}
