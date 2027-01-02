<?php
if (!function_exists("print_company_h")) {
    function print_company_h($value) {
        return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
    }
}

if (!function_exists("print_company_phone")) {
    function print_company_phone($contact) {
        $raw = trim((string) $contact);
        $digits = preg_replace("/\D+/", "", $raw);
        if (strlen($digits) === 10) {
            return "+91 " . $digits;
        }
        if (strlen($digits) === 12 && strpos($digits, "91") === 0) {
            return "+91 " . substr($digits, 2);
        }
        return $raw;
    }
}

if (!function_exists("print_company_state_code")) {
    function print_company_state_code($state, $gstin) {
        $gstin = strtoupper(trim((string) $gstin));
        if (preg_match("/^(\d{2})/", $gstin, $match)) {
            return $match[1];
        }
        $key = strtolower(trim(preg_replace("/\s+/", " ", (string) $state)));
        if ($key === "tn" || $key === "tamilnadu" || $key === "tamil nadu") {
            return "33";
        }
        return "";
    }
}

$printCompanyVariant = isset($printCompanyVariant) ? $printCompanyVariant : "a4";
$printFallbackName = $printCompanyVariant === "slip" ? "BISMI SHOES" : "Bismi Shoes";
$printCompanyName = ($company && trim((string) $company["company_name"]) !== "")
    ? $company["company_name"]
    : $printFallbackName;
$printShortName = ($company && isset($company["short_name"])) ? trim((string) $company["short_name"]) : "";
$printLogoClass = $printCompanyVariant === "slip" ? "company-print-logo company-print-logo-slip" : "company-print-logo";

if ($printCompanyVariant === "slip") {
    $printStateName = ($company && trim((string) $company["state"]) !== "") ? trim((string) $company["state"]) : "Tamil Nadu";
    $printGstin = ($company && isset($company["gst"])) ? trim((string) $company["gst"]) : "";
    $printStateCode = isset($printStateCode) ? trim((string) $printStateCode) : "";
    if ($printStateCode === "") {
        $printStateCode = print_company_state_code($printStateName, $printGstin);
    }
    $printCityLine = "";
    if ($company) {
        $printCity = trim((string) $company["city"]);
        $printPincode = trim((string) $company["pincode"]);
        if ($printCity !== "" && $printPincode !== "") {
            $printCityLine = $printCity . " - " . $printPincode;
        } else {
            $printCityLine = trim($printCity . " " .  $printPincode);
        }
    }
?>
          <img class="<?php echo $printLogoClass; ?>" src="<?php echo print_company_h(BASE_URL . "assets/img/state_of_joy_slip.png"); ?>" alt="<?php echo print_company_h($printCompanyName); ?>">
          <p class="company-print-name"><?php echo print_company_h($printCompanyName); ?></p>
          <?php if ($company) { ?>
            <?php foreach (array("address1", "address2", "address3") as $addressKey) { ?>
              <?php if (trim((string) $company[$addressKey]) !== "") { ?>
                <p><?php echo print_company_h($company[$addressKey]); ?>
              <?php } ?>
            <?php } ?>
            <?php echo ", ". $printCity . " - " . substr($printPincode,"-2"); ?></p>
            
            <!-- <?php if ($printCityLine !== "") { ?>
              <p><?php echo print_company_h($printCityLine); ?></p>
            <?php } ?> -->
            <?php if (trim((string) $company["contact"]) !== "") { ?>
              <p>Ph: <?php echo print_company_h(print_company_phone($company["contact"])); ?></p>
            <?php } ?>
            <?php if ($printGstin !== "") { ?>
              <p>GSTIN: <?php echo print_company_h($printGstin); ?></p>
            <?php } ?>
            <p>State: <?php echo print_company_h($printStateName); ?><?php if ($printStateCode !== "") { ?>, State code: <?php echo print_company_h($printStateCode); ?><?php } ?></p>
          <?php } ?>
          <p class="pos-invoice-title">POS INVOICE</p>
<?php
} else {
?>
            <img class="<?php echo $printLogoClass; ?>" src="<?php echo print_company_h(BASE_URL . "assets/img/state_of_joy.jpg"); ?>" alt="<?php echo print_company_h($printCompanyName); ?>">
            <?php if ($printShortName !== "") { ?>
              <div class="company-short-name"><?php echo print_company_h($printShortName); ?></div>
            <?php } ?>
            <?php if ($company) { ?>
              <div><?php echo print_company_h(trim($company["address1"] . ", " . $company["address2"] . ", " . $company["address3"], " ,")); ?></div>
              <div><?php echo print_company_h($company["city"] . ", " . $company["state"] . " - " . $company["pincode"]); ?></div>
              <div>GST: <?php echo print_company_h($company["gst"]); ?> | <?php echo print_company_h($company["contact"]); ?></div>
            <?php } ?>
<?php
}
?>
<style>
  .company-print-logo {
    display: block;
    width: 96px;
    height: 96px;
    margin: 0 auto 0.4rem;
    object-fit: contain;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
  }
  .company-print-logo-slip {
    width: 88px;
    height: 88px;
    margin: 0 auto 4px;
  }
  .company-short-name { font-size: 1.05rem; font-weight: 500; margin: 0.15rem 0 0.2rem; }
  .company-print-name { font-size: 20px; font-weight: 700; margin: 2px 0; }
  .pos-invoice-title { font-size: 16px; font-weight: 700; letter-spacing: 0.04em; margin: 4px 0 0; }
  @media print {
    .company-print-logo {
      -webkit-print-color-adjust: exact;
      print-color-adjust: exact;
    }
  }
</style>
