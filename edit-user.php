
<?php
require_once __DIR__ . '/includes/lib.php';

need_role(['Admin']);

$message = '';
$user = null;

$userId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        need_csrf();

        $userId = filter_var(
            $_POST['user_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $fullName = trim($_POST['full_name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $newPassword = $_POST['new_password'] ?? '';

        if (!$userId || $userId < 1) {
            throw new RuntimeException('Invalid user selection.');
        }

        if ($userId === (int)$_SESSION['user_id']) {
            throw new RuntimeException('You cannot edit your own account here.');
        }

        if (
            strlen($fullName) < 2 ||
            strlen($fullName) > 150 ||
            $username === '' ||
            strlen($username) > 100
        ) {
            throw new RuntimeException('Please enter valid name and username details.');
        }

        if ($newPassword !== '' && strlen($newPassword) < 8) {
            throw new RuntimeException('New password must have at least 8 characters.');
        }

        $stmt = $pdo->prepare(
            "SELECT user_id, full_name, username, role
             FROM users WHERE user_id = ?"
        );
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            throw new RuntimeException('User account not found.');
        }

        if ($user['role'] === 'Admin') {
            throw new RuntimeException('Admin accounts cannot be edited on this page.');
        }

        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM users
             WHERE username = ? AND user_id != ?"
        );
        $stmt->execute([$username, $userId]);

        if ((int)$stmt->fetchColumn() > 0) {
            throw new RuntimeException('This username is already in use.');
        }

        if ($newPassword === '') {
            $stmt = $pdo->prepare(
                "UPDATE users
                 SET full_name = ?, username = ?
                 WHERE user_id = ?"
            );
            $stmt->execute([$fullName, $username, $userId]);
        } else {
            $hash = password_hash($newPassword, PASSWORD_DEFAULT);

            $stmt = $pdo->prepare(
                "UPDATE users
                 SET full_name = ?, username = ?, password_hash = ?
                 WHERE user_id = ?"
            );
            $stmt->execute([$fullName, $username, $hash, $userId]);
        }

        header('Location: manage-users.php?message=' . urlencode('User updated successfully.'));
        exit;

    } catch (PDOException $ex) {
        error_log($ex->getMessage());
        $message = 'Unable to update the account. Please check the details.';
    } catch (Throwable $ex) {
        $message = $ex->getMessage();
    }
}

if (!$user && $userId && $userId > 0) {
    try {
        $stmt = $pdo->prepare(
            "SELECT user_id, full_name, username, role
             FROM users WHERE user_id = ?"
        );
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

        if ($user && (
            $user['role'] === 'Admin' ||
            (int)$user['user_id'] === (int)$_SESSION['user_id']
        )) {
            $message = 'This account cannot be edited on this page.';
            $user = null;
        }
    } catch (PDOException $ex) {
        error_log($ex->getMessage());
        $message = 'Unable to load the selected account.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Edit User | Health Camp</title>
<style>
* { box-sizing: border-box; }
body {
    margin: 0;
    background: #f3f7fc;
    color: #243247;
    font-family: Arial, sans-serif;
}
header {
    background: linear-gradient(135deg, #0757a6, #1685dc);
    color: white;
    padding: 25px 6%;
}
header h1 { margin: 0 0 8px; font-size: 26px; }
header p { margin: 0; }
nav {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    padding: 14px 6%;
    background: white;
    box-shadow: 0 2px 8px #dce5ef;
}
nav a {
    color: #0757a6;
    text-decoration: none;
    padding: 10px 12px;
    border-radius: 7px;
    font-weight: bold;
    font-size: 14px;
}
nav a:hover { background: #e4f1ff; }
.container {
    width: 92%;
    max-width: 650px;
    margin: 35px auto;
}
.panel {
    background: white;
    padding: 28px;
    border-radius: 14px;
    box-shadow: 0 5px 20px #1b416e12;
}
h2 { color: #123d70; margin-top: 0; }
.field { margin-bottom: 19px; }
label { display: block; font-weight: bold; margin-bottom: 8px; }
input {
    width: 100%;
    padding: 12px;
    border: 1px solid #ccd8e6;
    border-radius: 8px;
    font-size: 15px;
}
input:focus { outline: 2px solid #a9d3ff; }
.hint { font-size: 12px; color: #718096; margin-top: 6px; }
.button {
    display: inline-block;
    border: 0;
    background: #0866bd;
    color: white;
    padding: 12px 18px;
    border-radius: 8px;
    font-weight: bold;
    text-decoration: none;
    cursor: pointer;
}
.cancel { background: #e6edf5; color: #243247; margin-left: 7px; }
.message {
    padding: 13px;
    background: #fff0f0;
    color: #a32222;
    border-radius: 8px;
    margin-bottom: 18px;
}
footer { text-align: center; color: #718096; padding: 20px; }
@media(max-width:500px) {
    .panel { padding: 20px; }
    .cancel { margin: 10px 0 0; }
}
</style>
</head>
<body>

<header>
    <h1>Health Camp Admin Panel</h1>
    <p>Edit staff account details</p>
</header>

<nav>
    <a href="dashboard.php">Dashboard</a>
    <a href="manage-users.php">Manage Users</a>
    <a href="manage-camps.php">Manage Camps</a>
    <a href="manage-queue.php">Manage Queue</a>
    <a href="logout.php">Logout</a>
</nav>

<main class="container">
<section class="panel">
    <h2>Edit User Details</h2>

    <?php if ($message !== ''): ?>
        <div class="message"><?= e($message) ?></div>
    <?php endif; ?>

    <?php if ($user): ?>
        <p>Account role: <strong><?= e($user['role']) ?></strong></p>

        <form method="POST">
            <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
            <input type="hidden" name="user_id"
                   value="<?= (int)$user['user_id'] ?>">

            <div class="field">
                <label for="full_name">Full Name</label>
                <input id="full_name" name="full_name" type="text"
                       minlength="2" maxlength="150"
                       value="<?= e($user['full_name']) ?>" required>
            </div>

            <div class="field">
                <label for="username">Username</label>
                <input id="username" name="username" type="text"
                       maxlength="100"
                       value="<?= e($user['username']) ?>" required>
            </div>

            <div class="field">
                <label for="new_password">New Password (optional)</label>
                <input id="new_password" name="new_password"
                       type="password" minlength="8"
                       autocomplete="new-password"
                       placeholder="Leave blank to keep current password">
                <div class="hint">
                    Enter at least 8 characters only if you want to reset the password.
                </div>
            </div>

            <button class="button" type="submit">Save Changes</button>
            <a class="button cancel" href="manage-users.php">Cancel</a>
        </form>
    <?php else: ?>
        <p>Select a valid Doctor or Volunteer account from Manage Users.</p>
        <a class="button" href="manage-users.php">Back to Manage Users</a>
    <?php endif; ?>
</section>
</main>

<footer>Smart Community Health Camp Monitoring System</footer>
</body>
</html>
