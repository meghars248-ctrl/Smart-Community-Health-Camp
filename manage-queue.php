
<?php
session_start();
require_once "database.php";

// Session and role protection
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

$statuses = ["Waiting", "In Consultation", "Completed"];

$message = "";
$error = "";

// Read filters
$statusFilter = $_GET["status"] ?? "";
$campFilter = filter_input(INPUT_GET, "camp_id", FILTER_VALIDATE_INT);
$search = trim($_GET["search"] ?? "");

if (!in_array($statusFilter, $statuses, true)) {
    $statusFilter = "";
}

if (!$campFilter || $campFilter < 1) {
    $campFilter = null;
}

// Update patient status
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_status"])) {

    $registrationId = filter_input(
        INPUT_POST,
        "registration_id",
        FILTER_VALIDATE_INT
    );

    $newStatus = $_POST["queue_status"] ?? "";

    if (
        !$registrationId ||
        !in_array($newStatus, $statuses, true)
    ) {
        $error = "Invalid registration or status.";
    } else {
        try {
            $update = $pdo->prepare(
                "UPDATE registrations
                 SET queue_status = ?
                 WHERE registration_id = ?"
            );

            $update->execute([$newStatus, $registrationId]);

            $params = ["status" => $_POST["return_status"] ?? ""];

            if (!in_array($params["status"], $statuses, true)) {
                $params["status"] = "";
            }

            if (!empty($_POST["return_camp_id"])) {
                $params["camp_id"] = (int)$_POST["return_camp_id"];
            }

            if (!empty($_POST["return_search"])) {
                $params["search"] = trim($_POST["return_search"]);
            }

            $params = array_filter(
                $params,
                fn($value) => $value !== ""
            );

            $params["updated"] = "1";

            header("Location: manage-queue.php?" . http_build_query($params));
            exit;

        } catch (PDOException $e) {
            $error = "Unable to update patient status.";
        }
    }
}

if (isset($_GET["updated"])) {
    $message = "Patient status updated successfully.";
}

// Initialize records
$camps = [];
$registrations = [];

$counts = [
    "Waiting" => 0,
    "In Consultation" => 0,
    "Completed" => 0
];

$totalDisplayed = 0;
$selectedCampName = "";

try {

    // Get all health camps
    $campStmt = $pdo->query(
        "SELECT camp_id, camp_name, location, camp_date
         FROM health_camps
         ORDER BY camp_date ASC"
    );

    $camps = $campStmt->fetchAll(PDO::FETCH_ASSOC);

    // Get total patients in each queue status
    $countStmt = $pdo->query(
        "SELECT queue_status, COUNT(*) AS total
         FROM registrations
         GROUP BY queue_status"
    );

    foreach ($countStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (isset($counts[$row["queue_status"]])) {
            $counts[$row["queue_status"]] = (int)$row["total"];
        }
    }

    // Find selected camp
    if ($campFilter !== null) {
        $campNameStmt = $pdo->prepare(
            "SELECT camp_name FROM health_camps WHERE camp_id = ?"
        );

        $campNameStmt->execute([$campFilter]);
        $selectedCampName = (string)$campNameStmt->fetchColumn();

        if ($selectedCampName === "") {
            $campFilter = null;
            $error = "Selected camp was not found.";
        }
    }

    // Main patient query
    $sql = "
        SELECT
            r.registration_id,
            r.patient_id,
            r.camp_id,
            r.token_number,
            r.registration_type,
            r.queue_status,
            r.registered_at,

            p.full_name,
            p.age,
            p.gender,
            p.phone,

            c.camp_name,
            c.location,
            c.camp_date

        FROM registrations r

        INNER JOIN patients p
            ON r.patient_id = p.patient_id

        INNER JOIN health_camps c
            ON r.camp_id = c.camp_id

        WHERE 1 = 1
    ";

    $params = [];

    // Status filter
    if ($statusFilter !== "") {
        $sql .= " AND r.queue_status = ?";
        $params[] = $statusFilter;
    }

    // Camp filter
    if ($campFilter !== null) {
        $sql .= " AND r.camp_id = ?";
        $params[] = $campFilter;
    }

    // Search filter
    if ($search !== "") {
        $sql .= "
            AND (
                p.full_name LIKE ?
                OR CAST(r.token_number AS CHAR) = ?
                OR CAST(r.patient_id AS CHAR) = ?
            )
        ";

        $params[] = "%" . $search . "%";
        $params[] = $search;
        $params[] = $search;
    }

    $sql .= "
        ORDER BY
            c.camp_date ASC,
            r.token_number ASC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $registrations = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $totalDisplayed = count($registrations);

} catch (PDOException $e) {
    $error = "Unable to retrieve patient records. Please check your database columns.";
}

