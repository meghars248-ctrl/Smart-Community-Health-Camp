
<?php
session_start();
require_once __DIR__ . "/database.php";

// Allow only authorized staff.
if (
    !isset($_SESSION["user_id"], $_SESSION["role"]) ||
    !in_array($_SESSION["role"], ["Admin", "Doctor", "Volunteer"], true)
) {
    header("Location: login.php");
    exit;
}

function h($value): string {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

$message = "";
$error = "";

$validStatuses = [
    "Waiting",
    "In Consultation",
    "Completed"
];

// Read filters.
$search = trim($_GET["search"] ?? "");
$statusFilter = $_GET["status"] ?? "";

if (!in_array($statusFilter, $validStatuses, true)) {
    $statusFilter = "";
}

$campFilter = filter_input(INPUT_GET, "camp_id", FILTER_VALIDATE_INT);

if (!$campFilter || $campFilter < 1) {
    $campFilter = null;
}

// Update patient queue status.
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_status"])) {

    $registrationId = filter_input(
        INPUT_POST,
        "registration_id",
        FILTER_VALIDATE_INT
    );

    $newStatus = $_POST["queue_status"] ?? "";

    $returnCamp = filter_input(INPUT_POST, "return_camp_id", FILTER_VALIDATE_INT);
    $returnStatus = $_POST["return_status"] ?? "";
    $returnSearch = trim($_POST["return_search"] ?? "");

    if (
        !$registrationId ||
        !in_array($newStatus, $validStatuses, true)
    ) {
        $error = "Please select a valid patient and queue status.";
    } else {
        try {
            $stmt = $pdo->prepare(
                "UPDATE registrations
                 SET queue_status = ?
                 WHERE registration_id = ?"
            );

            $stmt->execute([$newStatus, $registrationId]);

            if ($stmt->rowCount() >= 0) {
                $redirectParams = [];

                if ($returnCamp && $returnCamp > 0) {
                    $redirectParams["camp_id"] = $returnCamp;
                }

                if (in_array($returnStatus, $validStatuses, true)) {
                    $redirectParams["status"] = $returnStatus;
                }

                if ($returnSearch !== "") {
                    $redirectParams["search"] = $returnSearch;
                }

                $redirectParams["updated"] = "1";

                header(
                    "Location: manage-queue.php?" .
                    http_build_query($redirectParams)
                );
                exit;
            }

        } catch (PDOException $e) {
            $error = "Unable to update patient status. Please try again.";
        }
    }
}

if (isset($_GET["updated"])) {
    $message = "Patient queue status updated successfully.";
}

// Fetch health camps.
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
    $campStmt = $pdo->query(
        "SELECT camp_id, camp_name, location, camp_date
         FROM health_camps
         ORDER BY camp_date DESC"
    );

    $camps = $campStmt->fetchAll(PDO::FETCH_ASSOC);

    // Get queue counts for all registrations.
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

    // Get the selected camp name.
    if ($campFilter !== null) {
        $nameStmt = $pdo->prepare(
            "SELECT camp_name
             FROM health_camps
             WHERE camp_id = ?"
        );

        $nameStmt->execute([$campFilter]);
        $selectedCampName = (string)$nameStmt->fetchColumn();

        if ($selectedCampName === "") {
            $campFilter = null;
            $error = "The selected health camp was not found.";
        }
    }

    // Fetch patient registrations.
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

    if ($statusFilter !== "") {
        $sql .= " AND r.queue_status = ?";
        $params[] = $statusFilter;
    }

    if ($campFilter !== null) {
        $sql .= " AND r.camp_id = ?";
        $params[] = $campFilter;
    }

    if ($search !== "") {
        $sql .= " AND (
            p.full_name LIKE ?
            OR CAST(r.token_number AS CHAR) = ?
            OR CAST(r.patient_id AS CHAR) = ?
        )";

        $params[] = "%" . $search . "%";
        $params[] = $search;
        $params[] = $search;
    }

    // Token numbers are ordered separately within each camp.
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
    $error = "Unable to load records. Please check your database tables and columns.";
}

