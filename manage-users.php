
<?php
require_once __DIR__ . '/includes/lib.php';

need_role(['Admin']);

$message = '';
$messageType = 'success';
$users = [];
$editUser = null;

if (isset($_GET['message'])) {
    $message = (string)$_GET['message'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        need_csrf();

        $action = $_POST['action'] ?? '';

        if ($action === 'add_user') {
            $fullName = trim($_POST['full_name'] ?? '');
            $username = trim($_POST['username'] ?? '');
            $password = $_POST['password'] ?? '';
            $role = $_POST['role'] ?? '';

            if ($fullName === '' || $username === '' || $password === '') {
                throw new RuntimeException('Please fill in all required fields.');
            }

            if (strlen($password) < 8) {
                throw new RuntimeException('Password must contain at least 8 characters.');
            }

            if (!in_array($role, ['Admin', 'Doctor', 'Volunteer'], true)) {
                throw new RuntimeException('Invalid role selected.');
            }

            $stmt = $pdo->prepare(
                "SELECT user_id FROM users WHERE username = ?"
            );
            $stmt->execute([$username]);

            if ($stmt->fetch()) {
                throw new RuntimeException('Username already exists.');
            }

            $hash = password_hash($password, PASSWORD_DEFAULT);

            $stmt = $pdo->prepare(
                "INSERT INTO users (full_name, username, password_hash, role)
                 VALUES (?, ?, ?, ?)"
            );
            $stmt->execute([$fullName, $username, $hash, $role]);

            header('Location: manage-users.php?message=' . urlencode('User added successfully.'));
            exit;
        }

        if ($action === 'update_user') {
            $userId = filter_var(
                $_POST['user_id'] ?? null,
                FILTER_VALIDATE_INT
            );

            $fullName = trim($_POST['full_name'] ?? '');
            $username = trim($_POST['username'] ?? '');
            $password = $_POST['password'] ?? '';
            $role = $_POST['role'] ?? '';

            if (!$userId || $userId < 1 || $fullName === '' || $username === '') {
                throw new RuntimeException('Please enter valid user details.');
            }

            if (!in_array($role, ['Admin', 'Doctor', 'Volunteer'], true)) {
                throw new RuntimeException('Invalid role selected.');
            }

            if ($password !== '' && strlen($password) < 8) {
                throw new RuntimeException('New password must contain at least 8 characters.');
            }

            $stmt = $pdo->prepare(
                "SELECT user_id FROM users
                 WHERE username = ? AND user_id != ?"
            );
            $stmt->execute([$username, $userId]);

            if ($stmt->fetch()) {
                throw new RuntimeException('This username is already used.');
            }

            if ($password === '') {
                $stmt = $pdo->prepare(
                    "UPDATE users
                     SET full_name = ?, username = ?, role = ?
                     WHERE user_id = ?"
                );
                $stmt->execute([$fullName, $username, $role, $userId]);
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);

                $stmt = $pdo->prepare(
                    "UPDATE users
                     SET full_name = ?, username = ?, password_hash = ?, role = ?
                     WHERE user_id = ?"
                );
                $stmt->execute([$fullName, $username, $hash, $role, $userId]);
            }

            header('Location: manage-users.php?message=' . urlencode('User updated successfully.'));
            exit;
        }

        if ($action === 'delete_user') {
            $userId = filter_var(
                $_POST['user_id'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$userId || $userId < 1) {
                throw new RuntimeException('Invalid user ID.');
            }

            if ($userId === (int)$_SESSION['user_id']) {
                throw new RuntimeException('You cannot delete your own account.');
            }

            $stmt = $pdo->prepare(
                "DELETE FROM users WHERE user_id = ?"
            );
            $stmt->execute([$userId]);

            if ($stmt->rowCount() === 0) {
                throw new RuntimeException('User not found.');
            }

            header('Location: manage-users.php?message=' . urlencode('User deleted successfully.'));
            exit;
        }

        throw new RuntimeException('Invalid action.');

    } catch (PDOException $ex) {
        error_log($ex->getMessage());
        $message = 'Database operation failed. Check whether this user is linked to other records.';
        $messageType = 'error';
    } catch (Throwable $ex) {
        $message = $ex->getMessage();
        $messageType = 'error';
    }
}

