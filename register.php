
<?php
require_once __DIR__ . '/includes/lib.php';
require_once __DIR__ . '/includes/tokens.php';

$message = '';
$success = false;
$tokenNumber = null;
$patientId = null;

$patientName = '';
$age = '';
$gender = '';
$phone = '';

$selectedCampId = (int)($_GET['camp_id'] ?? 0);

$isOnSpot = (
    ($_GET['type'] ?? '') === 'On-Spot'
    && $selectedCampId > 0
);

$registrationType = $isOnSpot ? 'On-Spot' : 'Online';

$selectedCamp = null;
$camps = [];

// LOAD CAMPS
try {
    $stmt = $pdo->query("
        SELECT camp_id, camp_name, location, camp_date, status
        FROM health_camps
        ORDER BY camp_date ASC
    ");

    $camps = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if ($isOnSpot) {
        $stmt = $pdo->prepare("
            SELECT camp_id, camp_name, location, camp_date, status
            FROM health_camps
            WHERE camp_id = ?
            LIMIT 1
        ");

        $stmt->execute([$selectedCampId]);
        $selectedCamp = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$selectedCamp) {
            $message = 'Selected health camp does not exist.';
        }
    }
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    $message = 'Unable to load health camps. Please try again.';
}

// HANDLE REGISTRATION
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $message === '') {

    $patientName = trim($_POST['patient_name'] ?? '');
    $age = trim($_POST['age'] ?? '');
    $gender = trim($_POST['gender'] ?? '');
    $phone = trim($_POST['phone'] ?? '');

    if (!hash_equals(csrf(), $_POST['csrf'] ?? '')) {
        $message = 'Invalid request. Please reload the page.';
    } else {

        $campId = $isOnSpot
            ? $selectedCampId
            : filter_var(
                $_POST['camp_id'] ?? '',
                FILTER_VALIDATE_INT
            );

        $cleanPhone = preg_replace('/[^0-9]/', '', $phone);

        $validAge = filter_var(
            $age,
            FILTER_VALIDATE_INT
        );

        // VALIDATE PATIENT DETAILS
        if (
            $patientName === '' ||
            strlen($patientName) > 150 ||
            $validAge === false ||
            $validAge < 1 ||
            $validAge > 120 ||
            !in_array($gender, ['Male', 'Female', 'Other'], true) ||
            !preg_match('/^[0-9]{10,15}$/', $cleanPhone) ||
            !$campId ||
            $campId < 1
        ) {
            $message = 'Please enter valid patient details and select a camp.';
        } else {

            try {

                // VERIFY SELECTED CAMP
                $stmt = $pdo->prepare("
                    SELECT camp_id, status, camp_date
                    FROM health_camps
                    WHERE camp_id = ?
                    LIMIT 1
                ");

                $stmt->execute([$campId]);
                $campCheck = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$campCheck) {

                    $message = 'Selected health camp does not exist.';

                } elseif (
                    !in_array(
                        $campCheck['status'],
                        ['Planned', 'Active'],
                        true
                    ) ||
                    $campCheck['camp_date'] < date('Y-m-d')
                ) {

                    $message = 'Registration is unavailable for this health camp.';

                } else {

                    // REGISTER PATIENT AND GENERATE TOKEN
                    [$patientId, $tokenNumber] = register_patient(
                        $pdo,
                        (int)$campId,
                        [
                            'name' => $patientName,
                            'age' => $validAge,
                            'gender' => $gender,
                            'phone' => $cleanPhone
                        ],
                        $registrationType
                    );

                    $success = true;
                    $message = 'Registration successful!';
                }

            } catch (Throwable $ex) {

                error_log($ex->getMessage());

                $patientId = null;
                $tokenNumber = null;

                $errorText = strtolower($ex->getMessage());

                if (strpos($errorText, 'already registered') !== false) {

                    $message = 'This patient is already registered for this camp.';

                } elseif (strpos($errorText, 'camp not found') !== false) {

                    $message = 'Selected health camp does not exist.';

                } else {

                    $message = 'Registration failed. Please check the details and try again.';
                }
            }
        }
    }
}

