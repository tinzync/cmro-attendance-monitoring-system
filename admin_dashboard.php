<?php
// ======================================================================
// admin_dashboard.php
// Full, standalone admin dashboard for CMR Opportunities
// Assumptions:
//  - Database: attendance_system
//  - Table users: user_id, full_name, username, password, email, role, created_at
//  - Table attendance_records: attendance_id, user_id, username, type, date, time, status, photo_path, created_at
// ======================================================================

/*
  Notes:
  - This file is intentionally verbose and complete (UI, JS, PHP logic).
  - Passwords in this demo are stored plaintext in DB (like your current setup).
    For production, please use password_hash() and password_verify().
  - Make sure this file and database.php (if you use it) are in your project folder.
*/

session_start();

if (isset($_POST['logout'])) {
    session_unset();
    session_destroy();
    header("Location: login.php");
    exit;
}


// ---------------------------
// Database settings
// ---------------------------
$servername = "localhost";
$db_user    = "root";
$db_pass    = "";
$db_name    = "attendance_system";

// Connect
$conn = new mysqli($servername, $db_user, $db_pass, $db_name);
if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

// ---------------------------
// Authentication / Access
// ---------------------------
if (!isset($_SESSION['username']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    // simple redirect to login if not admin
    header("Location: login.php");
    exit();
}

// ---------------------------
// Utility: sanitize input
// ---------------------------
function post($key) {
    return isset($_POST[$key]) ? trim($_POST[$key]) : null;
}
function get($key) {
    return isset($_GET[$key]) ? trim($_GET[$key]) : null;
}

// ---------------------------
// Handle actions: approve/reject, delete user, create user, download CSV
// ---------------------------

$message = "";

// Approve / Reject attendance
if (isset($_POST['action']) && isset($_POST['attendance_id'])) {
    $attendance_id = intval($_POST['attendance_id']);
    $action = $_POST['action']; // 'approve' or 'reject'
    if ($action === 'approve' || $action === 'reject') {
        $status = ($action === 'approve') ? 'approved' : 'rejected';
        $stmt = $conn->prepare("UPDATE attendance_records SET status = ? WHERE attendance_id = ?");
        $stmt->bind_param("si", $status, $attendance_id);
        if ($stmt->execute()) {
            $message = "<div class='alert alert-success'>Attendance #$attendance_id updated to <strong>$status</strong>.</div>";
        } else {
            $message = "<div class='alert alert-danger'>Error updating attendance: " . htmlspecialchars($stmt->error) . "</div>";
        }
        $stmt->close();
    }
}

// Create intern
if (isset($_POST['create_user'])) {
    $fullName = post('fullName') ?: '';
    $username = post('username') ?: '';
    $password = post('password') ?: '';
    $email    = post('email') ?: '';

    // normalize username
    $username = strtolower(str_replace(' ', '', $username));

    if ($fullName && $username && $password) {
        // check exists
        $check = $conn->prepare("SELECT user_id FROM users WHERE username = ?");
        $check->bind_param("s", $username);
        $check->execute();
        $check->store_result();
        if ($check->num_rows > 0) {
            $message = "<div class='alert alert-warning'>Username <strong>" . htmlspecialchars($username) . "</strong> already exists.</div>";
        } else {
            $stmt = $conn->prepare("INSERT INTO users (full_name, username, password, email, role, created_at) VALUES (?, ?, ?, ?, 'intern', NOW())");
            $stmt->bind_param("ssss", $fullName, $username, $password, $email);
            if ($stmt->execute()) {
                $message = "<div class='alert alert-success'>Intern <strong>" . htmlspecialchars($fullName) . "</strong> created.</div>";
            } else {
                $message = "<div class='alert alert-danger'>Error creating intern: " . htmlspecialchars($stmt->error) . "</div>";
            }
            $stmt->close();
        }
        $check->close();
    } else {
        $message = "<div class='alert alert-warning'>Please fill in Full Name, Username and Password.</div>";
    }
}

// Delete intern
if (isset($_GET['delete_user_id'])) {
    $delete_id = intval($_GET['delete_user_id']);
    $stmt = $conn->prepare("DELETE FROM users WHERE user_id = ? AND role = 'intern'");
    $stmt->bind_param("i", $delete_id);
    if ($stmt->execute()) {
        $message = "<div class='alert alert-success'>Intern account deleted.</div>";
    } else {
        $message = "<div class='alert alert-danger'>Error deleting intern: " . htmlspecialchars($stmt->error) . "</div>";
    }
    $stmt->close();
}

// Download CSV (optional: filtered by status/search)
if (isset($_GET['download']) && $_GET['download'] === 'csv') {
    // Build query with optional filters
    $where = [];
    $params = [];
    $types = '';

    if (!empty($_GET['status']) && in_array($_GET['status'], ['pending', 'approved', 'rejected'])) {
        $where[] = "a.status = ?";
        $params[] = $_GET['status'];
        $types .= 's';
    }
    if (!empty($_GET['search'])) {
        $where[] = "a.username LIKE ?";
        $params[] = '%' . $_GET['search'] . '%';
        $types .= 's';
    }

    $sql = "SELECT a.attendance_id, a.username, a.type, a.date, a.time, a.status, a.photo_path, a.created_at
            FROM attendance_records a";

    if (!empty($where)) {
        $sql .= " WHERE " . implode(" AND ", $where);
    }
    $sql .= " ORDER BY a.date DESC, a.time DESC";

    $stmt = $conn->prepare($sql);
    if ($stmt && !empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();

    // CSV headers
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=attendance_report_' . date('Y-m-d') . '.csv');

    $out = fopen('php://output', 'w');
    fputcsv($out, ['Attendance ID', 'Username', 'Type', 'Date', 'Time', 'Status', 'Photo Path', 'Created At']);

    while ($row = $res->fetch_assoc()) {
        fputcsv($out, [
            $row['attendance_id'],
            $row['username'],
            $row['type'],
            $row['date'],
            $row['time'],
            $row['status'],
            $row['photo_path'],
            $row['created_at']
        ]);
    }
    fclose($out);
    exit();
}

// ---------------------------
// Fetch data for dashboard
// ---------------------------

// Fetch interns (for Manage tab)
$res_interns = $conn->query("SELECT user_id, full_name, username, password, email, created_at FROM users WHERE role='intern' ORDER BY created_at DESC");

// Fetch attendance records (only interns' entries)
$attendance_records = [];
$sql_att = "SELECT attendance_id, user_id, username, type, date, time, status, photo_path, created_at
            FROM attendance_records
            ORDER BY date DESC, time DESC";
$res_att = $conn->query($sql_att);
if ($res_att && $res_att->num_rows > 0) {
    while ($r = $res_att->fetch_assoc()) {
        $attendance_records[] = $r;
    }
}

// Summary data
$total_records_q = $conn->query("SELECT COUNT(*) AS total FROM attendance_records");
$total_records = ($total_records_q && $total_records_q->num_rows) ? intval($total_records_q->fetch_assoc()['total']) : 0;

$total_pending_q = $conn->query("SELECT COUNT(*) AS total FROM attendance_records WHERE status='pending'");
$total_pending = ($total_pending_q && $total_pending_q->num_rows) ? intval($total_pending_q->fetch_assoc()['total']) : 0;

$total_approved_q = $conn->query("SELECT COUNT(*) AS total FROM attendance_records WHERE status='approved'");
$total_approved = ($total_approved_q && $total_approved_q->num_rows) ? intval($total_approved_q->fetch_assoc()['total']) : 0;

$active_interns_q = $conn->query("SELECT COUNT(*) AS total FROM users WHERE role='intern'");
$active_interns = ($active_interns_q && $active_interns_q->num_rows) ? intval($active_interns_q->fetch_assoc()['total']) : 0;

// For the Manage tab count (used elsewhere)
$interns_count = $res_interns ? $res_interns->num_rows : 0;

// ---------------------------
// Helper: get badge class
// ---------------------------
function badge_for_status($s) {
    $s = strtolower($s);
    return match($s) {
        'approved' => 'bg-success text-white',
        'rejected' => 'bg-danger text-white',
        'pending' => 'bg-warning text-dark',
        default => 'bg-secondary text-white'
    };
}

// ---------------------------
// HTML output begins
// ---------------------------
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin Dashboard — CMR Opportunities</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
<style>
    :root { --yellow: #FFD43B; --black: #000; }
    body { background: linear-gradient(180deg,#fffdfa,#fff7e6); font-family: "Inter", system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial; }
    .topbar { background: linear-gradient(90deg,#111,#444); color: var(--yellow); padding: 15px 0; }
    .brand { font-weight: 700; font-size: 1.15rem; color: var(--yellow); }
    .card { border-radius: 12px; }
    .btn-yellow { background: var(--black); color: var(--yellow); border: 2px solid var(--yellow); }
    .btn-yellow:hover { background: #222; color: #fff; }
    .badge { padding: .5em .6em; border-radius: 6px; font-weight:600;}
    table.table thead th { background:#343a40; color:#fff; }
    .avatar-circle { width:36px;height:36px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;background:#ffd43b;color:#000;font-weight:700; }
    .small-muted { font-size:.85rem;color:#6c757d; }
    .photo-thumb { width:60px;height:45px;object-fit:cover;border-radius:6px;border:1px solid #e9ecef; }
    .modal-lg-wide { max-width: 1000px; }
    footer { padding:20px 0; text-align:center; color:#6c757d; }
</style>
</head>
<body>

<!-- TOPBAR -->
<div class="topbar">
  <div class="container d-flex align-items-center justify-content-between">
    <div class="d-flex align-items-center gap-3">
      <div><img src="cmr.logo.jpg" alt="Logo" style="height:44px;object-fit:contain;"></div>
      <div>
        <div class="brand">CMR Opportunities</div>
        <div class="small-muted">Attendance Management — Admin</div>
      </div>
    </div>
    <div class="d-flex align-items-center gap-3">
      <div class="text-end me-2 d-none d-md-block">
        <div style="color:#fff;font-weight:600;"><?php echo htmlspecialchars($_SESSION['username']); ?></div>
        <div class="small-muted">Admin / HR</div>
      </div>
      <div class="avatar-circle"><?php echo strtoupper($_SESSION['username'][0] ?? 'A'); ?></div>
      <form method="POST" class="ms-3">
        <button type="submit" name="logout" class="btn btn-sm btn-outline-light">Logout</button>
      </form>
    </div>
  </div>
</div>

<!-- PAGE -->
<div class="container my-4">

    <!-- Flash message -->
    <?php if (!empty($message)): ?>
        <div class="mb-3"><?php echo $message; ?></div>
    <?php endif; ?>

    <!-- Summary cards -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card p-3 shadow-sm">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <div class="small-muted">Total Records</div>
                        <h3 class="mb-0"><?php echo number_format($total_records); ?></h3>
                    </div>
                    <div class="text-warning"><i class="fa-solid fa-chart-line fa-2x"></i></div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card p-3 shadow-sm">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <div class="small-muted">Pending Approval</div>
                        <h3 class="mb-0"><?php echo number_format($total_pending); ?></h3>
                    </div>
                    <div class="text-secondary"><i class="fa-solid fa-clock fa-2x"></i></div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card p-3 shadow-sm">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <div class="small-muted">Approved</div>
                        <h3 class="mb-0"><?php echo number_format($total_approved); ?></h3>
                    </div>
                    <div class="text-success"><i class="fa-solid fa-check-circle fa-2x"></i></div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card p-3 shadow-sm">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <div class="small-muted">Active Interns</div>
                        <h3 class="mb-0"><?php echo number_format($active_interns); ?></h3>
                    </div>
                    <div class="text-info"><i class="fa-solid fa-user-group fa-2x"></i></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Actions: Download / Filters -->
    <div class="card p-3 mb-4 shadow-sm">
        <div class="d-flex flex-column flex-md-row gap-3 align-items-center justify-content-between">
            <div class="d-flex gap-2 align-items-center">
                <form method="GET" class="d-flex gap-2 align-items-center" id="filterForm">
                    <div>
                        <input type="text" name="search" class="form-control" placeholder="Search username..." value="<?php echo htmlspecialchars(get('search') ?? ''); ?>">
                    </div>
                    <div>
                        <select name="status" class="form-select">
                            <option value="">All Status</option>
                            <option value="pending" <?php if(get('status')==='pending') echo 'selected'; ?>>Pending</option>
                            <option value="approved" <?php if(get('status')==='approved') echo 'selected'; ?>>Approved</option>
                            <option value="rejected" <?php if(get('status')==='rejected') echo 'selected'; ?>>Rejected</option>
                        </select>
                    </div>
                    <div>
                        <button type="submit" class="btn btn-outline-primary">Apply</button>
                        <button type="button" class="btn btn-outline-secondary" id="resetFilters">Reset</button>
                    </div>
                </form>
            </div>

            <div class="d-flex gap-2">
                <a href="?download=csv&status=<?php echo urlencode(get('status')??''); ?>&search=<?php echo urlencode(get('search')??''); ?>" class="btn btn-success">
                    <i class="fa-solid fa-download me-1"></i> Download CSV
                </a>
                <button class="btn btn-yellow" data-bs-toggle="modal" data-bs-target="#createModal">
                    <i class="fa-solid fa-user-plus me-1"></i> Add Intern
                </button>
            </div>
        </div>
    </div>

    <!-- Tabs: Attendance / Manage -->
    <ul class="nav nav-tabs mb-3" id="mainTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="attendance-tab" data-bs-toggle="tab" data-bs-target="#attendance" type="button" role="tab">Attendance</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="manage-tab" data-bs-toggle="tab" data-bs-target="#manage" type="button" role="tab">Manage Interns</button>
        </li>
    </ul>

    <div class="tab-content">
        <!-- ATTENDANCE TAB -->
        <div class="tab-pane fade show active" id="attendance" role="tabpanel">
            <div class="card p-3 mb-4 shadow-sm">
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-dark">
                            <tr>
                                <th>Full Name</th>
                                <th>Type</th>
                                <th>Date</th>
                                <th>Time</th>
                                <th>Status</th>
                                <th>Photo</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php
                        // If filters applied via GET, re-query filtered attendance
                        $where = [];
                        $params = [];
                        $types = '';

                        if (!empty($_GET['status']) && in_array($_GET['status'], ['pending','approved','rejected'])) {
                            $where[] = "status = ?";
                            $params[] = $_GET['status'];
                            $types .= 's';
                        }
                        if (!empty($_GET['search'])) {
                            $where[] = "fullname LIKE ?";
                            $params[] = '%' . $_GET['search'] . '%';
                            $types .= 's';
                        }

                        $sql = "SELECT attendance_id, user_id, username, type, date, time, status, photo_path FROM attendance_records";
                        if (!empty($where)) {
                            $sql .= " WHERE " . implode(" AND ", $where);
                        }
                        $sql .= " ORDER BY date DESC, time DESC";

                        if (!empty($params)) {
                            $stmt = $conn->prepare($sql);
                            $stmt->bind_param($types, ...$params);
                            $stmt->execute();
                            $res = $stmt->get_result();
                        } else {
                            $res = $conn->query($sql);
                        }

                        if (!$res || $res->num_rows === 0) {
                            echo '<tr><td colspan="7" class="text-center text-muted py-4">No attendance records found.</td></tr>';
                        } else {
                            while ($row = $res->fetch_assoc()) {
                                $badge = badge_for_status($row['status']);
                                $photoBtn = !empty($row['photo_path']) ? "<a href='" . htmlspecialchars($row['photo_path']) . "' target='_blank' class='btn btn-sm btn-outline-secondary'>View</a>" : "<span class='small-muted'>No photo</span>";
                                echo "<tr>";
                                echo "<td>" . htmlspecialchars($row['username']) . "</td>";
                                echo "<td>" . htmlspecialchars($row['type']) . "</td>";
                                echo "<td>" . htmlspecialchars($row['date']) . "</td>";
                                echo "<td>" . htmlspecialchars($row['time']) . "</td>";
                                echo "<td><span class='" . $badge . "' style='padding:.35rem .55rem; border-radius:.5rem;'>" . ucfirst($row['status']) . "</span></td>";
                                echo "<td>" . $photoBtn . "</td>";
                                echo "<td class='text-end'>";
                                if ($row['status'] === 'pending') {
                                    // Approve & Reject buttons (form)
                                    echo "<form method='POST' class='d-inline-block me-1'>";
                                    echo "<input type='hidden' name='attendance_id' value='" . intval($row['attendance_id']) . "'>";
                                    echo "<input type='hidden' name='action' value='approve'>";
                                    echo "<button type='submit' class='btn btn-sm btn-success' title='Approve'><i class='fa-solid fa-check'></i></button>";
                                    echo "</form>";

                                    echo "<form method='POST' class='d-inline-block'>";
                                    echo "<input type='hidden' name='attendance_id' value='" . intval($row['attendance_id']) . "'>";
                                    echo "<input type='hidden' name='action' value='reject'>";
                                    echo "<button type='submit' class='btn btn-sm btn-danger' title='Reject'><i class='fa-solid fa-xmark'></i></button>";
                                    echo "</form>";
                                } else {
                                    echo "<span class='small-muted'>No actions</span>";
                                }
                                echo "</td>";
                                echo "</tr>";
                            }
                        }
                        if (isset($stmt) && $stmt instanceof mysqli_stmt) {
    try {
        @$stmt->close(); // suppress warning if already closed
    } catch (Throwable $e) {
        // ignore if already closed
    }
    unset($stmt);
}


                        ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- MANAGE TAB -->
        <div class="tab-pane fade" id="manage" role="tabpanel">
            <div class="card p-3 mb-4 shadow-sm">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="mb-0">Intern Accounts</h5>
                    <div>
                        <button class="btn btn-yellow" data-bs-toggle="modal" data-bs-target="#createModal"><i class="fa-solid fa-user-plus me-1"></i> Add Intern</button>
                    </div>
                </div>

                <?php if (!$res_interns || $res_interns->num_rows === 0): ?>
                    <div class="text-center text-muted py-4">No intern accounts yet.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead class="table-dark">
                                <tr>
                                    <th>Full Name</th>
                                    <th>Username</th>
                                    <th>Email</th>
                                    <th>Password</th>
                                    <th>Created</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($row = $res_interns->fetch_assoc()): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($row['full_name']); ?></td>
                                        <td><code><?php echo htmlspecialchars($row['username']); ?></code></td>
                                        <td><?php echo htmlspecialchars($row['email'] ?? '-'); ?></td>
                                        <td><code><?php echo htmlspecialchars($row['password']); ?></code></td>
                                        <td><?php echo date("M d, Y", strtotime($row['created_at'])); ?></td>
                                        <td class="text-end">
                                            <a href="?delete_user_id=<?php echo intval($row['user_id']); ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete intern <?php echo htmlspecialchars(addslashes($row['full_name'])); ?>?')">
                                                <i class="fa-solid fa-trash"></i> Delete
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

    <footer class="mt-4">
        <small class="text-muted">CMR Opportunities • Attendance Monitoring System</small>
    </footer>

</div> <!-- container -->

<!-- CREATE INTERN MODAL -->
<div class="modal fade" id="createModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" class="modal-content">
      <div class="modal-header bg-dark text-white">
        <h5 class="modal-title">Create Intern Account</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
          <div class="mb-3">
              <label class="form-label">Full Name</label>
              <input type="text" name="fullName" class="form-control" required>
          </div>
          <div class="mb-3">
              <label class="form-label">Username</label>
              <input type="text" name="username" class="form-control" required>
              <div class="form-text">Username will be normalized to lowercase and spaces removed.</div>
          </div>
          <div class="mb-3">
              <label class="form-label">Temporary Password</label>
              <div class="input-group">
                  <input type="text" name="password" id="passwordInput" class="form-control" required>
                  <button class="btn btn-outline-secondary" type="button" onclick="generatePassword()">Generate</button>
              </div>
          </div>
          <div class="mb-3">
              <label class="form-label">Email (optional)</label>
              <input type="email" name="email" class="form-control">
          </div>
      </div>
      <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" name="create_user" class="btn btn-yellow">Create Intern</button>
      </div>
    </form>
  </div>
</div>

<!-- Optional: View Photo Modal (populated by JS) -->
<div class="modal fade" id="viewPhotoModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-lg-wide">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Attendance Photo</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body text-center">
        <img id="viewPhotoImage" src="" alt="Attendance Photo" style="max-width:100%;height:auto;border-radius:8px;border:1px solid #e9ecef;">
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Reset filters
    document.getElementById('resetFilters')?.addEventListener('click', function(){
        window.location.href = window.location.pathname;
    });

    // Password generator
    function generatePassword() {
        const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789!@#$';
        let pass = '';
        for (let i=0; i<10; i++) {
            pass += chars.charAt(Math.floor(Math.random() * chars.length));
        }
        document.getElementById('passwordInput').value = pass;
    }

    // View photo in modal
    document.querySelectorAll('a[target="_blank"]').forEach(el => {
        // do nothing; we use direct link. But we also create clickable thumbnails (if needed)
    });

    // Optionally attach click handlers for "View Photo" buttons to open modal instead of new tab
    document.querySelectorAll('.btn-outline-secondary').forEach(btn => {
      // these include many buttons; we will not override default behavior to avoid affecting other UI
    });

    // Simple UX: keep tab after form submit (if needed)
    (function preserveTabOnReload() {
        const tabs = document.querySelectorAll('#mainTabs button[data-bs-toggle="tab"]');
        tabs.forEach(btn => {
            btn.addEventListener('shown.bs.tab', function(e) {
                const id = e.target.getAttribute('data-bs-target');
                history.replaceState(null, '', '?tab=' + id.replace('#',''));
            });
        });
        // on load: open tab from querystring
        const params = new URLSearchParams(window.location.search);
        const tab = params.get('tab');
        if (tab) {
            const targ = document.querySelector(`#mainTabs button[data-bs-target="#${tab}"]`);
            if (targ) {
                new bootstrap.Tab(targ).show();
            }
        }
    })();
</script>
</body>
</html>
