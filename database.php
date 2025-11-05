<?php
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "attendance_system"; // your correct database name

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}
?>
