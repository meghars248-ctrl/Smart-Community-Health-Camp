
<?php
require_once "database.php";

// Fetch all health camps from the database
try {
    $stmt = $pdo->prepare("
        SELECT camp_id, camp_name, location, camp_date
        FROM health_camps
        ORDER BY camp_date ASC
    ");

    $stmt->execute();

    $camps = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    die("Unable to load health camps. Please try again later.");
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>On-Spot Patient Registration</title>

    <link rel="stylesheet" href="style.css">

    <style>
        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f2f7fc;
            color: #333;
        }

        .container {
            max-width: 1000px;
            margin: 35px auto;
            padding: 20px;
        }

        .page-heading {
            text-align: center;
            color: #1769aa;
            margin-bottom: 10px;
        }

        .subtitle {
            text-align: center;
            color: #666;
            margin-bottom: 30px;
        }

        .camp-card {
            background: #ffffff;
            padding: 25px;
            margin-bottom: 22px;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            border-left: 5px solid #1769aa;
        }

        .camp-card h2 {
            color: #1769aa;
            margin-top: 0;
            margin-bottom: 18px;
        }

        .camp-card p {
            margin: 12px 0;
            line-height: 1.6;
        }

        .register-btn {
            display: inline-block;
            margin-top: 15px;
            padding: 12px 22px;
            background: #1769aa;
            color: white;
            text-decoration: none;
            border-radius: 6px;
            font-weight: bold;
        }

        .register-btn:hover {
            background: #0d4f85;
        }

        .empty-message {
            background: white;
            padding: 25px;
            text-align: center;
            border-radius: 10px;
            color: #666;
        }

        @media (max-width: 600px) {
            .container {
                margin: 15px auto;
                padding: 12px;
            }

            .camp-card {
                padding: 18px;
            }

            .register-btn {
                display: block;
                text-align: center;
            }
        }
    </style>

</head>

<body>

    <div class="container">

        <h1 class="page-heading">
            On-Spot Patient Registration
        </h1>

        <p class="subtitle">
            Select a health camp to register a patient.
        </p>

        <?php if (empty($camps)): ?>

            <div class="empty-message">
                No health camps are currently available.
            </div>

        <?php else: ?>

            <?php foreach ($camps as $camp): ?>

                <div class="camp-card">

                    <h2>
                        <?php
                        echo htmlspecialchars($camp['camp_name']);
                        ?>
                    </h2>

                    <p>
                        <strong>Location:</strong>
                        <?php
                        echo htmlspecialchars($camp['location']);
                        ?>
                    </p>

                    <p>
                        <strong>Date:</strong>
                        <?php
                        echo htmlspecialchars($camp['camp_date']);
                        ?>
                    </p>

                    <a
                        class="register-btn"
                        href="register.php?camp_id=<?php
                        echo urlencode($camp['camp_id']);
                        ?>&type=On-Spot"
                    >
                        Register Patient
                    </a>

                </div>

            <?php endforeach; ?>

        <?php endif; ?>

    </div>

</body>
</html>
