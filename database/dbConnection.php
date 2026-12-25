<?php 

session_start();
$hostName = "localhost";
$userName = "root";
$database = "bismi_shoes_db";
$dbPassword = "";

$con = mysqli_connect($hostName,$userName,$dbPassword,$database);

if($con){
    return $con;

}else{
    echo "something went wrong";
}

?>