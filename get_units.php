<?php
include 'config.php';
if (!isset($_SESSION['tenant_id']) || !isset($_SESSION['room_number'])) {
    echo json_encode(['error' => 'Session invalid']);
    exit();
}
$room_number = $_SESSION['room_number'];

// ป้องกันการแคช
header('Cache-Control: no-cache, must-revalidate');
header('Expires: Mon, 26 Jul 1997 05:00:00 GMT');

// ดึงบิลค้างชำระ
$stmt = $conn->prepare("SELECT * FROM bills WHERE room_number = ? AND status = 'pending' ORDER BY month DESC");
$stmt->bind_param("s", $room_number);
$stmt->execute();
$bills = $stmt->get_result();

$total_pending = 0;
$total_water_units = 0;
$total_electricity_units = 0;
$bill_count = $bills->num_rows;
while ($bill = $bills->fetch_assoc()) {
    $total_pending += $bill['total_amount'];
    $total_water_units += $bill['water_units'];
    $total_electricity_units += $bill['electricity_units'];
}

// ดึงยูนิตล่าสุดและยูนิตก่อนหน้า
$current_month = date('Y-m');
$previous_month = date('Y-m', strtotime('-1 month'));
$stmt_prev = $conn->prepare("SELECT water_units as prev_water, electricity_units as prev_electricity FROM bills WHERE room_number = ? AND month = ? AND status = 'pending' LIMIT 1");
$stmt_prev->bind_param("ss", $room_number, $previous_month);
$stmt_prev->execute();
$prev_units = $stmt_prev->get_result()->fetch_assoc() ?: ['prev_water' => 0, 'prev_electricity' => 0];

$bills->data_seek(0);
$latest_bill = $bills->fetch_assoc();
$current_water_units = $latest_bill['water_units'] ?? 0;
$current_electricity_units = $latest_bill['electricity_units'] ?? 0;
$water_meter_reading = max(0, $current_water_units - $prev_units['prev_water']);
$electricity_meter_reading = max(0, $current_electricity_units - $prev_units['prev_electricity']);

// ดึงอัตราบริการสำหรับเดือนล่าสุด
$month = $latest_bill['month'] ?? $current_month;
$month_end = date('Y-m-t', strtotime($month));
$stmt = $conn->prepare("SELECT rate_value FROM rates WHERE rate_type = ? AND effective_date <= ? ORDER BY effective_date DESC LIMIT 1");
$water_rate = 15.00;
$electricity_rate = 4.00;

$type = 'water';
$stmt->bind_param("ss", $type, $month_end);
$stmt->execute();
if ($row = $stmt->get_result()->fetch_assoc()) {
    $water_rate = $row['rate_value'];
}

$type = 'electricity';
$stmt->bind_param("ss", $type, $month_end);
$stmt->execute();
if ($row = $stmt->get_result()->fetch_assoc()) {
    $electricity_rate = $row['rate_value'];
}

echo json_encode([
    'bill_count' => $bill_count,
    'total_water_units' => number_format($total_water_units, 2),
    'total_electricity_units' => number_format($total_electricity_units, 2),
    'total_pending' => number_format($total_pending, 2),
    'current_water_units' => number_format($current_water_units, 2),
    'water_meter_reading' => number_format($water_meter_reading, 2),
    'current_electricity_units' => number_format($current_electricity_units, 2),
    'electricity_meter_reading' => number_format($electricity_meter_reading, 2),
    'water_rate' => number_format($water_rate, 2),
    'electricity_rate' => number_format($electricity_rate, 2)
]);
?>