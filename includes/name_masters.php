<?php

function name_master_map() {
    return array(
        "brand" => array("table" => "brand_master", "label" => "Brand"),
        "product" => array("table" => "product_master", "label" => "Product"),
        "article" => array("table" => "article_master", "label" => "Article"),
        "color" => array("table" => "color_master", "label" => "Color"),
        "category" => array("table" => "category_master", "label" => "Category"),
        "size" => array("table" => "size_master", "label" => "Size"),
        "hsn" => array("table" => "hsn_master", "label" => "HSN"),
        "tax" => array("table" => "tax_master", "label" => "Tax"),
        "mrp" => array("table" => "mrp_master", "label" => "MRP"),
    );
}

function name_master_config($type) {
    $map = name_master_map();
    return isset($map[$type]) ? $map[$type] : null;
}
