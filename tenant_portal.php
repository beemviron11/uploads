<?php
include 'config.php';
if (!isset($_SESSION['tenant_id']) || !isset($_SESSION['room_number']) || !isset($_SESSION['role'])) {
    error_log("Session error: tenant_id, room_number, or role missing");
    header("Location: index.php");
    exit();
}
$room_number = $_SESSION['room_number'];
$tenant_name = $_SESSION['tenant_name'];
$role = $_SESSION['role'];
$success = $error = '';

// Debug: ตรวจสอบ session
error_log("Session data: " . print_r($_SESSION, true));

// ตรวจสอบข้อมูลในฐานข้อมูล
$stmt = $conn->prepare("SELECT * FROM tenants WHERE tenant_id = ?");
$stmt->bind_param("s", $_SESSION['tenant_id']);
$stmt->execute();
$tenant_result = $stmt->get_result();
if ($tenant_result->num_rows == 0) {
    $error = "ไม่พบข้อมูลผู้เช่าในฐานข้อมูล";
    error_log("No tenant found for tenant_id: " . $_SESSION['tenant_id']);
}

// ดึงข้อมูลบิลค้างชำระ
$stmt = $conn->prepare("SELECT * FROM bills WHERE room_number = ? AND status = 'pending' ORDER BY month DESC");
$stmt->bind_param("s", $room_number);
$stmt->execute();
$bills = $stmt->get_result();
if (!$bills) {
    error_log("Debug: Failed to fetch bills - " . $conn->error);
}

// ดึง QR Code จากฐานข้อมูล
$qr_result = $conn->query("SELECT image_path FROM qr_codes WHERE name = 'QR ชำระเงินหลัก' LIMIT 1");
$qr_path = $qr_result->fetch_assoc()['image_path'] ?? 'images/default_qr.png';

// ดึงประวัติการชำระเงิน
$stmt = $conn->prepare("SELECT p.*, b.month FROM payments p JOIN bills b ON p.bill_id = b.bill_id WHERE b.room_number = ? ORDER BY p.payment_date DESC");
$stmt->bind_param("s", $room_number);
$stmt->execute();
$payments = $stmt->get_result();

// ดึงยูนิตก่อนหน้า 1 เดือน
$current_month = date('Y-m');
$previous_month = date('Y-m', strtotime('-1 month'));
$stmt_prev = $conn->prepare("SELECT water_units as prev_water, electricity_units as prev_electricity FROM bills WHERE room_number = ? AND month = ? AND status = 'pending' LIMIT 1");
$stmt_prev->bind_param("ss", $room_number, $previous_month);
$stmt_prev->execute();
$prev_units = $stmt_prev->get_result()->fetch_assoc() ?: ['prev_water' => 0, 'prev_electricity' => 0];

// ดึงบิลล่าสุด (ยูนิตปัจจุบัน)
$latest_bill = $bills->fetch_assoc();
$current_water_units = $latest_bill['water_units'] ?? 0;
$current_electricity_units = $latest_bill['electricity_units'] ?? 0;
$water_meter_reading = max(0, $current_water_units - $prev_units['prev_water']);
$electricity_meter_reading = max(0, $current_electricity_units - $prev_units['prev_electricity']);
$bills->data_seek(0);

// คำนวณยอดรวมและยูนิตจากบิลทั้งหมด
$total_pending = 0;
$total_water_units = 0;
$total_electricity_units = 0;
$bill_count = $bills->num_rows;
while ($bill = $bills->fetch_assoc()) {
    $total_pending += $bill['total_amount'];
    $total_water_units += $bill['water_units'];
    $total_electricity_units += $bill['electricity_units'];
}
$bills->data_seek(0);

// ดึงยอดรวมของเดือนที่แล้ว
$stmt = $conn->prepare("SELECT SUM(total_amount) as prev_total FROM bills WHERE room_number = ? AND month = ?");
$stmt->bind_param("ss", $room_number, $previous_month);
$stmt->execute();
$prev_result = $stmt->get_result();
$prev_total = $prev_result->fetch_assoc()['prev_total'] ?? 0;

