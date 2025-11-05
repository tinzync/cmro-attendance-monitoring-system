<?php
session_start();

// If logout is requested
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: index.php");
    exit();
}

// If user is already logged in, show dashboard
if (isset($_SESSION['username']) && isset($_SESSION['role'])) {
    $username = $_SESSION['username'];
    $role = $_SESSION['role'];

    if ($role === 'admin') {
        include 'admin_dashboard.php';
    } else {
        include 'intern_dashboard.php';
    }
    exit();
}

// Handle login form submission
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $username = strtolower(trim($_POST['username']));
    $password = trim($_POST['password']);

    // Load users from JSON file (like localStorage in React)
    $usersFile = "systemUsers.json";
    $users = file_exists($usersFile) ? json_decode(file_get_contents($usersFile), true) : [];

    foreach ($users as $user) {
        if ($user['username'] === $username && $user['password'] === $password) {
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = $user['role'];
            header("Location: index.php");
            exit();
        }
    }

    $error = "Invalid username or password!";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Login - Attendance System</title>
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

  <div class="login-container" style="max-width: 400px; margin: 80px auto; text-align: center;">
    <h2>Attendance Monitoring Login</h2>

    <?php if (!empty($error)): ?>
      <p style="color: red;"><?= htmlspecialchars($error) ?></p>
    <?php endif; ?>

    <form method="POST" style="display: flex; flex-direction: column; gap: 12px;">
      <input type="text" name="username" placeholder="Username" required>
      <input type="password" name="password" placeholder="Password" required>
      <button type="submit">Login</button>
    </form>
  </div>

</body>
</html>
