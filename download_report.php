<?php
include 'attendance_functions.php';
$search = $_GET['search'] ?? '';
$status = $_GET['status'] ?? 'all';
$result = getRecords($search, $status);

header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="attendance_report_' . date('Y-m-d') . '.csv"');

$output = fopen('php://output', 'w');
fputcsv($output, ['Username', 'Type', 'Date', 'Time', 'Status']);
while ($r = $result->fetch_assoc()) {
    fputcsv($output, [
        $r['username'],
        $r['type']=='in'?'Time In':'Time Out',
        date("Y-m-d", strtotime($r['timestamp'])),
        date("H:i:s", strtotime($r['timestamp'])),
        $r['status']
    ]);
}
fclose($output);
exit;
?>
