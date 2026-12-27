<?php
include("../config/config.php");
include(DIR_URL."database/dbConnection.php");


if(isset($_POST['login'])){
    extract($_POST);
    
    $query = "SELECT*FROM login_master
             WHERE user_name = '$username' AND user_password = '$userpassword'";

    $result = $con->query($query);
    if($result->num_rows > 0){
        $data = $result->fetch_assoc();
        $_SESSION['user_tb_id'] = $data['id'];
        $_SESSION['user_id'] = $data['user_id']; 
        $_SESSION['user_name'] = $data['user_name'];
        $_SESSION['user_password'] = $data['user_password'];
        $_SESSION["success_notification"] = "Welcome To Gsoft Technologies";
       header("Location: ".BASE_URL."dashboard.php");
    }else{

        $_SESSION['failure_notification'] = "User Does Not Exist";
        header("Location: ".BASE_URL);
    }
}

?>