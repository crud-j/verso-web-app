<?php
require_once 'config.php';
$conn = getDbConnection();
$result = $conn->query("SELECT id FROM users WHERE role = 'admin' LIMIT 1");
$admin = $result->fetch_assoc();
if ($admin) {
    echo $admin['id'];
} else {
    echo 'NOT_FOUND';
}
$conn->close();
?>