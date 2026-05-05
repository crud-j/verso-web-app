<?php
require_once __DIR__ . '/backend/config.php';

try {
    $conn = getDbConnection();
    $email = 'sversogym@gmail.com';
    $password = '@l03e1t3';
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
    $fullname = 'VERSOGYM Admin';
    $role = 'admin';
    $email_verified = 1;
    $account_status = 'active';
    $oauth_provider = 'local';

    // This query will create the admin if it doesn't exist, or update it if it does.
    // Crucially, it sets the password hash and changes the provider to 'local'.
    $stmt = $conn->prepare("INSERT INTO users (fullname, email, password, role, email_verified, account_status, oauth_provider) VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE password = VALUES(password), oauth_provider = VALUES(oauth_provider), role = VALUES(role)");
    $stmt->bind_param('ssssiss', $fullname, $email, $hashed_password, $role, $email_verified, $account_status, $oauth_provider);
    
    if ($stmt->execute()) {
        echo "Admin user created/updated successfully. You can now log in with email 'sversogym@gmail.com' and password '@l03e1t3'.";
    } else {
        echo "Error creating/updating admin user: " . $stmt->error;
    }

    $stmt->close();
    $conn->close();
} catch (Exception $e) {
    echo "An error occurred: " . $e->getMessage();
}
?>