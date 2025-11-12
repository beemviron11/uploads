<?php
include 'config.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') header("Location: index.php");
$success = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $officer_id = $_POST['officer_id'];
    $first_name = $_POST['first_name'];
    $last_name = $_POST['last_name'];
    $password = $_POST['password'];
    $role = $_POST['role'];
    $stmt = $conn->prepare("INSERT INTO officers (officer_id, first_name, last_name, password, role) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE first_name = ?, last_name = ?, password = ?, role = ?");
    $stmt->bind_param("sssssssss", $officer_id, $first_name, $last_name, $password, $role, $first_name, $last_name, $password, $role);
    if ($stmt->execute()) $success = "บันทึกเจ้าหน้าที่สำเร็จ";
}

// ตรวจสอบการลบเจ้าหน้าที่
if ($_SERVER['REQUEST_METHOD'] == 'GET' && isset($_GET['delete_id'])) {
    $delete_id = $_GET['delete_id'];
    $stmt = $conn->prepare("SELECT officer_id, first_name, last_name FROM officers WHERE officer_id = ?");
    $stmt->bind_param("s", $delete_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        if ($_SESSION['officer_id'] != $delete_id) {
            $stmt_delete = $conn->prepare("DELETE FROM officers WHERE officer_id = ?");
            $stmt_delete->bind_param("s", $delete_id);
            if ($stmt_delete->execute()) {
                $success = "ลบเจ้าหน้าที่ '" . htmlspecialchars($row['first_name'] . ' ' . $row['last_name']) . "' สำเร็จ!";
                error_log("Deleted officer: officer_id = $delete_id, name = " . $row['first_name'] . ' ' . $row['last_name']);
            } else {
                $error = "เกิดข้อผิดพลาดในการลบ: " . $conn->error;
            }
        } else {
            $error = "ไม่สามารถลบตัวเองได้";
        }
    } else {
        $error = "ไม่พบเจ้าหน้าที่ที่ต้องการลบ";
    }
}

$result = $conn->query("SELECT * FROM officers");
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>จัดการเจ้าหน้าที่</title>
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
        <h1>จัดการเจ้าหน้าที่</h1>
        <?php if ($success) echo "<div class='alert alert-success'>$success</div>"; ?>
        <?php if (isset($error)) echo "<div class='alert alert-danger'>$error</div>"; ?>
        <form method="POST">
            <div class="mb-3 input-group">
                <span class="input-group-text"><i class="bi bi-person"></i></span>
                <input type="text" name="officer_id" class="form-control" placeholder="รหัสเจ้าหน้าที่" required>
            </div>
            <div class="mb-3 input-group">
                <span class="input-group-text"><i class="bi bi-person"></i></span>
                <input type="text" name="first_name" class="form-control" placeholder="ชื่อ" required>
            </div>
            <div class="mb-3 input-group">
                <span class="input-group-text"><i class="bi bi-person"></i></span>
                <input type="text" name="last_name" class="form-control" placeholder="นามสกุล" required>
            </div>
            <div class="mb-3 input-group">
                <span class="input-group-text"><i class="bi bi-lock"></i></span>
                <input type="text" name="password" class="form-control" placeholder="รหัสผ่าน" required>
            </div>
            <div class="mb-3">
                <label class="form-label">บทบาท</label>
                <select name="role" class="form-control">
                    <option value="admin">Admin</option>
                    <option value="meter_officer">Meter Officer</option>
                    <option value="finance">Finance</option>
                </select>
            </div>
            <button type="submit" class="btn">บันทึก</button>
        </form>
        <h2>รายการเจ้าหน้าที่</h2>
        <table class="table">
            <thead>
                <tr><th>ID</th><th>ชื่อ</th><th>นามสกุล</th><th>บทบาท</th><th>การจัดการ</th></tr>
            </thead>
            <tbody>
                <?php while ($row = $result->fetch_assoc()) { ?>
                    <tr>
                        <td><?php echo htmlspecialchars($row['officer_id']); ?></td>
                        <td><?php echo htmlspecialchars($row['first_name']); ?></td>
                        <td><?php echo htmlspecialchars($row['last_name']); ?></td>
                        <td><?php echo htmlspecialchars($row['role']); ?></td>
                        <td>
                            <a href="?delete_id=<?php echo htmlspecialchars($row['officer_id']); ?>" class="btn btn-danger btn-sm" onclick="return confirm('ยืนยันการลบเจ้าหน้าที่ <?php echo htmlspecialchars($row['first_name'] . ' ' . $row['last_name']); ?>?');">ลบ</a>
                        </td>
                    </tr>
                <?php } ?>
            </tbody>
        </table>
        <a href="dashboard.php" class="btn">กลับ</a>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>