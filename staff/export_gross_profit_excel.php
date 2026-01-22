<?php
session_start();
if (!isset($_SESSION['staff_username'])) {
    header("Location: /OceanGas/staff/staff_login.php");
    exit;
}

require_once '../includes/db.php';
require_once '../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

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

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Gross Profit Report');

$sheet->setCellValue('A1', 'Product Name');
$sheet->setCellValue('B1', 'Total Units Sold');
$sheet->setCellValue('C1', 'Total Revenue (Ksh)');
$sheet->setCellValue('D1', 'Total Cost (Ksh)');
$sheet->setCellValue('E1', 'Gross Profit (Ksh)');
$sheet->setCellValue('F1', 'Gross Profit Margin (%)');

$rowNumber = 2;
if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $sheet->setCellValue('A' . $rowNumber, $row['product_name']);
        $sheet->setCellValue('B' . $rowNumber, $row['total_units']);
        $sheet->setCellValue('C' . $rowNumber, $row['total_revenue']);
        $sheet->setCellValue('D' . $rowNumber, $row['total_cost']);
        $sheet->setCellValue('E' . $rowNumber, $row['gross_profit']);
        $sheet->setCellValue('F' . $rowNumber, number_format($row['gross_profit_margin'], 2));
        $rowNumber++;
    }
}

foreach (range('A', 'F') as $col) {
    $sheet->getColumnDimension($col)->setAutoSize(true);
}

$writer = new Xlsx($spreadsheet);
$filename = 'gross_profit_report.xlsx';

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="'. $filename .'"');
$writer->save('php://output');

$conn->close();
exit; 