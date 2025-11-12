<?php
include 'config.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') header("Location: index.php");
$success = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $room_number = $_POST['room_number'];
    $tenant_name = $_POST['tenant_name'];
    $stmt = $conn->prepare("INSERT INTO rooms (room_number, tenant_name) VALUES (?, ?) ON DUPLICATE KEY UPDATE tenant_name = ?");
    $stmt->bind_param("sss", $room_number, $tenant_name, $tenant_name);
    if ($stmt->execute()) $success = "บันทึกห้องพักสำเร็จ";
}
$result = $conn->query("SELECT * FROM rooms");
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>จัดการห้องพัก</title>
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
<div class="white-bg-card">
    <div class="container">
        <h1>จัดการห้องพัก</h1>
        <?php if ($success) echo "<div class='alert alert-success'>$success</div>"; ?>
        <form method="POST">
            <div class="mb-3 input-group">
                <span class="input-group-text"><i class="bi bi-house"></i></span>
                <input type="text" name="room_number" class="form-control" placeholder="หมายเลขห้อง" required>
            </div>
            <div class="mb-3 input-group">
                <span class="input-group-text"><i class="bi bi-person"></i></span>
                <input type="text" name="tenant_name" class="form-control" placeholder="ชื่อผู้เช่า" required>
            </div>
            <button type="submit" class="btn">บันทึก</button>
        </form>
        <h2>รายการห้อง</h2>
        <table class="table">
            <thead>
                <tr><th>ห้อง</th><th>ชื่อผู้เช่า</th></tr>
            </thead>
            <tbody>
                <?php while ($row = $result->fetch_assoc()) { ?>
                    <tr><td><?php echo $row['room_number']; ?></td><td><?php echo $row['tenant_name']; ?></td></tr>
                <?php } ?>
            </tbody>
        </table>
        <a href="dashboard.php" class="btn">กลับ</a>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>