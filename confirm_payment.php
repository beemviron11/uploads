<?php
include 'config.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') header("Location: index.php");
$payment_id = $_GET['payment_id'] ?? 0;
if ($payment_id) {
    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare("UPDATE payments SET confirmed = 'yes' WHERE payment_id = ?");
        $stmt->bind_param("i", $payment_id);
        $stmt->execute();

        $stmt = $conn->prepare("UPDATE bills b JOIN payments p ON b.bill_id = p.bill_id SET b.status = 'paid' WHERE p.payment_id = ?");
        $stmt->bind_param("i", $payment_id);
        $stmt->execute();

        $conn->commit();
        error_log("Payment confirmed for payment_id: $payment_id");
    } catch (Exception $e) {
        $conn->rollback();
        error_log("Error confirming payment: " . $e->getMessage());
    }
}
header("Location: verify_payments.php");
exit();
?>