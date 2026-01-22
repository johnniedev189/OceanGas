<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    die('Unauthorized.');
}
$custId = $_SESSION['user_id'];

if (!isset($_GET['payment_id']) || !is_numeric($_GET['payment_id'])) {
    die('Invalid payment ID.');
}
$payment_id = intval($_GET['payment_id']);

// Database connection
$host = 'localhost';
$user = 'root';
$password = '';
$dbname = 'oceangas';
$conn = new mysqli($host, $user, $password, $dbname);
if ($conn->connect_error) {
    die('Database connection failed: ' . $conn->connect_error);
}

// Fetch payment details (fix: use F_name, L_name)
$sql = "SELECT p.*, c.kyc_id, c.kyc_mobile, CONCAT(c.F_name, ' ', c.L_name) AS cust_name FROM payments p JOIN customers c ON p.customer_id = c.cust_id WHERE p.id = ? AND p.customer_id = ?";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    die('SQL error: ' . $conn->error);
}
$stmt->bind_param('ii', $payment_id, $custId);
$stmt->execute();
$result = $stmt->get_result();
$payment = $result->fetch_assoc();
if (!$payment) {
    die('Payment not found or access denied.');
}

require_once __DIR__ . '/vendor/fpdf/fpdf/fpdf.php';

class PDF_Receipt extends FPDF {
    function Header() {
        // Branding header
        // Logo (optional)
        $logoPath = __DIR__ . '/assets/images/logo.png';
        if (file_exists($logoPath)) {
            $this->Image($logoPath, 10, 8, 22);
            $this->SetXY(35, 10);
        } else {
            $this->SetXY(10, 10);
        }
        // Colored header
        $this->SetFillColor(37, 99, 235); // #2563eb
        $this->SetTextColor(255);
        $this->SetFont('Arial', 'B', 18);
        $this->Cell(0, 16, 'OceanGas Ltd.', 0, 1, 'C', true);
        $this->Ln(2);
        $this->SetTextColor(0);
    }
    function Footer() {
        $this->SetY(-25);
        $this->SetFont('Arial', 'I', 10);
        $this->SetTextColor(100);
        $this->Cell(0, 8, 'Thank you for your payment!', 0, 1, 'C');
        $this->SetFont('Arial', '', 9);
        $this->Cell(0, 6, 'OceanGas Ltd. | support@oceangas.com | +254 700 000000', 0, 1, 'C');
    }
}

$pdf = new PDF_Receipt();
$pdf->AddPage();
$pdf->SetFont('Arial', 'B', 14);
$pdf->SetTextColor(37, 99, 235);
$pdf->Cell(0, 12, 'Payment Receipt', 0, 1, 'C');
$pdf->SetTextColor(0);
$pdf->SetFont('Arial', '', 12);
$pdf->Ln(2);
$pdf->Cell(50, 8, 'Receipt #:', 0, 0);
$pdf->Cell(0, 8, $payment['id'], 0, 1);
$pdf->Cell(50, 8, 'Date:', 0, 0);
$pdf->Cell(0, 8, date('Y-m-d H:i', strtotime($payment['submitted_at'])), 0, 1);
$pdf->Cell(50, 8, 'Customer:', 0, 0);
$pdf->Cell(0, 8, $payment['cust_name'], 0, 1);
$pdf->Cell(50, 8, 'National ID:', 0, 0);
$pdf->Cell(0, 8, $payment['kyc_id'], 0, 1);
$pdf->Cell(50, 8, 'Mobile:', 0, 0);
$pdf->Cell(0, 8, $payment['kyc_mobile'], 0, 1);
$pdf->Ln(2);
$pdf->SetFont('Arial', 'B', 12);
$pdf->Cell(50, 8, 'Amount:', 0, 0);
$pdf->SetFont('Arial', '', 12);
$pdf->Cell(0, 8, 'Ksh ' . number_format($payment['amount'], 2), 0, 1);
$pdf->SetFont('Arial', 'B', 12);
$pdf->Cell(50, 8, 'Method:', 0, 0);
$pdf->SetFont('Arial', '', 12);
$pdf->Cell(0, 8, $payment['method'], 0, 1);
$pdf->SetFont('Arial', 'B', 12);
$pdf->Cell(50, 8, 'Transaction ID:', 0, 0);
$pdf->SetFont('Arial', '', 12);
$pdf->Cell(0, 8, $payment['transaction_id'], 0, 1);
$pdf->SetFont('Arial', 'B', 12);
$pdf->Cell(50, 8, 'Status:', 0, 0);
$pdf->SetFont('Arial', '', 12);
$pdf->Cell(0, 8, ucfirst($payment['status']), 0, 1);
if (!empty($payment['admin_notes'])) {
    $pdf->Ln(2);
    $pdf->SetFont('Arial', 'I', 11);
    $pdf->MultiCell(0, 8, 'Admin Notes: ' . $payment['admin_notes']);
}
$pdf->Ln(8);
$pdf->SetFont('Arial', '', 10);
$pdf->SetTextColor(120);
$pdf->Cell(0, 8, 'This receipt is system-generated and valid without a signature.', 0, 1, 'C');

$pdf->Output('D', 'Payment_Receipt_' . $payment['id'] . '.pdf');
exit; 