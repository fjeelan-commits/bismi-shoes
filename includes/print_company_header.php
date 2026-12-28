<?php
if (!function_exists("print_company_h")) {
    function print_company_h($value) {
        return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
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
?>
          <img class="<?php echo $printLogoClass; ?>" src="<?php echo print_company_h(BASE_URL . "assets/img/state_of_joy.jpg"); ?>" alt="<?php echo print_company_h($printCompanyName); ?>">
          <?php if ($printShortName !== "") { ?>
            <p class="company-short-name"><?php echo print_company_h($printShortName); ?></p>
          <?php } ?>
          <?php if ($company) { ?>
            <p><?php echo print_company_h(trim($company["address1"] . ", " . $company["address2"] . ", " . $company["address3"], " ,")); ?></p>
            <p><?php echo print_company_h(trim($company["city"] . ", " . $company["state"] . " - " . $company["pincode"], " ,-")); ?></p>
            <p>GSTIN: <?php echo print_company_h($company["gst"]); ?></p>
            <?php if (trim((string) $company["contact"]) !== "") { ?>
              <p><?php echo print_company_h($company["contact"]); ?></p>
            <?php } ?>
          <?php } ?>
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
    width: 52px;
    height: 52px;
    margin: 0 auto 4px;
  }
  .company-short-name { font-size: 1.05rem; font-weight: 500; margin: 0.15rem 0 0.2rem; }
  @media print {
    .company-print-logo {
      -webkit-print-color-adjust: exact;
      print-color-adjust: exact;
    }
  }
</style>
