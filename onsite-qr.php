<?php
require_once "database.php";

// Fetch all health camps
$stmt = $pdo->query("
    SELECT camp_id, camp_name, location, camp_date
    FROM health_camps
    ORDER BY camp_date ASC
");

$camps = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>On-Spot Registration QR Codes</title>

    <link rel="stylesheet" href="style.css">

    <style>
        .qr-container {
            max-width: 1100px;
            margin: 30px auto;
            padding: 20px;
        }

        .qr-card {
            background: white;
            padding: 25px;
            margin-bottom: 25px;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            text-align: center;
        }

        .qr-card h2 {
            color: #1769aa;
        }

        .qr-card img {
            width: 250px;
            height: 250px;
            margin: 15px auto;
        }

        .qr-card button {
            background: #1769aa;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 6px;
            cursor: pointer;
        }

        .qr-card button:hover {
            background: #0d4f85;
        }

        .qr-link {
            display: block;
            margin: 15px;
        }

        @media print {
            body {
                background: white;
            }

            .qr-card {
                box-shadow: none;
                border: 1px solid #ddd;
                page-break-inside: avoid;
            }

            button,
            nav,
            .no-print {
                display: none !important;
            }
        }
    </style>
</head>

<body>

<div class="qr-container">

    <h1>On-Spot Registration QR Codes</h1>

    <p>
        Admin and volunteers can use these QR codes to register patients
        for individual health camps.
    </p>

    <?php if (empty($camps)): ?>

        <p>No health camps available.</p>

    <?php else: ?>

        <?php foreach ($camps as $camp): ?>

            <div class="qr-card">

                <h2>
                    <?php echo htmlspecialchars($camp['camp_name']); ?>
                </h2>

                <p>
                    <strong>Location:</strong>
                    <?php echo htmlspecialchars($camp['location']); ?>
                </p>

                <p>
                    <strong>Date:</strong>
                    <?php echo htmlspecialchars($camp['camp_date']); ?>
                </p>

                <?php
                // Registration URL for the selected camp
                $registrationURL =
                    "http://10.108.176.107/health-camp/register.php?camp_id=" .
                    urlencode($camp['camp_id']) .
                    "&type=On-Spot";

                // QR code URL
                $qrURL =
                    "https://api.qrserver.com/v1/create-qr-code/?size=250x250&data=" .
                    urlencode($registrationURL);
                ?>

                <img
                    src="<?php echo htmlspecialchars($qrURL); ?>"
                    alt="QR Code for <?php echo htmlspecialchars($camp['camp_name']); ?>"
                >

                <p>
                    <a
                        class="qr-link"
                        href="<?php echo htmlspecialchars($registrationURL); ?>"
                        target="_blank"
                    >
                        Open On-Spot Registration Form
                    </a>
                </p>

                <button onclick="window.print()">
                    Print QR Code
                </button>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

</div>

</body>
</html>