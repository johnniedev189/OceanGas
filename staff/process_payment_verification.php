<?php
session_start();
if (!isset($_SESSION['staff_username'])) {
    header("Location: /OceanGas/staff/staff_login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['payment_id'], $_POST['action'])) {
    header("Location: finance.php?error=Invalid+request");
    exit();
}

$payment_id = intval($_POST['payment_id']);
$action = $_POST['action'];
$admin_notes = isset($_POST['admin_notes']) ? trim($_POST['admin_notes']) : '';

$host = 'localhost';
$db = 'oceangas';
$user = 'root';
$pass = '';
$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) {
    header("Location: finance.php?error=DB+connection+failed");
    exit();
}

// Fetch payment and customer info
$sql = "SELECT * FROM payments WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $payment_id);
$stmt->execute();
$pay = $stmt->get_result()->fetch_assoc();
if (!$pay) {
    header("Location: finance.php?error=Payment+not+found");
    exit();
}
$customer_id = $pay['customer_id'];
$amount = floatval($pay['amount']);

if ($action === 'approve') {
    // Mark as verified
    $stmt = $conn->prepare("UPDATE payments SET status='verified', verified_at=NOW(), admin_notes=? WHERE id=?");
    $stmt->bind_param('si', $admin_notes, $payment_id);
    $stmt->execute();
    // Update customer credit balance
    $stmt = $conn->prepare("UPDATE customers SET current_balance = current_balance - ? WHERE cust_id = ?");
    $stmt->bind_param('di', $amount, $customer_id);
    $stmt->execute();
    // TODO: Send notification to customer (approved)
    header("Location: finance.php?message=Payment+approved+and+credit+updated");
    exit();
} elseif ($action === 'reject') {
    // Mark as rejected
    $stmt = $conn->prepare("UPDATE payments SET status='rejected', admin_notes=? WHERE id=?");
    $stmt->bind_param('si', $admin_notes, $payment_id);
    $stmt->execute();
    // TODO: Send notification to customer (rejected)
    header("Location: finance.php?message=Payment+rejected");
    exit();
} else {
    header("Location: finance.php?error=Invalid+action");
    exit();
} 