// Decide whether to show patient records.
$showRecords = (
    $campFilter !== null ||
    $statusFilter !== "" ||
    $search !== ""
);

// Build links while preserving the selected camp.
function queueLink($status = "", $campId = null): string {
    $params = [];

    if ($status !== "") {
        $params["status"] = $status;
    }

    if ($campId !== null) {
        $params["camp_id"] = $campId;
    }

    return "manage-queue.php" .
        (empty($params) ? "" : "?" . http_build_query($params));
}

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
    font-family: Arial, Helvetica, sans-serif;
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
    align-items: center;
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
    margin-top: 17px;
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

h2 {
    color: #124c91;
}

.page-heading p {
    color: #64748b;
    line-height: 1.6;
}

.panel {
    background: white;
    padding: 24px;
    margin: 24px 0;
    border-radius: 15px;
    box-shadow: 0 5px 20px rgba(20, 50, 90, .06);
}

.panel h3 {
    margin-top: 0;
    color: #164b87;
}

/* Notifications */
.notice {
    padding: 14px 16px;
    border-radius: 9px;
    margin: 18px 0;
    background: #dcfce7;
    color: #166534;
}

.notice.error {
    background: #fee2e2;
    color: #991b1b;
}

/* Status summary cards */
.summary-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 18px;
    margin: 25px 0;
}

.summary-card {
    display: block;
    background: white;
    padding: 22px;
    border-radius: 14px;
    border-top: 5px solid #e6a23c;
    box-shadow: 0 5px 18px rgba(20, 50, 90, .06);
    color: inherit;
    text-decoration: none;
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
    box-shadow: 0 8px 22px rgba(20, 50, 90, .15);
    outline: 3px solid #cce5ff;
}

.summary-card p {
    color: #64748b;
    margin: 0 0 10px;
    font-weight: bold;
}

.summary-number {
    color: #163e70;
    font-size: 32px;
    font-weight: bold;
}

.summary-card small {
    display: block;
    margin-top: 10px;
    color: #0878e8;
}

/* Camp cards */
.camp-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
    margin-top: 20px;
}

.camp-card {
    display: block;
    background: #fff;
    padding: 20px;
    border-radius: 12px;
    border-left: 5px solid #0878e8;
    text-decoration: none;
    color: #23364d;
    box-shadow: 0 4px 14px rgba(20, 50, 90, .06);
    transition: .2s;
    cursor: pointer;
}

.camp-card:hover,
.camp-card:focus {
    transform: translateY(-4px);
    box-shadow: 0 8px 20px rgba(20, 50, 90, .15);
    outline: 3px solid #cce5ff;
}

.camp-card h4 {
    color: #075bbb;
    font-size: 18px;
    margin: 0 0 12px;
}

.camp-card p {
    margin: 8px 0;
}

.camp-card small {
    display: block;
    color: #0878e8;
    margin-top: 14px;
    font-weight: bold;
}

.all-camps {
    display: inline-block;
    margin-top: 18px;
    color: #075bbb;
    font-weight: bold;
    text-decoration: none;
}

/* Search */
.filter-grid {
    display: grid;
    grid-template-columns: 2fr 1fr 1.5fr auto auto;
    align-items: end;
    gap: 14px;
}

.field label {
    display: block;
    margin-bottom: 8px;
    font-size: 14px;
    font-weight: bold;
}

.field input,
.field select {
    width: 100%;
    min-height: 44px;
    padding: 10px 12px;
    border: 1px solid #cbd8e6;
    border-radius: 8px;
    background: white;
    color: #23364d;
    font-size: 15px;
}

.field input:focus,
.field select:focus {
    outline: 3px solid #dceeff;
    border-color: #0878e8;
}

.btn {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    min-height: 43px;
    padding: 10px 16px;
    border: 0;
    border-radius: 8px;
    background: #0878e8;
    color: white;
    font-weight: bold;
    text-decoration: none;
    cursor: pointer;
    font-size: 14px;
}

.btn:hover {
    background: #075bbb;
}

.btn-light {
    background: #e7f2ff;
    color: #075bbb;
}

