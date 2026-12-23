
<?php
require_once __DIR__ . '/includes/lib.php';
need_role(['Admin']);

$message = '';
$error = '';

/* Add or delete medicine */
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['page_action'])) {

    if (!hash_equals(csrf(), $_POST['csrf'] ?? '')) {
        $error = 'Invalid request. Please reload the page.';
    } else {
        try {
            $action = $_POST['page_action'];

            if ($action === 'add') {
                $name = trim($_POST['medicine_name'] ?? '');
                $quantity = filter_var(
                    $_POST['quantity'] ?? null,
                    FILTER_VALIDATE_INT
                );
                $unit = trim($_POST['unit'] ?? 'units');
                $expiry = trim($_POST['expiry_date'] ?? '');
                $threshold = filter_var(
                    $_POST['low_stock_threshold'] ?? 10,
                    FILTER_VALIDATE_INT
                );

                if ($name === '' || $quantity === false ||
                    $quantity < 0 || $threshold === false ||
                    $threshold < 0 || $unit === '') {
                    throw new RuntimeException('Enter valid medicine details.');
                }

                $expiryValue = $expiry !== '' ? $expiry : null;

                $pdo->beginTransaction();

                $stmt = $pdo->prepare(
                    "INSERT INTO medicines
                    (medicine_name, quantity, expiry_date, unit,
                     low_stock_limit, low_stock_threshold)
                    VALUES (?, ?, ?, ?, ?, ?)"
                );

                $stmt->execute([
                    $name, $quantity, $expiryValue,
                    $unit, $threshold, $threshold
                ]);

                $medicineId = (int)$pdo->lastInsertId();

                $stmt = $pdo->prepare(
                    "INSERT INTO stock_audit
                    (medicine_id, user_id, change_qty, old_qty,
                     new_qty, reason)
                    VALUES (?, ?, ?, 0, ?, ?)"
                );

                $stmt->execute([
                    $medicineId,
                    $_SESSION['user_id'],
                    $quantity,
                    $quantity,
                    'Initial stock'
                ]);

                $pdo->commit();
                $message = 'Medicine added successfully.';

            } elseif ($action === 'delete') {
                $id = (int)($_POST['medicine_id'] ?? 0);

                if ($id <= 0) {
                    throw new RuntimeException('Invalid medicine.');
                }

                $stmt = $pdo->prepare(
                    'DELETE FROM medicines WHERE medicine_id = ?'
                );
                $stmt->execute([$id]);

                $message = 'Medicine deleted successfully.';
            }

        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $error = $ex instanceof RuntimeException
                ? $ex->getMessage()
                : 'Unable to complete the operation. Check database settings.';
            error_log($ex->getMessage());
        }
    }
}

/* Load medicine inventory */
$stmt = $pdo->query(
    "SELECT medicine_id, medicine_name, quantity,
            expiry_date, unit, low_stock_threshold
     FROM medicines
     ORDER BY medicine_name"
);

$medicines = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalItems = count($medicines);
$totalQuantity = 0;
$lowStock = 0;

foreach ($medicines as $medicine) {
    $totalQuantity += (int)$medicine['quantity'];

    if ((int)$medicine['quantity'] <=
        (int)$medicine['low_stock_threshold']) {
        $lowStock++;
    }
}

$csrfToken = csrf();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Medicine Inventory</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #f0f7ff;
    color: #17365d;
}

header {
    background: #075fba;
    color: white;
    padding: 18px 25px;
}

header h2 {
    margin: 0 0 12px;
}

nav {
    display: flex;
    flex-wrap: wrap;
    gap: 15px;
}

nav a {
    color: white;
    text-decoration: none;
}

.container {
    max-width: 1150px;
    margin: 25px auto;
    padding: 15px;
}

h1, h2 {
    color: #075fba;
}

.cards {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 15px;
    margin-bottom: 25px;
}

.card, .panel {
    background: white;
    padding: 20px;
    border-radius: 12px;
    box-shadow: 0 3px 12px #0001;
}

.card h3 {
    margin: 0 0 10px;
    color: #52657a;
}

.number {
    font-size: 28px;
    font-weight: bold;
}

form {
    margin-bottom: 15px;
}

input, button {
    padding: 10px;
    border: 1px solid #ccd6e0;
    border-radius: 6px;
    margin: 5px 0;
}

input {
    max-width: 100%;
}

button {
    background: #075fba;
    color: white;
    border: none;
    cursor: pointer;
}

button:hover {
    background: #064b91;
}

.delete {
    background: #c62828;
}

.message {
    padding: 12px;
    background: #e4f7e9;
    color: #176b32;
    border-radius: 6px;
    margin-bottom: 15px;
}

.error {
    background: #ffe8e8;
    color: #a52222;
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
}

th, td {
    padding: 12px;
    text-align: left;
    border-bottom: 1px solid #e1e8f0;
}

th {
    background: #eaf3fc;
}

.low {
    color: #c62828;
    font-weight: bold;
}

.normal {
    color: #16803c;
    font-weight: bold;
}

.stock-form input {
    width: 90px;
}

.stock-form .reason {
    width: 150px;
}

#apiMessage {
    margin: 15px 0;
    font-weight: bold;
}

@media(max-width:700px) {
    .cards {
        grid-template-columns: 1fr;
    }

    .container {
        padding: 10px;
    }

    .panel {
        padding: 14px;
    }
}
</style>
</head>

