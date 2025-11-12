<?php
include 'config.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') {
    error_log("Unauthorized access to manage_tenants.php by role: " . ($_SESSION['role'] ?? 'null'));
    header("Location: index.php");
    exit();
}

$success = $error = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'];
    $tenant_id = $_POST['tenant_id'] ?? '';
    $username = $_POST['username'] ?? '';
    $password = !empty($_POST['password']) ? password_hash($_POST['password'], PASSWORD_DEFAULT) : null;
    $room_number = $_POST['room_number'] ?? '';
    $tenant_name = $_POST['tenant_name'] ?? '';
    $status = $_POST['status'] ?? 'active';

    if ($action == 'add' || $action == 'edit') {
        // ตรวจสอบว่า username ซ้ำหรือไม่
        $stmt = $conn->prepare("SELECT tenant_id FROM tenants WHERE username = ? AND tenant_id != ?");
        $stmt->bind_param("ss", $username, $tenant_id);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            $error = "ชื่อผู้ใช้ $username ถูกใช้งานแล้ว";
        } else {
            // ตรวจสอบว่า room_number มีอยู่ในตาราง rooms
            $stmt = $conn->prepare("SELECT room_number FROM rooms WHERE room_number = ?");
            $stmt->bind_param("s", $room_number);
            $stmt->execute();
            if ($stmt->get_result()->num_rows == 0) {
                $error = "หมายเลขห้อง $room_number ไม่มีอยู่ในระบบ";
            } else {
                if ($action == 'add') {
                    $stmt = $conn->prepare("INSERT INTO tenants (tenant_id, username, password, room_number, tenant_name, status) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("ssssss", $tenant_id, $username, $password, $room_number, $tenant_name, $status);
                } else {
                    $sql = "UPDATE tenants SET username = ?, room_number = ?, tenant_name = ?, status = ?";
                    if ($password) $sql .= ", password = ?";
                    $sql .= " WHERE tenant_id = ?";
                    $stmt = $conn->prepare($sql);
                    if ($password) {
                        $stmt->bind_param("ssssss", $username, $room_number, $tenant_name, $status, $password, $tenant_id);
                    } else {
                        $stmt->bind_param("sssss", $username, $room_number, $tenant_name, $status, $tenant_id);
                    }
                }
                if ($stmt->execute()) {
                    $success = $action == 'add' ? "เพิ่มผู้เช่าสำเร็จ" : "แก้ไขผู้เช่าสำเร็จ";
                } else {
                    $error = "เกิดข้อผิดพลาด: " . $conn->error;
                }
            }
        }
    } elseif ($action == 'delete') {
        $stmt = $conn->prepare("DELETE FROM tenants WHERE tenant_id = ?");
        $stmt->bind_param("s", $tenant_id);
        if ($stmt->execute()) {
            $success = "ลบผู้เช่าสำเร็จ";
        } else {
            $error = "เกิดข้อผิดพลาด: " . $conn->error;
        }
    }
}

