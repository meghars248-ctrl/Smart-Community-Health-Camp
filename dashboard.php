
<?php
require_once __DIR__ . '/includes/lib.php';

// CHECK LOGIN
if (empty($_SESSION['user_id']) || empty($_SESSION['role'])) {
    header('Location: login.php');
    exit;
}

$role = trim((string)$_SESSION['role']);
$name = $_SESSION['full_name'] ?? 'User';

// VALIDATE ROLE
if (!in_array($role, ['Admin', 'Doctor', 'Volunteer'], true)) {
    exit('Invalid account role. Contact administrator.');
}

// CHANGE LANGUAGE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_language'])) {

    if (!hash_equals(csrf(), $_POST['csrf'] ?? '')) {
        exit('Invalid security token. Please reload the page.');
    }

    $_SESSION['lang'] = ($_POST['language'] ?? 'en') === 'kn' ? 'kn' : 'en';

    try {
        $stmt = $pdo->prepare(
            'UPDATE users SET lang=? WHERE user_id=?'
        );
        $stmt->execute([
            $_SESSION['lang'],
            $_SESSION['user_id']
        ]);
    } catch (PDOException $ex) {
        error_log($ex->getMessage());
    }

    header('Location: dashboard.php');
    exit;
}

// LOAD USER LANGUAGE
if (!isset($_SESSION['lang'])) {
    try {
        $stmt = $pdo->prepare(
            'SELECT lang FROM users WHERE user_id=?'
        );
        $stmt->execute([$_SESSION['user_id']]);

        $_SESSION['lang'] =
            $stmt->fetchColumn() === 'kn' ? 'kn' : 'en';

    } catch (PDOException $ex) {
        error_log($ex->getMessage());
        $_SESSION['lang'] = 'en';
    }
}

// OUTPUT ESCAPING
function h($value): string {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

// DASHBOARD STATISTICS
$totalCamps = 0;
$totalPatients = 0;
$waitingPatients = 0;
$totalMedicines = 0;
$dbError = false;

try {

    $totalCamps = (int)$pdo->query(
        'SELECT COUNT(*) FROM health_camps'
    )->fetchColumn();

    $totalPatients = (int)$pdo->query(
        'SELECT COUNT(*) FROM patients'
    )->fetchColumn();

    $waitingPatients = (int)$pdo->query(
        "SELECT COUNT(*) FROM registrations
         WHERE queue_status='Waiting'"
    )->fetchColumn();

    $totalMedicines = (int)$pdo->query(
        'SELECT COALESCE(SUM(quantity),0) FROM medicines'
    )->fetchColumn();

} catch (PDOException $ex) {
    $dbError = true;
    error_log($ex->getMessage());
}

$csrfToken = csrf();
?>

<!DOCTYPE html>
<html lang="<?= lang() === 'kn' ? 'kn' : 'en' ?>">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title><?= e(t('dashboard')) ?> - Smart Community Health Camp</title>

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: #f0f7ff;
    color: #17365d;
    font-family: Arial, sans-serif;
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
    gap: 16px;
}

nav a {
    color: white;
    text-decoration: none;
    font-weight: bold;
}

nav a:hover {
    text-decoration: underline;
}

.language-form {
    margin-top: 18px;
}

.language-form select {
    padding: 9px;
    border-radius: 6px;
}

.dashboard-main {
    width: min(1250px,100%);
    margin: auto;
    padding: 28px 20px 45px;
}

.welcome-card {
    background: white;
    border-radius: 18px;
    padding: 28px;
    margin-bottom: 28px;
    box-shadow: 0 5px 20px #143c6414;
}

.welcome-card h1 {
    color: #075fba;
}

