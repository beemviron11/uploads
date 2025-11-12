<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
include 'config.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'finance') {
    header("Location: dashboard.php");
    exit();
}

// ตั้งค่าปีปัจจุบัน (ค.ศ. และ พ.ศ.)
$year = date('Y');           // เช่น 2025
$year_be = $year + 543;      // เช่น 2568

// สร้าง 12 เดือนของปีนี้ (ม.ค. - ธ.ค.)
$months = [];
$month_labels_th = [];

for ($m = 1; $m <= 12; $m++) {
    $month_key = "$year-" . $m; // 2025-1, 2025-2, ..., 2025-12
    $months[] = $month_key;

    $month_th = [
        1 => 'มกราคม', 2 => 'กุมภาพันธ์', 3 => 'มีนาคม', 4 => 'เมษายน',
        5 => 'พฤษภาคม', 6 => 'มิถุนายน', 7 => 'กรกฎาคม', 8 => 'สิงหาคม',
        9 => 'กันยายน', 10 => 'ตุลาคม', 11 => 'พฤศจิกายน', 12 => 'ธันวาคม'
    ];
    $month_labels_th[] = $month_th[$m] . " $year_be";
}

$current_month = date('Y-n'); // เช่น 2025-10

$success = $error = '';

if (isset($_GET['action']) && $_GET['action'] === 'calculate_report') {
    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare("
            INSERT INTO financial_summary (month_year, total_water_amount, total_electricity_amount, total_collected, updated_at)
            SELECT 
                ?,
                COALESCE(SUM(b.water_amount), 0),
                COALESCE(SUM(b.electricity_amount), 0),
                COALESCE(SUM(CASE WHEN p.confirmed = 'yes' THEN p.amount ELSE 0 END), 0),
                NOW()
            FROM bills b
            LEFT JOIN payments p ON b.bill_id = p.bill_id
            WHERE b.month = ?
            GROUP BY b.month
            ON DUPLICATE KEY UPDATE
                total_water_amount = VALUES(total_water_amount),
                total_electricity_amount = VALUES(total_electricity_amount),
                total_collected = VALUES(total_collected),
                updated_at = NOW()
        ");

        foreach ($months as $month) {
            $stmt->bind_param("ss", $month, $month);
            $stmt->execute();
        }

        $conn->commit();
        $success = "คำนวณรายงานทั้งปี $year_be สำเร็จ";
        header("Location: financial_report.php");
        exit();
    } catch (Exception $e) {
        $conn->rollback();
        $error = "คำนวณล้มเหลว: " . $e->getMessage();
    }
}

// ดึงข้อมูลทั้ง 12 เดือน
$summaries = [];
foreach ($months as $month) {
    $stmt = $conn->prepare("SELECT * FROM financial_summary WHERE month_year = ? ORDER BY updated_at DESC LIMIT 1");
    $stmt->bind_param("s", $month);
    $stmt->execute();
    $result = $stmt->get_result();
    $summaries[$month] = $result->num_rows > 0 ? $result->fetch_assoc() : null;
}

// ข้อมูลเดือนปัจจุบัน
$current_summary = $summaries[$current_month] ?? null;
$water = $current_summary['total_water_amount'] ?? 0;
$electricity = $current_summary['total_electricity_amount'] ?? 0;
$collected = $current_summary['total_collected'] ?? 0;
$total_bills = $water + $electricity;
$water_percent = $total_bills > 0 ? round(($water / $total_bills) * 100, 1) : 0;
$electricity_percent = $total_bills > 0 ? round(($electricity / $total_bills) * 100, 1) : 0;

// ข้อมูลสำหรับ Line Chart
$water_data = $electricity_data = $collected_data = [];
foreach ($months as $month) {
    $s = $summaries[$month] ?? null;
    $water_data[] = $s['total_water_amount'] ?? 0;
    $electricity_data[] = $s['total_electricity_amount'] ?? 0;
    $collected_data[] = $s['total_collected'] ?? 0;
}