$result = $conn->query("SELECT * FROM tenants");
$rooms = $conn->query("SELECT room_number FROM rooms");
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>จัดการผู้เช่า</title>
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
        <h1>จัดการผู้เช่า</h1>
        <?php if ($success) echo "<div class='alert alert-success'>$success</div>"; ?>
        <?php if ($error) echo "<div class='alert alert-danger'>$error</div>"; ?>
        <form method="POST" class="mb-4">
            <input type="hidden" name="action" value="add">
            <input type="hidden" name="tenant_id" value="<?php echo bin2hex(random_bytes(4)); ?>">
            <div class="mb-3 input-group">
                <span class="input-group-text"><i class="bi bi-person"></i></span>
                <input type="text" name="username" class="form-control" placeholder="ชื่อผู้ใช้" required>
            </div>
            <div class="mb-3 input-group">
                <span class="input-group-text"><i class="bi bi-lock"></i></span>
                <input type="password" name="password" class="form-control" placeholder="รหัสผ่าน" required>
            </div>
            <div class="mb-3 input-group">
                <span class="input-group-text"><i class="bi bi-house"></i></span>
                <select name="room_number" class="form-control" required>
                    <?php while ($row = $rooms->fetch_assoc()) echo "<option value='{$row['room_number']}'>{$row['room_number']}</option>"; ?>
                </select>
            </div>
            <div class="mb-3 input-group">
                <span class="input-group-text"><i class="bi bi-person"></i></span>
                <input type="text" name="tenant_name" class="form-control" placeholder="ชื่อผู้เช่า" required>
            </div>
            <div class="mb-3 input-group">
                <span class="input-group-text"><i class="bi bi-toggle-on"></i></span>
                <select name="status" class="form-control">
                    <option value="active">ใช้งาน</option>
                    <option value="inactive">ไม่ใช้งาน</option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary">บันทึก</button>
        </form>
        <h2>รายการผู้เช่า</h2>
        <table class="table">
            <thead>
                <tr><th>ID</th><th>ชื่อผู้ใช้</th><th>ห้อง</th><th>ชื่อ</th><th>สถานะ</th><th>การดำเนินการ</th></tr>
            </thead>
            <tbody>
                <?php while ($row = $result->fetch_assoc()) { ?>
                    <tr>
                        <td><?php echo $row['tenant_id']; ?></td>
                        <td><?php echo $row['username']; ?></td>
                        <td><?php echo $row['room_number']; ?></td>
                        <td><?php echo $row['tenant_name']; ?></td>
                        <td><?php echo $row['status'] == 'active' ? 'ใช้งาน' : 'ไม่ใช้งาน'; ?></td>
                        <td>
                            <button class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#editModal<?php echo $row['tenant_id']; ?>">แก้ไข</button>
                            <form method="POST" style="display:inline;" onsubmit="return confirm('ยืนยันการลบ?');">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="tenant_id" value="<?php echo $row['tenant_id']; ?>">
                                <button type="submit" class="btn btn-sm btn-danger">ลบ</button>
                            </form>
                        </td>
                    </tr>
                    <!-- Modal สำหรับแก้ไข -->
                    <div class="modal fade" id="editModal<?php echo $row['tenant_id']; ?>" tabindex="-1">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title">แก้ไขผู้เช่า</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body">
                                    <form method="POST">
                                        <input type="hidden" name="action" value="edit">
                                        <input type="hidden" name="tenant_id" value="<?php echo $row['tenant_id']; ?>">
                                        <div class="mb-3 input-group">
                                            <span class="input-group-text"><i class="bi bi-person"></i></span>
                                            <input type="text" name="username" class="form-control" value="<?php echo $row['username']; ?>" required>
                                        </div>
                                        <div class="mb-3 input-group">
                                            <span class="input-group-text"><i class="bi bi-lock"></i></span>
                                            <input type="password" name="password" class="form-control" placeholder="รหัสผ่านใหม่ (เว้นว่างหากไม่เปลี่ยน)">
                                        </div>
                                        <div class="mb-3 input-group">
                                            <span class="input-group-text"><i class="bi bi-house"></i></span>
                                            <select name="room_number" class="form-control" required>
                                                <?php
                                                $rooms->data_seek(0);
                                                while ($r = $rooms->fetch_assoc()) {
                                                    echo "<option value='{$r['room_number']}' " . ($row['room_number'] == $r['room_number'] ? 'selected' : '') . ">{$r['room_number']}</option>";
                                                }
                                                ?>
                                            </select>
                                        </div>
                                        <div class="mb-3 input-group">
                                            <span class="input-group-text"><i class="bi bi-person"></i></span>
                                            <input type="text" name="tenant_name" class="form-control" value="<?php echo $row['tenant_name']; ?>" required>
                                        </div>
                                        <div class="mb-3 input-group">
                                            <span class="input-group-text"><i class="bi bi-toggle-on"></i></span>
                                            <select name="status" class="form-control">
                                                <option value="active" <?php echo $row['status'] == 'active' ? 'selected' : ''; ?>>ใช้งาน</option>
                                                <option value="inactive" <?php echo $row['status'] == 'inactive' ? 'selected' : ''; ?>>ไม่ใช้งาน</option>
                                            </select>
                                        </div>
                                        <button type="submit" class="btn btn-primary">บันทึก</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php } ?>
            </tbody>
        </table>
        <a href="dashboard.php" class="btn">กลับ</a>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>