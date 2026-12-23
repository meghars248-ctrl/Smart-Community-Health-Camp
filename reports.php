
<?php
require_once __DIR__ . '/includes/lib.php';

need_role(['Admin', 'Doctor', 'Volunteer']);

function report_count(PDO $pdo, string $sql): int {
    return (int)$pdo->query($sql)->fetchColumn();
}

$totalCamps = 0;
$totalPatients = 0;
$totalRegistrations = 0;
$waitingPatients = 0;
$consultations = 0;
$completedPatients = 0;
$totalMedicineStock = null;
$campReports = [];
$reportError = '';

try {
    $totalCamps = report_count(
        $pdo,
        "SELECT COUNT(*) FROM health_camps"
    );

    $totalPatients = report_count(
        $pdo,
        "SELECT COUNT(*) FROM patients"
    );

    $totalRegistrations = report_count(
        $pdo,
        "SELECT COUNT(*) FROM registrations"
    );

    $waitingPatients = report_count(
        $pdo,
        "SELECT COUNT(*) FROM registrations
         WHERE queue_status = 'Waiting'"
    );

    $consultations = report_count(
        $pdo,
        "SELECT COUNT(*) FROM registrations
         WHERE queue_status = 'In Consultation'"
    );

    $completedPatients = report_count(
        $pdo,
        "SELECT COUNT(*) FROM registrations
         WHERE queue_status = 'Completed'"
    );

    $stockStmt = $pdo->query(
        "SELECT COALESCE(SUM(quantity), 0) FROM medicines"
    );
    $totalMedicineStock = (int)$stockStmt->fetchColumn();

    $sql = "
        SELECT
            hc.camp_id,
            hc.camp_name,
            hc.location,
            hc.camp_date,
            hc.status,
            COUNT(r.registration_id) AS registrations,
            COALESCE(SUM(
                CASE WHEN r.queue_status = 'Waiting'
                THEN 1 ELSE 0 END
            ), 0) AS waiting,
            COALESCE(SUM(
                CASE WHEN r.queue_status = 'In Consultation'
                THEN 1 ELSE 0 END
            ), 0) AS in_consultation,
            COALESCE(SUM(
                CASE WHEN r.queue_status = 'Completed'
                THEN 1 ELSE 0 END
            ), 0) AS completed
        FROM health_camps hc
        LEFT JOIN registrations r
            ON hc.camp_id = r.camp_id
        GROUP BY
            hc.camp_id,
            hc.camp_name,
            hc.location,
            hc.camp_date,
            hc.status
        ORDER BY hc.camp_date DESC, hc.camp_id DESC
    ";

    $campReports = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $ex) {
    error_log($ex->getMessage());
    $reportError = 'Unable to load complete report information. Please check the database.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Health Camp Reports</title>

<style>
* { box-sizing: border-box; }

body {
    margin: 0;
    background: #f0f6fc;
    color: #203047;
    font-family: Arial, sans-serif;
}

header {
    background: #075bd8;
    color: white;
    padding: 18px 5%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
}

header h2 { margin: 0; font-size: 22px; }

nav {
    display: flex;
    gap: 16px;
    flex-wrap: wrap;
}

nav a {
    color: white;
    text-decoration: none;
    font-weight: bold;
}

nav a:hover { text-decoration: underline; }

.container {
    max-width: 1200px;
    margin: 30px auto;
    padding: 0 20px;
}

.intro, .panel {
    background: white;
    padding: 25px;
    border-radius: 16px;
    margin-bottom: 24px;
    box-shadow: 0 5px 20px rgba(20, 50, 90, .07);
}

h1 { color: #124c9c; margin-top: 0; }
h2 { color: #174b85; }

.stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 18px;
    margin-bottom: 24px;
}

.stat {
    background: white;
    padding: 22px;
    border-radius: 14px;
    border-top: 5px solid #087be0;
    box-shadow: 0 4px 16px rgba(20, 50, 90, .06);
}

.stat:nth-child(2) { border-top-color: #0e9384; }
.stat:nth-child(3) { border-top-color: #e59a31; }
.stat:nth-child(4) { border-top-color: #6556c9; }
.stat:nth-child(5) { border-top-color: #db6b58; }
.stat:nth-child(6) { border-top-color: #2388b5; }

.stat p { margin: 0 0 10px; color: #52657b; }

.number {
    font-size: 32px;
    font-weight: bold;
    color: #173c72;
}

.table-wrap { overflow-x: auto; }

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 760px;
}

th, td {
    padding: 13px;
    border-bottom: 1px solid #e1e9f2;
    text-align: left;
}

th { background: #e6f2ff; color: #164a83; }

.status {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 20px;
    background: #e6f2ff;
    color: #164a83;
    font-size: 13px;
}

.actions {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
}

.actions a, .print-btn {
    display: inline-block;
    padding: 11px 16px;
    border: 0;
    border-radius: 7px;
    background: #087be0;
    color: white;
    text-decoration: none;
    cursor: pointer;
    font-size: 14px;
}

.note {
    padding: 12px;
    background: #fff5d9;
    border-radius: 8px;
    color: #704f00;
}

footer {
    text-align: center;
    padding: 22px;
    color: #61738a;
}

@media print {
    header, .actions, .print-btn, footer { display: none; }
    body { background: white; }
    .container { margin: 0; max-width: none; }
    .intro, .panel, .stat { box-shadow: none; }
}

@media(max-width: 600px) {
    .container { padding: 0 12px; }
    .intro, .panel { padding: 17px; }
}
</style>
</head>

<body>

<header>
    <h2>♥ Smart Community Health Camp</h2>
    <nav>
        <a href="index.php">Home</a>
        <a href="dashboard.php">Dashboard</a>
        <a href="camp-details.php">Camp Details</a>
        <a href="manage-queue.php">Patient Queue</a>
        <?php if (($_SESSION['role'] ?? '') === 'Admin'): ?>
            <a href="manage-medicines.php">Medicine Inventory</a>
            <a href="manage-users.php">Manage Users</a>
        <?php endif; ?>
        <a href="logout.php">Logout</a>
    </nav>
</header>

<main class="container">

    <section class="intro">
        <h1>Health Camp Reports Dashboard</h1>
        <p>
            Monitor health camps, patient registrations,
            consultation progress, and medicine inventory.
        </p>

        <p>
            Report generated:
            <?= e(date('d M Y, h:i A')) ?>
        </p>

        <button class="print-btn" onclick="window.print()">
            Print / Save as PDF
        </button>
    </section>

    <?php if ($reportError !== ''): ?>
        <div class="note"><?= e($reportError) ?></div>
    <?php endif; ?>

    <section class="stats">

        <div class="stat">
            <p>Total Health Camps</p>
            <div class="number"><?= $totalCamps ?></div>
        </div>

        <div class="stat">
            <p>Registered Patients</p>
            <div class="number"><?= $totalPatients ?></div>
        </div>

        <div class="stat">
            <p>Total Registrations</p>
            <div class="number"><?= $totalRegistrations ?></div>
        </div>

        <div class="stat">
            <p>Patients Waiting</p>
            <div class="number"><?= $waitingPatients ?></div>
        </div>

        <div class="stat">
            <p>In Consultation</p>
            <div class="number"><?= $consultations ?></div>
        </div>

        <div class="stat">
            <p>Completed Consultations</p>
            <div class="number"><?= $completedPatients ?></div>
        </div>

        <div class="stat">
            <p>Medicine Units in Stock</p>
            <div class="number">
                <?= $totalMedicineStock === null ? 'N/A' : $totalMedicineStock ?>
            </div>
        </div>

    </section>

    <section class="panel">
        <h2>Camp-wise Registration Report</h2>

        <p>
            View patient registrations and consultation progress
            for each health camp.
        </p>

        <?php if ($reportError !== ''): ?>
            <p class="note"><?= e($reportError) ?></p>

        <?php elseif (!$campReports): ?>
            <p>No health camps found. Add a camp first.</p>

        <?php else: ?>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Camp Name</th>
                            <th>Location</th>
                            <th>Date</th>
                            <th>Status</th>
                            <th>Registrations</th>
                            <th>Waiting</th>
                            <th>In Consultation</th>
                            <th>Completed</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($campReports as $camp): ?>
                            <tr>
                                <td><?= e($camp['camp_name']) ?></td>
                                <td><?= e($camp['location']) ?></td>
                                <td><?= e($camp['camp_date']) ?></td>
                                <td>
                                    <span class="status">
                                        <?= e($camp['status']) ?>
                                    </span>
                                </td>
                                <td><?= (int)$camp['registrations'] ?></td>
                                <td><?= (int)$camp['waiting'] ?></td>
                                <td><?= (int)$camp['in_consultation'] ?></td>
                                <td><?= (int)$camp['completed'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php endif; ?>
    </section>

    <section class="panel">
        <h2>Quick Actions</h2>

        <div class="actions">
            <a href="camp-details.php">Health Camps</a>
            <a href="manage-queue.php">Patient Queue</a>
            <a href="volunteer-list.php">Volunteer List</a>

            <?php if (($_SESSION['role'] ?? '') === 'Admin'): ?>
                <a href="manage-camps.php">Manage Camps</a>
                <a href="manage-medicines.php">Medicine Inventory</a>
            <?php endif; ?>
        </div>
    </section>

</main>

<footer>
    <p>Smart Community Health Camp Monitoring System</p>
</footer>

</body>
</html>