// Show records when a status, camp or search is selected
$showRecords = (
    $statusFilter !== "" ||
    $campFilter !== null ||
    $search !== ""
);

?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Patient Queue Management</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #f0f6fc;
    color: #23364d;
}

header {
    background: linear-gradient(120deg, #075bbb, #0878e8);
    color: white;
    padding: 20px 5%;
}

.header-row {
    display: flex;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
}

header h1 {
    margin: 0;
    font-size: 23px;
}

nav {
    display: flex;
    flex-wrap: wrap;
    gap: 18px;
    margin-top: 18px;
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
    max-width: 1250px;
    margin: 30px auto;
    padding: 0 20px;
}

h2, h3 {
    color: #164b87;
}

.panel {
    background: white;
    padding: 24px;
    margin: 24px 0;
    border-radius: 14px;
    box-shadow: 0 5px 18px rgba(20, 50, 90, .06);
}

.notice {
    padding: 14px;
    border-radius: 8px;
    background: #dcfce7;
    color: #166534;
    margin: 18px 0;
}

.error {
    background: #fee2e2;
    color: #991b1b;
}

/* Status cards */

.summary-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 18px;
    margin: 25px 0;
}

.summary-card {
    display: block;
    background: white;
    padding: 24px;
    border-radius: 14px;
    border-top: 5px solid #e6a23c;
    text-decoration: none;
    color: #23364d;
    cursor: pointer;
    transition: .2s;
}

.summary-card.consultation {
    border-top-color: #2783df;
}

.summary-card.completed {
    border-top-color: #19a36b;
}

.summary-card:hover,
.summary-card:focus {
    transform: translateY(-4px);
    box-shadow: 0 8px 20px rgba(20, 50, 90, .15);
    outline: 3px solid #cce5ff;
}

.summary-card p {
    font-weight: bold;
    color: #64748b;
}

.summary-number {
    font-size: 34px;
    font-weight: bold;
    color: #163e70;
}

.summary-card small {
    display: block;
    color: #0878e8;
    margin-top: 12px;
}

/* Camp cards */

.camp-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 18px;
}

.camp-card {
    display: block;
    background: white;
    border-left: 5px solid #0878e8;
    border-radius: 12px;
    padding: 20px;
    color: #23364d;
    text-decoration: none;
    cursor: pointer;
}

.camp-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 6px 18px rgba(20, 50, 90, .12);
}

.camp-card h4 {
    color: #075bbb;
    margin-top: 0;
}

.camp-card small {
    color: #0878e8;
    font-weight: bold;
}

/* Search */

.filter-grid {
    display: grid;
    grid-template-columns: 2fr 1fr 1.5fr auto auto;
    gap: 12px;
    align-items: end;
}

.field label {
    display: block;
    font-weight: bold;
    margin-bottom: 8px;
    font-size: 14px;
}

.field input,
.field select {
    width: 100%;
    padding: 12px;
    border: 1px solid #cbd8e6;
    border-radius: 8px;
    min-height: 44px;
}

.btn {
    border: 0;
    background: #0878e8;
    color: white;
    padding: 12px 17px;
    border-radius: 8px;
    cursor: pointer;
    text-decoration: none;
    display: inline-block;
    font-weight: bold;
}

