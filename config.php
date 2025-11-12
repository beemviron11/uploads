<?php
session_start();

$host = 'localhost';
$dbname = 'dorm_billing';
$username = 'root';
$password = ''; // ใส่รหัสผ่านถ้ามี

try {
    $conn = new mysqli($host, $username, $password, $dbname);
    if ($conn->connect_error) {
        error_log("Debug: Database connection failed - " . $conn->connect_error);
        die("Connection failed: " . $conn->connect_error);
    }
    error_log("Debug: Database connection successful");
} catch (Exception $e) {
    error_log("Debug: Exception - " . $e->getMessage());
    die("Connection failed: " . $e->getMessage());
}
?>