<body>

<header>
    <h2>Smart Community Health Camp</h2>
    <nav>
        <a href="dashboard.php">Dashboard</a>
        <a href="manage-medicines.php">Medicine Inventory</a>
        <a href="reports.php">Reports</a>
        <a href="logout.php">Logout</a>
    </nav>
</header>

<main class="container">

<h1>Medicine Inventory Management</h1>

<?php if ($message): ?>
    <div class="message"><?= e($message) ?></div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="message error"><?= e($error) ?></div>
<?php endif; ?>

<section class="cards">
    <div class="card">
        <h3>Total Medicines</h3>
        <div class="number"><?= $totalItems ?></div>
    </div>

    <div class="card">
        <h3>Total Stock Units</h3>
        <div class="number"><?= $totalQuantity ?></div>
    </div>

    <div class="card">
        <h3>Low Stock Medicines</h3>
        <div class="number"><?= $lowStock ?></div>
    </div>
</section>

<section class="panel">
    <h2>Add New Medicine</h2>

    <form method="POST">
        <input type="hidden" name="csrf"
               value="<?= e($csrfToken) ?>">
        <input type="hidden" name="page_action" value="add">

        <label>Medicine Name</label><br>
        <input type="text" name="medicine_name"
               maxlength="150" required><br>

        <label>Initial Quantity</label><br>
        <input type="number" name="quantity"
               min="0" required><br>

        <label>Unit</label><br>
        <input type="text" name="unit"
               value="units" maxlength="30" required><br>

        <label>Expiry Date</label><br>
        <input type="date" name="expiry_date"><br>

        <label>Low Stock Alert Threshold</label><br>
        <input type="number" name="low_stock_threshold"
               value="10" min="0" required><br>

        <button type="submit">Add Medicine</button>
    </form>
</section>

<div id="apiMessage" role="status"></div>

<section class="panel" style="margin-top:25px">
    <h2>Medicine Stock Details</h2>

    <div class="table-wrap">
    <table>
        <thead>
        <tr>
            <th>ID</th>
            <th>Medicine</th>
            <th>Quantity</th>
            <th>Expiry Date</th>
            <th>Stock Status</th>
            <th>Update Stock</th>
            <th>Threshold</th>
            <th>Delete</th>
        </tr>
        </thead>

        <tbody>
        <?php if (!$medicines): ?>
            <tr>
                <td colspan="8">No medicines available.</td>
            </tr>
        <?php endif; ?>

        <?php foreach ($medicines as $medicine): ?>
            <?php
            $id = (int)$medicine['medicine_id'];
            $qty = (int)$medicine['quantity'];
            $threshold = (int)$medicine['low_stock_threshold'];
            $isLow = $qty <= $threshold;
            ?>

            <tr>
                <td><?= $id ?></td>

                <td><?= e($medicine['medicine_name']) ?></td>

                <td>
                    <?= $qty ?> <?= e($medicine['unit'] ?? 'units') ?>
                </td>

                <td><?= e($medicine['expiry_date'] ?? 'Not specified') ?></td>

                <td class="<?= $isLow ? 'low' : 'normal' ?>">
                    <?= $isLow ? 'Low Stock' : 'Available' ?>
                </td>

                <td>
                    <form class="stock-form" data-action="stock">
                        <input type="hidden" name="action" value="stock">
                        <input type="hidden" name="medicine_id"
                               value="<?= $id ?>">
                        <input type="hidden" name="csrf"
                               value="<?= e($csrfToken) ?>">

                        <input type="number" name="value"
                               placeholder="+/- Qty" required>

                        <input class="reason" type="text"
                               name="reason" placeholder="Reason" required>

                        <button type="submit">Update</button>
                    </form>
                </td>

                <td>
                    <form class="stock-form" data-action="threshold">
                        <input type="hidden" name="action"
                               value="threshold">
                        <input type="hidden" name="medicine_id"
                               value="<?= $id ?>">
                        <input type="hidden" name="csrf"
                               value="<?= e($csrfToken) ?>">

                        <input type="number" name="value"
                               min="0" value="<?= $threshold ?>" required>

                        <button type="submit">Save</button>
                    </form>
                </td>

                <td>
                    <form method="POST"
                          onsubmit="return confirm('Delete this medicine?')">
                        <input type="hidden" name="csrf"
                               value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="page_action"
                               value="delete">
                        <input type="hidden" name="medicine_id"
                               value="<?= $id ?>">

                        <button type="submit" class="delete">
                            Delete
                        </button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</section>

</main>

<script>
document.querySelectorAll('.stock-form').forEach(form => {
    form.addEventListener('submit', async function(event) {
        event.preventDefault();

        const button = this.querySelector('button');
        const message = document.getElementById('apiMessage');

        button.disabled = true;
        message.textContent = 'Updating medicine information...';

        try {
            const response = await fetch('api/action.php', {
                method: 'POST',
                body: new FormData(this)
            });

            const data = await response.json();

            if (!response.ok || !data.ok) {
                throw new Error(data.error || 'Update failed.');
            }

            message.textContent = 'Updated successfully. Refreshing...';
            window.location.reload();

        } catch (error) {
            message.textContent = error.message;
            button.disabled = false;
        }
    });
});
</script>

</body>
</html>
