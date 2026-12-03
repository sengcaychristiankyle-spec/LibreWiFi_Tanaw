<?php
// Copy this file to config.local.php and fill in YOUR values.
// config.local.php is in .gitignore, so real credentials never reach GitHub.
return [
    'db_host' => 'localhost',
    'db_name' => 'your_database_name',
    'db_user' => 'your_db_user',
    'db_pass' => 'your_db_password',
    // Only needed if React runs on a different port in development (no trailing slash).
    'allowed_origins' => ['https://3c-sengcay-dev.aws-deployhost.online'],
];
