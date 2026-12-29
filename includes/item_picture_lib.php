<?php

define("ITEM_PICTURE_MAX_BYTES", 5 * 1024 * 1024);

function item_picture_dir() {
    return DIR_URL . "uploads/items/";
}

function item_picture_valid_name($name) {
    return is_string($name) && preg_match("/^[a-f0-9]{40}\.(jpg|png|gif|webp)$/", $name) === 1;
}

function item_picture_exists($name) {
    return item_picture_valid_name($name) && is_file(item_picture_dir() . $name);
}

function item_picture_url($name) {
    return item_picture_valid_name($name) ? BASE_URL . "uploads/items/" . $name : "";
}

// Stores image bytes once per unique content. Returns array("ok", "name" | "error").
function item_picture_store($bytes) {
    $length = strlen($bytes);
    if ($length === 0) {
        return array("ok" => false, "error" => "The picture is empty");
    }
    if ($length > ITEM_PICTURE_MAX_BYTES) {
        return array("ok" => false, "error" => "The picture must be 5 MB or smaller");
    }
    $types = array(IMAGETYPE_JPEG => "jpg", IMAGETYPE_PNG => "png", IMAGETYPE_GIF => "gif", IMAGETYPE_WEBP => "webp");
    $info = @getimagesizefromstring($bytes);
    if (!$info || !isset($types[$info[2]])) {
        return array("ok" => false, "error" => "Choose a JPG, PNG, GIF or WebP picture");
    }
    $dir = item_picture_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        return array("ok" => false, "error" => "Could not create the picture folder");
    }
    $name = sha1($bytes) . "." . $types[$info[2]];
    $path = $dir . $name;
    if (is_file($path)) {
        // Keep a reused file out of the cleanup window until the bill is saved.
        @touch($path);
    } elseif (@file_put_contents($path, $bytes, LOCK_EX) !== $length) {
        @unlink($path);
        return array("ok" => false, "error" => "Could not store the picture");
    }
    return array("ok" => true, "name" => $name);
}

// Removes pictures no item uses and that have been untouched for over a day.
function item_picture_cleanup($con) {
    $files = glob(item_picture_dir() . "*.*");
    if (!$files) {
        return;
    }
    $cutoff = time() - 86400;
    $stale = array();
    foreach ($files as $file) {
        $name = basename($file);
        if (item_picture_valid_name($name) && filemtime($file) < $cutoff) {
            $stale[$name] = $file;
        }
    }
    if (!$stale) {
        return;
    }
    $result = $con->query("SELECT DISTINCT picture FROM item_master WHERE picture IS NOT NULL");
    if (!$result) {
        return;
    }
    while ($row = $result->fetch_row()) {
        unset($stale[$row[0]]);
    }
    foreach ($stale as $file) {
        @unlink($file);
    }
}

// Read-only thumbnail; clicking it opens the shared preview.
function item_picture_thumb($name, $class = "item-thumb") {
    $url = item_picture_url($name);
    if ($url === "") {
        return "<span class=\"item-thumb-empty\" title=\"No picture\">&ndash;</span>";
    }
    return "<button type=\"button\" class=\"item-picture-view\" title=\"View picture\" aria-label=\"View picture\">"
        . "<img class=\"" . htmlspecialchars($class, ENT_QUOTES, "UTF-8") . "\" loading=\"lazy\" alt=\"Item picture\" src=\""
        . htmlspecialchars($url, ENT_QUOTES, "UTF-8") . "\"></button>";
}
