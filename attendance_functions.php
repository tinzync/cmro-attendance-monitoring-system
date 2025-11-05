<?php
include 'database.php';

// Fetch all attendance records
function getRecords($search = '', $status = 'all') {
    global $conn;
    $sql = "SELECT * FROM attendance_records WHERE 1=1";
    
    if (!empty($search)) {
        $sql .= " AND username LIKE '%" . $conn->real_escape_string($search) . "%'";
    }
    if ($status != 'all') {
        $sql .= " AND status = '" . $conn->real_escape_string($status) . "'";
    }
    $sql .= " ORDER BY timestamp DESC";
    
    return $conn->query($sql);
}

// Update status
function updateStatus($id, $status) {
    global $conn;
    $stmt = $conn->prepare("UPDATE attendance_records SET status = ? WHERE id = ?");
    $stmt->bind_param("si", $status, $id);
    return $stmt->execute();
}
?>