.btn:hover {
    background: #075bbb;
}

.btn-light {
    background: #e7f2ff;
    color: #075bbb;
}

/* Patient records */

.patient-card {
    background: white;
    border-left: 5px solid #0878e8;
    border-radius: 13px;
    padding: 22px;
    margin: 18px 0;
    box-shadow: 0 4px 15px rgba(20, 50, 90, .06);
}

.patient-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
}

.patient-top h3 {
    margin: 0;
}

.token {
    background: #e7f2ff;
    color: #075bbb;
    border-radius: 25px;
    padding: 9px 15px;
    font-weight: bold;
}

.patient-details {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 12px;
    margin: 20px 0;
}

.detail {
    background: #f5f9fe;
    padding: 13px;
    border-radius: 8px;
    overflow-wrap: anywhere;
}

.detail strong {
    display: block;
    margin-bottom: 6px;
    color: #52657b;
    font-size: 13px;
}

.status-badge {
    display: inline-block;
    padding: 6px 12px;
    border-radius: 20px;
    font-weight: bold;
    font-size: 13px;
}

.status-waiting {
    background: #fff0c2;
    color: #855900;
}

.status-consultation {
    background: #dbeafe;
    color: #1d4ed8;
}

.status-completed {
    background: #dcfce7;
    color: #166534;
}

.update-form {
    display: flex;
    flex-wrap: wrap;
    align-items: end;
    gap: 12px;
    padding-top: 18px;
    border-top: 1px solid #e5edf5;
}

.update-form .field {
    flex: 1;
    min-width: 190px;
}

.empty-state {
    background: white;
    padding: 35px 20px;
    text-align: center;
    border-radius: 12px;
    margin: 20px 0;
}

@media(max-width: 850px) {
    .camp-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .filter-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 600px) {
    .summary-grid,
    .camp-grid,
    .filter-grid,
    .patient-details {
        grid-template-columns: 1fr;
    }

    .container {
        padding: 0 12px;
    }

    .panel,
    .patient-card {
        padding: 16px;
    }

    .update-form {
        flex-direction: column;
        align-items: stretch;
    }

    .update-form .field {
        width: 100%;
    }
}
</style>
</head>

<body>

<header>
    <div class="header-row">
        <h1>♥ Smart Community Health Camp</h1>
        <span>Patient Queue Management</span>
    </div>

    <nav>
        <a href="index.php">Home</a>
        <a href="dashboard.php">Dashboard</a>
        <a href="camp-details.php">Camp Details</a>
        <a href="register.php">Patient Registration</a>
        <a href="queue-status.php">Queue Status</a>
        <a href="reports.php">Reports</a>
        <a href="logout.php">Logout</a>
    </nav>
</header>