$has_data = !empty(array_filter($summaries, fn($s) => $s !== null));
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>รายงานการเงินประจำปี <?= $year_be ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="styles.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels@2"></script>
    <style>
        * { font-family: 'Prompt', sans-serif !important; }
        .calculate-btn {
            background: linear-gradient(135deg, #28a745, #20c997);
            border: none; color: white; padding: 12px 24px; border-radius: 12px;
            font-weight: 600; font-size: 1.1rem; transition: all 0.3s ease;
        }
        .calculate-btn:hover {
            background: linear-gradient(135deg, #218838, #1ea08a);
            transform: translateY(-2px); box-shadow: 0 5px 15px rgba(40,167,69,0.4);
        }
        .summary-card {
            background: white; border-radius: 15px; padding: 20px; text-align: center;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08); transition: transform 0.3s ease;
        }
        .summary-card:hover { transform: translateY(-5px); }
        .amount-highlight { font-size: 1.8rem; font-weight: 700; color: #28a745; margin: 10px 0; }
        .chart-container { position: relative; height: 320px; margin: 30px 0; }
        .chart-title { text-align: center; font-weight: 600; margin-bottom: 15px; color: #2c3e50; }
        .highlight-total { background: #e3f2fd; padding: 10px; border-radius: 8px; font-weight: 600; }
        .table th, .table td { vertical-align: middle; }
        .current-month { background-color: #d4edda !important; }
        .year-header { background: #f8f9fa; font-weight: 600; text-align: center; }
    </style>
</head>
<body>
    <div class="bg-animation"></div>
    <div class="container">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h1>รายงานการเงินประจำปี <?= $year_be ?></h1>
            <a href="dashboard.php" class="btn btn-secondary">กลับ</a>
        </div>

        <?php if ($success): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <?= $success ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <?= $error ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="mb-4">
            <a href="financial_report.php?action=calculate_report" class="calculate-btn">
                คำนวณรายงานทั้งปี <?= $year_be ?>
            </a>
        </div>

        <?php if ($has_data): ?>
            <!-- สรุปเดือนปัจจุบัน -->
            <div class="row mb-4">
                <div class="col-md-4">
                    <div class="summary-card">
                        <h5>ค่าน้ำรวม (<?= $month_labels_th[date('n') - 1] ?>)</h5>
                        <div class="amount-highlight"><?= number_format($water, 2) ?> บาท</div>
                        <small class="text-muted"><?= $water_percent ?>% ของบิล</small>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="summary-card">
                        <h5>ค่าไฟรวม (<?= $month_labels_th[date('n') - 1] ?>)</h5>
                        <div class="amount-highlight"><?= number_format($electricity, 2) ?> บาท</div>
                        <small class="text-muted"><?= $electricity_percent ?>% ของบิล</small>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="summary-card">
                        <h5>ยอดเก็บได้ (<?= $month_labels_th[date('n') - 1] ?>)</h5>
                        <div class="amount-highlight"><?= number_format($collected, 2) ?> บาท</div>
                        <small class="text-muted">
                            <?= $collected > $total_bills ? 'เกิน' : 'ขาด' ?> 
                            <?= number_format(abs($collected - $total_bills), 2) ?> บาท
                        </small>
                    </div>
                </div>
            </div>

            <div class="text-center mb-4 highlight-total">
                <strong>รวมบิลทั้งหมดเดือนนี้: <?= number_format($total_bills, 2) ?> บาท</strong>
            </div>

            <div class="row">
                <!-- Pie Chart -->
                <div class="col-lg-6">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="chart-title">สัดส่วนบิล - <?= $month_labels_th[date('n') - 1] ?></h5>
                        </div>
                        <div class="card-body">
                            <div class="chart-container">
                                <canvas id="pieChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Line Chart -->
                <div class="col-lg-6">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="chart-title">แนวโน้มรายรับทั้งปี <?= $year_be ?></h5>
                        </div>
                        <div class="card-body">
                            <div class="chart-container">
                                <canvas id="lineChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ตาราง 12 เดือน -->
            <div class="card mt-4">
                <div class="card-header">
                    <h5>สรุปยอดรายรับทั้งปี <?= $year_be ?></h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>เดือน</th>
                                    <th>ค่าน้ำ</th>
                                    <th>ค่าไฟ</th>
                                    <th>รวมบิล</th>
                                    <th>ยอดเก็บได้</th>
                                    <th>สถานะ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $total_year_water = $total_year_electricity = $total_year_collected = 0;
                                foreach ($months as $index => $month): 
                                    $s = $summaries[$month] ?? null;
                                    $w = $s['total_water_amount'] ?? 0;
                                    $e = $s['total_electricity_amount'] ?? 0;
                                    $c = $s['total_collected'] ?? 0;
                                    $total = $w + $e;
                                    $diff = $c - $total;
                                    $status = $diff > 0 ? 'เกิน' : ($diff < 0 ? 'ขาด' : 'ครบ');
                                    $status_class = $diff > 0 ? 'text-success' : ($diff < 0 ? 'text-danger' : 'text-warning');

                                    // สะสมยอดทั้งปี
                                    $total_year_water += $w;
                                    $total_year_electricity += $e;
                                    $total_year_collected += $c;
                                ?>
                                    <tr <?= $month === $current_month ? 'class="current-month"' : '' ?>>
                                        <td><strong><?= $month_labels_th[$index] ?></strong></td>
                                        <td><?= number_format($w, 2) ?> บาท</td>
                                        <td><?= number_format($e, 2) ?> บาท</td>
                                        <td><strong><?= number_format($total, 2) ?> บาท</strong></td>
                                        <td><?= number_format($c, 2) ?> บาท</td>
                                        <td><span class="<?= $status_class ?>"><?= $status ?> <?= $diff != 0 ? number_format(abs($diff), 2) : '' ?> บาท</span></td>
                                    </tr>
                                <?php endforeach; ?>
                                <!-- ยอดรวมทั้งปี -->
                                <tr class="table-primary year-header">
                                    <td><strong>รวมทั้งปี <?= $year_be ?></strong></td>
                                    <td><strong><?= number_format($total_year_water, 2) ?> บาท</strong></td>
                                    <td><strong><?= number_format($total_year_electricity, 2) ?> บาท</strong></td>
                                    <td><strong><?= number_format($total_year_water + $total_year_electricity, 2) ?> บาท</strong></td>
                                    <td><strong><?= number_format($total_year_collected, 2) ?> บาท</strong></td>
                                    <td>
                                        <?php 
                                        $year_diff = $total_year_collected - ($total_year_water + $total_year_electricity);
                                        $year_status = $year_diff > 0 ? 'เกิน' : ($year_diff < 0 ? 'ขาด' : 'ครบ');
                                        $year_class = $year_diff > 0 ? 'text-success' : ($year_diff < 0 ? 'text-danger' : 'text-warning');
                                        ?>
                                        <strong><span class="<?= $year_class ?>"><?= $year_status ?> <?= $year_diff != 0 ? number_format(abs($year_diff), 2) : '' ?> บาท</span></strong>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- กราฟ -->
            <script>
                Chart.register(ChartDataLabels);

                // Pie Chart
                const pieCtx = document.getElementById('pieChart').getContext('2d');
                new Chart(pieCtx, {
                    type: 'pie',
                    data: {
                        labels: ['ค่าน้ำ', 'ค่าไฟ'],
                        datasets: [{
                            data: [<?= $water ?>, <?= $electricity ?>],
                            backgroundColor: ['#36A2EB', '#FF6384'],
                            borderColor: '#fff',
                            borderWidth: 2
                        }]
                    },
                    options: {
                        responsive: true,
                        plugins: {
                            legend: { position: 'bottom' },
                            datalabels: {
                                color: 'white',
                                font: { weight: 'bold', size: 14 },
                                formatter: (value, ctx) => {
                                    const total = ctx.dataset.data.reduce((a, b) => a + b, 0);
                                    return total > 0 ? ((value / total) * 100).toFixed(1) + '%' : '';
                                }
                            }
                        }
                    },
                    plugins: [ChartDataLabels]
                });

                // Line Chart
                const lineCtx = document.getElementById('lineChart').getContext('2d');
                new Chart(lineCtx, {
                    type: 'line',
                    data: {
                        labels: <?= json_encode($month_labels_th) ?>,
                        datasets: [
                            { label: 'ค่าน้ำ', data: <?= json_encode($water_data) ?>, borderColor: '#36A2EB', backgroundColor: 'rgba(54, 162, 235, 0.1)', tension: 0.3, fill: true, pointRadius: 5 },
                            { label: 'ค่าไฟ', data: <?= json_encode($electricity_data) ?>, borderColor: '#FF6384', backgroundColor: 'rgba(255, 99, 132, 0.1)', tension: 0.3, fill: true, pointRadius: 5 },
                            { label: 'ยอดเก็บได้', data: <?= json_encode($collected_data) ?>, borderColor: '#4BC0C0', backgroundColor: 'rgba(75, 192, 192, 0.1)', tension: 0.3, fill: true, pointRadius: 5 }
                        ]
                    },
                    options: {
                        responsive: true,
                        plugins: {
                            legend: { position: 'top' },
                            tooltip: { callbacks: { label: ctx => `${ctx.dataset.label}: ${ctx.parsed.y.toLocaleString()} บาท` } },
                            datalabels: { display: false }
                        },
                        scales: {
                            y: { beginAtZero: true, ticks: { callback: value => value.toLocaleString() + ' บาท' } }
                        }
                    }
                });
            </script>

        <?php else: ?>
            <div class="alert alert-info">
                <strong>ยังไม่มีข้อมูล</strong><br>
                <small>กรุณาคำนวณรายงานใหม่</small>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        setTimeout(() => {
            const alert = document.querySelector('.alert');
            if (alert) {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            }
        }, 5000);
    </script>
</body>
</html>