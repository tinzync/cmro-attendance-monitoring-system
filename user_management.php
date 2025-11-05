<?php
// --- Database connection ---
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "attendance_system";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
  die("Connection failed: " . $conn->connect_error);
}

// --- Handle Create User ---
if (isset($_POST['create_user'])) {
  $fullName = trim($_POST['fullName']);
  $user = strtolower(str_replace(' ', '', $_POST['username']));
  $pass = $_POST['password'];
  $role = 'intern';

  // Validation
  if ($fullName && $user && $pass) {
    // Check if username exists
    $check = $conn->prepare("SELECT id FROM users WHERE username = ?");
    $check->bind_param("s", $user);
    $check->execute();
    $check->store_result();

    if ($check->num_rows > 0) {
      $message = "Username already exists.";
    } else {
      $stmt = $conn->prepare("INSERT INTO users (username, password, full_name, role, created_at) VALUES (?, ?, ?, ?, NOW())");
      $stmt->bind_param("ssss", $user, $pass, $fullName, $role);
      if ($stmt->execute()) {
        $message = "Intern account created successfully.";
      } else {
        $message = "Error creating account.";
      }
      $stmt->close();
    }
  } else {
    $message = "Please fill in all fields.";
  }
}

// --- Handle Delete User ---
if (isset($_GET['delete'])) {
  $id = $_GET['delete'];
  $conn->query("DELETE FROM users WHERE id = '$id'");
  header("Location: user_management.php");
  exit();
}

// --- Load all interns ---
$result = $conn->query("SELECT * FROM users WHERE role='intern' ORDER BY created_at DESC");
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Manage Interns</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<style>
  body { background: #f5f5f5; padding: 30px; }
  .card { border: 2px solid #ffd43b; }
  .btn-yellow { background: #000; color: #ffd43b; border: 2px solid #ffd43b; }
  .btn-yellow:hover { background: #333; color: #ffd43b; }
</style>
</head>
<body>

<div class="container">
  <div class="card shadow-sm">
    <div class="card-header d-flex justify-content-between align-items-center">
      <h5 class="mb-0">Manage Interns</h5>
      <button class="btn btn-yellow" data-bs-toggle="modal" data-bs-target="#createModal">Add Intern</button>
    </div>
    <div class="card-body">
      <?php if (!empty($message)): ?>
        <div class="alert alert-info"><?= $message ?></div>
      <?php endif; ?>

      <?php if ($result->num_rows == 0): ?>
        <div class="text-center text-muted py-5">
          <p>No intern accounts created yet</p>
          <p>Click "Add Intern" to create the first account</p>
        </div>
      <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover align-middle">
          <thead class="table-dark">
            <tr>
              <th>Full Name</th>
              <th>Username</th>
              <th>Password</th>
              <th>Created</th>
              <th class="text-end">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php while($row = $result->fetch_assoc()): ?>
            <tr>
              <td><?= htmlspecialchars($row['full_name']) ?></td>
              <td><code><?= htmlspecialchars($row['username']) ?></code></td>
              <td><code><?= htmlspecialchars($row['password']) ?></code></td>
              <td><?= date("M d, Y", strtotime($row['created_at'])) ?></td>
              <td class="text-end">
                <a href="?delete=<?= $row['id'] ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete this intern?');">
                  Delete
                </a>
              </td>
            </tr>
            <?php endwhile; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Create User Modal -->
<div class="modal fade" id="createModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Create Intern Account</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label">Full Name</label>
          <input type="text" name="fullName" class="form-control" required placeholder="e.g. John Doe">
        </div>
        <div class="mb-3">
          <label class="form-label">Username</label>
          <input type="text" name="username" class="form-control" required placeholder="e.g. johndoe">
          <small class="text-muted">Username will be converted to lowercase</small>
        </div>
        <div class="mb-3">
          <label class="form-label">Temporary Password</label>
          <div class="input-group">
            <input type="text" name="password" id="passwordInput" class="form-control" required placeholder="Enter or generate password">
            <button class="btn btn-outline-secondary" type="button" onclick="generatePassword()">Generate</button>
          </div>
          <small class="text-muted">The intern will use this password to log in</small>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" name="create_user" class="btn btn-yellow">Create Account</button>
      </div>
    </form>
  </div>
</div>

<script>
function generatePassword() {
  const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
  let pass = '';
  for (let i = 0; i < 8; i++) {
    pass += chars.charAt(Math.floor(Math.random() * chars.length));
  }
  document.getElementById('passwordInput').value = pass;
}
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
