<?php
require_once __DIR__ . '/config.php'; // Assuming config.php has DB connection details

$db_host = DB_HOST;
$db_user = DB_USER;
$db_pass = DB_PASS;
$db_name = DB_NAME;

$conn = new mysqli($db_host, $db_user, $db_pass, $db_name);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$sql_file = __DIR__ . '/database_setup.sql';
$sql_content = file_get_contents($sql_file);

if ($sql_content === false) {
    die("Error reading SQL file: " . $sql_file);
}

if ($conn->multi_query($sql_content)) {
    echo "SQL script executed successfully.\n";
    do {
        // Store first result set
        if ($result = $conn->store_result()) {
            $result->free();
        }
        // While there are more results, proceed
    } while ($conn->more_results() && $conn->next_result());
} else {
    echo "Error executing SQL script: " . $conn->error . "\n";
}

$conn->close();
?>