// ดึงคำร้องเรียนของห้องนี้ (เพิ่มใหม่)
$stmt_tickets = $conn->prepare("
    SELECT * FROM tickets 
    WHERE room_number = ? 
    ORDER BY created_at DESC
");
$stmt_tickets->bind_param("s", $room_number);
$stmt_tickets->execute();
$tickets = $stmt_tickets->get_result();

// ส่งคำร้อง (รองรับไฟล์แนบ)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'submit_ticket') {
    $subject = trim($_POST['subject']);
    $description = trim($_POST['description']);
    $attachment_path = null;
    $upload_dir = 'uploads/tickets/';

    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }

    if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] == UPLOAD_ERR_OK) {
        $file = $_FILES['attachment'];
        $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'application/pdf'];
        $max_size = 5 * 1024 * 1024;

        if ($file['size'] > $max_size) {
            $error = "ไฟล์ใหญ่เกิน 5MB";
        } elseif (!in_array($file['type'], $allowed_types)) {
            $error = "ไฟล์ต้องเป็น JPG, PNG หรือ PDF เท่านั้น";
        } else {
            $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
            $filename = time() . "_" . uniqid() . "." . $ext;
            $target = $upload_dir . $filename;

            if (move_uploaded_file($file['tmp_name'], $target)) {
                $attachment_path = $filename;
            } else {
                $error = "ไม่สามารถอัปโหลดไฟล์ได้";
            }
        }
    }

    if (!$error) {
        $stmt_check = $conn->prepare("SELECT COUNT(*) as count FROM tickets WHERE tenant_id = ? AND subject = ? AND description = ? AND status != 'closed'");
        $stmt_check->bind_param("sss", $_SESSION['tenant_id'], $subject, $description);
        $stmt_check->execute();
        $check = $stmt_check->get_result()->fetch_assoc();

        if ($check['count'] > 0) {
            $error = "คำร้องนี้ถูกส่งไปแล้ว กรุณารอการดำเนินการ";
        }
    }

    if (!$error) {
        $stmt = $conn->prepare("INSERT INTO tickets (tenant_id, room_number, subject, description, attachment, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
        $stmt->bind_param("sssss", $_SESSION['tenant_id'], $room_number, $subject, $description, $attachment_path);

        if ($stmt->execute()) {
            $success = "ส่งคำร้องสำเร็จ!";
            header("Location: tenant_portal.php?success=1");
            exit();
        } else {
            $error = "เกิดข้อผิดพลาดในการบันทึก";
            if ($attachment_path && file_exists($upload_dir . $attachment_path)) {
                unlink($upload_dir . $attachment_path);
            }
        }
    }
}

// อัปโหลดสลิป
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'upload_slip' && $role == 'tenant') {
    $bill_id = $_POST['bill_id'];
    $amount = floatval($_POST['amount']);
    $slip = $_FILES['slip'];
    $upload_dir = 'uploads/';
    
    $stmt_check = $conn->prepare("SELECT COUNT(*) as count FROM payments WHERE bill_id = ?");
    $stmt_check->bind_param("i", $bill_id);
    $stmt_check->execute();
    $result_check = $stmt_check->get_result()->fetch_assoc();
    if ($result_check['count'] > 0) {
        $error = "บิลนี้ถูกชำระไปแล้ว ไม่สามารถชำระซ้ำได้";
    } else {
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }

        if ($amount <= 0) {
            $error = "จำนวนเงินต้องมากกว่า 0";
        } elseif ($slip['name'] && in_array(strtolower(pathinfo($slip['name'], PATHINFO_EXTENSION)), ['png', 'jpg', 'jpeg', 'pdf'])) {
            $filename = time() . "_" . basename($slip['name']);
            $target_file = $upload_dir . $filename;
            if (move_uploaded_file($slip['tmp_name'], $target_file)) {
                $payment_date = date("Y-m-d H:i:s");
                $stmt = $conn->prepare("INSERT INTO payments (bill_id, amount, payment_date, slip_path, confirmed) VALUES (?, ?, ?, ?, 'no')");
                $stmt->bind_param("idss", $bill_id, $amount, $payment_date, $filename);
                if ($stmt->execute()) {
                    $success = "ส่งสลิปสำเร็จ";
                } else {
                    $error = "เกิดข้อผิดพลาดในการบันทึก";
                    if (file_exists($target_file)) {
                        unlink($target_file);
                    }
                }
            } else {
                $error = "ไม่สามารถอัปโหลดสลิปได้";
            }
        } else {
            $error = "ไฟล์สลิปต้องเป็น PNG, JPG, JPEG หรือ PDF";
        }
    }
}

