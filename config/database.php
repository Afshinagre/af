<?php
session_start();

/*
|--------------------------------------------------------------------------
| Database Configuration
|--------------------------------------------------------------------------
| Automatically switches between:
| - Localhost (XAMPP)
| - InfinityFree (Production)
|--------------------------------------------------------------------------
*/

$isLocal =
    $_SERVER['SERVER_NAME'] === 'localhost' ||
    $_SERVER['SERVER_NAME'] === '127.0.0.1';

if ($isLocal) {

    // XAMPP Local Database
    define('DB_HOST', 'localhost');
    define('DB_USER', 'root');
    define('DB_PASS', '');
    define('DB_NAME', 'afyalink_db');

} else {

    // InfinityFree Database
    define('DB_HOST', 'sqlXXX.infinityfree.com'); // Replace
    define('DB_USER', 'if0_42341944_user');       // Replace
    define('DB_PASS', 'YOUR_DATABASE_PASSWORD');  // Replace
    define('DB_NAME', 'if0_42341944_afyalink_db');// Replace

}

$conn = new mysqli(
    DB_HOST,
    DB_USER,
    DB_PASS,
    DB_NAME
);

if ($conn->connect_error) {
    die(
        "Database Connection Failed: " .
        $conn->connect_error
    );
}

$conn->set_charset("utf8mb4");
?>