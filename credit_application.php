<?php
session_start();
// Ensure the user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
$custId = $_SESSION['user_id'];

// Database connection
$host = 'localhost';
$user = 'root';
$password = '';
$dbname = 'oceangas';
$conn = new mysqli($host, $user, $password, $dbname);
if ($conn->connect_error) {
    die('Database connection failed: ' . $conn->connect_error);
}

// Fetch customer details including credit limit and balance
$custSql = "SELECT kyc_id, kyc_mobile, credit_limit, current_balance FROM customers WHERE cust_id = ?";
$custStmt = $conn->prepare($custSql);
$custStmt->bind_param('i', $custId);
$custStmt->execute();
$custResult = $custStmt->get_result();
$customer = $custResult->fetch_assoc();
$credit_limit = $customer['credit_limit'] ?? 0;
$current_balance = $customer['current_balance'] ?? 0;

// Fetch existing application (if any)
$appSql = "SELECT status, applied_at, approved_at, credit_limit, credit_terms FROM credit_applications WHERE customer_id = ? ORDER BY applied_at DESC LIMIT 1";
$appStmt = $conn->prepare($appSql);
$appStmt->bind_param('i', $custId);
$appStmt->execute();
$appResult = $appStmt->get_result();
$existingApp = $appResult->fetch_assoc();

// Fetch all credit applications for history
$historySql = "SELECT status, applied_at, approved_at, credit_limit, credit_terms FROM credit_applications WHERE customer_id = ? ORDER BY applied_at DESC";
$historyStmt = $conn->prepare($historySql);
$historyStmt->bind_param('i', $custId);
$historyStmt->execute();
$historyResult = $historyStmt->get_result();
$applications = $historyResult->fetch_all(MYSQLI_ASSOC);

// Fetch due orders for due days
$ordersSql = "SELECT order_id, total_amount, due_date, payment_status FROM orders WHERE cust_id = ? AND payment_status = 'on_account' AND due_date IS NOT NULL ORDER BY due_date ASC";
$ordersStmt = $conn->prepare($ordersSql);
$ordersStmt->bind_param('i', $custId);
$ordersStmt->execute();
$ordersResult = $ordersStmt->get_result();
$due_orders = $ordersResult->fetch_all(MYSQLI_ASSOC);

// Handle payment form submission
$pay_success = $pay_error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pay_amount'])) {
    $pay_amount = floatval($_POST['pay_amount']);
    $pay_method = trim($_POST['pay_method'] ?? '');
    $mpesa_code = trim($_POST['mpesa_code'] ?? '');
    $evidence_path = null;
    // File upload handling
    if (isset($_FILES['evidence']) && $_FILES['evidence']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = __DIR__ . '/uploads/payment_evidence/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        $filename = uniqid('evidence_') . '_' . basename($_FILES['evidence']['name']);
        $target_path = $upload_dir . $filename;
        if (move_uploaded_file($_FILES['evidence']['tmp_name'], $target_path)) {
            $evidence_path = 'uploads/payment_evidence/' . $filename;
        }
    }
    if ($pay_amount <= 0 || $pay_amount > $current_balance) {
        $pay_error = 'Invalid payment amount.';
    } elseif (empty($pay_method) || empty($mpesa_code)) {
        $pay_error = 'Please provide payment method and M-PESA code.';
    } else {
        // Insert payment record (pending verification)
        $order_id = null;
        $insPay = $conn->prepare("INSERT INTO payments (customer_id, order_id, amount, method, transaction_id, status, submitted_at, admin_notes, evidence_path) VALUES (?, ?, ?, ?, ?, 'pending', NOW(), '', ?)");
        $insPay->bind_param('iidsss', $custId, $order_id, $pay_amount, $pay_method, $mpesa_code, $evidence_path);
        if ($insPay->execute()) {
            $pay_success = 'Payment submitted for review! Your new credit balance will update once verified.';
        } else {
            $pay_error = 'Failed to record payment. Error: ' . $insPay->error;
        }
    }
}

