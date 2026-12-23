
<?php
require_once __DIR__ . '/includes/lib.php';

need_role(['Admin', 'Volunteer']);

// Detect the current website address automatically.
$isHttps = (
    (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
);

$scheme = $isHttps ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? '';

if ($host === '') {
    die('Unable to detect website address.');
}

// Get the current project folder.
$projectPath = str_replace(
    '\\',
    '/',
    dirname($_SERVER['SCRIPT_NAME'])
);

$projectPath = rtrim($projectPath, '/');

if ($projectPath === '/' || $projectPath === '.') {
    $projectPath = '';
}

// Registration page base URL.
$baseURL = $scheme . '://' . $host . $projectPath . '/register.php';

try {
    $stmt = $pdo->prepare("
        SELECT camp_id, camp_name, location, camp_date
        FROM health_camps
        WHERE status IN ('Planned', 'Active')
          AND camp_date >= CURDATE()
        ORDER BY camp_date ASC
    ");

    $stmt->execute();
    $camps = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log($e->getMessage());
    die('Unable to load health camps. Please try again later.');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Health Camp QR Registration</title>

    <link rel="stylesheet" href="style.css">

    <style>
        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f2f7fc;
            color: #333;
        }

        .container {
            max-width: 1100px;
            margin: 30px auto;
            padding: 20px;
        }

        h1 {
            text-align: center;
            color: #1769aa;
        }

        .subtitle {
            text-align: center;
            color: #666;
            margin-bottom: 30px;
        }

        .camp-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 22px;
        }

        .camp-card {
            background: white;
            padding: 22px;
            border-radius: 12px;
            border-left: 5px solid #1769aa;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            text-align: center;
            overflow-wrap: anywhere;
        }

        .camp-card h2 {
            color: #1769aa;
            font-size: 21px;
        }

        .camp-info {
            text-align: left;
            line-height: 1.7;
        }

        .qr-image {
            display: block;
            width: 210px;
            height: 210px;
            max-width: 100%;
            margin: 18px auto;
            object-fit: contain;
        }

        .register-link {
            display: block;
            color: #1769aa;
            font-size: 13px;
            overflow-wrap: anywhere;
            margin-bottom: 15px;
        }

        .btn {
            display: inline-block;
            padding: 11px 18px;
            margin: 5px;
            background: #1769aa;
            color: white;
            border: none;
            border-radius: 6px;
            text-decoration: none;
            cursor: pointer;
            font-weight: bold;
        }

        .btn:hover {
            background: #0d4f85;
        }

        .empty-message {
            background: white;
            padding: 25px;
            text-align: center;
            border-radius: 10px;
        }

        .back-link {
            display: inline-block;
            margin-bottom: 20px;
            color: #1769aa;
            text-decoration: none;
            font-weight: bold;
        }

        @media print {
            body {
                background: white;
            }

            .back-link,
            .subtitle,
            .no-print,
            .register-link {
                display: none !important;
            }

            .container {
                margin: 0;
                padding: 0;
                max-width: 100%;
            }

            .camp-grid {
                display: block;
            }

            .camp-card {
                box-shadow: none;
                border: 1px solid #ccc;
                margin: 15px auto;
                width: 85%;
                break-inside: avoid;
                page-break-inside: avoid;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <a href="dashboard.php" class="back-link no-print">
        ← Back to Dashboard
    </a>

    <h1>Health Camp QR Registration</h1>

    <p class="subtitle">
        Scan the QR code to open the registration form for the selected camp.
    </p>

    <div class="no-print" style="text-align:center;margin-bottom:25px;">
        <button class="btn" onclick="window.print()">
            Print All QR Codes
        </button>
    </div>

    <?php if (empty($camps)): ?>

        <div class="empty-message">
            No upcoming planned or active health camps are available.
        </div>

    <?php else: ?>

        <div class="camp-grid">

            <?php foreach ($camps as $camp): ?>

                <?php
                $registrationURL = $baseURL
                    . '?camp_id=' . urlencode((string)$camp['camp_id'])
                    . '&type=' . urlencode('On-Spot');

                $qrURL = 'https://api.qrserver.com/v1/create-qr-code/'
                    . '?size=250x250&format=png&data='
                    . rawurlencode($registrationURL);
                ?>

                <div class="camp-card" data-camp-id="<?= (int)$camp['camp_id'] ?>"></div>

                    <h2><?= e($camp['camp_name']) ?></h2>

                    <div class="camp-info">
                        <p>
                            <strong>Location:</strong>
                            <?= e($camp['location']) ?>
                        </p>

                        <p>
                            <strong>Date:</strong>
                            <?= e($camp['camp_date']) ?>
                        </p>
                    </div>

                    <img
                        class="qr-image"
                        src="<?= e($qrURL) ?>"
                        alt="QR code for <?= e($camp['camp_name']) ?>"
                        loading="lazy"
                    >

                    <p><strong>Scan to Register</strong></p>

                    <a
    class="register-link"
    href="<?= e($registrationURL) ?>"
    target="_blank"
    rel="noopener"
>
    <?= e($registrationURL) ?>
</a>

                    <div class="no-print">
                        <button
                            class="btn"
                            onclick="printCamp(<?= (int)$camp['camp_id'] ?>)"
                        >
                            Print This QR
                        </button>
                    </div>

                </div>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</div>

<script>
function printCamp(campId) {
    const cards = document.querySelectorAll('.camp-card');

    cards.forEach(card => {
        card.dataset.printHidden = 'true';
        card.style.display = 'none';
    });

    const selected = document.querySelector(
        '.camp-card[data-camp-id="' + campId + '"]'
    );

    if (!selected) {
        cards.forEach(card => {
            card.style.display = '';
        });
        return;
    }

    selected.style.display = 'block';

    window.print();

    cards.forEach(card => {
        card.style.display = '';
        delete card.dataset.printHidden;
    });
}
</script>

</body>
</html>
