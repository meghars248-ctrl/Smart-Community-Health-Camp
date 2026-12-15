
<?php
require_once "database.php";

$message = "";
$tokenNumber = null;
$patientId = null;
$registrationType = "Online";

$selectedCampId = isset($_GET["camp_id"])
    ? (int)$_GET["camp_id"]
    : 0;

$isOnSpot = (
    isset($_GET["type"]) &&
    $_GET["type"] === "On-Spot" &&
    $selectedCampId > 0
);

$registrationType = $isOnSpot ? "On-Spot" : "Online";

$selectedCamp = null;
$camps = [];

// Fetch available health camps.
try {
    $campStmt = $pdo->query("
        SELECT camp_id, camp_name, location, camp_date
        FROM health_camps
        ORDER BY camp_date ASC
    ");

    $camps = $campStmt->fetchAll(PDO::FETCH_ASSOC);

    // Fetch the selected camp for QR registration.
    if ($isOnSpot) {
        $stmt = $pdo->prepare("
            SELECT camp_id, camp_name, location, camp_date
            FROM health_camps
            WHERE camp_id = ?
        ");

        $stmt->execute([$selectedCampId]);
        $selectedCamp = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$selectedCamp) {
            $message = "The selected health camp does not exist.";
        }
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
    $message = "Unable to load health camps. Please try again.";
}


// Process patient registration.
if ($_SERVER["REQUEST_METHOD"] === "POST" && $message === "") {

    $patientName = trim($_POST["patient_name"] ?? "");
    $age = filter_var($_POST["age"] ?? null, FILTER_VALIDATE_INT);
    $gender = trim($_POST["gender"] ?? "");
    $phone = trim($_POST["phone"] ?? "");

    // Select the camp.
    $campId = $isOnSpot
        ? $selectedCampId
        : (int)($_POST["camp_id"] ?? 0);

    $registrationType = $isOnSpot ? "On-Spot" : "Online";

    // Basic phone number validation.
    $cleanPhone = preg_replace('/[\s()+-]/', '', $phone);

    if (
        $patientName === "" ||
        $age === false ||
        $age < 1 ||
        $age > 120 ||
        !in_array($gender, ["Male", "Female", "Other"], true) ||
        !preg_match('/^[0-9]{7,15}$/', $cleanPhone) ||
        $campId <= 0
    ) {
        $message = "Please enter valid patient details and select a camp.";

    } else {

        try {

            // Confirm that the camp exists.
            $checkCamp = $pdo->prepare("
                SELECT camp_id
                FROM health_camps
                WHERE camp_id = ?
            ");

            $checkCamp->execute([$campId]);

            if (!$checkCamp->fetchColumn()) {
                throw new Exception("Invalid health camp selected.");
            }

            // Start database transaction.
            $pdo->beginTransaction();

            /*
             * IMPORTANT:
             * Use the phone number to identify an existing patient.
             * If the patient already exists, reuse the same patient_id.
             * Do not create another patient profile for another camp.
             */
            $findPatient = $pdo->prepare("
                SELECT patient_id
                FROM patients
                WHERE TRIM(phone) = ?
                ORDER BY patient_id ASC
                LIMIT 1
                FOR UPDATE
            ");

            $findPatient->execute([$cleanPhone]);

            $existingPatientId = $findPatient->fetchColumn();

            if ($existingPatientId) {

                // Existing patient: reuse the same Patient ID.
                $patientId = (int)$existingPatientId;

            } else {

                // New patient: create a new patient profile.
                $insertPatient = $pdo->prepare("
                    INSERT INTO patients
                        (full_name, age, gender, phone)
                    VALUES (?, ?, ?, ?)
                ");

                $insertPatient->execute([
                    $patientName,
                    $age,
                    $gender,
                    $cleanPhone
                ]);

                $patientId = (int)$pdo->lastInsertId();
            }

            /*
             * Prevent the same patient from registering twice
             * for the same health camp.
             *
             * The patient can register for a different camp.
             */
            $checkRegistration = $pdo->prepare("
                SELECT registration_id, token_number
                FROM registrations
                WHERE patient_id = ? AND camp_id = ?
                LIMIT 1
            ");

            $checkRegistration->execute([
                $patientId,
                $campId
            ]);

            $alreadyRegistered = $checkRegistration->fetch(
                PDO::FETCH_ASSOC
            );

            if ($alreadyRegistered) {
                throw new Exception(
                    "This patient is already registered for this camp. " .
                    "Existing token number: " .
                    (int)$alreadyRegistered["token_number"]
                );
            }

            /*
             * Generate token separately for each camp.
             * Every camp starts its own token sequence.
             */
            $tokenStmt = $pdo->prepare("
                SELECT COALESCE(MAX(token_number), 0) + 1
                FROM registrations
                WHERE camp_id = ?
            ");

            $tokenStmt->execute([$campId]);

            $tokenNumber = (int)$tokenStmt->fetchColumn();

            // Insert the registration using the same patient_id.
            $registrationStmt = $pdo->prepare("
                INSERT INTO registrations
                (
                    patient_id,
                    camp_id,
                    token_number,
                    registration_type,
                    queue_status,
                    registered_at
                )
                VALUES (?, ?, ?, ?, 'Waiting', NOW())
            ");

            $registrationStmt->execute([
                $patientId,
                $campId,
                $tokenNumber,
                $registrationType
            ]);

            // Save all changes.
            $pdo->commit();

            $message = "Registration successful!";

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($e->getMessage());

            $tokenNumber = null;
            $patientId = null;

            $message = "Registration failed: " . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Patient Registration</title>

<style>
* {
    box-sizing: border-box;
}

body {
    font-family: Arial, sans-serif;
    background: #f0f6ff;
    margin: 0;
    padding: 20px;
    color: #24364b;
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
}

.camp-info {
    background: #e8f4ff;
    padding: 18px;
    border-radius: 10px;
    margin-bottom: 20px;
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

@media (max-width: 600px) {
    body {
        padding: 10px;
    }

    .container {
        padding: 20px;
    }
}
</style>

</head>

<body>

<div class="container">

    <h1>Register for a Health Camp</h1>

    <p>Enter the patient's details below. All fields are required.</p>

    <?php if ($message !== ""): ?>

        <div class="message" role="status">
            <?= htmlspecialchars($message, ENT_QUOTES, "UTF-8") ?>
        </div>

    <?php endif; ?>


    <?php if (
        $tokenNumber !== null &&
        $message === "Registration successful!"
    ): ?>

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
                <strong>
                    <?= htmlspecialchars(
                        $registrationType,
                        ENT_QUOTES,
                        "UTF-8"
                    ) ?>
                </strong>
            </p>

            <p>
                Your Patient ID will remain the same
                when registering for another camp
                using the same phone number.
            </p>

            <p>Please wait for your turn.</p>

            <a href="register.php"
               style="color:#075ba5;">
                Register another patient
            </a>

        </div>

    <?php else: ?>


        <?php if ($isOnSpot && $selectedCamp): ?>

            <div class="camp-info">

                <h2>
                    <?= htmlspecialchars(
                        $selectedCamp["camp_name"],
                        ENT_QUOTES,
                        "UTF-8"
                    ) ?>
                </h2>

                <p>
                    <strong>Location:</strong>
                    <?= htmlspecialchars(
                        $selectedCamp["location"],
                        ENT_QUOTES,
                        "UTF-8"
                    ) ?>
                </p>

                <p>
                    <strong>Date:</strong>
                    <?= htmlspecialchars(
                        $selectedCamp["camp_date"],
                        ENT_QUOTES,
                        "UTF-8"
                    ) ?>
                </p>

                <p><strong>Registration Type:</strong> On-Spot</p>

            </div>

        <?php endif; ?>


        <?php if (!$isOnSpot || $selectedCamp): ?>

            <form method="POST"
                  action="<?= htmlspecialchars(
                      $_SERVER["PHP_SELF"] .
                      ($isOnSpot
                          ? "?camp_id=" . $selectedCampId . "&type=On-Spot"
                          : ""),
                      ENT_QUOTES,
                      "UTF-8"
                  ) ?>">

                <label for="patient_name">
                    Patient Full Name *
                </label>

                <input
                    type="text"
                    id="patient_name"
                    name="patient_name"
                    placeholder="Enter patient's full name"
                    required
                >


                <label for="age">Age *</label>

                <input
                    type="number"
                    id="age"
                    name="age"
                    placeholder="Enter age"
                    min="1"
                    max="120"
                    required
                >


                <label for="gender">Gender *</label>

                <select id="gender" name="gender" required>

                    <option value="">Select gender</option>
                    <option value="Male">Male</option>
                    <option value="Female">Female</option>
                    <option value="Other">Other</option>

                </select>


                <label for="phone">Phone Number *</label>

                <input
                    type="tel"
                    id="phone"
                    name="phone"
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

                    <select id="camp_id" name="camp_id" required>

                        <option value="">Choose a camp</option>

                        <?php foreach ($camps as $camp): ?>

                            <option value="<?= (int)$camp["camp_id"] ?>">

                                <?= htmlspecialchars(
                                    $camp["camp_name"] . " - " .
                                    $camp["location"] . " - " .
                                    $camp["camp_date"],
                                    ENT_QUOTES,
                                    "UTF-8"
                                ) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                <?php endif; ?>


                <label for="registration_type">
                    Registration Type
                </label>

                <input
                    type="text"
                    id="registration_type"
                    value="<?= $isOnSpot
                        ? "On-Spot Registration"
                        : "Online Registration" ?>"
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
