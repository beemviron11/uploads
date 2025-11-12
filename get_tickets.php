<?php
// get_tickets.php
include 'config.php';

if (!isset($_SESSION['tenant_id']) || !isset($_SESSION['room_number'])) {
    echo json_encode([]);
    exit();
}

$room_number = $_SESSION['room_number'];

$stmt = $conn->prepare("
    SELECT 
        t.*,
        DATE_FORMAT(t.created_at, '%d/%m/%Y %H:%i') as created_at_formatted,
        DATE_FORMAT(t.updated_at, '%d/%m/%Y %H:%i') as updated_at_formatted
    FROM tickets t 
    WHERE t.room_number = ? 
    ORDER BY t.created_at DESC
");
$stmt->bind_param("s", $room_number);
$stmt->execute();
$result = $stmt->get_result();

$tickets = [];
while ($row = $result->fetch_assoc()) {
    $row['subject'] = htmlspecialchars($row['subject']);
    $row['description'] = htmlspecialchars($row['description']);
    $row['response'] = htmlspecialchars($row['response'] ?? '');
    $tickets[] = $row;
}

header('Content-Type: application/json');
echo json_encode($tickets);
?>