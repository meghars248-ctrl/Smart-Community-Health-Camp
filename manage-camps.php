
<?php
require_once __DIR__ . '/includes/lib.php';

need_role(['Admin']);

$error = '';
$success = '';

function redirect_camps(string $message): void {
    header('Location: manage-camps.php?message=' . urlencode($message));
    exit;
}

function valid_camp_date(string $date): bool {
    $d = DateTime::createFromFormat('!Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date;
}

function valid_camp_time(string $time): bool {
    return (bool) preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        need_csrf();

        $action = $_POST['action'] ?? '';

        if ($action === 'add_camp' || $action === 'edit_camp') {
            $name = trim($_POST['camp_name'] ?? '');
            $location = trim($_POST['location'] ?? '');
            $date = trim($_POST['camp_date'] ?? '');
            $start = trim($_POST['start_time'] ?? '');
            $end = trim($_POST['end_time'] ?? '');
            $organizer = trim($_POST['organizer'] ?? '');
            $description = trim($_POST['description'] ?? '');

            if (
                $name === '' || $location === '' ||
                $organizer === '' || !valid_camp_date($date) ||
                !valid_camp_time($start) || !valid_camp_time($end)
            ) {
                throw new RuntimeException('Please enter valid camp details.');
            }

            if ($end <= $start) {
                throw new RuntimeException('End time must be later than start time.');
            }

            if ($action === 'add_camp') {
                $stmt = $pdo->prepare(
                    "INSERT INTO health_camps
                    (camp_name, location, camp_date, start_time, end_time,
                     organizer, description, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'Planned')"
                );

                $stmt->execute([
                    $name, $location, $date, $start, $end,
                    $organizer, $description
                ]);

                redirect_camps('Camp added successfully.');
            }

            $campId = filter_var(
                $_POST['camp_id'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$campId || $campId < 1) {
                throw new RuntimeException('Invalid camp ID.');
            }

            $stmt = $pdo->prepare(
                "UPDATE health_camps
                 SET camp_name = ?, location = ?, camp_date = ?,
                     start_time = ?, end_time = ?, organizer = ?,
                     description = ?
                 WHERE camp_id = ?"
            );

            $stmt->execute([
                $name, $location, $date, $start, $end,
                $organizer, $description, $campId
            ]);

            redirect_camps('Camp updated successfully.');
        }

        if ($action === 'update_status') {
            $campId = filter_var(
                $_POST['camp_id'] ?? null,
                FILTER_VALIDATE_INT
            );
            $status = $_POST['status'] ?? '';

            if (!$campId || $campId < 1 ||
                !in_array($status, ['Planned', 'Active', 'Completed'], true)) {
                throw new RuntimeException('Invalid camp status details.');
            }

            $stmt = $pdo->prepare(
                "UPDATE health_camps SET status = ? WHERE camp_id = ?"
            );
            $stmt->execute([$status, $campId]);

            redirect_camps('Camp status updated.');
        }

        if ($action === 'delete_camp') {
            $campId = filter_var(
                $_POST['camp_id'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$campId || $campId < 1) {
                throw new RuntimeException('Invalid camp ID.');
            }

            $pdo->beginTransaction();

            // Lock the camp row while checking its registrations.
            $stmt = $pdo->prepare(
                "SELECT camp_id FROM health_camps
                 WHERE camp_id = ? FOR UPDATE"
            );
            $stmt->execute([$campId]);

            if (!$stmt->fetch()) {
                $pdo->rollBack();
                throw new RuntimeException('Camp not found.');
            }

            $stmt = $pdo->prepare(
                "SELECT COUNT(*) FROM registrations WHERE camp_id = ?"
            );
            $stmt->execute([$campId]);

            if ((int)$stmt->fetchColumn() > 0) {
                $pdo->rollBack();
                throw new RuntimeException(
                    'This camp cannot be deleted because patient registrations are linked to it.'
                );
            }

            $stmt = $pdo->prepare(
                "DELETE FROM health_camps WHERE camp_id = ?"
            );
            $stmt->execute([$campId]);

            $pdo->commit();

            redirect_camps('Camp deleted successfully.');
        }

        throw new RuntimeException('Unknown action.');

    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if ($ex instanceof PDOException) {
            error_log($ex->getMessage());
            $error = 'A database error occurred. Please check the camp details.';
        } else {
            $error = $ex->getMessage();
        }
    }
}

$message = $_GET['message'] ?? '';

try {
    $stmt = $pdo->query(
        "SELECT * FROM health_camps ORDER BY camp_date DESC, camp_id DESC"
    );
    $camps = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    $camps = [];
    $error = 'Unable to load health camps.';
}

$editCamp = null;
$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);

if ($editId) {
    foreach ($camps as $camp) {
        if ((int)$camp['camp_id'] === $editId) {
            $editCamp = $camp;
            break;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Manage Health Camps</title>
<style>
* { box-sizing: border-box; }
body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #f3f7fc;
    color: #203047;
}
header {
    background: #075da8;
    color: white;
    padding: 20px;
}
header h2 { margin: 0; }
nav { margin-top: 12px; }
nav a {
    color: white;
    text-decoration: none;
    margin-right: 16px;
}
.container {
    width: min(1100px, 94%);
    margin: 25px auto;
}
.panel {
    background: white;
    padding: 22px;
    border-radius: 12px;
    margin-bottom: 22px;
    box-shadow: 0 2px 10px #0000000d;
}
h3 { color: #075da8; margin-top: 0; }
.grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px;
}
input, select, textarea {
    width: 100%;
    padding: 11px;
    margin-top: 6px;
    border: 1px solid #cbd5e1;
    border-radius: 7px;
    font: inherit;
}
textarea { min-height: 85px; resize: vertical; }
.field { margin-bottom: 12px; }
button, .btn {
    display: inline-block;
    border: 0;
    border-radius: 7px;
    padding: 10px 15px;
    background: #0875ca;
    color: white;
    text-decoration: none;
    cursor: pointer;
    font: inherit;
}
.danger { background: #c62828; }
.secondary { background: #64748b; }
.success {
    background: #e7f7ec;
    color: #176534;
    padding: 12px;
    border-radius: 7px;
    margin-bottom: 15px;
}
.error {
    background: #ffeded;
    color: #a51f1f;
    padding: 12px;
    border-radius: 7px;
    margin-bottom: 15px;
}
.camp {
    border: 1px solid #dbe5f0;
    border-radius: 10px;
    padding: 17px;
    margin: 14px 0;
}
.camp h4 { margin: 0 0 10px; color: #075da8; }
.camp p { margin: 7px 0; }
.actions {
    display: flex;
    flex-wrap: wrap;
    gap: 9px;
    margin-top: 14px;
}
.actions form { display: inline-flex; gap: 7px; flex-wrap: wrap; }
.actions select { width: auto; margin: 0; }
@media (max-width: 650px) {
    .grid { grid-template-columns: 1fr; }
    .actions form { width: 100%; }
    .actions select { flex: 1; min-width: 120px; }
}
</style>
</head>
<body>

<header>
    <h2>Manage Health Camps</h2>
    <nav>
        <a href="dashboard.php">Dashboard</a>
        <a href="camp-details.php">Camp Details</a>
        <a href="logout.php">Logout</a>
    </nav>
</header>

<main class="container">

<?php if ($message !== ''): ?>
    <div class="success"><?= e($message) ?></div>
<?php endif; ?>

<?php if ($error !== ''): ?>
    <div class="error"><?= e($error) ?></div>
<?php endif; ?>

<section class="panel">
    <h3><?= $editCamp ? 'Edit Health Camp' : 'Add New Health Camp' ?></h3>

    <form method="POST">
        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
        <input type="hidden" name="action"
               value="<?= $editCamp ? 'edit_camp' : 'add_camp' ?>">

        <?php if ($editCamp): ?>
            <input type="hidden" name="camp_id"
                   value="<?= (int)$editCamp['camp_id'] ?>">
        <?php endif; ?>

        <div class="grid">
            <div class="field">
                <label>Camp Name</label>
                <input name="camp_name" required
                       value="<?= e($editCamp['camp_name'] ?? '') ?>">
            </div>

            <div class="field">
                <label>Location</label>
                <input name="location" required
                       value="<?= e($editCamp['location'] ?? '') ?>">
            </div>

            <div class="field">
                <label>Camp Date</label>
                <input type="date" name="camp_date" required
                       value="<?= e($editCamp['camp_date'] ?? '') ?>">
            </div>

            <div class="field">
                <label>Organizer</label>
                <input name="organizer" required
                       value="<?= e($editCamp['organizer'] ?? '') ?>">
            </div>

            <div class="field">
                <label>Start Time</label>
                <input type="time" name="start_time" required
                       value="<?= e(isset($editCamp['start_time']) ? substr($editCamp['start_time'], 0, 5) : '') ?>">
            </div>

            <div class="field">
                <label>End Time</label>
                <input type="time" name="end_time" required
                       value="<?= e(isset($editCamp['end_time']) ? substr($editCamp['end_time'], 0, 5) : '') ?>">
            </div>
        </div>

        <div class="field">
            <label>Description</label>
            <textarea name="description"><?= e($editCamp['description'] ?? '') ?></textarea>
        </div>

        <button type="submit">
            <?= $editCamp ? 'Save Changes' : 'Add Camp' ?>
        </button>

        <?php if ($editCamp): ?>
            <a class="btn secondary" href="manage-camps.php">Cancel</a>
        <?php endif; ?>
    </form>
</section>

<section class="panel">
    <h3>Existing Health Camps</h3>

    <?php if (!$camps): ?>
        <p>No health camps found.</p>
    <?php endif; ?>

    <?php foreach ($camps as $camp): ?>
        <article class="camp">
            <h4><?= e($camp['camp_name']) ?></h4>
            <p><strong>Location:</strong> <?= e($camp['location']) ?></p>
            <p><strong>Date:</strong> <?= e($camp['camp_date']) ?></p>
            <p><strong>Time:</strong>
                <?= e($camp['start_time']) ?> - <?= e($camp['end_time']) ?>
            </p>
            <p><strong>Organizer:</strong> <?= e($camp['organizer']) ?></p>
            <p><strong>Description:</strong>
                <?= e($camp['description'] ?? '') ?>
            </p>
            <p><strong>Status:</strong> <?= e($camp['status']) ?></p>

            <div class="actions">
                <a class="btn"
                   href="manage-camps.php?edit=<?= (int)$camp['camp_id'] ?>">
                    Edit
                </a>

                <form method="POST">
                    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                    <input type="hidden" name="action" value="update_status">
                    <input type="hidden" name="camp_id"
                           value="<?= (int)$camp['camp_id'] ?>">

                    <select name="status" aria-label="Camp status">
                        <?php foreach (['Planned', 'Active', 'Completed'] as $status): ?>
                            <option value="<?= e($status) ?>"
                                <?= $camp['status'] === $status ? 'selected' : '' ?>>
                                <?= e($status) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <button type="submit">Update Status</button>
                </form>

                <form method="POST"
                      onsubmit="return confirm('Are you sure you want to delete this camp?');">
                    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                    <input type="hidden" name="action" value="delete_camp">
                    <input type="hidden" name="camp_id"
                           value="<?= (int)$camp['camp_id'] ?>">
                    <button class="danger" type="submit">Delete</button>
                </form>
            </div>
        </article>
    <?php endforeach; ?>
</section>

</main>
</body>
</html>
