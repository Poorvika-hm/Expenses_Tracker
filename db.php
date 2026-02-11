<?php
$servername = "localhost";
$username = "root";
$password = "";
$database = "Expenses_tracker"; // <-- your DB name

$conn = mysqli_connect($servername, $username, $password, $database);

if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
}
?>