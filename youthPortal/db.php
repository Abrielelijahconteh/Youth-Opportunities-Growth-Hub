<?php
declare(strict_types=1);

/*
 * Youth Opportunities & Growth Hub
 * Database connection for XAMPP / MariaDB.
 *
 * Local XAMPP defaults:
 * host: localhost | database: youth_business | user: root | password: ""
 * Change these values only if your local MySQL settings are different.
 */

$host = "localhost";
$dbname = "youth_business";
$username = "root";
$password = "";

$dsn = "mysql:host={$host};dbname={$dbname};charset=utf8mb4";

try {
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $exception) {
    error_log("Youth Hub database connection error: " . $exception->getMessage());
    http_response_code(500);
    exit("The system is temporarily unable to connect to the database. Please try again later.");
}
