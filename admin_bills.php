<?php
include 'config.php';
if (!isset($_SESSION['role'])) header("Location: index.php");
$role = $_SESSION['role'];

$selected_month = $_GET['month'] ?? '';

$sql = "SELECT b.*, r.tenant_name FROM bills b LEFT JOIN rooms r ON b.room_number = r.room_number";
$params = [];
$types = "";

if (!empty($selected_month)) {
    // แปลงรูปแบบเดือนจาก YYYY-MM เป็นรูปแบบต่างๆ ที่อาจมีในฐานข้อมูล
    $year_month = date('Y-m', strtotime($selected_month));
    $year_month_short = date('Y-n', strtotime($selected_month)); // แบบไม่มี leading zero
    
    $sql .= " WHERE (b.month = ? OR b.month = ?)";
    $params[] = $year_month;
    $params[] = $year_month_short;
    $types .= "ss";
}

$sql .= " ORDER BY b.month DESC, b.room_number";
$stmt = $conn->prepare($sql);
if ($params) $stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ตรวจสอบบิล</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <link href="styles.css" rel="stylesheet">
    <style>
        body { background: linear-gradient(135deg, #007bff, #00c6ff); min-height: 100vh; font-family: 'Prompt', sans-serif; }
        .search-card { background: rgba(255,255,255,0.95); border-radius: 15px; padding: 1.5rem; box-shadow: 0 8px 25px rgba(0,0,0,0.1); }
        .table th { background-color: #e3f2fd; font-weight: 600; }
        .btn-info { font-size: 0.875rem; padding: 0.25rem 0.5rem; }
        .badge { font-size: 0.8rem; }
    </style>
</head>
<body>
    <div class="container py-4">
        <div class="search-card mb-4">
            <h2 class="text">ตรวจสอบบิลทั้งหมด</h2>
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label fw-semibold">เลือกเดือน</label>
                    <input type="month" name="month" class="form-control" value="<?= htmlspecialchars($selected_month) ?>">
                </div>
                <div class="col-md-8">
                    <button type="submit" class="btn btn-primary me-2">ค้นหา</button>
                    <a href="admin_bills.php" class="btn btn-secondary">แสดงทั้งหมด</a>
                </div>
            </form>
        </div>

        <?php if ($result->num_rows > 0): ?>
        <div class="card shadow-lg border-0">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="table-primary">
                            <tr>
                                <th>ห้อง</th>
                                <th>ผู้เช่า</th>
                                <th>เดือน</th>
                                <th>หน่วยน้ำ</th>
                                <th>หน่วยไฟ</th>
                                <th>รวม (บาท)</th>
                                <th>สถานะ</th>
                                <th>สลิป</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($row = $result->fetch_assoc()): ?>
                                <?php
                                // แสดงเดือนในรูปแบบที่อ่านง่าย
                                $monthDisplay = date('m/Y', strtotime($row['month']));

                                $has_slip = false;
                                $safe_path = '';
                                if ($row['status'] == 'paid') {
                                    $stmt_slip = $conn->prepare("SELECT slip_path FROM payments WHERE bill_id = ? AND confirmed = 'yes' AND slip_path IS NOT NULL LIMIT 1");
                                    $stmt_slip->bind_param("i", $row['bill_id']);
                                    $stmt_slip->execute();
                                    $res = $stmt_slip->get_result();
                                    if ($slip = $res->fetch_assoc()) {
                                        $safe_path = 'uploads/' . basename($slip['slip_path']);
                                        $has_slip = file_exists($safe_path);
                                    }
                                }
                                ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($row['room_number']) ?></strong></td>
                                    <td><?= htmlspecialchars($row['tenant_name'] ?? '-') ?></td>
                                    <td><?= $monthDisplay ?></td>
                                    <td><?= number_format($row['water_units'], 2) ?></td>
                                    <td><?= number_format($row['electricity_units'], 2) ?></td>
                                    <td><strong><?= number_format($row['total_amount'], 2) ?></strong></td>
                                    <td>
                                            <?= $row['status'] == 'paid' ? 'ชำระแล้ว' : 'ค้างชำระ' ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($has_slip): ?>
                                            <a href="<?= htmlspecialchars($safe_path) ?>" target="_blank" class="btn">ดูสลิป</a>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php else: ?>
            <div class="alert alert-info text-center p-4">
                <i class="bi bi-info-circle-fill fs-3"></i><br>
                <?php if (!empty($selected_month)): ?>
                    ไม่พบข้อมูลบิลสำหรับเดือนที่เลือก<br>
                    <small class="text-muted">(ค้นหา: <?= htmlspecialchars($selected_month) ?>)</small>
                <?php else: ?>
                    ไม่พบข้อมูลบิล
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="text mt-4">
            <a href="dashboard.php" class="btn">กลับ</a>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>