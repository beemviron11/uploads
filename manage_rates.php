<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
include 'config.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') {
    error_log("Unauthorized access to manage_rates.php by role: " . ($_SESSION['role'] ?? 'null'));
    header("Location: dashboard.php");
    exit();
}

if ($conn->connect_error) {
    error_log("Connection failed: " . $conn->connect_error);
    die("Connection failed: " . $conn->connect_error);
}

$success = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'update_rate') {
    $type = $_POST['rate_type'];
    $value = floatval($_POST['rate_value']);
    $stmt = $conn->prepare("INSERT INTO rates (rate_type, rate_value, effective_date) VALUES (?, ?, CURDATE()) ON DUPLICATE KEY UPDATE rate_value = ?, effective_date = CURDATE()");
    if (!$stmt) {
        error_log("Prepare failed: " . $conn->error);
        $error = "เกิดข้อผิดพลาดในการเตรียมคำสั่ง SQL: " . $conn->error;
    } else {
        $stmt->bind_param("sdd", $type, $value, $value);
        if ($stmt->execute()) {
            $success = "บันทึกอัตราบริการสำเร็จ";
        } else {
            error_log("Insert failed: " . $conn->error);
            $error = "เกิดข้อผิดพลาดในการบันทึก: " . $conn->error;
        }
    }
}

$result = $conn->query("SELECT * FROM rates WHERE effective_date <= CURDATE() ORDER BY rate_type");
if (!$result) {
    error_log("Query failed: " . $conn->error);
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>จัดการอัตราบริการ</title>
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
        <h1>จัดการอัตราบริการ</h1>
        <?php if ($success) echo "<div class='alert alert-success'>$success</div>"; ?>
        <?php if (isset($error)) echo "<div class='alert alert-danger'>$error</div>"; ?>
        <form method="POST" class="mb-4">
            <input type="hidden" name="action" value="update_rate">
            <div class="mb-3">
                <label class="form-label">ประเภท</label>
                <select name="rate_type" class="form-control" required>
                    <option value="water">ค่าน้ำ</option>
                    <option value="electricity">ค่าไฟ</option>
                </select>
            </div>
            <div class="mb-3 input-group">
                <span class="input-group-text"><i class="bi bi-currency-dollar"></i></span>
                <input type="number" step="0.01" name="rate_value" class="form-control" placeholder="อัตราค่า (บาท/ยูนิต)" required>
            </div>
            <button type="submit" class="btn btn-primary">บันทึกอัตราบริการ</button>
        </form>
        <?php if (!$result) { echo "<div class='alert alert-danger'>เกิดข้อผิดพลาดในการดึงข้อมูล</div>"; } ?>
        <?php if ($result && $result->num_rows == 0) { echo "<div class='alert alert-info'>ไม่มีข้อมูลอัตราบริการ</div>"; } ?>
        <table class="table">
            <thead>
                <tr><th>ประเภท</th><th>อัตราค่า (บาท/ยูนิต)</th><th>วันที่มีผล</th></tr>
            </thead>
            <tbody>
                <?php while ($row = $result->fetch_assoc()) { ?>
                    <tr>
                        <td><?php echo $row['rate_type'] == 'water' ? 'ค่าน้ำ' : 'ค่าไฟ'; ?></td>
                        <td><?php echo number_format($row['rate_value'], 2); ?></td>
                        <td><?php echo $row['effective_date']; ?></td>
                    </tr>
                <?php } ?>
            </tbody>
        </table>
        <a href="dashboard.php" class="btn">กลับ</a>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>