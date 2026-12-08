
<?php
$host = "sql111.infinityfree.com";
$dbname = "if0_43561916_healthcamp";
$username = "if0_43561916";
$password = "GwIgH0aHFpbaI4";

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

} catch (PDOException $e) {
    die("Database connection failed. Please check XAMPP settings.");
}
?>
