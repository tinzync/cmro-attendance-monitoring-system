<?php
session_start();

// --- LOGOUT HANDLING ---
if (isset($_POST['logout'])) {
    session_unset();
    session_destroy();
    header('Location: login.php');
    exit;
}

// --- DATABASE CONNECTION ---
require_once 'database.php';

// --- SESSION CHECK ---
if (!isset($_SESSION['username'])) {
  header('Location: login.php');
  exit;
}

$username = $_SESSION['username'];
$today_date = date('Y-m-d');

// --- GET CURRENT USER INFO ---
$stmt_user = $conn->prepare("SELECT user_id, full_name FROM users WHERE username = ?");
$stmt_user->bind_param("s", $username);
$stmt_user->execute();
$result_user = $stmt_user->get_result();
$user_row = $result_user->fetch_assoc();
$stmt_user->close();

if (!$user_row) {
    session_unset();
    session_destroy();
    header('Location: login.php');
    exit;
}

$user_id = $user_row['user_id'];
$fullName = $user_row['full_name'];

$message = '';

// --- HANDLE TIME IN / OUT ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    $photo_data = $_POST['captured_photo'] ?? null;

    $photo_path_for_db = "Captured"; // Placeholder

    if ($action === 'in') {
        // Check if already timed in today
        $check_stmt = $conn->prepare("SELECT attendance_id FROM attendance_records 
                                      WHERE user_id = ? AND date = ? AND type = 'Time In'");
        $check_stmt->bind_param("is", $user_id, $today_date);
        $check_stmt->execute();
        $check_stmt->store_result();

        if ($check_stmt->num_rows == 0) {
            $stmt = $conn->prepare("INSERT INTO attendance_records 
                (user_id, username, type, date, time, status, photo_path, created_at)
                VALUES (?, ?, 'Time In', ?, NOW(), 'pending', ?, NOW())");
            $stmt->bind_param("isss", $user_id, $username, $today_date, $photo_path_for_db);
            if ($stmt->execute()) {
                $message = "<div class='alert alert-success'>Time In recorded successfully at " . date('h:i:s A') . ".</div>";
            } else {
                $message = "<div class='alert alert-danger'>Error recording time in: " . $conn->error . "</div>";
            }
            $stmt->close();
        } else {
            $message = "<div class='alert alert-warning'>You already timed in today.</div>";
        }
        $check_stmt->close();

    } elseif ($action === 'out') {
        // Check if the intern has timed in today
        $check_in_stmt = $conn->prepare("SELECT attendance_id FROM attendance_records 
                                         WHERE user_id = ? AND date = ? AND type = 'Time In'");
        $check_in_stmt->bind_param("is", $user_id, $today_date);
        $check_in_stmt->execute();
        $check_in_stmt->store_result();

        // Check if already timed out today
        $check_out_stmt = $conn->prepare("SELECT attendance_id FROM attendance_records 
                                          WHERE user_id = ? AND date = ? AND type = 'Time Out'");
        $check_out_stmt->bind_param("is", $user_id, $today_date);
        $check_out_stmt->execute();
        $check_out_stmt->store_result();

        if ($check_in_stmt->num_rows > 0) {
            if ($check_out_stmt->num_rows == 0) {
                // Set status to "You did great today" on Time Out
                $stmt = $conn->prepare("INSERT INTO attendance_records 
                    (user_id, username, type, date, time, status, photo_path, created_at)
                    VALUES (?, ?, 'Time Out', ?, NOW(), 'You did great today', ?, NOW())");
                $stmt->bind_param("isss", $user_id, $username, $today_date, $photo_path_for_db);
                if ($stmt->execute()) {
                    $message = "<div class='alert alert-success'>Time Out recorded successfully at " . date('h:i:s A') . ". You did great today!</div>";
                } else {
                    $message = "<div class='alert alert-danger'>Error recording time out: " . $conn->error . "</div>";
                }
                $stmt->close();
            } else {
                $message = "<div class='alert alert-warning'>You already timed out today.</div>";
            }
        } else {
            $message = "<div class='alert alert-warning'>You must Time In first before Timing Out.</div>";
        }

        $check_in_stmt->close();
        $check_out_stmt->close();
    }
}

// --- FETCH ATTENDANCE RECORDS ---
$stmt = $conn->prepare("SELECT * FROM attendance_records WHERE user_id = ? ORDER BY date DESC, time DESC");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$records = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// --- DETERMINE CURRENT STATUS ---
$currentStatus = '--'; // default for new users
$canTimeIn = true;
$canTimeOut = false;

if (!empty($records)) {
    $latest_record = $records[0];
    if ($latest_record['type'] === 'Time In') {
        $currentStatus = 'in';
        $canTimeIn = false;
        $canTimeOut = true;
    } elseif ($latest_record['type'] === 'Time Out') {
        $currentStatus = 'out';
        $canTimeIn = false;
        $canTimeOut = false;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Intern Dashboard - CMR Opportunities</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
<style>
body { background-color: #f8ffec; font-family: 'Arial', sans-serif; }
.header { background-color: #ffd43b; padding: 15px 30px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1); }
.header h1 { font-size: 1.5rem; margin-left: 15px; color: #000; }
.logo { display: flex; align-items: center; }
.user-info { display: flex; align-items: center; }
.user-info span { font-weight: bold; margin-right: 15px; color: #333; }
.btn-time { padding: 10px 20px; font-size: 1.1rem; font-weight: bold; border-radius: 8px; transition: all 0.2s; min-width: 150px; }
.btn-time:disabled { cursor: not-allowed; opacity: 0.6; }
.btn-in { background-color: #198754; color: white; border: none; }
.btn-in:hover:not(:disabled) { background-color: #157347; }
.btn-out { background-color: #dc3545; color: white; border: none; }
.btn-out:hover:not(:disabled) { background-color: #c82333; }
.card { border-radius: 10px; border: none; }
.status-pending { color: #ffc107; font-weight: bold; }
.status-approved { color: #198754; font-weight: bold; }
.status-rejected { color: #dc3545; font-weight: bold; }
#videoFeed { width: 100%; max-width: 400px; border-radius: 8px; background: #000; margin: 0 auto 15px auto; display: block; }
#photoCanvas { display: none; }
#capturedImagePreview { max-width: 100%; border-radius: 8px; box-shadow: 0 0 10px rgba(0,0,0,0.2); }
</style>
</head>
<body>

<header class="header">
  <div class="logo">
    <i class="fa-solid fa-clock fa-2x text-dark"></i>
    <h1>CMR Opportunities - Intern Portal</h1>
  </div>
  <div class="user-info">
    <span><?php echo htmlspecialchars($fullName); ?></span>
    <form method="post" action="">
      <input type="hidden" name="logout" value="1">
      <button type="submit" class="btn btn-sm btn-dark">
        <i class="fa-solid fa-sign-out-alt me-1"></i> Logout
      </button>
    </form>
  </div>
</header>

<main class="container my-5">
    <?php echo $message; ?>
    <section class="row">
        <div class="col-lg-5 mb-4">
            <div class="card p-4 shadow-lg h-100">
                <h2 class="card-title text-center text-dark mb-4">Daily Attendance Clock</h2>
                <div class="text-center mb-4">
                    <h3 class="fw-light"><?php echo date('F j, Y'); ?></h3>
                    <h1 class="display-3 fw-bold" id="currentTime"><?php echo date('h:i:s A'); ?></h1>
                </div>
                <div class="alert alert-info text-center">
                    Current Status: <strong class="text-dark">
                        <?php
                        if ($currentStatus === 'in') echo 'TIMED IN';
                        elseif ($currentStatus === 'out') echo 'TIMED OUT';
                        else echo '--';
                        ?>
                    </strong>
                </div>
                <form method="post" class="d-grid gap-3" id="attendanceForm">
                    <input type="hidden" name="action" id="actionTypeInput">
                    <input type="hidden" name="captured_photo" id="capturedPhotoInput">
                    <button type="button" data-action="in" class="btn btn-time btn-in"
                        onclick="startPhotoVerification('in')" <?php if (!$canTimeIn) echo 'disabled'; ?>>TIME IN</button>
                    <button type="button" data-action="out" class="btn btn-time btn-out"
                        onclick="startPhotoVerification('out')" <?php if (!$canTimeOut) echo 'disabled'; ?>>TIME OUT</button>
                </form>
            </div>
        </div>

        <div class="col-lg-7 mb-4">
            <div class="card p-4 shadow-lg h-100">
                <h2 class="card-title mb-4">My Attendance History</h2>
                <?php if (empty($records)): ?>
                    <div class="text-center text-muted py-5">
                        <p>No attendance records yet. Click TIME IN to start tracking.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-striped table-hover align-middle">
                            <thead class="table-dark">
                                <tr>
                                    <th>Date</th><th>Type</th><th>Time</th><th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($records as $r): ?>
                                <tr>
                                    <td><?php echo date('M d, Y', strtotime($r['date'])); ?></td>
                                    <td><?php echo htmlspecialchars($r['type']); ?></td>
                                    <td><?php echo date('h:i:s A', strtotime($r['time'])); ?></td>
                                    <td><span class="status-<?php echo htmlspecialchars($r['status']); ?>"><?php echo ucfirst($r['status']); ?></span></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>
</main>

<!-- PHOTO MODAL -->
<div class="modal fade" id="photoModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header bg-warning text-dark border-0">
        <h5 class="modal-title">Live Photo Verification</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body text-center p-3">
        <p id="photoModalMessage">Please align your face in the frame.</p>
        <video id="videoFeed" autoplay playsinline></video>
        <img id="capturedImagePreview" class="d-none" alt="Captured Photo">
        <canvas id="photoCanvas" width="400" height="300"></canvas>
        <div id="captureControls" class="d-grid gap-2 mt-4">
             <button type="button" class="btn btn-primary btn-lg" id="captureButton"><i class="fa-solid fa-camera me-2"></i> Capture</button>
        </div>
      </div>
      <div class="modal-footer border-0 justify-content-between">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
        <button type="button" class="btn btn-success d-none" id="submitButton"><i class="fa-solid fa-check me-1"></i> Confirm</button>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function updateClock() {
  const now = new Date();
  document.getElementById('currentTime').textContent = now.toLocaleTimeString('en-US');
}
setInterval(updateClock, 1000);

const photoModal = new bootstrap.Modal(document.getElementById('photoModal'));
const videoFeed = document.getElementById('videoFeed');
const photoCanvas = document.getElementById('photoCanvas');
const capturedImagePreview = document.getElementById('capturedImagePreview');
const captureButton = document.getElementById('captureButton');
const submitButton = document.getElementById('submitButton');
const actionTypeInput = document.getElementById('actionTypeInput');
const capturedPhotoInput = document.getElementById('capturedPhotoInput');
let currentStream = null, currentAction = '';

function stopCamera() {
  if (currentStream) { currentStream.getTracks().forEach(track => track.stop()); currentStream = null; }
}
document.getElementById('photoModal').addEventListener('hidden.bs.modal', stopCamera);

async function startPhotoVerification(action) {
  currentAction = action;
  videoFeed.classList.remove('d-none');
  capturedImagePreview.classList.add('d-none');
  captureButton.classList.remove('d-none');
  submitButton.classList.add('d-none');
  try {
    currentStream = await navigator.mediaDevices.getUserMedia({ video: true });
    videoFeed.srcObject = currentStream;
    photoModal.show();
  } catch {
    alert("Camera not available.");
  }
}
captureButton.onclick = function() {
  const ctx = photoCanvas.getContext('2d');
  ctx.drawImage(videoFeed, 0, 0, photoCanvas.width, photoCanvas.height);
  stopCamera();
  const dataUrl = photoCanvas.toDataURL('image/png');
  capturedPhotoInput.value = dataUrl;
  videoFeed.classList.add('d-none');
  capturedImagePreview.src = dataUrl;
  capturedImagePreview.classList.remove('d-none');
  captureButton.classList.add('d-none');
  submitButton.classList.remove('d-none');
};
submitButton.onclick = function() {
  actionTypeInput.value = currentAction;
  document.getElementById('attendanceForm').submit();
};
</script>
</body>
</html>