try {
    $stmt = $pdo->query(
        "SELECT user_id, full_name, username, role
         FROM users ORDER BY user_id DESC"
    );
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (isset($_GET['edit'])) {
        $editId = filter_var($_GET['edit'], FILTER_VALIDATE_INT);

        if ($editId) {
            $stmt = $pdo->prepare(
                "SELECT user_id, full_name, username, role
                 FROM users WHERE user_id = ?"
            );
            $stmt->execute([$editId]);
            $editUser = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }
    }
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    $message = 'Unable to load users.';
    $messageType = 'error';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Manage Users - Smart Community Health Camp</title>
<style>
* { box-sizing: border-box; }
body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #f2f7fb;
    color: #333;
}
.navbar {
    background: linear-gradient(90deg, #0066cc, #0099dd);
    padding: 16px 24px;
    color: white;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
}
.navbar h2 { margin: 0; font-size: 21px; }
.nav-links { display: flex; flex-wrap: wrap; gap: 9px; }
.nav-links a {
    color: white;
    text-decoration: none;
    padding: 9px 12px;
    border-radius: 6px;
    background: #ffffff20;
}
.container { max-width: 1100px; margin: 28px auto; padding: 0 18px; }
.page-title { text-align: center; color: #0876b9; margin-bottom: 25px; }
.panel {
    background: white;
    padding: 24px;
    margin-bottom: 24px;
    border-radius: 12px;
    box-shadow: 0 4px 12px #0000000d;
}
.panel h2, .user-card h3, .edit-box h3 { color: #0876b9; }
.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 17px;
}
.field { display: flex; flex-direction: column; gap: 7px; }
.field label { font-weight: bold; }
.field input, .field select {
    width: 100%;
    padding: 12px;
    border: 1px solid #ccc;
    border-radius: 6px;
    font-size: 15px;
}
.full { grid-column: 1 / -1; }
.btn {
    display: inline-block;
    border: 0;
    padding: 11px 16px;
    border-radius: 6px;
    background: #0876b9;
    color: white;
    text-decoration: none;
    cursor: pointer;
    font-size: 14px;
}
.btn-secondary { background: #64748b; }
.btn-danger { background: #dc3545; }
.btn-success { background: #198754; }
.message {
    padding: 14px;
    border-radius: 7px;
    margin-bottom: 20px;
}
.message.success { background: #d4edda; color: #155724; }
.message.error { background: #f8d7da; color: #721c24; }
.user-card {
    border: 1px solid #dce5ec;
    border-left: 5px solid #0876b9;
    padding: 19px;
    margin-bottom: 18px;
    border-radius: 9px;
    background: #fbfdff;
}
.user-details { line-height: 1.6; }
.user-actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 15px; }
.edit-box {
    margin-top: 20px;
    padding: 18px;
    border: 1px solid #b6dcf5;
    background: #eef7ff;
    border-radius: 10px;
}
footer {
    text-align: center;
    background: #0876b9;
    color: white;
    padding: 18px;
}
@media(max-width: 700px) {
    .navbar { flex-direction: column; text-align: center; }
    .form-grid { grid-template-columns: 1fr; }
    .full { grid-column: 1; }
    .user-actions { flex-direction: column; }
    .user-actions .btn { text-align: center; }
}
</style>
</head>
<body>

<nav class="navbar">
    <h2>♥ Smart Community Health Camp</h2>
    <div class="nav-links">
        <a href="index.php">Home</a>
        <a href="dashboard.php">Dashboard</a>
        <a href="manage-camps.php">Manage Camps</a>
        <a href="manage-queue.php">Manage Queue</a>
        <a href="manage-users.php">Manage Users</a>
        <a href="logout.php">Logout</a>
    </div>
</nav>

<main class="container">
    <div class="page-title">
        <h1>Manage Users</h1>
        <p>Add, view, edit and delete system users.</p>
    </div>

    <?php if ($message !== ''): ?>
        <div class="message <?= e($messageType) ?>">
            <?= e($message) ?>
        </div>
    <?php endif; ?>

    <section class="panel">
        <h2>＋ Add New User</h2>
        <form method="POST" action="manage-users.php">
            <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
            <input type="hidden" name="action" value="add_user">

            <div class="form-grid">
                <div class="field">
                    <label>Full Name *</label>
                    <input type="text" name="full_name" required maxlength="150">
                </div>
                <div class="field">
                    <label>Username *</label>
                    <input type="text" name="username" required maxlength="100">
                </div>
                <div class="field">
                    <label>Password *</label>
                    <input type="password" name="password" required minlength="8">
                </div>
                <div class="field">
                    <label>Role *</label>
                    <select name="role" required>
                        <option value="">Select Role</option>
                        <option value="Admin">Admin</option>
                        <option value="Doctor">Doctor</option>
                        <option value="Volunteer">Volunteer</option>
                    </select>
                </div>
                <div class="field full">
                    <button type="submit" class="btn btn-success">＋ Add User</button>
                </div>
            </div>
        </form>
    </section>

    <section class="panel">
        <h2>Existing Users</h2>

        <?php if (!$users): ?>
            <p>No users found.</p>
        <?php endif; ?>

        <?php foreach ($users as $user): ?>
            <article class="user-card">
                <h3><?= e($user['full_name']) ?></h3>
                <div class="user-details">
                    <p><strong>User ID:</strong> <?= (int)$user['user_id'] ?></p>
                    <p><strong>Username:</strong> <?= e($user['username']) ?></p>
                    <p><strong>Role:</strong> <?= e($user['role']) ?></p>
                </div>

                <div class="user-actions">
                    <a class="btn btn-secondary"
                       href="manage-users.php?edit=<?= (int)$user['user_id'] ?>">
                        ✏ Edit User
                    </a>

                    <form method="POST" class="delete-user-form">
                        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                        <input type="hidden" name="action" value="delete_user">
                        <input type="hidden" name="user_id"
                               value="<?= (int)$user['user_id'] ?>">
                        <button type="submit" class="btn btn-danger">
                            🗑 Delete User
                        </button>
                    </form>
                </div>

                <?php if ($editUser && (int)$editUser['user_id'] === (int)$user['user_id']): ?>
                    <div class="edit-box">
                        <h3>✏ Edit User</h3>
                        <form method="POST">
                            <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                            <input type="hidden" name="action" value="update_user">
                            <input type="hidden" name="user_id"
                                   value="<?= (int)$editUser['user_id'] ?>">

                            <div class="form-grid">
                                <div class="field">
                                    <label>Full Name *</label>
                                    <input type="text" name="full_name"
                                           value="<?= e($editUser['full_name']) ?>"
                                           required maxlength="150">
                                </div>

                                <div class="field">
                                    <label>Username *</label>
                                    <input type="text" name="username"
                                           value="<?= e($editUser['username']) ?>"
                                           required maxlength="100">
                                </div>

                                <div class="field">
                                    <label>New Password</label>
                                    <input type="password" name="password"
                                           minlength="8"
                                           placeholder="Leave blank to keep current password">
                                </div>

                                <div class="field">
                                    <label>Role *</label>
                                    <select name="role" required>
                                        <?php foreach (['Admin', 'Doctor', 'Volunteer'] as $role): ?>
                                            <option value="<?= e($role) ?>"
                                                <?= $editUser['role'] === $role ? 'selected' : '' ?>>
                                                <?= e($role) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="field full">
                                    <button type="submit" class="btn btn-success">
                                        Save Changes
                                    </button>
                                    <a href="manage-users.php" class="btn btn-secondary">
                                        Cancel
                                    </a>
                                </div>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </section>
</main>

<footer>
    Smart Community Health Camp Monitoring System
</footer>

<script>
document.querySelectorAll('.delete-user-form').forEach(function(form) {
    form.addEventListener('submit', function(event) {
        if (!confirm('Are you sure you want to delete this user?')) {
            event.preventDefault();
        }
    });
});
</script>

</body>
</html>