.dashboard-message {
    background: #fff4d6;
    color: #755500;
    padding: 13px 16px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.dashboard-stats {
    display: grid;
    grid-template-columns: repeat(4,minmax(0,1fr));
    gap: 18px;
    margin: 20px 0 32px;
}

.stat-card {
    display: block;
    min-height: 145px;
    padding: 22px;
    border-radius: 15px;
    background: white;
    border-top: 5px solid #087fe5;
    box-shadow: 0 5px 18px #143c6417;
    color: inherit;
    text-decoration: none;
}

.stat-card.patients {
    border-top-color: #16a085;
}

.stat-card.waiting {
    border-top-color: #f0a020;
}

.stat-card.medicines {
    border-top-color: #8b5cf6;
}

.stat-card h2 {
    font-size: 16px;
    color: #52657a;
}

.stat-number {
    font-size: 32px;
    font-weight: bold;
}

.stat-hint {
    color: #0875c9;
    font-size: 14px;
}

.section-title {
    margin: 20px 0;
}

.dashboard-links {
    display: grid;
    grid-template-columns: repeat(3,minmax(0,1fr));
    gap: 20px;
}

.dashboard-link {
    display: block;
    padding: 24px;
    border-radius: 15px;
    background: white;
    border-top: 5px solid #087fe5;
    box-shadow: 0 5px 18px #143c6414;
    text-decoration: none;
    color: #17365d;
}

.dashboard-link:hover,
.stat-card:hover {
    transform: translateY(-3px);
}

.dashboard-link h3 {
    color: #075fba;
    margin: 8px 0;
}

.dashboard-link p {
    color: #52657a;
    line-height: 1.5;
}

@media(max-width:900px) {
    .dashboard-stats,
    .dashboard-links {
        grid-template-columns: repeat(2,minmax(0,1fr));
    }
}

@media(max-width:550px) {
    .dashboard-main {
        padding: 16px 12px 30px;
    }

    .welcome-card {
        padding: 20px;
    }

    .dashboard-stats,
    .dashboard-links {
        grid-template-columns: 1fr;
    }
}

</style>

</head>

<body>

<header>

    <h2>♥ Smart Community Health Camp</h2>

    <nav>
        <a href="index.php"><?= e(t('home')) ?></a>
        <a href="dashboard.php"><?= e(t('dashboard')) ?></a>
        <a href="camp-details.php"><?= e(t('total_camps')) ?></a>
        <a href="register.php"><?= e(t('patient_registration')) ?></a>
        <a href="queue-status.php"><?= e(t('queue_status')) ?></a>
        <a href="reports.php"><?= e(t('reports')) ?></a>
        <a href="logout.php"><?= e(t('logout')) ?></a>
    </nav>

    <form class="language-form" method="post">

        <input
            type="hidden"
            name="csrf"
            value="<?= e($csrfToken) ?>"
        >

        <input
            type="hidden"
            name="change_language"
            value="1"
        >

        <label for="language">Language:</label>

        <select
            name="language"
            id="language"
            onchange="this.form.submit()"
        >
            <option value="en" <?= lang()==='en'?'selected':'' ?>>
                English
            </option>

            <option value="kn" <?= lang()==='kn'?'selected':'' ?>>
                ಕನ್ನಡ
            </option>
        </select>

    </form>

</header>

<main class="dashboard-main">

    <section class="welcome-card">

        <h1>
            <?= e(t('welcome')) ?>, <?= h($name) ?>!
        </h1>

        <p>
            <?= e(t('your_role')) ?>:
            <strong><?= h($role) ?></strong>
        </p>

        <p><?= e(t('manage_activities')) ?></p>

    </section>

    <?php if ($dbError): ?>

        <div class="dashboard-message">
            Dashboard statistics could not be completely loaded.
        </div>

    <?php endif; ?>

    <!-- DASHBOARD STATISTICS -->

    <section class="dashboard-stats">

        <a
            class="stat-card"
            href="<?= $role === 'Admin' ? 'manage-camps.php' : 'camp-details.php' ?>"
        >
            <h2><?= e(t('total_health_camps')) ?></h2>
            <p class="stat-number"><?= $totalCamps ?></p>
            <span class="stat-hint">View camp details →</span>
        </a>

        <a class="stat-card patients" href="patient-details.php">
            <h2><?= e(t('registered_patients')) ?></h2>
            <p class="stat-number"><?= $totalPatients ?></p>
            <span class="stat-hint">Patient history →</span>
        </a>

        <a class="stat-card waiting" href="manage-queue.php?status=Waiting">
            <h2><?= e(t('patients_waiting')) ?></h2>
            <p class="stat-number"><?= $waitingPatients ?></p>
            <span class="stat-hint">View waiting patients →</span>
        </a>

        <?php if ($role === 'Admin'): ?>

            <a class="stat-card medicines" href="manage-medicines.php">
                <h2><?= e(t('medicine_stock')) ?></h2>
                <p class="stat-number"><?= $totalMedicines ?></p>
                <span class="stat-hint">View stock →</span>
            </a>

        <?php else: ?>

            <div class="stat-card medicines">
                <h2><?= e(t('medicine_stock')) ?></h2>
                <p class="stat-number"><?= $totalMedicines ?></p>
                <span class="stat-hint">Available stock</span>
            </div>

        <?php endif; ?>

    </section>

    <!-- ADMIN DASHBOARD -->

    <?php if ($role === 'Admin'): ?>

        <h2 class="section-title">
            <?= e(t('administration')) ?>
        </h2>

        <section class="dashboard-links">

            <a class="dashboard-link" href="manage-camps.php">
                <h3><?= e(t('manage_camps')) ?></h3>
                <p>Create and manage health camps.</p>
            </a>

            <a class="dashboard-link" href="manage-queue.php">
                <h3><?= e(t('patient_queue')) ?></h3>
                <p>Manage patient queue and consultation status.</p>
            </a>

            <a class="dashboard-link" href="manage-users.php">
                <h3><?= e(t('manage_users')) ?></h3>
                <p>Manage user accounts.</p>
            </a>

            <a class="dashboard-link" href="manage-medicines.php">
                <h3><?= e(t('medicine_stock')) ?></h3>
                <p>Manage medicine inventory.</p>
            </a>

            <a class="dashboard-link" href="reports.php">
                <h3><?= e(t('reports')) ?></h3>
                <p>View health camp reports.</p>
            </a>

            <a class="dashboard-link" href="volunteer-list.php">
                <h3><?= e(t('volunteer_list')) ?></h3>
                <p>View volunteer information.</p>
            </a>

            <a class="dashboard-link" href="onsite-qr.php">
                <h3>On-Spot Registration QR Codes</h3>
                <p>Manage camp registration QR codes.</p>
            </a>

            <a class="dashboard-link" href="patient-details.php">
                <h3><?= e(t('patient_details')) ?></h3>
                <p>Search patient details and history.</p>
            </a>

        </section>

    <!-- DOCTOR DASHBOARD -->

    <?php elseif ($role === 'Doctor'): ?>

        <h2 class="section-title">
            <?= e(t('doctor_dashboard')) ?>
        </h2>

        <section class="dashboard-links">

            <a class="dashboard-link" href="manage-queue.php">
                <h3><?= e(t('patient_queue')) ?></h3>
                <p>Review patients and update consultation status.</p>
            </a>

            <a class="dashboard-link" href="queue-status.php">
                <h3><?= e(t('queue_status')) ?></h3>
                <p>Check patient queue status.</p>
            </a>

            <a class="dashboard-link" href="patient-details.php">
                <h3><?= e(t('patient_details')) ?></h3>
                <p>Review patient details and history.</p>
            </a>

            <a class="dashboard-link" href="prescription.php">
                <h3>Doctor Prescription</h3>
                <p>Create patient prescriptions and prepare WhatsApp messages.</p>
            </a>

        </section>

    <!-- VOLUNTEER DASHBOARD -->

    <?php elseif ($role === 'Volunteer'): ?>

        <h2 class="section-title">
            <?= e(t('volunteer_dashboard')) ?>
        </h2>

        <section class="dashboard-links">

            <a class="dashboard-link" href="register.php">
                <h3><?= e(t('patient_registration')) ?></h3>
                <p>Register patients at the camp counter.</p>
            </a>

            <a class="dashboard-link" href="queue-status.php">
                <h3><?= e(t('queue_status')) ?></h3>
                <p>Check patient tokens and queue status.</p>
            </a>

            <a class="dashboard-link" href="volunteer-list.php">
                <h3><?= e(t('volunteer_list')) ?></h3>
                <p>View volunteer information.</p>
            </a>

            <a class="dashboard-link" href="onsite-qr.php">
                <h3>On-Spot Registration QR Codes</h3>
                <p>Open camp registration QR codes.</p>
            </a>

            <a class="dashboard-link" href="patient-details.php">
                <h3><?= e(t('patient_details')) ?></h3>
                <p>Search patient details and camp history.</p>
            </a>

        </section>

    <?php endif; ?>

</main>

</body>
</html>
