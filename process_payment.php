<?php
// --- DEPRECATION NOTICE ---
// This file is deprecated. All payment initiations should be handled
// via the 'create_gcash_payment' action in 'api.php'. This ensures a
// consistent and modern payment flow that aligns with the
// 'paymongo_webhook.php' logic.
//
// Redirecting to the main dashboard to prevent accidental use.
header('Location: customerdash.php');
exit('This payment endpoint is deprecated. Please use the API.');