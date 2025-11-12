<?php
include 'config.php';
if (!isset($_SESSION['officer_id']) || $_SESSION['role'] != 'admin') {
    error_log("Unauthorized access to admin_qr_manager.php by officer_id: " . ($_SESSION['officer_id'] ?? 'null'));
    header("Location: index.php");
    exit();
}

$success = $error = '';

// ตรวจสอบการลบ
if ($_SERVER['REQUEST_METHOD'] == 'GET' && isset($_GET['delete_id'])) {
    $delete_id = $_GET['delete_id'];
    $stmt = $conn->prepare("SELECT image_path FROM qr_codes WHERE id = ?");
    $stmt->bind_param("i", $delete_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $image_path = $row['image_path'];
        $stmt_delete = $conn->prepare("DELETE FROM qr_codes WHERE id = ?");
        $stmt_delete->bind_param("i", $delete_id);
        if ($stmt_delete->execute()) {
            if (file_exists($image_path)) {
                unlink($image_path);
                error_log("Deleted file: $image_path");
            }
            $success = "ลบ QR Code สำเร็จ!";
        } else {
            $error = "เกิดข้อผิดพลาดในการลบ: " . $conn->error;
        }
    } else {
        $error = "ไม่พบ QR Code ที่ต้องการลบ";
    }
}

// ตรวจสอบการอัปโหลด
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = $_POST['name'] ?: 'QR ชำระเงินหลัก'; // ตั้งค่าเริ่มต้นเป็น 'QR ชำระเงินหลัก'
    $description = $_POST['description'];
    $upload_dir = 'images/';
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0777, true);
        error_log("Created directory: $upload_dir");
    }

    if (isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
        $allowed_types = ['png', 'jpg', 'jpeg'];
        $file_ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
        if (in_array($file_ext, $allowed_types) && $_FILES['image']['size'] <= 5000000) {  // จำกัด 5MB
            $filename = time() . '_' . basename($_FILES['image']['name']);
            $target_file = $upload_dir . $filename;
            error_log("Debug: Attempting to move file to $target_file");
            if (move_uploaded_file($_FILES['image']['tmp_name'], $target_file)) {
                error_log("Debug: File moved successfully to $target_file");
                // ลบ QR เดิมที่มีชื่อ 'QR ชำระเงินหลัก' ก่อนบันทึกอันใหม่
                $stmt_delete_old = $conn->prepare("DELETE FROM qr_codes WHERE name = ? AND id != (SELECT id FROM qr_codes WHERE name = ? ORDER BY updated_at DESC LIMIT 1)");
                $stmt_delete_old->bind_param("ss", $name, $name);
                $stmt_delete_old->execute();
                
                $stmt = $conn->prepare("INSERT INTO qr_codes (name, image_path, description) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE image_path = ?, description = ?, updated_at = CURRENT_TIMESTAMP");
                $stmt->bind_param("sssss", $name, $target_file, $description, $target_file, $description);
                if ($stmt->execute()) {
                    $success = "อัปโหลดและบันทึก QR Code สำเร็จ!";
                    error_log("Debug: QR Code saved with path $target_file");
                } else {
                    $error = "เกิดข้อผิดพลาดในการบันทึก: " . $conn->error;
                    if (file_exists($target_file)) {
                        unlink($target_file);
                        error_log("Removed file due to DB error: $target_file");
                    }
                }
            } else {
                $error = "ไม่สามารถอัปโหลดไฟล์ได้ ตรวจสอบสิทธิ์การเข้าถึงโฟลเดอร์ $upload_dir";
                error_log("move_uploaded_file failed for $target_file: " . error_get_last()['message']);
            }
        } else {
            $error = "ไฟล์ต้องเป็น PNG/JPG และขนาดไม่เกิน 5MB";
        }
    } else {
        $error = "กรุณาเลือกไฟล์รูปภาพ";
    }
}

// ดึงข้อมูล QR Code
$result = $conn->query("SELECT * FROM qr_codes ORDER BY updated_at DESC");
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>จัดการ QR Code</title>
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
        .qr-preview {
            max-width: 200px;
            height: auto;
            margin: 10px 0;
        }
    </style>
</head>
<body>
    <div class="container mt-5">
        <h1>จัดการ QR Code</h1>
        <?php if ($success) echo "<div class='alert alert-success'>$success</div>"; ?>
        <?php if ($error) echo "<div class='alert alert-danger'>$error</div>"; ?>
        
        <!-- ฟอร์มอัปโหลด -->
        <form method="POST" enctype="multipart/form-data">
            <div class="mb-3">
                <label class="form-label">ชื่อ QR Code</label>
                <input type="text" class="form-control" name="name" value="QR ชำระเงินหลัก" required>
            </div>
            <div class="mb-3">
                <label class="form-label">คำอธิบาย</label>
                <textarea class="form-control" name="description"></textarea>
            </div>
            <div class="mb-3">
                <label class="form-label">ไฟล์รูปภาพ (PNG/JPG)</label>
                <input type="file" class="form-control" name="image" accept="image/png,image/jpeg" required>
            </div>
            <button type="submit" class="btn btn-primary">อัปโหลดและบันทึก</button>
            <a href="dashboard.php" class="btn btn-secondary ms-2">กลับ</a>
        </form>

        <!-- รายการ QR Code -->
        <?php if ($result && $result->num_rows > 0) { ?>
            <h2 class="mt-5">รายการ QR Code</h2>
            <table class="table">
                <thead>
                    <tr><th>ชื่อ</th><th>เส้นทาง</th><th>คำอธิบาย</th><th>วันที่อัปเดต</th><th>ตัวอย่าง</th><th>การจัดการ</th></tr>
                </thead>
                <tbody>
                    <?php while ($row = $result->fetch_assoc()) { ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row['name']); ?></td>
                            <td><?php echo htmlspecialchars($row['image_path']); ?></td>
                            <td><?php echo htmlspecialchars($row['description']); ?></td>
                            <td><?php echo $row['updated_at']; ?></td>
                            <td>
                                <img src="<?php echo htmlspecialchars($row['image_path']); ?>" alt="QR Preview" class="qr-preview">
                            </td>
                            <td>
                                <a href="?delete_id=<?php echo $row['id']; ?>" class="btn btn-danger btn-sm" onclick="return confirm('ยืนยันการลบ QR Code นี้?');">ลบ</a>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        <?php } else { ?>
            <p class="mt-4">ยังไม่มี QR Code</p>
        <?php } ?>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>