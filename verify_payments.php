<?php
include 'config.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') header("Location: index.php");
$result = $conn->prepare("SELECT p.*, b.room_number, b.month FROM payments p JOIN bills b ON p.bill_id = b.bill_id WHERE p.confirmed = 'no'");
$result->execute();
$result->bind_result($payment_id, $bill_id, $amount, $payment_date, $slip_path, $confirmed, $room_number, $month);
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ตรวจสอบการชำระเงิน</title>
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
        <h1>ตรวจสอบการชำระเงิน</h1>
        <table class="table">
            <thead>
                <tr><th>ห้อง</th><th>เดือน</th><th>จำนวนเงิน</th><th>วันที่</th><th>สลิป</th><th>ยืนยัน</th></tr>
            </thead>
            <tbody>
                <?php while ($result->fetch()) { ?>
                    <tr>
                        <td><?php echo $room_number; ?></td>
                        <td><?php echo $month; ?></td>
                        <td><?php echo number_format($amount, 2); ?></td>
                        <td><?php echo $payment_date; ?></td>
                        <td><a href="uploads/<?php echo $slip_path; ?>" target="_blank" class="btn btn-info btn-sm"><i class="bi bi-file-earmark"></i> ดูสลิป</a></td>
                        <td><a href="confirm_payment.php?payment_id=<?php echo $payment_id; ?>" class="btn btn-success btn-sm"><i class="bi bi-check-circle"></i> ยืนยัน</a></td>
                    </tr>
                <?php } ?>
            </tbody>
        </table>
        <a href="dashboard.php" class="btn">กลับ</a>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>