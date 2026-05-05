<?php
require_once 'config.php';

try {
    $conn = getDbConnection();
    $result = $conn->query("SELECT id, fullname, email, role FROM users WHERE role = 'admin'");
    $admins = $result->fetch_all(MYSQLI_ASSOC);
    $conn->close();
    echo json_encode($admins);
} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
?>