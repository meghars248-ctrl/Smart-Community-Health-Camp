<?php
session_start();
require_once "database.php";

// Allow only logged-in Admin, Doctor, or Volunteer users.
if (
    !isset($_SESSION["user_id"], $_SESSION["role"]) ||
    !in_array($_SESSION["role"], ["Admin", "Doctor", "Volunteer"], true)
) {
    header("Location: login.php");
    exit;
}

function h($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

$search = trim($_GET["search"] ?? "");
$patients = [];
$error = "";
$searched = ($search !== "");

if ($searched) {
    try {
        // One row is returned for each camp registration by this patient.
        $sql = "
            SELECT
                p.patient_id,
                p.full_name,
                p.age,
                p.gender,
                p.phone,
                r.registration_id,
                r.camp_id,
                r.token_number,
                r.registration_type,
                r.queue_status,
                r.registered_at,
                c.camp_name,
                c.location,
                c.camp_date
            FROM patients p
            INNER JOIN registrations r
                ON r.patient_id = p.patient_id
            INNER JOIN health_camps c
                ON c.camp_id = r.camp_id
            WHERE p.full_name LIKE ?
               OR CAST(p.patient_id AS CHAR) = ?
               OR p.phone LIKE ?
            ORDER BY p.full_name ASC, r.registered_at DESC
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            "%" . $search . "%",
            $search,
            "%" . $search . "%"
        ]);
        $patients = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $error = "Unable to retrieve patient history. Please check the patients, registrations, and health_camps tables.";
    }
}