/* Patient records */
.results-heading {
    margin: 28px 0 18px;
    color: #164b87;
}

.results-count {
    color: #64748b;
    margin-bottom: 18px;
}

.patient-card {
    background: white;
    padding: 22px;
    margin-bottom: 18px;
    border: 1px solid #e2eaf3;
    border-left: 5px solid #0878e8;
    border-radius: 14px;
    box-shadow: 0 4px 16px rgba(20, 50, 90, .05);
}

.patient-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
}

.patient-top h3 {
    color: #075bbb;
    margin: 0;
}

.token {
    display: inline-block;
    padding: 9px 14px;
    border-radius: 25px;
    background: #e7f2ff;
    color: #075bbb;
    font-weight: bold;
}

.patient-details {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
    margin: 20px 0;
}

.detail {
    padding: 13px;
    border-radius: 8px;
    background: #f5f9fe;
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
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 13px;
    font-weight: bold;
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
    border-radius: 12px;
    text-align: center;
    margin: 20px 0;
}

.empty-state h3 {
    color: #164b87;
}

@media (max-width: 900px) {
    .camp-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .filter-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .summary-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 600px) {
    .container {
        margin: 20px auto;
        padding: 0 12px;
    }

    .panel,
    .patient-card {
        padding: 17px;
    }

    .camp-grid,
    .filter-grid,
    .summary-grid,
    .patient-details {
        grid-template-columns: 1fr;
    }

    .filter-grid .btn {
        width: 100%;
    }

    .update-form {
        flex-direction: column;
        align-items: stretch;
    }

    .update-form .field {
        min-width: 0;
        width: 100%;
    }

    .update-form .btn {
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

    <section class="page-heading">
        <h2>Patient Queue</h2>
        <p>
            View waiting, consultation and completed patients separately.
            Select a health camp to see its individual token list.
        </p>
    </section>

    <?php if ($message !== ""): ?>
        <div class="notice" role="status">
            <?= h($message) ?>
        </div>
    <?php endif; ?>

    <?php if ($error !== ""): ?>
        <div class="notice error" role="alert">
            <?= h($error) ?>
        </div>
    <?php endif; ?>

    <!-- STATUS SUMMARY -->
    <section class="summary-grid">

        <a class="summary-card"
           href="<?= h(queueLink("Waiting", $campFilter)) ?>"
           aria-label="View waiting patients">

            <p>Waiting Patients</p>

            <div class="summary-number">
                <?= $counts["Waiting"] ?>
            </div>

            <small>Click to view waiting patient details</small>
        </a>

        <a class="summary-card consultation"
           href="<?= h(queueLink("In Consultation", $campFilter)) ?>"
           aria-label="View patients in consultation">

            <p>Patients In Consultation</p>

            <div class="summary-number">
                <?= $counts["In Consultation"] ?>
            </div>

            <small>Click to view consultation details</small>
        </a>

        <a class="summary-card completed"
           href="<?= h(queueLink("Completed", $campFilter)) ?>"
           aria-label="View completed patients">

            <p>Completed Patients</p>

            <div class="summary-number">
                <?= $counts["Completed"] ?>
            </div>

            <small>Click to view completed patient details</small>
        </a>

    </section>

    <!-- HEALTH CAMP TOKEN LISTS -->
    <section class="panel">

        <h3>Health Camp Token Lists</h3>

        <p>Select a camp to view only the patients and tokens registered for that camp.</p>

        <?php if (count($camps) > 0): ?>

            <div class="camp-grid">

                <?php foreach ($camps as $camp): ?>

                    <a class="camp-card"
                       href="manage-queue.php?camp_id=<?= (int)$camp["camp_id"] ?>"
                       aria-label="View tokens for <?= h($camp["camp_name"]) ?>">

                        <h4><?= h($camp["camp_name"]) ?></h4>

                        <p>
                            <strong>Location:</strong>
                            <?= h($camp["location"]) ?>
                        </p>

                        <p>
                            <strong>Date:</strong>
                            <?= h($camp["camp_date"]) ?>
                        </p>

                        <small>Click to view this camp's token list →</small>

                    </a>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="empty-state">
                <h3>No health camps found</h3>
                <p>Please add a health camp before viewing its token list.</p>
            </div>

        <?php endif; ?>

        <a class="all-camps" href="manage-queue.php">
            View all camps and clear selection
        </a>

    </section>

    <!-- SEARCH AND FILTER -->
    <section class="panel">

        <h3>Search and Filter Patients</h3>

        <form method="get" action="manage-queue.php" class="filter-grid">

            <div class="field">
                <label for="search">Patient Name, ID or Token Number</label>

                <input
                    type="search"
                    id="search"
                    name="search"
                    placeholder="Enter patient name, ID or token"
                    value="<?= h($search) ?>"
                >
            </div>

            <div class="field">
                <label for="status">Queue Status</label>

                <select id="status" name="status">
                    <option value="">All statuses</option>

                    <?php foreach ($validStatuses as $option): ?>
                        <option value="<?= h($option) ?>"
                            <?= $statusFilter === $option ? "selected" : "" ?>>
                            <?= h($option) ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <div class="field">
                <label for="camp_id">Health Camp</label>

                <select id="camp_id" name="camp_id">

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

            <button type="submit" class="btn">Search</button>

            <a href="manage-queue.php" class="btn btn-light">Clear</a>

        </form>

    </section>

    <!-- PATIENT DETAILS -->
    <?php if ($showRecords): ?>

        <h3 class="results-heading">

            <?php if ($statusFilter !== ""): ?>
                <?= h($statusFilter) ?> Patient Details

            <?php elseif ($campFilter !== null): ?>
                <?= h($selectedCampName) ?> - Patient Token List

            <?php else: ?>
                Patient Details
            <?php endif; ?>

        </h3>

        <p class="results-count">
            Showing <strong><?= $totalDisplayed ?></strong>
            matching patient registration(s).
        </p>

        <?php if (count($registrations) === 0): ?>

            <section class="empty-state">
                <h3>No matching patients found</h3>

                <p>
                    There are no registrations matching your selected camp,
                    status or search.
                </p>

                <a href="manage-queue.php" class="btn">
                    Show All Camps
                </a>
            </section>

        <?php else: ?>

            <?php foreach ($registrations as $patient): ?>

                <?php
                    $statusClass = "status-waiting";

                    if ($patient["queue_status"] === "In Consultation") {
                        $statusClass = "status-consultation";
                    } elseif ($patient["queue_status"] === "Completed") {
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
                            <strong>Contact Number</strong>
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
                            <strong>Registration Date</strong>
                            <?= h($patient["registered_at"]) ?>
                        </div>

                        <div class="detail">
                            <strong>Current Queue Status</strong>

                            <span class="status-badge <?= h($statusClass) ?>">
                                <?= h($patient["queue_status"]) ?>
                            </span>
                        </div>

                    </div>

                    <!-- UPDATE STATUS -->
                    <form method="post" action="manage-queue.php" class="update-form">

                        <input
                            type="hidden"
                            name="registration_id"
                            value="<?= (int)$patient["registration_id"] ?>"
                        >

                        <input
                            type="hidden"
                            name="return_camp_id"
                            value="<?= $campFilter !== null ? (int)$campFilter : "" ?>"
                        >

                        <input
                            type="hidden"
                            name="return_status"
                            value="<?= h($statusFilter) ?>"
                        >

                        <input
                            type="hidden"
                            name="return_search"
                            value="<?= h($search) ?>"
                        >

                        <div class="field">

                            <label for="queue-status-<?= (int)$patient["registration_id"] ?>">
                                Change Consultation Status
                            </label>

                            <select
                                id="queue-status-<?= (int)$patient["registration_id"] ?>"
                                name="queue_status"
                                required
                            >

                                <?php foreach ($validStatuses as $option): ?>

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

        <section class="empty-state">
            <h3>Select a Queue Status or Health Camp</h3>

            <p>
                Click Waiting, In Consultation or Completed above,
                or select an individual health camp to see its patient token list.
            </p>
        </section>

    <?php endif; ?>

</main>

</body>
</html>
