<?php
include 'config.php';
if (!isset($_SESSION['officer_id'])) {
    error_log("Unauthorized access to dashboard.php by officer_id: " . ($_SESSION['officer_id'] ?? 'null'));
    header("Location: index.php");
    exit();
}
$role = $_SESSION['role'];
$success = $error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_ticket'])) {
    $ticket_id = $_POST['ticket_id'];
    $response = $_POST['response'];
    $status = $_POST['status'];
    $stmt = $conn->prepare("UPDATE tickets SET response = ?, status = ?, updated_at = CURRENT_TIMESTAMP WHERE ticket_id = ?");
    $stmt->bind_param("ssi", $response, $status, $ticket_id);
    if ($stmt->execute()) {
        $success = "อัปเดตคำร้องเรียนสำเร็จ";
    } else {
        $error = "เกิดข้อผิดพลาดในการอัปเดตคำร้องเรียน: " . $conn->error;
        error_log("Ticket update failed: " . $conn->error);
    }
}

// ดึงข้อมูลสรุป (เฉพาะ admin)
$pending_bills = $open_tickets = $empty_rooms = $pending_payments = null;
if ($role == 'admin') {
    $pending_bills = $conn->query("SELECT COUNT(*) as count, SUM(total_amount) as total FROM bills WHERE status = 'pending'")->fetch_assoc();
    $open_tickets = $conn->query("SELECT COUNT(*) as count FROM tickets WHERE status = 'open'")->fetch_assoc();
    $empty_rooms = $conn->query("SELECT COUNT(*) as count FROM rooms WHERE tenant_name IS NULL OR tenant_name = ''")->fetch_assoc();
    $pending_payments = $conn->query("SELECT COUNT(*) as count FROM payments WHERE confirmed = 'no'")->fetch_assoc();
    if (!$pending_payments) {
        error_log("Failed to fetch pending payments: " . $conn->error);
    }
}

// ดึงการแจ้งเตือนสำหรับแอดมิน
$notifications = null;
if ($role == 'admin') {
    $check_table = $conn->query("SHOW TABLES LIKE 'notifications'");
    if ($check_table->num_rows > 0) {
        $stmt = $conn->prepare("SELECT * FROM notifications WHERE user_id = ? AND user_type = 'officer' AND is_read = 0 ORDER BY created_at DESC LIMIT 5");
        $stmt->bind_param("s", $_SESSION['officer_id']);
        $stmt->execute();
        $notifications = $stmt->get_result();
        if (!$notifications) {
            error_log("Failed to fetch notifications: " . $conn->error);
        }
    } else {
        error_log("Table 'notifications' does not exist");
    }
}
$result = $conn->query("SELECT t.*, r.room_number FROM tickets t JOIN rooms r ON t.room_number = r.room_number ORDER BY t.created_at DESC");
if (!$result) {
    error_log("Failed to fetch tickets: " . $conn->error);
}