$statusClass = [
    "Waiting" => "waiting",
    "In Consultation" => "consulting",
    "Completed" => "completed"
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Patient Details and Camp History</title>
<style>
* { box-sizing: border-box; }
body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #f0f6fc;
    color: #23364d;
}
header {
    background: linear-gradient(120deg, #075bbb, #0878e8);
    color: white;
    padding: 17px 5%;
}
.header-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
}
header h1 { margin: 0; font-size: 22px; }
nav { display: flex; flex-wrap: wrap; gap: 17px; margin-top: 14px; }
nav a { color: white; text-decoration: none; font-weight: bold; }
nav a:hover { text-decoration: underline; }
.container { max-width: 1150px; margin: 28px auto; padding: 0 18px; }
h2, h3 { color: #164b87; }
.panel, .patient-summary, .history-card {
    background: white;
    border-radius: 12px;
    box-shadow: 0 4px 14px rgba(20,50,90,.06);
}
.panel { padding: 20px; margin: 18px 0; }
.search-form {
    display: flex;
    gap: 10px;
    align-items: end;
    flex-wrap: wrap;
}
.field { flex: 1; min-width: 220px; }
label { display: block; font-weight: bold; margin-bottom: 7px; }
input {
    width: 100%;
    min-height: 43px;
    padding: 10px 12px;
    border: 1px solid #cbd8e6;
    border-radius: 8px;
    font-size: 15px;
}
.btn {
    display: inline-block;
    border: 0;
    border-radius: 8px;
    background: #0878e8;
    color: white;
    padding: 12px 18px;
    font-weight: bold;
    text-decoration: none;
    cursor: pointer;
}
.btn:hover { background: #075bbb; }
.btn-light { background: #e7f2ff; color: #075bbb; }
.notice {
    padding: 12px 15px;
    border-radius: 8px;
    margin: 15px 0;
    background: #fee2e2;
    color: #991b1b;
}
.patient-summary {
    padding: 17px 20px;
    border-left: 5px solid #0878e8;
    margin: 18px 0;
}
.patient-summary h3 { margin: 0 0 12px; }
.summary-details {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 8px 15px;
}
.summary-details p { margin: 3px 0; }
.history-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
}
.history-card {
    padding: 15px 18px;
    margin: 12px 0;
    border-left: 5px solid #0878e8;
}
.history-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}
.history-top h3 { margin: 0; font-size: 17px; }
.token {
    background: #e7f2ff;
    color: #075bbb;
    border-radius: 20px;
    padding: 6px 11px;
    font-weight: bold;
    white-space: nowrap;
}
.history-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 8px;
    margin-top: 12px;
}
.detail {
    background: #f5f9fe;
    border-radius: 7px;
    padding: 9px 11px;
    overflow-wrap: anywhere;
    font-size: 13px;
}
.detail strong {
    display: block;
    color: #52657b;
    font-size: 12px;
    margin-bottom: 4px;
}
.badge {
    display: inline-block;
    border-radius: 20px;
    padding: 5px 9px;
    font-size: 12px;
    font-weight: bold;
}
.waiting { background: #fff0c2; color: #855900; }
.consulting { background: #dbeafe; color: #1d4ed8; }
.completed { background: #dcfce7; color: #166534; }
.empty {
    background: white;
    border-radius: 10px;
    padding: 25px;
    text-align: center;
    margin-top: 18px;
}
@media (max-width: 750px) {
    .summary-details { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .history-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 520px) {
    .container { padding: 0 12px; }
    .panel, .patient-summary, .history-card { padding: 13px; }
    .summary-details, .history-grid { grid-template-columns: 1fr; }
    .search-form { align-items: stretch; }
    .search-form .btn { width: 100%; }
}
</style>
</head>
<body>
<header>
    <div class="header-row">
        <h1>♥ Smart Community Health Camp</h1>
        <span>Patient Details and Camp History</span>
    </div>
    <nav>
        <a href="index.php">Home</a>
        <a href="dashboard.php">Dashboard</a>
        <a href="camp-details.php">Camp Details</a>
        <a href="register.php">Patient Registration</a>
        <a href="manage-queue.php">Patient Queue</a>
        <a href="reports.php">Reports</a>
        <a href="logout.php">Logout</a>
    </nav>
</header>

<main class="container">
    <h2>Patient Details</h2>
    <p>Search by patient name, patient ID, or contact number to view all camp registrations.</p>

    <section class="panel">
        <form method="get" action="patient-details.php" class="search-form">
            <div class="field">
                <label for="search">Patient name, ID, or contact number</label>
                <input
                    type="text"
                    id="search"
                    name="search"
                    value="<?= h($search) ?>"
                    placeholder="Enter patient name, ID, or phone number"
                    required
                >
            </div>
            <button type="submit" class="btn">Search Patient</button>
            <a href="patient-details.php" class="btn btn-light">Clear</a>
        </form>
    </section>

    <?php if ($error !== ""): ?>
        <div class="notice" role="alert"><?= h($error) ?></div>
    <?php elseif ($searched && empty($patients)): ?>
        <div class="empty">
            <h3>No patient records found</h3>
            <p>Check the spelling, patient ID, or contact number and try again.</p>
        </div>
    <?php elseif ($searched): ?>
        <?php
        // The query is ordered by patient name. Group rows so each patient
        // has one profile followed by all of their camp registrations.
        $groupedPatients = [];
        foreach ($patients as $record) {
            $id = (int)$record["patient_id"];
            if (!isset($groupedPatients[$id])) {
                $groupedPatients[$id] = [
                    "profile" => $record,
                    "registrations" => []
                ];
            }
            $groupedPatients[$id]["registrations"][] = $record;
        }
        ?>

        <p><strong><?= count($groupedPatients) ?></strong> patient(s) found.</p>

        <?php foreach ($groupedPatients as $group): ?>
            <?php $profile = $group["profile"]; ?>
            <section class="patient-summary">
                <h3><?= h($profile["full_name"]) ?></h3>
                <div class="summary-details">
                    <p><strong>Patient ID:</strong> <?= (int)$profile["patient_id"] ?></p>
                    <p><strong>Age:</strong> <?= h($profile["age"]) ?></p>
                    <p><strong>Gender:</strong> <?= h($profile["gender"]) ?></p>
                    <p><strong>Contact:</strong> <?= h($profile["phone"]) ?></p>
                </div>
            </section>

            <div class="history-heading">
                <h3>Camp Registration History</h3>
                <strong><?= count($group["registrations"]) ?> registration(s)</strong>
            </div>

            <?php foreach ($group["registrations"] as $record): ?>
                <?php
                $status = (string)$record["queue_status"];
                $badgeClass = $statusClass[$status] ?? "waiting";
                ?>
                <article class="history-card">
                    <div class="history-top">
                        <h3><?= h($record["camp_name"]) ?></h3>
                        <span class="token">Token #<?= (int)$record["token_number"] ?></span>
                    </div>

                    <div class="history-grid">
                        <div class="detail">
                            <strong>Camp Location / Venue</strong>
                            <?= h($record["location"]) ?>
                        </div>
                        <div class="detail">
                            <strong>Camp Date</strong>
                            <?= h($record["camp_date"]) ?>
                        </div>
                        <div class="detail">
                            <strong>Registration Date and Time</strong>
                            <?= h($record["registered_at"]) ?>
                        </div>
                        <div class="detail">
                            <strong>Registration Type</strong>
                            <?= h($record["registration_type"]) ?>
                        </div>
                        <div class="detail">
                            <strong>Queue / Attendance Status</strong>
                            <span class="badge <?= h($badgeClass) ?>"><?= h($status) ?></span>
                        </div>
                        <div class="detail">
                            <strong>Registration ID</strong>
                            <?= (int)$record["registration_id"] ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        <?php endforeach; ?>
    <?php else: ?>
        <div class="empty">
            <h3>Search for a patient</h3>
            <p>Enter a patient's name above to see their profile and complete health camp registration history.</p>
        </div>
    <?php endif; ?>
</main>
</body>
</html>
