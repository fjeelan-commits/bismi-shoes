<?php

function sales_print_chrome_path() {
    $paths = array(
        "C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe",
        "C:\\Program Files (x86)\\Google\\Chrome\\Application\\chrome.exe",
        "C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe",
        "C:\\Program Files\\Microsoft\\Edge\\Application\\msedge.exe",
    );
    foreach ($paths as $path) {
        if (is_file($path)) {
            return $path;
        }
    }
    return "";
}

function sales_print_printer_name() {
    return "EPSON TM-T(203dpi) Receipt6";
}

function sales_print_work_dir() {
    $dir = "C:\\xampp\\tmp\\bismi-print";
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
    return $dir;
}

function sales_print_token_dir() {
    $dir = sales_print_work_dir() . "\\tokens";
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
    return $dir;
}

function sales_print_token_create($salesId) {
    $salesId = (int) $salesId;
    if ($salesId <= 0) {
        return "";
    }
    sales_print_token_cleanup();
    $token = bin2hex(random_bytes(16));
    $payload = json_encode(array(
        "id" => $salesId,
        "expires" => time() + 120,
    ));
    file_put_contents(sales_print_token_dir() . "\\" . $token . ".json", $payload);
    return $token;
}

function sales_print_token_bill($token) {
    $token = strtolower(trim((string) $token));
    if (!preg_match("/^[a-f0-9]{32}$/", $token)) {
        return 0;
    }
    $path = sales_print_token_dir() . "\\" . $token . ".json";
    if (!is_file($path)) {
        return 0;
    }
    $data = json_decode((string) file_get_contents($path), true);
    if (!is_array($data) || empty($data["id"]) || empty($data["expires"]) || (int) $data["expires"] < time()) {
        @unlink($path);
        return 0;
    }
    return (int) $data["id"];
}

function sales_print_token_delete($token) {
    $token = strtolower(trim((string) $token));
    if (!preg_match("/^[a-f0-9]{32}$/", $token)) {
        return;
    }
    $path = sales_print_token_dir() . "\\" . $token . ".json";
    if (is_file($path)) {
        @unlink($path);
    }
}

function sales_print_token_cleanup() {
    $dir = sales_print_token_dir();
    $files = glob($dir . "\\*.json");
    if (!$files) {
        return;
    }
    foreach ($files as $path) {
        $data = json_decode((string) file_get_contents($path), true);
        if (!is_array($data) || empty($data["expires"]) || (int) $data["expires"] < time()) {
            @unlink($path);
        }
    }
}

function sales_print_run($command, &$output, &$exitCode) {
    $output = array();
    $exitCode = 1;
    exec($command . " 2>&1", $output, $exitCode);
    return $exitCode === 0;
}

function sales_print_render_pdf($salesId, $pdfPath) {
    $chrome = sales_print_chrome_path();
    if ($chrome === "") {
        return array("ok" => false, "error" => "Chrome was not found for receipt printing.");
    }
    $token = sales_print_token_create($salesId);
    if ($token === "") {
        return array("ok" => false, "error" => "Could not start the receipt print job.");
    }
    $profile = sales_print_work_dir() . "\\chrome-profile";
    if (!is_dir($profile)) {
        mkdir($profile, 0777, true);
    }
    if (is_file($pdfPath)) {
        @unlink($pdfPath);
    }
    $url = BASE_URL . "pages/sales/sales-print.php?bare=1&print_token=" . rawurlencode($token);
    $command = escapeshellarg($chrome)
        . " --headless=new --disable-gpu --no-first-run --no-default-browser-check"
        . " --user-data-dir=" . escapeshellarg($profile)
        . " --no-pdf-header-footer"
        . " --virtual-time-budget=12000"
        . " --run-all-compositor-stages-before-draw"
        . " --print-to-pdf=" . escapeshellarg($pdfPath)
        . " " . escapeshellarg($url);
    $output = array();
    $exitCode = 1;
    sales_print_run($command, $output, $exitCode);
    sales_print_token_delete($token);
    $ready = false;
    for ($i = 0; $i < 20; $i++) {
        if (is_file($pdfPath) && filesize($pdfPath) > 500) {
            $ready = true;
            break;
        }
        usleep(250000);
    }
    if (!$ready) {
        return array(
            "ok" => false,
            "error" => "Receipt PDF was not created.",
            "detail" => implode("\n", $output),
        );
    }
    return array("ok" => true, "pdf" => $pdfPath);
}

function sales_print_send_pdf($pdfPath) {
    $script = DIR_URL . "includes\\print_receipt_pdf.ps1";
    $command = "powershell -NoProfile -ExecutionPolicy Bypass -File "
        . escapeshellarg($script)
        . " -PdfPath " . escapeshellarg($pdfPath)
        . " -PrinterName " . escapeshellarg(sales_print_printer_name());
    $output = array();
    $exitCode = 1;
    sales_print_run($command, $output, $exitCode);
    if ($exitCode !== 0) {
        return array(
            "ok" => false,
            "error" => "The receipt printer did not accept the bill.",
            "detail" => implode("\n", $output),
        );
    }
    return array("ok" => true, "detail" => implode("\n", $output));
}

function sales_slip_direct_print($salesId) {
    $salesId = (int) $salesId;
    if ($salesId <= 0) {
        return array("ok" => false, "error" => "Sales bill was not found.");
    }
    @set_time_limit(120);
    $pdfPath = sales_print_work_dir() . "\\slip-" . $salesId . "-" . time() . ".pdf";
    $rendered = sales_print_render_pdf($salesId, $pdfPath);
    if (empty($rendered["ok"])) {
        return $rendered;
    }
    $printed = sales_print_send_pdf($pdfPath);
    if (is_file($pdfPath)) {
        @unlink($pdfPath);
    }
    return $printed;
}
