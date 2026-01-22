<?php
session_start();
if (!isset($_SESSION['staff_username'])) {
    header("Location: /OceanGas/staff/staff_login.php");
    exit;
}

require_once '../includes/db.php';
require_once 'fpdf/fpdf.php';

class PDF extends FPDF
{
    function Header()
    {
        $this->SetFont('Arial', 'B', 12);
        $this->Cell(0, 10, 'Gross Profit per Product Report', 0, 1, 'C');
        $this->Ln(5);
    }

    function Footer()
    {
        $this->SetY(-15);
        $this->SetFont('Arial', 'I', 8);
        $this->Cell(0, 10, 'Page ' . $this->PageNo(), 0, 0, 'C');
    }

    function ReportTable($header, $data)
    {
        $this->SetFont('Arial', 'B', 10);
        $this->SetFillColor(200, 220, 255);
        $w = array(50, 25, 30, 30, 30, 30); 
        for ($i = 0; $i < count($header); $i++) {
            $this->Cell($w[$i], 7, $header[$i], 1, 0, 'C', true);
        }
        $this->Ln();

        $this->SetFont('Arial', '', 10);
        foreach ($data as $row) {
            $this->Cell($w[0], 6, $row['product_name'], 1);
            $this->Cell($w[1], 6, number_format($row['total_units']), 1, 0, 'R');
            $this->Cell($w[2], 6, number_format($row['total_revenue'], 2), 1, 0, 'R');
            $this->Cell($w[3], 6, number_format($row['total_cost'], 2), 1, 0, 'R');
            $this->Cell($w[4], 6, number_format($row['gross_profit'], 2), 1, 0, 'R');
            $this->Cell($w[5], 6, number_format($row['gross_profit_margin'], 2) . '%', 1, 0, 'R');
            $this->Ln();
        }
    }
}

$ProductGrossProfitQuery = "
SELECT
  p.product_name,
  SUM(sr.quantity) AS total_units,
  SUM(sr.total_amount) AS total_revenue,
  SUM(COALESCE(pb.buying_price, 0) * sr.quantity) AS total_cost,
  SUM(sr.total_amount) - SUM(COALESCE(pb.buying_price, 0) * sr.quantity) AS gross_profit,
  CASE 
      WHEN SUM(sr.total_amount) = 0 THEN 0
      ELSE (SUM(sr.total_amount) - SUM(COALESCE(pb.buying_price, 0) * sr.quantity)) / SUM(sr.total_amount) * 100 
  END AS gross_profit_margin
FROM sales_record AS sr
JOIN products AS p ON sr.product_name = p.product_name
LEFT JOIN (
    SELECT product_id, MIN(buying_price) AS buying_price
    FROM price
    GROUP BY product_id
) AS pb ON p.product_id = pb.product_id
GROUP BY p.product_name
ORDER BY gross_profit DESC
";

$result = $conn->query($ProductGrossProfitQuery);
$data = [];
if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $data[] = $row;
    }
}

$pdf = new PDF();
$header = array('Product', 'Units Sold', 'Revenue', 'Cost', 'Gross Profit', 'Margin');
$pdf->SetFont('Arial', '', 10);
$pdf->AddPage();
$pdf->ReportTable($header, $data);
$pdf->Output('D', 'gross_profit_report.pdf');

$conn->close();
exit; 