$csrfToken = csrf();

// OUTPUT ESCAPING
function registration_e($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}
?>

<!DOCTYPE html>
<html lang="<?= registration_e(lang()) ?>">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Patient Registration | Smart Community Health Camp</title>

<style>
* {
    box-sizing: border-box;
}

body {
    font-family: Arial, Helvetica, sans-serif;
    background: #f0f6ff;
    margin: 0;
    padding: 20px;
    color: #24364b;
}

header {
    max-width: 750px;
    margin: 0 auto 20px;
    padding: 18px;
    background: #075bb5;
    color: white;
    border-radius: 12px;
}

header h2 {
    margin-top: 0;
}

nav {
    display: flex;
    flex-wrap: wrap;
    gap: 15px;
}

nav a {
    color: white;
    text-decoration: none;
    font-weight: bold;
}

nav a:hover {
    text-decoration: underline;
}

.container {
    max-width: 750px;
    margin: 25px auto;
    background: white;
    padding: 30px;
    border-radius: 15px;
    box-shadow: 0 5px 20px rgba(0,0,0,.1);
}

h1 {
    color: #123d75;
    margin-top: 0;
}

label {
    display: block;
    margin-top: 18px;
    font-weight: bold;
}

input,
select {
    width: 100%;
    padding: 13px;
    margin-top: 8px;
    border: 1px solid #ccc;
    border-radius: 8px;
    font-size: 16px;
    background: white;
}

input:focus,
select:focus {
    outline: 2px solid #c5e3ff;
    border-color: #0875d1;
}

button {
    width: 100%;
    margin-top: 25px;
    padding: 14px;
    background: #0875d1;
    color: white;
    border: none;
    border-radius: 8px;
    font-size: 17px;
    font-weight: bold;
    cursor: pointer;
}

button:hover {
    background: #075ba5;
}

.message {
    padding: 15px;
    margin-bottom: 20px;
    background: #e8f4ff;
    border-radius: 8px;
    color: #123d75;
    line-height: 1.6;
}

.success-message {
    background: #e8ffe8;
    color: #08753c;
}

.camp-info {
    background: #e8f4ff;
    padding: 18px;
    border-radius: 10px;
    margin-bottom: 20px;
    line-height: 1.6;
}

.token-box {
    background: #e8ffe8;
    padding: 25px;
    margin-top: 20px;
    border-radius: 10px;
    text-align: center;
}

.token-number {
    font-size: 48px;
    font-weight: bold;
    color: #08753c;
}

.patient-number {
    font-size: 19px;
    font-weight: bold;
    color: #123d75;
}

.home-link {
    display: inline-block;
    margin-top: 20px;
    color: #075bb5;
    font-weight: bold;
    text-decoration: none;
}

@media(max-width:600px) {
    body {
        padding: 10px;
    }

    .container {
        padding: 20px;
    }

    header {
        padding: 15px;
    }

    .token-number {
        font-size: 40px;
    }
}
</style>
</head>

<body>

<header>
    <h2>♥ Smart Community Health Camp</h2>

    <nav>
        <a href="index.php">Home</a>
        <a href="camp-details.php">Camp Details</a>
        <a href="queue-status.php">Queue Status</a>
        <a href="login.php">Login</a>
    </nav>
</header>