if (isset($_GET['success']) && $_GET['success'] == 1) {
    $success = "ส่งคำร้องสำเร็จ";
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>แดชบอร์ดผู้เช่า</title>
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
        .summary-card {
            background: white;
            border-radius: 10px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            padding: 1.5rem;
            margin-bottom: 1rem;
        }
        .qr-modal-img {
            max-width: 100%;
            height: auto;
            margin: 0 auto;
        }
        .accordion-button {
            font-weight: 500;
        }
    </style>
</head>
<body class="bg-gray-100 font-prompt">
    <div class="bg-animation"></div>
    <div class="container mx-auto py-6 px-4 sm:px-6 lg:px-8">
        <div class="bg-white rounded-lg shadow-lg p-6 mb-6">
            <div class="flex justify-between items-center flex-col sm:flex-row">
                <h1 class="text-2xl font-semibold text-gray-800 mb-4 sm:mb-0"> <?php echo htmlspecialchars($tenant_name); ?> (ห้อง <?php echo htmlspecialchars($room_number); ?>)</h1>
                <a href="tenant_logout.php" class="btn btn-danger text-white px-4 py-2 rounded-lg hover:bg-red-600 transition">ออกจากระบบ</a>
            </div>
            <?php if ($error) echo "<div class='alert alert-danger mt-4'>$error</div>"; ?>
            <?php if ($success) echo "<div class='alert alert-success mt-4' id='successAlert'>$success</div>"; ?>
        </div>

        <!-- สรุปบิล -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            <div class="summary-card">
                <h2 class="text-xl font-semibold text-gray-700 mb-4">สรุปบิล</h2>
                <p class="text-gray-600 flex items-center">บิลค้างชำระ: <span class="font-medium ml-2"><?php echo $bills->num_rows; ?></span> ใบ</p>
                <p class="text-gray-600 flex items-center">ยูนิตน้ำปัจจุบัน: <span class="font-medium ml-2" id="current_water_units"><?php echo number_format($current_water_units, 2); ?></span> ยูนิต</p>
                <p class="text-gray-600 flex items-center">ยูนิตน้ำตอนกดมิเตอร์: <span class="font-medium ml-2" id="water_meter_reading"><?php echo number_format($water_meter_reading, 2); ?></span> ยูนิต</p>
                <p class="text-gray-600 flex items-center">ยูนิตไฟปัจจุบัน: <span class="font-medium ml-2" id="current_electricity_units"><?php echo number_format($current_electricity_units, 2); ?></span> ยูนิต</p>
                <p class="text-gray-600 flex items-center">ยูนิตไฟตอนกดมิเตอร์: <span class="font-medium ml-2" id="electricity_meter_reading"><?php echo number_format($electricity_meter_reading, 2); ?></span> ยูนิต</p>
                <p class="text-gray-600 flex items-center">ยูนิตน้ำทั้งหมด: <span class="font-medium ml-2" id="total_water_units"><?php echo number_format($total_water_units, 2); ?></span> ยูนิต</p>
                <p class="text-gray-600 flex items-center">ยูนิตไฟทั้งหมด: <span class="font-medium ml-2" id="total_electricity_units"><?php echo number_format($total_electricity_units, 2); ?></span> ยูนิต</p>
            </div>

            <div class="summary-card">
                <h2 class="text-xl font-semibold text-gray-700 mb-4">ยอดรวม</h2>
                <p class="text-gray-600 flex items-center">ยอดรวมทั้งหมด: <span class="font-medium ml-2" id="total_pending"><?php echo number_format($total_pending + $prev_total, 2); ?></span> บาท</p>
                <p class="text-gray-600 flex items-center">ยอดรวมของ<?php echo date('F Y', strtotime($previous_month)); ?> เฉพาะ: <span class="font-medium ml-2"><?php echo number_format($prev_total, 2); ?></span> บาท</p>
            </div>
        </div>

        <!-- บิลค้างชำระ -->
        <div class="bg-white rounded-lg shadow-lg p-6 mt-6">
            <h2 class="text-xl font-semibold text-gray-700 mb-4">บิลค้างชำระ</h2>
            <?php if ($bills->num_rows == 0) { ?>
                <div class="alert alert-info">ไม่มีบิลค้างชำระ</div>
            <?php } else { ?>
                <div class="table-responsive">
                    <table class="table table-custom">
                        <thead>
                            <tr>
                                <th>เดือน</th>
                                <th>ยูนิตน้ำ</th>
                                <th>ยูนิตไฟ</th>
                                <th>ค่าน้ำ (บาท)</th>
                                <th>ค่าไฟ (บาท)</th>
                                <th>รวม (บาท)</th>
                                <th>ชำระ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $bills->data_seek(0); while ($bill = $bills->fetch_assoc()) { ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($bill['month']); ?></td>
                                    <td><?php echo number_format($bill['water_units'], 2); ?></td>
                                    <td><?php echo number_format($bill['electricity_units'], 2); ?></td>
                                    <td><?php echo number_format($bill['water_amount'], 2); ?></td>
                                    <td><?php echo number_format($bill['electricity_amount'], 2); ?></td>
                                    <td><?php echo number_format($bill['total_amount'], 2); ?></td>
                                    <td>
                                        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#qrModal_<?php echo $bill['bill_id']; ?>">
                                            ชำระ
                                        </button>
                                        <div class="modal fade" id="qrModal_<?php echo $bill['bill_id']; ?>" tabindex="-1">
                                            <div class="modal-dialog modal-dialog-centered">
                                                <div class="modal-content">
                                                    <div class="modal-header">
                                                        <h5 class="modal-title">ชำระเงิน (เดือน <?php echo htmlspecialchars($bill['month']); ?>)</h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                    </div>
                                                    <div class="modal-body text-center">
                                                        <p>สแกน QR Code ด้านล่าง</p>
                                                        <img src="<?php echo htmlspecialchars($qr_path); ?>" alt="QR" class="qr-modal-img">
                                                    </div>
                                                    <div class="modal-footer">
                                                        <form method="POST" enctype="multipart/form-data" class="w-100">
                                                            <input type="hidden" name="bill_id" value="<?php echo $bill['bill_id']; ?>">
                                                            <input type="hidden" name="action" value="upload_slip">
                                                            <div class="mb-3">
                                                                <input type="number" step="0.01" name="amount" class="form-control" placeholder="จำนวนเงิน" required value="<?php echo $bill['total_amount']; ?>">
                                                            </div>
                                                            <div class="mb-3">
                                                                <input type="file" name="slip" class="form-control" accept=".png,.jpg,.jpeg,.pdf" required>
                                                            </div>
                                                            <button type="submit" class="btn btn-success w-100">ยืนยันการชำระ</button>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
            <?php } ?>
        </div>

        <!-- ประวัติการชำระเงิน -->
        <div class="bg-white rounded-lg shadow-lg p-6 mt-6">
            <h2 class="text-xl font-semibold text-gray-700 mb-4">ประวัติการชำระเงิน</h2>
            <?php if ($payments->num_rows == 0) { ?>
                <div class="alert alert-info">ไม่มีประวัติการชำระเงิน</div>
            <?php } else { ?>
                <div class="table-responsive">
                    <table class="table table-custom">
                        <thead>
                            <tr><th>เดือน</th><th>จำนวนเงิน</th><th>วันที่ชำระ</th><th>สลิป</th><th>สถานะ</th></tr>
                        </thead>
                        <tbody>
                            <?php while ($payment = $payments->fetch_assoc()) { ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($payment['month']); ?></td>
                                    <td><?php echo number_format($payment['amount'], 2); ?></td>
                                    <td><?php echo htmlspecialchars($payment['payment_date']); ?></td>
                                    <td><a href="uploads/<?php echo htmlspecialchars($payment['slip_path']); ?>" target="_blank" class="btn btn-info btn-sm">ดูสลิป</a></td>
                                    <td><?php echo $payment['confirmed'] == 'yes' ? '<span class="text-success">ยืนยันแล้ว</span>' : '<span class="text-warning">รอยืนยัน</span>'; ?></td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
            <?php } ?>
        </div>

        <!-- เพิ่ม: ประวัติคำร้องเรียน + การตอบกลับจากแอดมิน -->
        <div class="bg-white rounded-lg shadow-lg p-6 mt-6">
            <h2 class="text-xl font-semibold text-gray-700 mb-4">ประวัติคำร้องเรียน</h2>
            <?php if ($tickets->num_rows == 0): ?>
                <div class="alert alert-info">ยังไม่มีคำร้องเรียน</div>
            <?php else: ?>
                <div class="accordion" id="ticketsAccordion">
                    <?php $i = 0; while ($ticket = $tickets->fetch_assoc()): ?>
                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#ticket<?= $i ?>">
                                    <strong><?= htmlspecialchars($ticket['subject']) ?></strong>
                                    <small class="text-muted ms-2">- ส่งเมื่อ <?= date('d/m/Y H:i', strtotime($ticket['created_at'])) ?></small>
                                    <span class="badge bg-<?= $ticket['status'] == 'closed' ? 'success' : 'warning' ?> ms-2">
                                        <?= $ticket['status'] == 'closed' ? 'ปิดแล้ว' : 'รอดำเนินการ' ?>
                                    </span>
                                </button>
                            </h2>
                            <div id="ticket<?= $i ?>" class="accordion-collapse collapse" data-bs-parent="#ticketsAccordion">
                                <div class="accordion-body">
                                    <p><strong>รายละเอียด:</strong><br><?= nl2br(htmlspecialchars($ticket['description'])) ?></p>

                                    <?php if (!empty($ticket['attachment'])): ?>
                                        <p><strong>ไฟล์แนบ:</strong> 
                                            <a href="uploads/tickets/<?= htmlspecialchars($ticket['attachment']) ?>" target="_blank" class="btn btn-sm btn-outline-info">
                                                ดูไฟล์
                                            </a>
                                        </p>
                                    <?php endif; ?>

                                    <?php if (!empty($ticket['response'])): ?>
                                        <div class="alert alert-success mt-3">
                                            <strong>การตอบกลับจากเจ้าหน้าที่:</strong><br>
                                            <?= nl2br(htmlspecialchars($ticket['response'])) ?>
                                            <small class="d-block text-muted mt-2">
                                                — ตอบเมื่อ <?= date('d/m/Y H:i', strtotime($ticket['updated_at'])) ?>
                                            </small>
                                        </div>
                                    <?php else: ?>
                                        <p class="text-muted fst-italic">ยังไม่มีการตอบกลับ</p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <?php $i++; endwhile; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- ส่งคำร้องใหม่ -->
        <div class="bg-white rounded-lg shadow-lg p-6 mt-6">
            <h2 class="text-xl font-semibold text-gray-700 mb-4">ส่งคำร้องเรียน</h2>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#ticketModal">
                ส่งคำร้อง
            </button>

            <div class="modal fade" id="ticketModal" tabindex="-1">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">ส่งคำร้องเรียน</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <form method="POST" enctype="multipart/form-data" id="ticketForm">
                                <input type="hidden" name="action" value="submit_ticket">
                                <div class="mb-3">
                                    <label class="form-label">หัวข้อ <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" name="subject" required maxlength="100">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">รายละเอียด <span class="text-danger">*</span></label>
                                    <textarea class="form-control" name="description" rows="4" required maxlength="1000"></textarea>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">แนบไฟล์ (ถ้ามี)</label>
                                    <input type="file" class="form-control" name="attachment" accept="image/*,.pdf">
                                    <small class="text-muted">JPG, PNG, PDF (สูงสุด 5MB)</small>
                                </div>
                                <button type="submit" class="btn btn-success w-100" id="submitTicketBtn">
                                    ส่งคำร้อง
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function updateUnits() {
            fetch('get_units.php')
                .then(r => r.json())
                .then(data => {
                    if (data.error) return;
                    document.getElementById('bill_count')?.textContent = data.bill_count;
                    document.getElementById('total_water_units')?.textContent = data.total_water_units;
                    document.getElementById('total_electricity_units')?.textContent = data.total_electricity_units;
                    document.getElementById('total_pending')?.textContent = data.total_pending;
                    document.getElementById('current_water_units')?.textContent = data.current_water_units || 0;
                    document.getElementById('water_meter_reading')?.textContent = data.water_meter_reading || 0;
                    document.getElementById('current_electricity_units')?.textContent = data.current_electricity_units || 0;
                    document.getElementById('electricity_meter_reading')?.textContent = data.electricity_meter_reading || 0;
                });
        }

        setInterval(updateUnits, 10000);
        updateUnits();

        document.getElementById('ticketForm')?.addEventListener('submit', function(e) {
            const btn = this.querySelector('#submitTicketBtn');
            if (btn.disabled) e.preventDefault();
            btn.disabled = true;
            btn.innerHTML = 'กำลังส่ง...';
        });
    </script>
</body>
</html>