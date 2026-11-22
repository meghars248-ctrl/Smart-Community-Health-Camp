<?php
session_start();
require_once "database.php";

/* ===============================
   ADMIN PROTECTION
================================ */
if (
    !isset($_SESSION["user_id"]) ||
    !isset($_SESSION["role"]) ||
    strtolower($_SESSION["role"]) !== "admin"
) {
    header("Location: login.php");
    exit;
}

/* ===============================
   HELPER FUNCTIONS
================================ */
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$message = "";
$messageType = "success";
$users = [];
$editUser = null;

/* ===============================
   DETECT USERS TABLE COLUMNS
================================ */
try {

    $columnsStatement = $pdo->query("SHOW COLUMNS FROM users");
    $columnData = $columnsStatement->fetchAll(PDO::FETCH_ASSOC);

    $columns = [];

    foreach ($columnData as $column) {
        $columns[] = $column["Field"];
    }

    function findColumn($columns, $candidates) {
        foreach ($candidates as $candidate) {
            if (in_array($candidate, $columns)) {
                return $candidate;
            }
        }

        return null;
    }

    $idColumn = findColumn($columns, [
        "user_id",
        "id"
    ]);

    $nameColumn = findColumn($columns, [
        "full_name",
        "name",
        "user_name"
    ]);

    $usernameColumn = findColumn($columns, [
        "username",
        "user_username",
        "login_name"
    ]);

    $passwordColumn = findColumn($columns, [
        "password",
        "password_hash",
        "user_password"
    ]);

    $roleColumn = findColumn($columns, [
        "role",
        "user_role"
    ]);

    if (
        !$idColumn ||
        !$nameColumn ||
        !$usernameColumn ||
        !$passwordColumn ||
        !$roleColumn
    ) {
        throw new Exception(
            "The users table column names could not be detected. Please check your users table."
        );
    }

    /* ===============================
       HANDLE FORM SUBMISSIONS
    ================================= */

    if ($_SERVER["REQUEST_METHOD"] === "POST") {

        $action = $_POST["action"] ?? "";

        /* ---------- ADD USER ---------- */

        if ($action === "add_user") {

            $fullName = trim($_POST["full_name"] ?? "");
            $username = trim($_POST["username"] ?? "");
            $password = $_POST["password"] ?? "";
            $role = trim($_POST["role"] ?? "");

            if (
                $fullName === "" ||
                $username === "" ||
                $password === "" ||
                $role === ""
            ) {
                throw new Exception("Please fill in all required fields.");
            }

            if (!in_array($role, ["Admin", "Doctor", "Volunteer"])) {
                throw new Exception("Invalid role selected.");
            }

            /* Check duplicate username */

            $checkSQL = "SELECT `$idColumn`
                         FROM users
                         WHERE `$usernameColumn` = ?";

            $checkStatement = $pdo->prepare($checkSQL);
            $checkStatement->execute([$username]);

            if ($checkStatement->fetch()) {
                throw new Exception("Username already exists.");
            }

            $hashedPassword = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            $insertSQL = "INSERT INTO users
                (`$nameColumn`, `$usernameColumn`, `$passwordColumn`, `$roleColumn`)
                VALUES (?, ?, ?, ?)";

            $insertStatement = $pdo->prepare($insertSQL);

            $insertStatement->execute([
                $fullName,
                $username,
                $hashedPassword,
                $role
            ]);

            $message = "User added successfully!";
            $messageType = "success";
        }

        /* ---------- UPDATE USER ---------- */

        elseif ($action === "update_user") {

            $userID = (int)($_POST["user_id"] ?? 0);

            $fullName = trim($_POST["full_name"] ?? "");
            $username = trim($_POST["username"] ?? "");
            $password = $_POST["password"] ?? "";
            $role = trim($_POST["role"] ?? "");

            if (
                $userID <= 0 ||
                $fullName === "" ||
                $username === "" ||
                $role === ""
            ) {
                throw new Exception("Please fill in all required fields.");
            }

            if (!in_array($role, ["Admin", "Doctor", "Volunteer"])) {
                throw new Exception("Invalid role selected.");
            }

            /* Check duplicate username excluding current user */

            $checkSQL = "SELECT `$idColumn`
                         FROM users
                         WHERE `$usernameColumn` = ?
                         AND `$idColumn` != ?";

            $checkStatement = $pdo->prepare($checkSQL);
            $checkStatement->execute([
                $username,
                $userID
            ]);

            if ($checkStatement->fetch()) {
                throw new Exception("This username is already used by another user.");
            }

            /* Update without changing password */

            if ($password === "") {

                $updateSQL = "UPDATE users
                    SET `$nameColumn` = ?,
                        `$usernameColumn` = ?,
                        `$roleColumn` = ?
                    WHERE `$idColumn` = ?";

                $updateStatement = $pdo->prepare($updateSQL);

                $updateStatement->execute([
                    $fullName,
                    $username,
                    $role,
                    $userID
                ]);

            } else {

                /* Update with new password */

                $hashedPassword = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                $updateSQL = "UPDATE users
                    SET `$nameColumn` = ?,
                        `$usernameColumn` = ?,
                        `$passwordColumn` = ?,
                        `$roleColumn` = ?
                    WHERE `$idColumn` = ?";

                $updateStatement = $pdo->prepare($updateSQL);

                $updateStatement->execute([
                    $fullName,
                    $username,
                    $hashedPassword,
                    $role,
                    $userID
                ]);
            }

            $message = "User updated successfully!";
            $messageType = "success";
        }

        /* ---------- DELETE USER ---------- */

        elseif ($action === "delete_user") {

            $userID = (int)($_POST["user_id"] ?? 0);

            if ($userID <= 0) {
                throw new Exception("Invalid user ID.");
            }

            /* Prevent deleting the currently logged-in user */

            if ($userID === (int)$_SESSION["user_id"]) {
                throw new Exception("You cannot delete your own account while logged in.");
            }

            $deleteSQL = "DELETE FROM users
                          WHERE `$idColumn` = ?";

            $deleteStatement = $pdo->prepare($deleteSQL);

            $deleteStatement->execute([$userID]);

            $message = "User deleted successfully!";
            $messageType = "success";
        }

    }

    /* ===============================
       GET USER FOR EDITING
    ================================= */

    if (isset($_GET["edit"])) {

        $editID = (int)$_GET["edit"];

        $editSQL = "SELECT *
                    FROM users
                    WHERE `$idColumn` = ?";

        $editStatement = $pdo->prepare($editSQL);
        $editStatement->execute([$editID]);

        $editUser = $editStatement->fetch(PDO::FETCH_ASSOC);

        if (!$editUser) {
            $editUser = null;
        }
    }

    /* ===============================
       GET ALL USERS
    ================================= */

    $usersSQL = "SELECT *
                 FROM users
                 ORDER BY `$idColumn` DESC";

    $usersStatement = $pdo->query($usersSQL);

    $users = $usersStatement->fetchAll(PDO::FETCH_ASSOC);

} catch (Exception $exception) {

    $message = $exception->getMessage();
    $messageType = "error";
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Manage Users - Smart Community Health Camp</title>

<style>

/* ===============================
   GENERAL
================================ */

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Arial, Helvetica, sans-serif;
    background: #f2f7fb;
    color: #333;
}

