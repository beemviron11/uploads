<?php
include 'config.php';
session_destroy();
header("Location: tenant_login.php");
exit();
?>