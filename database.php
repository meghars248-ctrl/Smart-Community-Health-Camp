
<?php

// Detect whether the website is running locally or online.
$hostName = $_SERVER['HTTP_HOST'] ?? 'localhost';

$isLocal = (
    $hostName === 'localhost' ||
    $hostName === '127.0.0.1' ||
    str_starts_with($hostName, '192.168.')
);

if ($isLocal) {

    // LOCAL XAMPP DATABASE
    $host = "localhost";
    $dbname = "health_camp_db";
    $username = "root";
    $password = "";

} else {

    // INFINITYFREE DATABASE
    $host = "sql111.infinityfree.com";
$dbname = "if0_43561916_healthcamp";
$username = "if0_43561916";
$password = "GwIgH0aHFpbaI4";
}

try {

    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password
    );

    $pdo->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

    $pdo->setAttribute(
        PDO::ATTR_DEFAULT_FETCH_MODE,
        PDO::FETCH_ASSOC
    );

} catch (PDOException $e) {

    error_log("Database connection error: " . $e->getMessage());

    die("Database connection failed. Please check database settings.");

}
?>