/* ===============================
   NAVIGATION
================================ */

.navbar {
    background: linear-gradient(90deg, #0066cc, #0099dd);
    padding: 15px 25px;
    color: white;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
}

.navbar h2 {
    margin: 0;
    font-size: 21px;
}

.nav-links {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}

.nav-links a {
    color: white;
    text-decoration: none;
    padding: 10px 15px;
    border-radius: 6px;
    background: rgba(255,255,255,0.12);
}

.nav-links a:hover {
    background: rgba(255,255,255,0.25);
}

/* ===============================
   MAIN CONTAINER
================================ */

.container {
    max-width: 1200px;
    margin: 30px auto;
    padding: 0 20px;
}

.page-title {
    text-align: center;
    color: #0876b9;
    margin-bottom: 30px;
}

.page-title h1 {
    margin-bottom: 10px;
}

/* ===============================
   MESSAGE
================================ */

.message {
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 20px;
    font-weight: bold;
}

.message.success {
    background: #d4edda;
    color: #155724;
    border: 1px solid #c3e6cb;
}

.message.error {
    background: #f8d7da;
    color: #721c24;
    border: 1px solid #f5c6cb;
}

/* ===============================
   PANELS
================================ */

.panel {
    background: white;
    padding: 25px;
    margin-bottom: 25px;
    border-radius: 12px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.07);
}