// จัดการการทำเครื่องหมายว่าอ่าน
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['mark_read'])) {
    $notification_id = $_POST['notification_id'];
    $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE notification_id = ?");
    $stmt->bind_param("i", $notification_id);
    if ($stmt->execute()) {
        error_log("Notification marked as read: notification_id=$notification_id");
        header("Location: " . $_SERVER['PHP_SELF']);
        exit();
    } else {
        $error = "เกิดข้อผิดพลาดในการทำเครื่องหมายว่าอ่าน: " . $conn->error;
        error_log("Failed to mark notification as read: " . $conn->error);
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>แดชบอร์ด</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link href="styles.css" rel="stylesheet">
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="custom.js"></script>
    <style>
        body {
            background: linear-gradient(135deg, #007bff, #00c6ff);
            min-height: 100vh;
            overflow-x: hidden;
            position: relative;
            margin: 0;
            font-family: 'Prompt', sans-serif;
        }
        .card-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        .dashboard-card {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 10px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2);
            transition: transform 0.2s, box-shadow 0.2s;
            text-align: center;
            padding: 1.5rem;
            animation: slideIn 0.8s ease-out;
        }
        .dashboard-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 16px rgba(0, 0, 0, 0.3);
        }
        .dashboard-card i {
            font-size: 2.5rem;
            color: #007bff;
            margin-bottom: 0.5rem;
        }
        .dashboard-card h3 {
            color: #1a3c6d;
            font-size: 1.25rem;
            margin-bottom: 0.5rem;
        }
        .dashboard-card p {
            color: #333;
            font-size: 0.9rem;
            margin-bottom: 0;
        }
        .dashboard-card a, .dashboard-card button {
            text-decoration: none;
            color: #fff;
            background: linear-gradient(90deg, #007bff, #00c6ff);
            padding: 8px 16px;
            border-radius: 8px;
            display: inline-block;
            margin-top: 1rem;
            font-weight: 500;
            border: none;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .dashboard-card a:hover, .dashboard-card button:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2);
        }
        .summary-card {
            background: linear-gradient(135deg, #007bff, #00c6ff);
            color: white;
        }
        .summary-card h3, .summary-card p {
            color: white;
        }
        .notification-card {
            background: rgba(255, 255, 255, 0.95);
            border-left: 5px solid #007bff;
            padding: 1rem;
            margin-bottom: 1rem;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }
        .notification-card p {
            margin: 0;
            font-size: 0.9rem;
        }
        @media (max-width: 576px) {
            .card-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="bg-animation"></div>
    <div class="modern-card">
    <div class="container">
        <?php if ($success) echo "<div class='alert alert-success'>$success</div>"; ?>
        <?php if ($error) echo "<div class='alert alert-danger'>$error</div>"; ?>
        <h1> <?php echo $role == 'admin' ? 'Admin' : ($role == 'finance' ? 'ฝ่ายการเงิน' : 'เจ้าหน้าที่จดมิเตอร์'); ?></h1>
        
        <!-- การแจ้งเตือน (เฉพาะ admin) -->
        <?php if ($role == 'admin' && $notifications && $notifications->num_rows > 0) { ?>
            <h2>การแจ้งเตือน</h2>
            <div class="notification-card">
                <?php while ($notif = $notifications->fetch_assoc()) { ?>
                    <p>
                        <i class="bi bi-bell"></i> <?php echo htmlspecialchars($notif['message']); ?> <small>(<?php echo $notif['created_at']; ?>)</small>
                        <?php if ($notif['type'] == 'payment') { ?>
                            <a href="verify_payments.php" class="btn btn-sm btn-primary">ตรวจสอบ</a>
                        <?php } ?>
                        <form method="POST" style="display:inline;">
                            <input type="hidden" name="notification_id" value="<?php echo $notif['notification_id']; ?>">
                            <button type="submit" name="mark_read" class="btn btn-sm btn-link">ทำเครื่องหมายว่าอ่าน</button>
                        </form>
                    </p>
                <?php } ?>
            </div>
        <?php } ?>

        <!-- ภาพรวมระบบ (เฉพาะ admin) -->
        <?php if ($role == 'admin') { ?>
            <h2>ภาพรวมระบบ</h2>
            <div class="card-grid">
                <div class="dashboard-card summary-card">
                    <i class="bi bi-receipt"></i>
                    <h3>บิลค้างชำระ</h3>
                    <p><?php echo $pending_bills['count']; ?> บิล, รวม <?php echo number_format($pending_bills['total'], 2); ?> บาท</p>
                </div>
            </div>

            <!-- ปุ่มจัดการ QR Code -->
            <h2>การจัดการ</h2>
            <div class="card-grid">
                <div class="dashboard-card">
                    <i class="bi bi-qr-code"></i>
                    <h3><a href="admin_qr_manager.php">จัดการ QR Code</a></h3>
                    <p>อัปเดตหรือจัดการ QR Code สำหรับการชำระเงิน</p>
                </div>
                <div class="dashboard-card">
                    <i class="bi bi-house"></i>
                    <h3><a href="manage_rooms.php">จัดการห้องพัก</a></h3>
                    <p>เพิ่ม แก้ไข หรือดูข้อมูลห้องพัก</p>
                </div>
                <div class="dashboard-card">
                    <i class="bi bi-person-gear"></i>
                    <h3><a href="manage_officers.php">จัดการเจ้าหน้าที่</a></h3>
                    <p>จัดการข้อมูลเจ้าหน้าที่และบทบาท</p>
                </div>
                <div class="dashboard-card">
                    <i class="bi bi-person-lines-fill"></i>
                    <h3><a href="manage_tenants.php">จัดการผู้เช่า</a></h3>
                    <p>เพิ่ม แก้ไข หรือลบข้อมูลผู้เช่า</p>
                </div>
                <div class="dashboard-card">
                    <i class="bi bi-receipt"></i>
                    <h3><a href="admin_bills.php">ตรวจสอบบิล</a></h3>
                    <p>ดูข้อมูลบิลค่าน้ำและค่าไฟ</p>
                </div>
                <div class="dashboard-card">
                    <i class="bi bi-check-circle"></i>
                    <h3><a href="verify_payments.php">ตรวจสอบการชำระเงิน <?php if ($pending_payments['count'] > 0) echo "<span class='badge bg-danger'>{$pending_payments['count']}</span>"; ?></a></h3>
                    <p>ตรวจสอบและยืนยันการชำระเงิน</p>
                </div>
                <div class="dashboard-card">
                    <i class="bi bi-currency-exchange"></i>
                    <h3><a href="manage_rates.php">จัดการอัตราบริการ</a></h3>
                    <p>ปรับแต่งอัตราค่าน้ำและค่าไฟ</p>
                </div>
                <div class="dashboard-card">
                    <i class="bi bi-chat"></i>
                    <h3><button data-bs-toggle="modal" data-bs-target="#ticketsModal">ดูคำร้องเรียน <?php if ($open_tickets['count'] > 0) echo "<span class='badge bg-danger'>{$open_tickets['count']}</span>"; ?></button></h3>
                    <p>ตรวจสอบและตอบกลับคำร้องเรียน</p>
                </div>
            </div>
        <?php } elseif ($role == 'finance') { ?>
            <div class="card-grid">
                <div class="dashboard-card">
                    <i class="bi bi-receipt"></i>
                    <h3><a href="admin_bills.php">ตรวจสอบบิล</a></h3>
                    <p>ดูข้อมูลบิลค่าน้ำและค่าไฟ</p>
                </div>
                <div class="dashboard-card">
                    <i class="bi bi-file-earmark-bar-graph"></i>
                    <h3><a href="financial_report.php">รายงานการเงิน</a></h3>
                    <p>ดูสรุปรายงานการเงิน</p>
                </div>
            </div>
        <?php } else { ?>
            <div class="card-grid">
                <div class="dashboard-card">
                    <i class="bi bi-speedometer"></i>
                    <h3><a href="record_meter.php">บันทึกมิเตอร์</a></h3>
                    <p>บันทึกข้อมูลมิเตอร์น้ำและไฟ</p>
                </div>
            </div>
        <?php } ?>
        <div class="dashboard-card" style="margin: 0 auto; max-width: 250px;">
            <i class="bi bi-box-arrow-right"></i>
            <h3><a href="logout.php">ออกจากระบบ</a></h3>
            <p>ออกจากระบบการใช้งาน</p>
        </div>

        <!-- Modal สำหรับจัดการคำร้องเรียน -->
        <div class="modal fade" id="ticketsModal" tabindex="-1" aria-labelledby="ticketsModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="ticketsModalLabel">จัดการคำร้องเรียน</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <?php if ($result && $result->num_rows > 0) { ?>
                            <?php while ($row = $result->fetch_assoc()) { ?>
                                <div class="card mb-3">
                                    <div class="card-header">Ticket #<?php echo $row['ticket_id']; ?> - <?php echo htmlspecialchars($row['subject']); ?> (<?php echo $row['status']; ?>)</div>
                                    <div class="card-body">
                                        <p><strong>ห้อง:</strong> <?php echo htmlspecialchars($row['room_number']); ?></p>
                                        <p><strong>รายละเอียด:</strong> <?php echo htmlspecialchars($row['description']); ?></p>
                                        <?php if (!empty($row['attachment'])): ?>
                                        <p><strong>ไฟล์แนบ:</strong>
                                        <a href="uploads/tickets/<?php echo htmlspecialchars($row['attachment']); ?>" target="_blank" class="btn btn-sm btn-info">
                                        <i class="bi bi-file-earmark-image"></i> ดูไฟล์แนบ
                                    </a>
                                </p>
                             <?php endif; ?>
                                        <p><strong>วันที่:</strong> <?php echo $row['created_at']; ?></p>
                                        <form method="POST" class="mt-3">
                                            <input type="hidden" name="ticket_id" value="<?php echo $row['ticket_id']; ?>">
                                            <div class="mb-3">
                                                <label class="form-label">คำตอบ</label>
                                                <textarea class="form-control" name="response" rows="2"><?php echo htmlspecialchars($row['response'] ?? ''); ?></textarea>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">สถานะ</label>
                                                <select class="form-control" name="status">
                                                    <option value="open" <?php echo $row['status'] == 'open' ? 'selected' : ''; ?>>เปิด</option>
                                                    <option value="in_progress" <?php echo $row['status'] == 'in_progress' ? 'selected' : ''; ?>>ดำเนินการ</option>
                                                    <option value="closed" <?php echo $row['status'] == 'closed' ? 'selected' : ''; ?>>ปิด</option>
                                                </select>
                                            </div>
                                            <button type="submit" name="update_ticket" class="btn btn-primary">บันทึก</button>
                                        </form>
                                    </div>
                                </div>
                            <?php } ?>
                        <?php } else { ?>
                            <p class="text-center">ไม่มีคำร้องเรียน</p>
                        <?php } ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // อัปเดตการแจ้งเตือนแบบเรียลไทม์
        function updateNotifications() {
            fetch('get_notifications.php?user_id=<?php echo $_SESSION['officer_id']; ?>&user_type=officer')
                .then(response => response.json())
                .then(data => {
                    const notificationCard = document.querySelector('.notification-card');
                    if (notificationCard) {
                        notificationCard.innerHTML = '';
                        if (data.length > 0) {
                            data.forEach(notif => {
                                let button = '';
                                if (notif.type === 'payment') {
                                    button = '<a href="verify_payments.php" class="btn btn-sm btn-primary">ตรวจสอบ</a>';
                                }
                                notificationCard.innerHTML += `<p><i class="bi bi-bell"></i> ${notif.message} <small>(${notif.created_at})</small> ${button}
                                    <form method="POST" style="display:inline;">
                                        <input type="hidden" name="notification_id" value="${notif.notification_id}">
                                        <button type="submit" name="mark_read" class="btn btn-sm btn-link">ทำเครื่องหมายว่าอ่าน</button>
                                    </form></p>`;
                            });
                        } else {
                            notificationCard.innerHTML = '<p class="text-center">ไม่มีแจ้งเตือนใหม่</p>';
                        }
                    }
                })
                .catch(error => console.error('Fetch error:', error));
        }
        setInterval(updateNotifications, 30000);
        updateNotifications();
    </script>
</body>
</html>