    <?php
    if (function_exists('opcache_reset')) {
        opcache_reset();
        echo "PHP Opcache cleared successfully.";
    } else {
        echo "PHP Opcache extension is not enabled or not found.";
    }
    ?>