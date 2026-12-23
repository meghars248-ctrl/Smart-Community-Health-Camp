
<?php
require_once __DIR__ . '/includes/lib.php';

$result = null;
$error = '';
$campId = 0;
$token = 0;
$camps = [];

// GET FORM VALUES
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $campId = filter_var(
        $_POST['camp_id'] ?? '',
        FILTER_VALIDATE_INT
    );

    $token = filter_var(
        $_POST['token'] ?? '',
        FILTER_VALIDATE_INT
    );

    // CSRF VALIDATION
    if (!hash_equals(csrf(), $_POST['csrf'] ?? '')) {

        $error = 'Invalid request. Please reload the page.';

    } elseif (
        $campId === false ||
        $campId === null ||
        $campId < 1 ||
        $token === false ||
        $token === null ||
        $token < 1
    ) {

        $error = 'Please select a health camp and enter a valid token number.';

    } else {

        try {

            // FETCH PATIENT QUEUE INFORMATION
            $stmt = $pdo->prepare("
                SELECT
                    r.token_number,
                    r.registration_type,
                    r.queue_status,
                    c.camp_name,
                    c.location,
                    c.camp_date,
                    c.start_time,
                    c.end_time
                FROM registrations r
                INNER JOIN health_camps c
                    ON r.camp_id = c.camp_id
                WHERE r.camp_id = ?
                  AND r.token_number = ?
                LIMIT 1
            ");

            $stmt->execute([
                (int)$campId,
                (int)$token
            ]);

            $result = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$result) {
                $error = 'No registration was found for that camp and token number.';
            }

        } catch (PDOException $ex) {

            error_log($ex->getMessage());

            $error = 'Unable to check queue status. Please try again.';
        }
    }
}