.panel h2 {
    color: #0876b9;
    margin-top: 0;
    margin-bottom: 20px;
}

/* ===============================
   FORM GRID
================================ */

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 20px;
}

.field {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.field label {
    font-weight: bold;
}

.field input,
.field select {
    width: 100%;
    padding: 12px;
    border: 1px solid #ccc;
    border-radius: 6px;
    font-size: 15px;
}

.field input:focus,
.field select:focus {
    outline: none;
    border-color: #0876b9;
    box-shadow: 0 0 4px rgba(8,118,185,0.2);
}

.full {
    grid-column: 1 / -1;
}

/* ===============================
   BUTTONS
================================ */

.btn {
    display: inline-block;
    border: none;
    padding: 11px 16px;
    border-radius: 6px;
    background: #0876b9;
    color: white;
    text-decoration: none;
    cursor: pointer;
    font-size: 14px;
    text-align: center;
}

.btn:hover {
    opacity: 0.9;
}

.btn-secondary {
    background: #64748b;
}

.btn-danger {
    background: #dc3545;
}

.btn-success {
    background: #198754;
}

/* ===============================
   USER CARDS
================================ */

.user-card {
    border: 1px solid #dce5ec;
    border-left: 5px solid #0876b9;
    padding: 20px;
    margin-bottom: 20px;
    border-radius: 10px;
    background: #fbfdff;
}

.user-card h3 {
    color: #0876b9;
    margin-top: 0;
}

.user-details {
    line-height: 1.8;
}

.user-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 15px;
    align-items: center;
}

.user-actions form {
    margin: 0;
}

/* ===============================
   EDIT FORM
================================ */

.edit-box {
    margin-top: 20px;
    padding: 20px;
    border: 1px solid #b6dcf5;
    background: #eef7ff;
    border-radius: 10px;
}

.edit-box h3 {
    color: #0876b9;
    margin-top: 0;
}

/* ===============================
   FOOTER
================================ */

footer {
    text-align: center;
    background: #0876b9;
    color: white;
    padding: 18px;
    margin-top: 40px;
}

/* ===============================
   MOBILE RESPONSIVE
================================ */