<div class="container">

    <h1>Register for a Health Camp</h1>

    <p>Enter the patient's details below.</p>

    <?php if ($message !== ''): ?>
        <div
            class="message <?= $success ? 'success-message' : '' ?>"
            role="status"
        >
            <?= registration_e($message) ?>
        </div>
    <?php endif; ?>

    <?php if ($success && $tokenNumber !== null): ?>

        <div class="token-box">

            <h2>Registration Successful!</h2>

            <p class="patient-number">
                Patient ID: <?= (int)$patientId ?>
            </p>

            <p>Your token number for this camp:</p>

            <div class="token-number">
                <?= (int)$tokenNumber ?>
            </div>

            <p>
                Registration Type:
                <strong><?= registration_e($registrationType) ?></strong>
            </p>

            <p>
                Your Patient ID remains the same when you register
                for another camp using the same name and phone number.
            </p>

            <p>Please wait for your turn.</p>

            <a href="queue-status.php">
                Check Queue Status
            </a>

            <br>

            <a class="home-link" href="register.php">
                Register Another Patient
            </a>

        </div>

    <?php else: ?>

        <?php if ($isOnSpot && $selectedCamp): ?>

            <div class="camp-info">

                <h2><?= registration_e($selectedCamp['camp_name']) ?></h2>

                <p>
                    <strong>Location:</strong>
                    <?= registration_e($selectedCamp['location']) ?>
                </p>

                <p>
                    <strong>Date:</strong>
                    <?= registration_e($selectedCamp['camp_date']) ?>
                </p>

                <p>
                    <strong>Registration Type:</strong>
                    On-Spot
                </p>

            </div>

        <?php endif; ?>

        <?php if (!$isOnSpot || $selectedCamp): ?>

            <form method="POST" action="">

                <input
                    type="hidden"
                    name="csrf"
                    value="<?= registration_e($csrfToken) ?>"
                >

                <label for="patient_name">
                    Patient Full Name *
                </label>

                <input
                    type="text"
                    id="patient_name"
                    name="patient_name"
                    maxlength="150"
                    value="<?= registration_e($patientName) ?>"
                    required
                >

                <label for="age">Age *</label>

                <input
                    type="number"
                    id="age"
                    name="age"
                    min="1"
                    max="120"
                    value="<?= registration_e($age) ?>"
                    required
                >

                <label for="gender">Gender *</label>

                <select id="gender" name="gender" required>

                    <option value="">Select gender</option>

                    <option value="Male"
                        <?= $gender === 'Male' ? 'selected' : '' ?>>
                        Male
                    </option>

                    <option value="Female"
                        <?= $gender === 'Female' ? 'selected' : '' ?>>
                        Female
                    </option>

                    <option value="Other"
                        <?= $gender === 'Other' ? 'selected' : '' ?>>
                        Other
                    </option>

                </select>

                <label for="phone">Phone Number *</label>

                <input
                    type="tel"
                    id="phone"
                    name="phone"
                    maxlength="15"
                    value="<?= registration_e($phone) ?>"
                    placeholder="Enter phone number"
                    required
                >

                <?php if ($isOnSpot && $selectedCamp): ?>

                    <input
                        type="hidden"
                        name="camp_id"
                        value="<?= (int)$selectedCampId ?>"
                    >

                <?php else: ?>

                    <label for="camp_id">
                        Select Health Camp *
                    </label>

                    <select
                        id="camp_id"
                        name="camp_id"
                        required
                    >

                        <option value="">Choose a camp</option>

                        <?php foreach ($camps as $camp): ?>

                            <?php
                            $available =
                                in_array(
                                    $camp['status'],
                                    ['Planned', 'Active'],
                                    true
                                )
                                && $camp['camp_date'] >= date('Y-m-d');
                            ?>

                            <?php if ($available): ?>

                                <option
                                    value="<?= (int)$camp['camp_id'] ?>"
                                    <?= isset($_POST['camp_id']) &&
                                        (int)$_POST['camp_id'] === (int)$camp['camp_id']
                                        ? 'selected' : '' ?>
                                >
                                    <?= registration_e(
                                        $camp['camp_name'] . ' - ' .
                                        $camp['location'] . ' - ' .
                                        $camp['camp_date']
                                    ) ?>
                                </option>

                            <?php endif; ?>

                        <?php endforeach; ?>

                    </select>

                <?php endif; ?>

                <label>Registration Type</label>

                <input
                    type="text"
                    value="<?= $isOnSpot ? 'On-Spot Registration' : 'Online Registration' ?>"
                    readonly
                >

                <button type="submit">
                    Register and Get Token →
                </button>

            </form>

        <?php endif; ?>

    <?php endif; ?>

</div>

</body>
</html>
