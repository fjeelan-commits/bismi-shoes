<?php
include("../config/config.php");
include(DIR_URL."database/dbConnection.php");

unset($_SESSION['id']);
unset($_SESSION['user_id']);
unset($_SESSION['user_name']);
unset($_SESSION['user_password']);
session_destroy();

header("Location:".BASE_URL)

?>