@media (max-width: 700px) {

    .navbar {
        flex-direction: column;
        text-align: center;
    }

    .nav-links {
        justify-content: center;
    }

    .container {
        padding: 0 12px;
    }

    .panel {
        padding: 18px;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .full {
        grid-column: 1;
    }

    .user-actions {
        flex-direction: column;
        align-items: stretch;
    }

    .user-actions .btn {
        width: 100%;
    }

}

</style>

</head>

<body>

<!-- ===============================
     NAVIGATION
================================ -->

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

<!-- ===============================
     MAIN
================================ -->

<main class="container">

    <div class="page-title">

        <h1>Manage Users</h1>

        <p>Add, view, edit and delete system users.</p>

    </div>

    <!-- MESSAGE -->

    <?php if ($message !== ""): ?>

        <div class="message <?= e($messageType) ?>">

            <?= e($message) ?>

        </div>

    <?php endif; ?>

    <!-- ===============================
         ADD USER
    ================================= -->

    <section class="panel">

        <h2>＋ Add New User</h2>

        <form method="post" action="manage-users.php">

            <input type="hidden" name="action" value="add_user">

            <div class="form-grid">

                <div class="field">

                    <label>Full Name *</label>

                    <input
                        type="text"
                        name="full_name"
                        placeholder="Enter full name"
                        required
                    >

                </div>

                <div class="field">

                    <label>Username *</label>

                    <input
                        type="text"
                        name="username"
                        placeholder="Enter username"
                        required
                    >

                </div>

                <div class="field">

                    <label>Password *</label>

                    <input
                        type="password"
                        name="password"
                        placeholder="Enter password"
                        required
                    >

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

                    <button type="submit" class="btn btn-success">

                        ＋ Add User

                    </button>

                </div>

            </div>

        </form>

    </section>

    <!-- ===============================
         EXISTING USERS
    ================================= -->

    <section class="panel">

        <h2>Existing Users</h2>

        <?php if (empty($users)): ?>

            <p>No users found.</p>

        <?php else: ?>

            <?php foreach ($users as $user): ?>

                <article class="user-card">

                    <h3><?= e($user[$nameColumn]) ?></h3>

                    <div class="user-details">

                        <p>
                            <strong>User ID:</strong>
                            <?= (int)$user[$idColumn] ?>
                        </p>

                        <p>
                            <strong>Username:</strong>
                            <?= e($user[$usernameColumn]) ?>
                        </p>

                        <p>
                            <strong>Role:</strong>
                            <?= e($user[$roleColumn]) ?>
                        </p>

                    </div>

                    <!-- EDIT AND DELETE BUTTONS -->

                    <div class="user-actions">

                        <a
                            class="btn btn-secondary"
                            href="manage-users.php?edit=<?= (int)$user[$idColumn] ?>"
                        >
                            ✏ Edit User
                        </a>

                        <form
                            method="post"
                            action="manage-users.php"
                            class="delete-user-form"
                        >

                            <input
                                type="hidden"
                                name="action"
                                value="delete_user"
                            >

                            <input
                                type="hidden"
                                name="user_id"
                                value="<?= (int)$user[$idColumn] ?>"
                            >

                            <button
                                type="submit"
                                class="btn btn-danger"
                            >
                                🗑 Delete User
                            </button>

                        </form>

                    </div>

                    <!-- ===============================
                         EDIT FORM
                    ================================= -->

                    <?php if (
                        $editUser &&
                        (int)$editUser[$idColumn] === (int)$user[$idColumn]
                    ): ?>

                        <div class="edit-box">

                            <h3>✏ Edit User</h3>

                            <form
                                method="post"
                                action="manage-users.php"
                            >

                                <input
                                    type="hidden"
                                    name="action"
                                    value="update_user"
                                >

                                <input
                                    type="hidden"
                                    name="user_id"
                                    value="<?= (int)$user[$idColumn] ?>"
                                >

                                <div class="form-grid">

                                    <div class="field">

                                        <label>Full Name *</label>

                                        <input
                                            type="text"
                                            name="full_name"
                                            value="<?= e($editUser[$nameColumn]) ?>"
                                            required
                                        >

                                    </div>

                                    <div class="field">

                                        <label>Username *</label>

                                        <input
                                            type="text"
                                            name="username"
                                            value="<?= e($editUser[$usernameColumn]) ?>"
                                            required
                                        >

                                    </div>

                                    <div class="field">

                                        <label>New Password</label>

                                        <input
                                            type="password"
                                            name="password"
                                            placeholder="Leave blank to keep current password"
                                        >

                                    </div>

                                    <div class="field">

                                        <label>Role *</label>

                                        <select name="role" required>

                                            <option
                                                value="Admin"
                                                <?= $editUser[$roleColumn] === "Admin" ? "selected" : "" ?>
                                            >
                                                Admin
                                            </option>

                                            <option
                                                value="Doctor"
                                                <?= $editUser[$roleColumn] === "Doctor" ? "selected" : "" ?>
                                            >
                                                Doctor
                                            </option>

                                            <option
                                                value="Volunteer"
                                                <?= $editUser[$roleColumn] === "Volunteer" ? "selected" : "" ?>
                                            >
                                                Volunteer
                                            </option>

                                        </select>

                                    </div>

                                    <div class="field full">

                                        <button
                                            type="submit"
                                            class="btn btn-success"
                                        >
                                            Save Changes
                                        </button>

                                        <a
                                            href="manage-users.php"
                                            class="btn btn-secondary"
                                        >
                                            Cancel
                                        </a>

                                    </div>

                                </div>

                            </form>

                        </div>

                    <?php endif; ?>

                </article>

            <?php endforeach; ?>

        <?php endif; ?>

    </section>

</main>

<!-- ===============================
     FOOTER
================================ -->

<footer>

    Smart Community Health Camp Monitoring System

</footer>

<!-- ===============================
     JAVASCRIPT
================================ -->

<script>

// Confirm before deleting a user

document.addEventListener("DOMContentLoaded", function () {

    const deleteForms = document.querySelectorAll(".delete-user-form");

    deleteForms.forEach(function (form) {

        form.addEventListener("submit", function (event) {

            const confirmed = confirm(
                "Are you sure you want to delete this user? This action cannot be undone."
            );

            if (!confirmed) {
                event.preventDefault();
            }

        });

    });

});

</script>

</body>

</html>