// Handle credit application form submission
$success = $error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['kyc_id']) && isset($_POST['kyc_mobile'])) {
    $kyc_id = trim($_POST['kyc_id'] ?? '');
    $kyc_mobile = trim($_POST['kyc_mobile'] ?? '');
    if (empty($kyc_id) || empty($kyc_mobile)) {
        $error = 'Please enter both National ID and Mobile Number.';
    } else {
        // Insert into credit_applications
        $insApp = $conn->prepare("INSERT INTO credit_applications (customer_id, kyc_id, kyc_mobile, status) VALUES (?, ?, ?, 'pending')");
        $insApp->bind_param('iss', $custId, $kyc_id, $kyc_mobile);
        if ($insApp->execute()) {
            // Update customers table
            $updCust = $conn->prepare("UPDATE customers SET kyc_id = ?, kyc_mobile = ?, credit_status = 'pending' WHERE cust_id = ?");
            $updCust->bind_param('ssi', $kyc_id, $kyc_mobile, $custId);
            $updCust->execute();
            $success = 'Your credit application has been submitted and is under review.';
            // Fetch the new application as the latest one
            $appSql = "SELECT status, applied_at, approved_at, credit_limit, credit_terms FROM credit_applications WHERE customer_id = ? ORDER BY applied_at DESC LIMIT 1";
            $appStmt = $conn->prepare($appSql);
            $appStmt->bind_param('i', $custId);
            $appStmt->execute();
            $appResult = $appStmt->get_result();
            $existingApp = $appResult->fetch_assoc();
            // Also update the applications history
            $historySql = "SELECT status, applied_at, approved_at, credit_limit, credit_terms FROM credit_applications WHERE customer_id = ? ORDER BY applied_at DESC";
            $historyStmt = $conn->prepare($historySql);
            $historyStmt->bind_param('i', $custId);
            $historyStmt->execute();
            $historyResult = $historyStmt->get_result();
            $applications = $historyResult->fetch_all(MYSQLI_ASSOC);
        } else {
            $error = 'Failed to submit application. Please try again.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Apply for Credit</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        body { background: #f4f6f8; }
        .sidebar {
            min-height: 100vh;
            background: #1e293b;
            color: #fff;
        }
        .sidebar a {
            color: #cbd5e1;
            text-decoration: none;
            display: block;
            padding: 12px 24px;
            border-radius: 6px;
            margin-bottom: 4px;
            transition: background 0.2s;
        }
        .sidebar a.active, .sidebar a:hover {
            background: #2563eb;
            color: #fff;
        }
        .sidebar .sidebar-title {
            font-size: 1.2rem;
            font-weight: bold;
            padding: 24px 24px 12px 24px;
            color: #fff;
        }
        .credit-card {
            background: linear-gradient(135deg, #2563eb 0%, #1e293b 100%);
            color: #fff;
            border-radius: 16px;
            box-shadow: 0 4px 24px rgba(30,41,59,0.12);
            padding: 32px 24px;
            margin-bottom: 24px;
        }
        .credit-card-ui {
            transition: transform 0.2s, box-shadow 0.2s;
            box-shadow: 0 4px 24px rgba(30,41,59,0.10);
            border-radius: 16px;
        }
        .credit-card-ui:hover {
            transform: translateY(-6px) scale(1.03);
            box-shadow: 0 8px 32px rgba(30,41,59,0.18);
            z-index: 2;
        }
    </style>
</head>
<body>
<div class="container-fluid">
    <div class="row">
        <!-- Sidebar -->
        <nav class="col-md-3 col-lg-2 d-md-block sidebar py-4">
            <div class="sidebar-title mb-4"><i class="fas fa-user-circle me-2"></i>Customer Dashboard</div>
            <a href="customer_acc.php"><i class="fas fa-tachometer-alt me-2"></i>Dashboard</a>
            <a href="customer_orders.php"><i class="fas fa-shopping-cart me-2"></i>Orders</a>
            <a href="customer_statement.php"><i class="fas fa-file-invoice me-2"></i>Statement</a>
            <a href="credit_application.php" class="active"><i class="fas fa-credit-card me-2"></i>Apply for Credit</a>
            <a href="customer_inquiries.php"><i class="fas fa-question-circle me-2"></i>Inquiries</a>
            <a href="logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a>
        </nav>
        <!-- Main Content -->
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-5 py-5">
            <div class="credit-card mb-4">
                <h2 class="mb-3"><i class="fas fa-credit-card"></i> Apply for Credit</h2>
                <p class="mb-0">Apply for a credit account to enjoy Buy Now, Pay Later benefits. Fill in your KYC details below.</p>
            </div>

            <!-- Credit Application Form or Status -->
            <?php 
            $showKycForm = false;
            $rejectedMsg = '';
            $kycFormCollapsed = false;
            if (!$existingApp) {
                $showKycForm = true;
            } elseif ($existingApp['status'] === 'rejected') {
                $showKycForm = true;
                $rejectedMsg = 'Your previous application was rejected. Please update your details and re-apply.';
                $kycFormCollapsed = true;
            }
            // If just submitted and now status is pending, do not show form or rejection message
            if ($success && $existingApp && $existingApp['status'] === 'pending') {
                $showKycForm = false;
                $rejectedMsg = '';
            }
            ?>
            <?php if ($showKycForm): ?>
                <div class="card shadow-sm mb-4">
                    <div class="card-body">
                        <h5 class="mb-3">Apply for Credit</h5>
                        <?php if ($rejectedMsg): ?>
                            <div class="alert alert-danger"> <?php echo $rejectedMsg; ?> </div>
                            <button id="reapplyBtn" class="btn btn-primary mb-3" type="button">Re-Apply for Credit</button>
                        <?php else: ?>
                            <p>Fill in the form below to apply for a credit account.</p>
                        <?php endif; ?>
                        <div id="kycFormContainer" style="<?php echo ($kycFormCollapsed ? 'display:none;' : ''); ?>">
                            <form method="POST" id="kycForm">
                                <div class="mb-3">
                                    <label for="kyc_id" class="form-label">National ID</label>
                                    <input type="text" class="form-control" id="kyc_id" name="kyc_id" value="<?php echo htmlspecialchars($customer['kyc_id'] ?? ''); ?>" required>
                                </div>
                                <div class="mb-3">
                                    <label for="kyc_mobile" class="form-label">Mobile Number</label>
                                    <input type="text" class="form-control" id="kyc_mobile" name="kyc_mobile" value="<?php echo htmlspecialchars($customer['kyc_mobile'] ?? ''); ?>" required>
                                </div>
                                <button type="submit" class="btn btn-primary">Submit Application</button>
                            </form>
                        </div>
                    </div>
                </div>
                <script>
                document.addEventListener('DOMContentLoaded', function() {
                    var reapplyBtn = document.getElementById('reapplyBtn');
                    var kycFormContainer = document.getElementById('kycFormContainer');
                    if (reapplyBtn) {
                        reapplyBtn.addEventListener('click', function() {
                            kycFormContainer.style.display = (kycFormContainer.style.display === 'none' ? 'block' : 'none');
                        });
                    }
                });
                </script>
            <?php else: ?>
                <div class="card shadow-sm mb-4">
                    <div class="card-body">
                        <h5 class="mb-3">Application Status</h5>
                        <p>Your credit application is currently <?php echo ucfirst($existingApp['status']); ?>.</p>
                        <?php if ($existingApp['status'] === 'approved'): ?>
                            <p>Your credit limit is Ksh <?php echo number_format($existingApp['credit_limit'], 2); ?> with terms of <?php echo $existingApp['credit_terms']; ?> days.</p>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="row mb-4 justify-content-center g-4">
                <!-- Credit Limit Card -->
                <div class="col-md-4">
                    <div class="card shadow-sm mb-3 border-0 h-100 credit-card-ui text-center p-3" style="background: linear-gradient(135deg, #38bdf8 0%, #2563eb 100%); color: #fff;">
                        <div class="mb-2"><i class="fas fa-wallet fa-2x"></i></div>
                        <h5>Credit Limit</h5>
                        <p class="display-6 fw-bold">Ksh <?php echo number_format($credit_limit, 2); ?></p>
                        <small class="text-light">Maximum amount approved by admin for your use.</small>
                    </div>
                </div>
                <!-- Outstanding Credit Balance Card -->
                <div class="col-md-4">
                    <div class="card shadow-sm mb-3 border-0 h-100 credit-card-ui text-center p-3 position-relative" style="background: linear-gradient(135deg, #fbbf24 0%, #f87171 100%); color: #fff;">
                        <div class="mb-2"><i class="fas fa-money-bill-wave fa-2x"></i></div>
                        <h5>Outstanding Credit Balance</h5>
                        <p class="display-6 fw-bold">Ksh <?php echo number_format($current_balance, 2); ?></p>
                        <small class="text-light">Total amount you currently owe or have used.</small>
                        <?php if ($current_balance > 0): ?>
                            <button class="btn btn-light text-danger mt-3 fw-bold w-75 mx-auto" data-bs-toggle="modal" data-bs-target="#payModal">Pay Now</button>
                        <?php else: ?>
                            <div class="alert alert-success mt-3 mb-0 py-2">No outstanding balance.</div>
                        <?php endif; ?>
                    </div>
                </div>
                <!-- Available Credit Card -->
                <div class="col-md-4">
                    <div class="card shadow-sm mb-3 border-0 h-100 credit-card-ui text-center p-3" style="background: linear-gradient(135deg, #22d3ee 0%, #22c55e 100%); color: #fff;">
                        <div class="mb-2"><i class="fas fa-piggy-bank fa-2x"></i></div>
                        <h5>Available Credit</h5>
                        <p class="display-6 fw-bold">Ksh <?php echo number_format(max($credit_limit - $current_balance, 0), 2); ?></p>
                        <small class="text-light">Amount you can still spend before reaching your credit limit.</small>
                    </div>
                </div>
            </div>

            <!-- Payment Modal -->
            <div class="modal fade" id="payModal" tabindex="-1" aria-labelledby="payModalLabel" aria-hidden="true">
              <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                  <form method="POST" enctype="multipart/form-data" id="payForm">
                    <div class="modal-header">
                      <h5 class="modal-title" id="payModalLabel"><i class="fas fa-money-bill-wave me-2"></i>Pay Outstanding Credit</h5>
                      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="pay_amount" class="form-label">Amount to pay</label>
                            <input type="number" name="pay_amount" min="1" max="<?php echo $current_balance; ?>" step="0.01" class="form-control" placeholder="Amount to pay" required>
                        </div>
                        <div class="mb-3">
                            <label for="pay_method" class="form-label">Payment Method</label>
                            <select name="pay_method" id="pay_method" class="form-control" required>
                                <option value="">Select Method</option>
                                <option value="M-PESA">M-PESA</option>
                                <option value="Bank">Bank</option>
                                <option value="Cash">Cash</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="mpesa_code" class="form-label">M-PESA Code / Transaction ID</label>
                            <input type="text" name="mpesa_code" id="mpesa_code" class="form-control" placeholder="Enter M-PESA code or Bank Ref" required>
                        </div>
                        <div class="mb-3">
                            <label for="evidence" class="form-label">Upload Payment Evidence (optional)</label>
                            <input type="file" name="evidence" id="evidence" class="form-control" accept="image/*,application/pdf">
                        </div>
                    </div>
                    <div class="modal-footer">
                      <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                      <button type="submit" class="btn btn-success">Submit Payment</button>
                    </div>
                  </form>
                </div>
              </div>
            </div>

            <div class="card shadow-sm mb-4">
                <div class="card-body">
                    <h5 class="mb-3">Credit Application History</h5>
                    <?php if (count($applications) > 0): ?>
                        <table class="table table-bordered table-sm">
                            <thead>
                                <tr>
                                    <th>Applied At</th>
                                    <th>Status</th>
                                    <th>Approved At</th>
                                    <th>Credit Limit</th>
                                    <th>Credit Terms (days)</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($applications as $app): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($app['applied_at']); ?></td>
                                    <td><?php echo ucfirst($app['status']); ?></td>
                                    <td><?php echo $app['approved_at'] ? htmlspecialchars($app['approved_at']) : '-'; ?></td>
                                    <td><?php echo $app['credit_limit'] !== null ? 'Ksh ' . number_format($app['credit_limit'], 2) : '-'; ?></td>
                                    <td><?php echo $app['credit_terms'] !== null ? intval($app['credit_terms']) : '-'; ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div class="alert alert-info">No credit applications found.</div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Loan Usage History Section -->
            <div class="card shadow-sm mb-4">
                <div class="card-body">
                    <h5 class="mb-3">Loan Usage History</h5>
                    <?php
                    // Fetch all orders made using credit
                    $loanOrdersSql = "SELECT order_id, order_number, order_date, total_amount FROM orders WHERE cust_id = ? AND payment_status = 'on_account' ORDER BY order_date DESC";
                    $loanOrdersStmt = $conn->prepare($loanOrdersSql);
                    $loanOrdersStmt->bind_param('i', $custId);
                    $loanOrdersStmt->execute();
                    $loanOrdersResult = $loanOrdersStmt->get_result();
                    $loanOrders = $loanOrdersResult->fetch_all(MYSQLI_ASSOC);
                    ?>
                    <?php if (count($loanOrders) > 0): ?>
                        <table class="table table-bordered table-sm">
                            <thead>
                                <tr>
                                    <th>Order Date</th>
                                    <th>Order #</th>
                                    <th>Cart Summary</th>
                                    <th>Total Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($loanOrders as $idx => $order): ?>
                                <?php $collapseId = 'cartSummary' . $order['order_id'] . '_' . $idx; ?>
                                <tr>
                                    <td><?php echo htmlspecialchars(date('Y-m-d', strtotime($order['order_date']))); ?></td>
                                    <td><?php echo htmlspecialchars($order['order_number']); ?></td>
                                    <td>
                                        <button class="btn btn-link p-0" type="button" data-bs-toggle="collapse" data-bs-target="#<?php echo $collapseId; ?>" aria-expanded="false" aria-controls="<?php echo $collapseId; ?>">
                                            View Cart
                                        </button>
                                        <div class="collapse mt-2" id="<?php echo $collapseId; ?>">
                                            <ul class="mb-0 ps-3">
                                            <?php
                                                // Fetch order items for this order
                                                $itemsStmt = $conn->prepare("SELECT product_name, quantity, unit_price FROM order_items WHERE order_id = ?");
                                                $itemsStmt->bind_param('i', $order['order_id']);
                                                $itemsStmt->execute();
                                                $itemsResult = $itemsStmt->get_result();
                                                if ($itemsResult && $itemsResult->num_rows > 0):
                                                    while ($item = $itemsResult->fetch_assoc()):
                                            ?>
                                                <li>
                                                    <?php echo htmlspecialchars($item['product_name']); ?> x <?php echo intval($item['quantity']); ?> @ Ksh <?php echo number_format($item['unit_price'], 2); ?>
                                                </li>
                                            <?php
                                                    endwhile;
                                                endif;
                                                $itemsStmt->close();
                                            ?>
                                            </ul>
                                        </div>
                                    </td>
                                    <td>Ksh <?php echo number_format($order['total_amount'], 2); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div class="alert alert-info">No products have been bought using credit yet.</div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Payment History Section -->
            <div class="card shadow-sm mb-4">
                <div class="card-body">
                    <h5 class="mb-3">Payment History</h5>
                    <!-- Filter/Search Form -->
                    <form class="row g-2 mb-4" method="get" action="">
                        <div class="col-md-2">
                            <input type="date" name="pay_start" class="form-control" value="<?php echo htmlspecialchars($_GET['pay_start'] ?? ''); ?>" placeholder="Start Date">
                        </div>
                        <div class="col-md-2">
                            <input type="date" name="pay_end" class="form-control" value="<?php echo htmlspecialchars($_GET['pay_end'] ?? ''); ?>" placeholder="End Date">
                        </div>
                        <div class="col-md-2">
                            <select name="pay_status" class="form-control">
                                <option value="">All Statuses</option>
                                <option value="pending" <?php if (isset($_GET['pay_status']) && $_GET['pay_status'] === 'pending') echo 'selected'; ?>>Pending</option>
                                <option value="approved" <?php if (isset($_GET['pay_status']) && $_GET['pay_status'] === 'approved') echo 'selected'; ?>>Approved</option>
                                <option value="rejected" <?php if (isset($_GET['pay_status']) && $_GET['pay_status'] === 'rejected') echo 'selected'; ?>>Rejected</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <input type="number" name="pay_min" class="form-control" value="<?php echo htmlspecialchars($_GET['pay_min'] ?? ''); ?>" placeholder="Min Amount" min="0" step="0.01">
                        </div>
                        <div class="col-md-2">
                            <input type="number" name="pay_max" class="form-control" value="<?php echo htmlspecialchars($_GET['pay_max'] ?? ''); ?>" placeholder="Max Amount" min="0" step="0.01">
                        </div>
                        <div class="col-md-2 d-flex gap-2">
                            <button type="submit" class="btn btn-primary w-100">Filter</button>
                            <a href="<?php echo strtok($_SERVER['REQUEST_URI'], '?'); ?>" class="btn btn-outline-secondary w-100">Reset</a>
                        </div>
                    </form>
                    <?php
                    // Fetch all payments for this customer with filters
                    $payHistSql = "SELECT id, amount, method, status, transaction_id, submitted_at, evidence_path FROM payments WHERE customer_id = ?";
                    $params = [$custId];
                    $types = 'i';
                    // Date range filter
                    if (!empty($_GET['pay_start'])) {
                        $payHistSql .= " AND DATE(submitted_at) >= ?";
                        $params[] = $_GET['pay_start'];
                        $types .= 's';
                    }
                    if (!empty($_GET['pay_end'])) {
                        $payHistSql .= " AND DATE(submitted_at) <= ?";
                        $params[] = $_GET['pay_end'];
                        $types .= 's';
                    }
                    // Status filter
                    if (!empty($_GET['pay_status'])) {
                        $payHistSql .= " AND status = ?";
                        $params[] = $_GET['pay_status'];
                        $types .= 's';
                    }
                    // Amount filter
                    if (isset($_GET['pay_min']) && $_GET['pay_min'] !== '') {
                        $payHistSql .= " AND amount >= ?";
                        $params[] = floatval($_GET['pay_min']);
                        $types .= 'd';
                    }
                    if (isset($_GET['pay_max']) && $_GET['pay_max'] !== '') {
                        $payHistSql .= " AND amount <= ?";
                        $params[] = floatval($_GET['pay_max']);
                        $types .= 'd';
                    }
                    $payHistSql .= " ORDER BY submitted_at DESC";
                    $payHistStmt = $conn->prepare($payHistSql);
                    if (count($params) > 1) {
                        $payHistStmt->bind_param($types, ...$params);
                    } else {
                        $payHistStmt->bind_param('i', $custId);
                    }
                    $payHistStmt->execute();
                    $payHistResult = $payHistStmt->get_result();
                    $payments = $payHistResult->fetch_all(MYSQLI_ASSOC);
                    ?>
                    <?php if (count($payments) > 0): ?>
                        <div class="table-responsive">
                        <table class="table table-bordered table-sm align-middle">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Amount</th>
                                    <th>Method</th>
                                    <th>Status</th>
                                    <th>Transaction ID</th>
                                    <th>Evidence</th>
                                    <th>Receipt</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($payments as $pay): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars(date('Y-m-d H:i', strtotime($pay['submitted_at']))); ?></td>
                                    <td>Ksh <?php echo number_format($pay['amount'], 2); ?></td>
                                    <td><?php echo htmlspecialchars($pay['method']); ?></td>
                                    <td>
                                        <?php
                                            $status = strtolower($pay['status']);
                                            $badge = 'secondary';
                                            if ($status === 'pending') $badge = 'warning';
                                            elseif ($status === 'approved') $badge = 'success';
                                            elseif ($status === 'rejected') $badge = 'danger';
                                        ?>
                                        <span class="badge bg-<?php echo $badge; ?> text-uppercase"><?php echo ucfirst($status); ?></span>
                                    </td>
                                    <td><?php echo htmlspecialchars($pay['transaction_id']); ?></td>
                                    <td>
                                        <?php if (!empty($pay['evidence_path'])): ?>
                                            <a href="<?php echo htmlspecialchars($pay['evidence_path']); ?>" target="_blank" class="btn btn-sm btn-outline-primary">View</a>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <a href="download_receipt.php?payment_id=<?php echo urlencode($pay['id']); ?>" target="_blank" class="btn btn-sm btn-outline-secondary">Download PDF</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-info">No payments found.</div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
</div>

<script>
<?php if ($success): ?>
    Swal.fire({
        icon: 'success',
        title: 'Success',
        text: '<?php echo $success; ?>',
        confirmButtonColor: '#2563eb'
    });
<?php elseif ($error): ?>
    Swal.fire({
        icon: 'error',
        title: 'Error',
        text: '<?php echo $error; ?>',
        confirmButtonColor: '#2563eb'
    });
<?php endif; ?>

// SweetAlert2 for payment feedback
<?php if ($pay_success): ?>
    Swal.fire({
        icon: 'success',
        title: 'Payment Submitted',
        text: '<?php echo $pay_success; ?>',
        confirmButtonColor: '#2563eb',
        didClose: () => { window.location.href = window.location.pathname; }
    });
<?php elseif ($pay_error): ?>
    Swal.fire({
        icon: 'error',
        title: 'Payment Error',
        text: '<?php echo $pay_error; ?>',
        confirmButtonColor: '#2563eb'
    });
<?php endif; ?>
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>