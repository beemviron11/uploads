<?php
include 'config.php';
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $officer_id = $_POST['officer_id'];
    $password = $_POST['password'];
    $stmt = $conn->prepare("SELECT * FROM officers WHERE officer_id = ? AND password = ?");
    $stmt->bind_param("ss", $officer_id, $password);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $_SESSION['officer_id'] = $row['officer_id'];
        $_SESSION['role'] = $row['role'];
        header("Location: dashboard.php");
        exit();
    } else {
        $error = "ID หรือรหัสผ่านไม่ถูกต้อง";
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ล็อกอิน - ระบบจัดการค่าน้ำค่าไฟ</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link href="styles.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #007bff, #00c6ff);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            overflow-x: hidden;
            position: relative;
            margin: 0;
            font-family: 'Prompt', sans-serif;
        }
        .login-card {
            background: white;
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(0, 123, 255, 0.2);
            padding: 2rem;
            width: 100%;
            max-width: 400px;
            border-left: 5px solid #ffd700;
            transition: transform 0.3s ease;
            position: relative;
            z-index: 1;
        }
        .login-card:hover {
            transform: translateY(-5px);
        }
        .form-group {
            margin-bottom: 1.5rem;
        }
        .form-control {
            border-radius: 10px;
            border: 1px solid #ced4da;
            padding: 0.75rem 1rem;
            font-size: 1rem;
            transition: border-color 0.3s ease;
        }
        .form-control:focus {
            border-color: #007bff;
            box-shadow: 0 0 5px rgba(0, 123, 255, 0.5);
        }
        .input-group-text {
            background: #007bff;
            color: white;
            border: none;
            border-radius: 10px 0 0 10px;
        }
        .btn-primary {
            background: linear-gradient(90deg, #007bff, #00c6ff);
            border: none;
            padding: 12px 25px;
            border-radius: 25px;
            font-weight: 500;
            width: 100%;
            transition: all 0.4s ease;
        }
        .btn-primary:hover {
            background: linear-gradient(90deg, #0056b3, #0099cc);
            transform: scale(1.05);
        }
        .alert {
            border-radius: 10px;
            margin-bottom: 1rem;
        }
        a {
            color: #007bff;
            text-decoration: none;
        }
        a:hover {
            color: #0056b3;
            text-decoration: underline;
        }
        @media (max-width: 576px) {
            .login-card {
                padding: 1.5rem;
            }
        }
    </style>
</head>
<body>
    <div class="bg-animation"></div>
    <div class="login-card">
        <h2 class="text-center mb-4" style="color: #1a3c6d;"><i class="bi bi-shield-fill"></i> ล็อกอิน - ระบบจัดการค่าน้ำค่าไฟ</h2>
        <p class="text-center mb-4"><a href="tenant_login.php">ล็อกอินสำหรับผู้เช่า</a></p>
        <?php if ($error) echo "<div class='alert alert-danger' role='alert'>$error</div>"; ?>
        <form method="POST" id="loginForm">
            <div class="form-group">
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-person"></i></span>
                    <input type="text" name="officer_id" class="form-control" placeholder="ID เจ้าหน้าที่" required>
                </div>
            </div>
            <div class="form-group">
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-lock"></i></span>
                    <input type="password" name="password" class="form-control" placeholder="รหัสผ่าน" required>
                </div>
            </div>
            <button type="submit" class="btn btn-primary">ล็อกอิน</button>
        </form>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.getElementById('loginForm').addEventListener('submit', function(e) {
            const officerId = document.querySelector('input[name="officer_id"]').value;
            const password = document.querySelector('input[name="password"]').value;
            if (!officerId || !password) {
                e.preventDefault();
                alert('กรุณากรอก ID และรหัสผ่าน');
            }
        });
    </script>
</body>
</html>