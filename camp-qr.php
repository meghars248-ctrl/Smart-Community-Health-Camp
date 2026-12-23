
<?php
require_once __DIR__ . '/includes/lib.php';

// --------------------------------------------------
// CHECK LOGIN AND ROLE
// --------------------------------------------------

need_role(['Admin', 'Volunteer']);

// --------------------------------------------------
// WEBSITE REGISTRATION URL
// --------------------------------------------------

// Automatically detect the current website location.
// For localhost, mobile testing, or deployed websites,
// use the same host and project path as this page.

$isHttps = (
    (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
);

$scheme = $isHttps ? 'https://' : 'http://';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';

$projectPath = rtrim(
    str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])),
    '/'
);

$baseURL = $scheme . $host . $projectPath . '/register.php';

// --------------------------------------------------
// GET AVAILABLE CAMPS
// --------------------------------------------------

try {
    $stmt = $pdo->query("
        SELECT
            camp_id,
            camp_name,
            location,
            camp_date,
            status
        FROM health_camps
        WHERE status IN ('Planned', 'Active')
          AND camp_date >= CURDATE()
        ORDER BY camp_date ASC
    ");

    $camps = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $ex) {
    error_log($ex->getMessage());
    $camps = [];
    $databaseError = true;
}

function h($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Camp QR Codes | Smart Community Health Camp</title>

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    padding: 20px;
    background: #f0f7ff;
    color: #183153;
    font-family: Arial, Helvetica, sans-serif;
}

.container {
    width: 100%;
    max-width: 1100px;
    margin: auto;
}

.header {
    padding: 25px;
    border-radius: 15px;
    background: linear-gradient(120deg, #075bb5, #0878e8);
    color: white;
    text-align: center;
}

.header h1 {
    margin-top: 0;
}

.header p {
    line-height: 1.6;
}

.back-link {
    display: inline-block;
    margin: 20px 0;
    padding: 12px 18px;
    border-radius: 8px;
    background: #075bb5;
    color: white;
    text-decoration: none;
    font-weight: bold;
}

.camp-card {
    margin: 25px 0;
    padding: 25px;
    background: white;
    border-radius: 15px;
    border: 1px solid #dce8f5;
    box-shadow: 0 5px 20px rgba(0, 0, 0, 0.07);
    text-align: center;
}

.camp-card h2 {
    margin-top: 0;
    color: #075bb5;
}

.camp-details {
    margin: 15px 0;
    color: #52657c;
    line-height: 1.8;
}

.qr-container {
    margin: 20px auto;
    padding: 15px;
    display: inline-block;
    background: white;
    border: 2px solid #dce8f5;
    border-radius: 12px;
}

.qr-image {
    display: block;
    width: 250px;
    height: 250px;
    max-width: 100%;
}

.qr-instructions {
    margin: 15px 0;
    color: #52657c;
    line-height: 1.7;
}

.buttons {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 10px;
}

button {
    padding: 12px 20px;
    border: none;
    border-radius: 8px;
    background: #0878e8;
    color: white;
    font-size: 15px;
    font-weight: bold;
    cursor: pointer;
}

button:hover {
    background: #075bb5;
}

.open-link {
    display: inline-block;
    padding: 12px 20px;
    border-radius: 8px;
    background: #16803c;
    color: white;
    text-decoration: none;
    font-weight: bold;
}

.no-camps {
    margin-top: 25px;
    padding: 25px;
    background: white;
    border-radius: 12px;
    text-align: center;
}

footer {
    margin-top: 30px;
    padding: 20px;
    color: #52657c;
    text-align: center;
}

@media(max-width: 600px) {

    body {
        padding: 12px;
    }

    .camp-card {
        padding: 18px;
    }

    .qr-image {
        width: 220px;
        height: 220px;
    }

    .buttons {
        flex-direction: column;
    }

    button,
    .open-link {
        width: 100%;
    }

}

@media print {

    body {
        background: white;
        padding: 0;
    }

    .header,
    .back-link,
    .buttons,
    footer {
        display: none;
    }

    .camp-card {
        box-shadow: none;
        border: 1px solid #ccc;
        page-break-inside: avoid;
    }

}

</style>

</head>

<body>

<div class="container">

    <div class="header">

        <h1>On-Spot Registration QR Codes</h1>

        <p>
            Admin and Volunteers can generate and print
            QR codes for each individual health camp.
        </p>

    </div>

    <a class="back-link" href="dashboard.php">
        ← Back to Dashboard
    </a>

    <?php if (!empty($databaseError)): ?>

        <div class="no-camps">
            <h2>Unable to Load Health Camps</h2>
            <p>Please check your database connection.</p>
        </div>

    <?php elseif (!empty($camps)): ?>

        <?php foreach ($camps as $camp): ?>

            <?php

            // Create camp-specific On-Spot registration URL.

            $registrationURL = $baseURL
                . '?camp_id=' . (int)$camp['camp_id']
                . '&type=' . rawurlencode('On-Spot');

            // Generate QR code using QR Server.

            $qrURL = 'https://api.qrserver.com/v1/create-qr-code/'
                . '?size=300x300'
                . '&data=' . rawurlencode($registrationURL);

            ?>

            <div class="camp-card">

                <h2><?= h($camp['camp_name']) ?></h2>

                <div class="camp-details">

                    <p>
                        <strong>Camp ID:</strong>
                        <?= (int)$camp['camp_id'] ?>
                    </p>

                    <p>
                        <strong>Location:</strong>
                        <?= h($camp['location']) ?>
                    </p>

                    <p>
                        <strong>Camp Date:</strong>
                        <?= h($camp['camp_date']) ?>
                    </p>

                    <p>
                        <strong>Status:</strong>
                        <?= h($camp['status']) ?>
                    </p>

                    <p>
                        <strong>Registration Type:</strong>
                        On-Spot Registration
                    </p>

                </div>

                <div class="qr-container">

                    <img
                        class="qr-image"
                        src="<?= h($qrURL) ?>"
                        alt="QR Code for <?= h($camp['camp_name']) ?>"
                        loading="lazy"
                    >

                </div>

                <div class="qr-instructions">

                    <h3>Scan to Register</h3>

                    <p>
                        Patients can scan this QR code
                        using their mobile phone.
                    </p>

                    <p>
                        This QR code opens the registration
                        form for <strong><?= h($camp['camp_name']) ?></strong>.
                    </p>

                </div>

                <div class="buttons">

                    <button
                        type="button"
                        onclick="printCamp(<?= (int)$camp['camp_id'] ?>)">
                        🖨 Print This QR Code
                    </button>

                    <a
                        class="open-link"
                        href="<?= h($registrationURL) ?>"
                        target="_blank"
                        rel="noopener noreferrer">
                        Open Registration Page
                    </a>

                </div>

            </div>

        <?php endforeach; ?>

    <?php else: ?>

        <div class="no-camps">

            <h2>No Upcoming Health Camps</h2>

            <p>
                Create a health camp first.
                QR codes will appear here automatically.
            </p>

        </div>

    <?php endif; ?>

</div>

<footer>
    Smart Community Health Camp Monitoring System
</footer>

<script>

function printCamp(campId) {

    const cards = document.querySelectorAll('.camp-card');

    cards.forEach(function(card) {
        card.style.display = 'none';
    });

    const selected = Array.from(cards).find(function(card) {
        return card.querySelector('.camp-details strong')
            ?.parentElement?.textContent.includes(String(campId));
    });

    // Match the card using its camp heading and ID.
    let target = null;

    cards.forEach(function(card) {
        const idText = card.querySelector('.camp-details p')
            ?.textContent || '';

        if (idText.includes('Camp ID:') &&
            idText.includes(String(campId))) {
            target = card;
        }
    });

    if (target) {
        target.style.display = 'block';
        window.print();
    } else {
        cards.forEach(function(card) {
            card.style.display = 'block';
        });
        alert('Camp QR code not found.');
    }

    window.onafterprint = function() {
        cards.forEach(function(card) {
            card.style.display = 'block';
        });
        window.onafterprint = null;
    };
}

</script>

</body>
</html>
