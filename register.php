<?php
require_once "database.php";

$message = "";
$tokenNumber = null;
$selectedCampId = isset($_GET['camp_id']) ? (int)$_GET['camp_id'] : 0;

// QR mode: camp_id exists and type is On-Spot
$isOnSpot = (
    isset($_GET['type']) &&
    $_GET['type'] === 'On-Spot' &&
    $selectedCampId > 0
);

$registrationType = $isOnSpot ? "On-Spot" : "Online";

// Fetch camps
$campStmt = $pdo->query("
    SELECT camp_id, camp_name, location, camp_date
    FROM health_camps
    ORDER BY camp_date ASC
");

$camps = $campStmt->fetchAll(PDO::FETCH_ASSOC);

// Get selected camp details for QR registration
$selectedCamp = null;

if ($isOnSpot) {
    $campStmt = $pdo->prepare("
        SELECT camp_id, camp_name, location, camp_date
        FROM health_camps
        WHERE camp_id = ?
    ");
    $campStmt->execute([$selectedCampId]);
    $selectedCamp = $campStmt->fetch(PDO::FETCH_ASSOC);

    if (!$selectedCamp) {
        $message = "The selected health camp does not exist.";
    }
}

// Registration processing
if ($_SERVER["REQUEST_METHOD"] === "POST" && empty($message)) {

    $patientName = trim($_POST['patient_name'] ?? '');
    $age = (int)($_POST['age'] ?? 0);
    $gender = trim($_POST['gender'] ?? '');
    $phone = trim($_POST['phone'] ?? '');

    // Camp ID
    if ($isOnSpot) {
        $campId = $selectedCampId;
    } else {
        $campId = (int)($_POST['camp_id'] ?? 0);
    }

    // Registration type cannot be changed in QR mode
    $registrationType = $isOnSpot ? "On-Spot" : "Online";

    if (
        empty($patientName) ||
        $age <= 0 ||
        empty($gender) ||
        empty($phone) ||
        $campId <= 0
    ) {
        $message = "Please fill in all required fields.";
    } else {

        try {

            // Verify camp exists
            $checkCamp = $pdo->prepare("
                SELECT camp_id
                FROM health_camps
                WHERE camp_id = ?
            ");
            $checkCamp->execute([$campId]);

            if (!$checkCamp->fetch()) {
                throw new Exception("Invalid health camp selected.");
            }

            $pdo->beginTransaction();

            /*
             * Insert patient
             * Change column names below only if your patients table
             * uses different column names.
             */

            $patientStmt = $pdo->prepare("
                INSERT INTO patients
                (patient_name, age, gender, phone)
                VALUES (?, ?, ?, ?)
            ");

            $patientStmt->execute([
                $patientName,
                $age,
                $gender,
                $phone
            ]);

            $patientId = $pdo->lastInsertId();

            // Generate token separately for each camp
            $tokenStmt = $pdo->prepare("
                SELECT COALESCE(MAX(token_number), 0) + 1
                AS next_token
                FROM registrations
                WHERE camp_id = ?
            ");

            $tokenStmt->execute([$campId]);
            $tokenNumber = $tokenStmt->fetch(PDO::FETCH_ASSOC)['next_token'];

            // Insert registration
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

            $pdo->commit();

            $message = "Registration successful!";

        } catch (Exception $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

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
body {
    font-family: Arial, sans-serif;
    background: #f0f6ff;
    margin: 0;
    padding: 20px;
}

.container {
    max-width: 850px;
    margin: auto;
    background: white;
    padding: 30px;
    border-radius: 15px;
    box-shadow: 0 5px 20px rgba(0,0,0,0.1);
}

h1 {
    color: #123d75;
}

label {
    display: block;
    margin-top: 18px;
    font-weight: bold;
}

input, select {
    width: 100%;
    padding: 14px;
    margin-top: 8px;
    border: 1px solid #ccc;
    border-radius: 8px;
    box-sizing: border-box;
    font-size: 16px;
}

button {
    width: 100%;
    margin-top: 25px;
    padding: 15px;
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
    font-size: 50px;
    font-weight: bold;
    color: #08753c;
}

@media(max-width:600px) {
    .container {
        padding: 20px;
    }
}
</style>
</head>

<body>

<div class="container">

<h1>Register for a Health Camp</h1>

<p>Enter the patient's details below. Fields marked with * are required.</p>

<?php if (!empty($message)): ?>
    <div class="message">
        <?php echo htmlspecialchars($message); ?>
    </div>
<?php endif; ?>

<?php if ($tokenNumber !== null && $message === "Registration successful!"): ?>

    <div class="token-box">
        <h2>Registration Successful!</h2>

        <p>Your Token Number</p>

        <div class="token-number">
            <?php echo htmlspecialchars((string)$tokenNumber); ?>
        </div>

        <p>Registration Type:
            <strong>
                <?php echo htmlspecialchars($registrationType); ?>
            </strong>
        </p>

        <p>Please wait for your turn.</p>
    </div>

<?php else: ?>

    <?php if ($isOnSpot && $selectedCamp): ?>

        <div class="camp-info">
            <h2><?php echo htmlspecialchars($selectedCamp['camp_name']); ?></h2>

            <p>
                <strong>Location:</strong>
                <?php echo htmlspecialchars($selectedCamp['location']); ?>
            </p>

            <p>
                <strong>Date:</strong>
                <?php echo htmlspecialchars($selectedCamp['camp_date']); ?>
            </p>

            <p>
                <strong>Registration Type:</strong>
                On-Spot Registration
            </p>
        </div>

    <?php endif; ?>

    <form method="POST">

        <label>Patient Full Name *</label>

        <input type="text"
               name="patient_name"
               placeholder="Enter patient's full name"
               required>

        <label>Age *</label>

        <input type="number"
               name="age"
               placeholder="Enter age"
               min="1"
               max="120"
               required>

        <label>Gender *</label>

        <select name="gender" required>
            <option value="">Select gender</option>
            <option value="Male">Male</option>
            <option value="Female">Female</option>
            <option value="Other">Other</option>
        </select>

        <label>Phone Number *</label>

        <input type="tel"
               name="phone"
               placeholder="Enter phone number"
               required>

        <?php if ($isOnSpot && $selectedCamp): ?>

            <input type="hidden"
                   name="camp_id"
                   value="<?php echo $selectedCampId; ?>">

        <?php else: ?>

            <label>Select Health Camp *</label>

            <select name="camp_id" required>

                <option value="">Choose a camp</option>

                <?php foreach ($camps as $camp): ?>

                    <option value="<?php echo $camp['camp_id']; ?>">

                        <?php
                        echo htmlspecialchars(
                            $camp['camp_name'] . " - " .
                            $camp['location'] . " - " .
                            $camp['camp_date']
                        );
                        ?>

                    </option>

                <?php endforeach; ?>

            </select>

        <?php endif; ?>

        <label>Registration Type</label>

        <input type="text"
               value="<?php echo $isOnSpot ? 'On-Spot Registration' : 'Online Registration'; ?>"
               readonly>

        <button type="submit">
            Register and Get Token →
        </button>

    </form>

<?php endif; ?>

</div>

</body>
</html>