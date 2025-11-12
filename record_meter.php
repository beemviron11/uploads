<?php
include 'config.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] != 'meter_officer') {
    error_log("Unauthorized access to record_meter.php by role: " . ($_SESSION['role'] ?? 'null'));
    header("Location: index.php");
    exit();
}
$success = '';
$error = '';
$result = $conn->query("SELECT room_number FROM rooms");
if (!$result) {
    $error = "เกิดข้อผิดพลาดในการดึงข้อมูลห้อง: " . $conn->error;
    error_log("Query failed in record_meter.php: " . $conn->error);
}
$rooms = [];
while ($row = $result->fetch_assoc()) $rooms[] = $row['room_number'];

// ดึงอัตราบริการล่าสุดจากตาราง rates
$stmt = $conn->prepare("SELECT rate_type, rate_value FROM rates WHERE effective_date <= CURDATE() ORDER BY effective_date DESC");
$stmt->execute();
$rates_result = $stmt->get_result();
$water_rate = 15.00; // ค่าเริ่มต้นกรณีไม่พบในฐานข้อมูล
$electricity_rate = 4.00; // ค่าเริ่มต้นกรณีไม่พบในฐานข้อมูล
while ($rate = $rates_result->fetch_assoc()) {
    if ($rate['rate_type'] == 'water') $water_rate = $rate['rate_value'];
    if ($rate['rate_type'] == 'electricity') $electricity_rate = $rate['rate_value'];
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $room_number = $_POST['room_number'];
    $month = $_POST['month'];
    $water_units = floatval($_POST['water_units']);
    $electricity_units = floatval($_POST['electricity_units']);
    $water_amount = $water_units * $water_rate;
    $electricity_amount = $electricity_units * $electricity_rate;
    $total_amount = $water_amount + $electricity_amount;

    // ตรวจสอบว่า room_number มีอยู่ในตาราง rooms
    $stmt = $conn->prepare("SELECT room_number FROM rooms WHERE room_number = ?");
    $stmt->bind_param("s", $room_number);
    $stmt->execute();
    if ($stmt->get_result()->num_rows == 0) {
        $_SESSION['error'] = "หมายเลขห้อง $room_number ไม่มีอยู่ในระบบ";
        error_log("Invalid room_number: $room_number");
    } else {
        $stmt = $conn->prepare("INSERT INTO bills (room_number, month, water_units, electricity_units, water_amount, electricity_amount, total_amount) VALUES (?, ?, ?, ?, ?, ?, ?)");
        if (!$stmt) {
            $_SESSION['error'] = "Prepare failed: " . $conn->error;
            error_log("Prepare failed in record_meter.php: " . $conn->error);
        } else {
            $stmt->bind_param("ssddddd", $room_number, $month, $water_units, $electricity_units, $water_amount, $electricity_amount, $total_amount);
            if ($stmt->execute()) {
                $_SESSION['success'] = "บันทึกมิเตอร์สำเร็จ";
            } else {
                $_SESSION['error'] = "เกิดข้อผิดพลาดในการบันทึกบิล: " . $conn->error;
                error_log("Insert failed in record_meter.php: " . $conn->error);
            }
        }
    }
    
    // Redirect หลังจากบันทึกข้อมูล
    header("Location: " . $_SERVER['PHP_SELF']);
    exit();
}

// รับข้อความจาก session (ถ้ามี)
if (isset($_SESSION['success'])) {
    $success = $_SESSION['success'];
    unset($_SESSION['success']);
}
if (isset($_SESSION['error'])) {
    $error = $_SESSION['error'];
    unset($_SESSION['error']);
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>บันทึกมิเตอร์</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link href="styles.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #007bff, #00c6ff);
            min-height: 100vh;
            overflow-x: hidden;
            position: relative;
            margin: 0;
            font-family: 'Prompt', sans-serif;
        }
    </style>
</head>
<body>
    <div class="bg-animation"></div>
    <div class="container">
        <h1>บันทึกมิเตอร์</h1>
        <?php if ($success) echo "<div class='alert alert-success'>$success</div>"; ?>
        <?php if ($error) echo "<div class='alert alert-danger'>$error</div>"; ?>
        <form method="POST">
            <div class="mb-3 input-group">
                <span class="input-group-text"><i class="bi bi-house"></i></span>
                <select name="room_number" class="form-control" required>
                    <?php foreach ($rooms as $room) echo "<option value='$room'>$room</option>"; ?>
                </select>
            </div>
            <div class="mb-3 input-group">
                <span class="input-group-text"><i class="bi bi-calendar"></i></span>
                <input type="text" name="month" class="form-control" placeholder="เดือน (YYYY-MM)" required>
            </div>
            <div class="mb-3 input-group">
                <span class="input-group-text"><i class="bi bi-droplet"></i></span>
                <input type="number" step="0.01" name="water_units" class="form-control" placeholder="หน่วยน้ำ" required>
            </div>
            <div class="mb-3 input-group">
                <span class="input-group-text"><i class="bi bi-lightning"></i></span>
                <input type="number" step="0.01" name="electricity_units" class="form-control" placeholder="หน่วยไฟ" required>
            </div>
            <button type="submit" class="btn">บันทึก</button>
        </form>
        <div class="text mt-4"></div>
        <a href="dashboard.php" class="btn">กลับ</a>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>