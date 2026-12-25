<?php
include("./config/config.php");
include(DIR_URL."database/dbConnection.php");
include(DIR_URL."includes/header.php");
if (!isset($_SESSION['user_name'])) {
  header("Location: ".BASE_URL);
  exit();
}
 ?>
  <main>
    <div class="container">

      <section class="section error-404 min-vh-100 d-flex flex-column align-items-center justify-content-center">
        
        <h2>You Are Already Logged In</h2>
        <a class="btn" href="<?php echo BASE_URL; ?>dashboard.php">Back To Home</a>
        <img src="<?php echo BASE_URL; ?>assets/img/not-found.svg" class="img-fluid py-5" alt="Page Not Found">
        <div class="credits">
          <!-- All the links in the footer should remain intact. -->
          <!-- You can delete the links only if you purchased the pro version. -->
          <!-- Licensing information: https://bootstrapmade.com/license/ -->
          <!-- Purchase the pro version with working PHP/AJAX contact form: https://bootstrapmade.com/nice-admin-bootstrap-admin-html-template/ -->
          
        </div>
      </section>

    </div>
  </main><!-- End #main -->