<main class="container">

    <h2>Patient Queue</h2>

    <p>
        Click a queue status to view the corresponding patient records.
        Click a camp to view its individual token list.
    </p>

    <?php if ($message): ?>
        <div class="notice" role="status"><?= h($message) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="notice error" role="alert"><?= h($error) ?></div>
    <?php endif; ?>


    <!-- THREE STATUS CARDS -->

    <section class="summary-grid">

        <a class="summary-card"
           href="manage-queue.php?status=Waiting">

            <p>Waiting Patients</p>

            <div class="summary-number">
                <?= $counts["Waiting"] ?>
            </div>

            <small>Click to view waiting patient details →</small>

        </a>

        <a class="summary-card consultation"
           href="manage-queue.php?status=In%20Consultation">

            <p>Patients In Consultation</p>

            <div class="summary-number">
                <?= $counts["In Consultation"] ?>
            </div>

            <small>Click to view consultation details →</small>

        </a>

        <a class="summary-card completed"
           href="manage-queue.php?status=Completed">

            <p>Completed Patients</p>

            <div class="summary-number">
                <?= $counts["Completed"] ?>
            </div>

            <small>Click to view completed patient details →</small>

        </a>

    </section>


    <!-- CAMP TOKEN LISTS -->

    <section class="panel">

        <h3>Health Camp Token Lists</h3>

        <p>Select a camp to view its separate patient token list.</p>

        <?php if (count($camps) > 0): ?>

            <div class="camp-grid">

                <?php foreach ($camps as $camp): ?>

                    <a class="camp-card"
                       href="manage-queue.php?camp_id=<?= (int)$camp["camp_id"] ?>">

                        <h4><?= h($camp["camp_name"]) ?></h4>

                        <p>
                            <strong>Location:</strong>
                            <?= h($camp["location"]) ?>
                        </p>

                        <p>
                            <strong>Date:</strong>
                            <?= h($camp["camp_date"]) ?>
                        </p>

                        <small>Click to view this camp's tokens →</small>

                    </a>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="empty-state">
                No health camps available.
            </div>

        <?php endif; ?>

        <p>
            <a href="manage-queue.php">View all / Clear filters</a>
        </p>

    </section>


    <!-- SEARCH -->

    <section class="panel">

        <h3>Search and Filter Patients</h3>

        <form method="get" action="manage-queue.php" class="filter-grid">

            <div class="field">
                <label for="search">Patient Name, ID or Token</label>

                <input
                    type="text"
                    id="search"
                    name="search"
                    value="<?= h($search) ?>"
                    placeholder="Enter patient name or token"
                >
            </div>

            <div class="field">
                <label for="status">Queue Status</label>

                <select name="status" id="status">
                    <option value="">All statuses</option>

                    <?php foreach ($statuses as $option): ?>
                        <option value="<?= h($option) ?>"
                            <?= $statusFilter === $option ? "selected" : "" ?>>
                            <?= h($option) ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <div class="field">
                <label for="camp_id">Health Camp</label>

                <select name="camp_id" id="camp_id">
                    <option value="">All camps</option>

                    <?php foreach ($camps as $camp): ?>
                        <option
                            value="<?= (int)$camp["camp_id"] ?>"
                            <?= $campFilter === (int)$camp["camp_id"] ? "selected" : "" ?>
                        >
                            <?= h($camp["camp_name"]) ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <button class="btn" type="submit">Search</button>

            <a class="btn btn-light" href="manage-queue.php">Clear</a>

        </form>

    </section>


    <!-- PATIENT DETAILS -->

    <?php if ($showRecords): ?>

        <h2>
            <?php if ($statusFilter !== ""): ?>
                <?= h($statusFilter) ?> Patient Details

            <?php elseif ($campFilter !== null): ?>
                <?= h($selectedCampName) ?> - Token List

            <?php else: ?>
                Patient Details
            <?php endif; ?>
        </h2>

        <p>
            Showing <?= $totalDisplayed ?> patient record(s).
        </p>

        <?php if (empty($registrations)): ?>

            <div class="empty-state">
                <h3>No patient records found</h3>
                <p>No patients match the selected status, camp or search.</p>
                <a class="btn" href="manage-queue.php">Show All</a>
            </div>

        <?php else: ?>

            <?php foreach ($registrations as $patient): ?>

                <?php
                    $statusClass = "status-waiting";

                    if ($patient["queue_status"] === "In Consultation") {
                        $statusClass = "status-consultation";
                    }

                    if ($patient["queue_status"] === "Completed") {
                        $statusClass = "status-completed";
                    }
                ?>

                <article class="patient-card">

                    <div class="patient-top">

                        <h3><?= h($patient["full_name"]) ?></h3>

                        <span class="token">
                            Token #<?= (int)$patient["token_number"] ?>
                        </span>

                    </div>

                    <div class="patient-details">

                        <div class="detail">
                            <strong>Patient ID</strong>
                            <?= (int)$patient["patient_id"] ?>
                        </div>

                        <div class="detail">
                            <strong>Patient Name</strong>
                            <?= h($patient["full_name"]) ?>
                        </div>

                        <div class="detail">
                            <strong>Age / Gender</strong>
                            <?= h($patient["age"]) ?> /
                            <?= h($patient["gender"]) ?>
                        </div>

                        <div class="detail">
                            <strong>Contact</strong>
                            <?= h($patient["phone"]) ?>
                        </div>

                        <div class="detail">
                            <strong>Health Camp</strong>
                            <?= h($patient["camp_name"]) ?>
                        </div>

                        <div class="detail">
                            <strong>Camp Date</strong>
                            <?= h($patient["camp_date"]) ?>
                        </div>

                        <div class="detail">
                            <strong>Location</strong>
                            <?= h($patient["location"]) ?>
                        </div>

                        <div class="detail">
                            <strong>Registration Type</strong>
                            <?= h($patient["registration_type"]) ?>
                        </div>

                        <div class="detail">
                            <strong>Registered At</strong>
                            <?= h($patient["registered_at"]) ?>
                        </div>

                        <div class="detail">
                            <strong>Current Queue Status</strong>

                            <span class="status-badge <?= h($statusClass) ?>">
                                <?= h($patient["queue_status"]) ?>
                            </span>
                        </div>

                    </div>

                    <form method="post" action="manage-queue.php" class="update-form">

                        <input
                            type="hidden"
                            name="registration_id"
                            value="<?= (int)$patient["registration_id"] ?>"
                        >

                        <input
                            type="hidden"
                            name="return_status"
                            value="<?= h($statusFilter) ?>"
                        >

                        <input
                            type="hidden"
                            name="return_camp_id"
                            value="<?= $campFilter !== null ? (int)$campFilter : "" ?>"
                        >

                        <input
                            type="hidden"
                            name="return_search"
                            value="<?= h($search) ?>"
                        >

                        <div class="field">

                            <label for="status-<?= (int)$patient["registration_id"] ?>">
                                Change Consultation Status
                            </label>

                            <select
                                id="status-<?= (int)$patient["registration_id"] ?>"
                                name="queue_status"
                                required
                            >

                                <?php foreach ($statuses as $option): ?>

                                    <option
                                        value="<?= h($option) ?>"
                                        <?= $patient["queue_status"] === $option ? "selected" : "" ?>
                                    >
                                        <?= h($option) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <button
                            type="submit"
                            name="update_status"
                            value="1"
                            class="btn"
                        >
                            Update Status
                        </button>

                    </form>

                </article>

            <?php endforeach; ?>

        <?php endif; ?>

    <?php else: ?>

        <div class="empty-state">
            <h3>Select a status or health camp</h3>
            <p>
                Click one of the three status cards above
                to display its patient records.
            </p>
        </div>

    <?php endif; ?>

</main>

</body>
</html>

/* Compact patient cards */
.patient-card {
    padding: 12px 16px;
    margin: 10px 0;
    border-radius: 10px;
}

/* Reduce space in patient heading */
.patient-top {
    margin-bottom: 8px;
    gap: 8px;
}

.patient-top h3 {
    font-size: 17px;
}

/* Smaller token badge */
.token {
    padding: 5px 10px;
    font-size: 13px;
}

/* Compact patient information */
.patient-details {
    grid-template-columns: repeat(2, 1fr);
    gap: 7px;
    margin: 10px 0;
}

.detail {
    padding: 8px 11px;
    font-size: 13px;
}

.detail strong {
    font-size: 12px;
    margin-bottom: 3px;
}

/* Compact status update section */
.update-form {
    padding-top: 10px;
    gap: 10px;
}

.update-form .field label {
    font-size: 13px;
}

.update-form .field select {
    padding: 8px;
    min-height: 36px;
}

.update-form .btn {
    padding: 9px 14px;
    font-size: 13px;
}

/* Mobile layout */
@media (max-width: 600px) {
    .patient-details {
        grid-template-columns: 1fr;
    }

    .patient-card {
        padding: 10px;
    }
}