// FETCH HEALTH CAMPS
try {

    $stmt = $pdo->query("
        SELECT camp_id, camp_name, camp_date
        FROM health_camps
        ORDER BY camp_date DESC
    ");

    $camps = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $ex) {

    error_log($ex->getMessage());

    $camps = [];

    if ($error === '') {
        $error = 'Unable to load health camps.';
    }
}

// OUTPUT ESCAPING
function queue_e($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

$csrfToken = csrf();
?>

<!DOCTYPE html>
<html lang="<?= queue_e(lang()) ?>">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Check Queue Status | Smart Community Health Camp</title>

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: #f0f7ff;
    color: #24344d;
    font-family: Arial, Helvetica, sans-serif;
}

header {
    background: linear-gradient(120deg,#075bb5,#0878e8);
    color: white;
    padding: 20px 5%;
}

header h2 {
    margin-top: 0;
}

nav {
    display: flex;
    flex-wrap: wrap;
    gap: 20px;
}

nav a {
    color: white;
    text-decoration: none;
    font-weight: bold;
}

nav a:hover {
    text-decoration: underline;
}

main {
    max-width: 850px;
    margin: 35px auto;
    padding: 0 18px;
}

.card {
    background: white;
    padding: 28px;
    margin-bottom: 24px;
    border-radius: 14px;
    border-top: 5px solid #0878e8;
    box-shadow: 0 4px 15px rgba(0,0,0,.06);
}

.card h1,
.card h2 {
    color: #075bb5;
}

label {
    display: block;
    margin: 16px 0 8px;
    font-weight: bold;
}

select,
input {
    width: 100%;
    padding: 13px;
    border: 1px solid #cbd5e1;
    border-radius: 7px;
    font-size: 16px;
    background: white;
}

select:focus,
input:focus {
    outline: 2px solid #c5e3ff;
    border-color: #0875d1;
}

button {
    width: 100%;
    margin-top: 22px;
    padding: 14px;
    background: #0878e8;
    color: white;
    border: none;
    border-radius: 7px;
    font-size: 16px;
    font-weight: bold;
    cursor: pointer;
}

button:hover {
    background: #075bb5;
}

.notice {
    padding: 14px;
    border-radius: 8px;
    margin-bottom: 18px;
}

.error {
    background: #fee2e2;
    color: #991b1b;
    border: 1px solid #fecaca;
}

.status {
    display: inline-block;
    padding: 7px 13px;
    border-radius: 20px;
    font-size: 15px;
    font-weight: bold;
}

.completed {
    background: #dcfce7;
    color: #15803d;
}

.waiting {
    background: #fef3c7;
    color: #b45309;
}

.consultation {
    background: #dbeafe;
    color: #1d4ed8;
}

.details {
    line-height: 2.2;
    overflow-wrap: anywhere;
}

.token-number {
    margin: 20px 0;
    padding: 20px;
    background: #e8f3ff;
    border-radius: 12px;
    text-align: center;
}

.token-number h2 {
    margin: 0;
    font-size: 34px;
}

footer {
    margin-top: 35px;
    padding: 20px;
    background: #075bb5;
    color: white;
    text-align: center;
}

@media(max-width:600px) {

    header {
        padding: 18px;
    }

    nav {
        gap: 12px;
    }

    main {
        margin: 20px auto;
        padding: 0 12px;
    }

    .card {
        padding: 20px;
    }

}

</style>

</head>

<body>

<header>

    <h2>Smart Community Health Camp</h2>

    <nav>

        <a href="index.php">Home</a>
        <a href="camp-details.php">Camp Details</a>
        <a href="register.php">Patient Registration</a>
        <a href="queue-status.php">Queue Status</a>
        <a href="login.php">Login</a>

    </nav>

</header>

<main>

    <section class="card">

        <h1>Check Your Queue Status</h1>

        <p>
            Enter your health camp and token number
            to check your current queue status.
        </p>

        <?php if ($error !== ''): ?>

            <div class="notice error" role="alert">
                <?= queue_e($error) ?>
            </div>

        <?php endif; ?>

        <form method="post" action="queue-status.php">

            <input
                type="hidden"
                name="csrf"
                value="<?= queue_e($csrfToken) ?>"
            >

            <label for="camp_id">
                Select Health Camp
            </label>

            <select id="camp_id" name="camp_id" required>

                <option value="">Choose a health camp</option>

                <?php foreach ($camps as $camp): ?>

                    <option
                        value="<?= (int)$camp['camp_id'] ?>"
                        <?= $campId !== false &&
                            (int)$campId === (int)$camp['camp_id']
                            ? 'selected' : '' ?>
                    >
                        <?= queue_e($camp['camp_name']) ?>
                        — <?= queue_e($camp['camp_date']) ?>
                    </option>

                <?php endforeach; ?>

            </select>

            <label for="token">
                Token Number
            </label>

            <input
                type="number"
                id="token"
                name="token"
                min="1"
                max="2147483647"
                required
                value="<?= $token !== false && $token > 0 ? (int)$token : '' ?>"
                placeholder="Enter your token number"
            >

            <button type="submit">
                Check Queue Status
            </button>

        </form>

    </section>

    <?php if ($result): ?>

        <?php

        $status = $result['queue_status'];

        $statusClass = 'waiting';

        if ($status === 'Completed') {
            $statusClass = 'completed';
        } elseif ($status === 'In Consultation') {
            $statusClass = 'consultation';
        }

        ?>

        <section class="card">

            <h2>Your Registration Details</h2>

            <div class="token-number">

                <p>Your Token Number</p>

                <h2>
                    #<?= (int)$result['token_number'] ?>
                </h2>

            </div>

            <div class="details">

                <p>
                    <strong>Camp:</strong>
                    <?= queue_e($result['camp_name']) ?>
                </p>

                <p>
                    <strong>Location:</strong>
                    <?= queue_e($result['location']) ?>
                </p>

                <p>
                    <strong>Date:</strong>
                    <?= queue_e($result['camp_date']) ?>
                </p>

                <p>
                    <strong>Time:</strong>

                    <?php if (
                        !empty($result['start_time']) &&
                        !empty($result['end_time'])
                    ): ?>

                        <?= queue_e(substr($result['start_time'], 0, 5)) ?>
                        –
                        <?= queue_e(substr($result['end_time'], 0, 5)) ?>

                    <?php else: ?>

                        Not specified

                    <?php endif; ?>

                </p>

                <p>
                    <strong>Registration Type:</strong>
                    <?= queue_e($result['registration_type']) ?>
                </p>

                <p>
                    <strong>Current Status:</strong>

                    <span class="status <?= queue_e($statusClass) ?>">
                        <?= queue_e($status) ?>
                    </span>

                </p>

            </div>

        </section>

    <?php endif; ?>

</main>

<footer>

    <p>
        Smart Community Health Camp Monitoring System
    </p>

</footer>

</body>
</html>
