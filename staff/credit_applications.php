<?php
session_start();
if (!isset($_SESSION['staff_username'])) {
    header("Location: /OceanGas/staff/staff_login.php");
    exit();
}

$host = 'localhost';
$db   = 'oceangas';
$user = 'root';
$pass = '';
$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Handle approval/rejection POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $app_id = intval($_POST['app_id']);
    $action = $_POST['action'];
    if ($action === 'approve') {
        $credit_limit = floatval($_POST['credit_limit']);
        $credit_terms = intval($_POST['credit_terms']);
        $now = date('Y-m-d H:i:s');
        // Update credit_applications
        $stmt = $conn->prepare("UPDATE credit_applications SET status='approved', credit_limit=?, credit_terms=?, approved_at=? WHERE id=?");
        $stmt->bind_param('dssi', $credit_limit, $credit_terms, $now, $app_id);
        $stmt->execute();
        // Get customer_id
        $res = $conn->query("SELECT customer_id FROM credit_applications WHERE id=$app_id");
        $row = $res->fetch_assoc();
        $customer_id = $row['customer_id'];
        // Update customers
        $stmt2 = $conn->prepare("UPDATE customers SET credit_limit=?, credit_terms=?, credit_status='approved' WHERE cust_id=?");
        $stmt2->bind_param('dii', $credit_limit, $credit_terms, $customer_id);
        $stmt2->execute();
    } elseif ($action === 'reject') {
        $admin_notes = trim($_POST['admin_notes']);
        // Update credit_applications
        $stmt = $conn->prepare("UPDATE credit_applications SET status='rejected', admin_notes=? WHERE id=?");
        $stmt->bind_param('si', $admin_notes, $app_id);
        $stmt->execute();
        // Get customer_id
        $res = $conn->query("SELECT customer_id FROM credit_applications WHERE id=$app_id");
        $row = $res->fetch_assoc();
        $customer_id = $row['customer_id'];
        // Update customers
        $stmt2 = $conn->prepare("UPDATE customers SET credit_status='rejected' WHERE cust_id=?");
        $stmt2->bind_param('i', $customer_id);
        $stmt2->execute();
    }
    header('Location: credit_applications.php?msg=updated');
    exit();
}

// Fetch all credit applications with customer info
$sql = "SELECT ca.*, c.F_name, c.L_name, c.Email FROM credit_applications ca JOIN customers c ON ca.customer_id = c.cust_id ORDER BY ca.applied_at DESC";
$result = $conn->query($sql);
$applications = [];
while ($row = $result->fetch_assoc()) {
    $applications[] = $row;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Credit Applications</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        body { background: #f8f9fa; }
        .table thead { background: #6a008a; color: #fff; }
        .table-striped > tbody > tr:nth-of-type(odd) { background-color: #f3e6fa; }
        .action-btns button { margin-right: 8px; }
        .content { margin-left: 280px; padding: 30px 20px; min-height: 100vh; background: #f8f9fa; }
        @media (max-width: 768px) {
            .content { margin-left: 0; padding: 20px 5px; }
        }
    </style>
</head>
<body>
<?php include 'sidebar.php'; ?>
<div class="content">
    <h2 class="mb-4"><i class="fas fa-credit-card"></i> Credit Applications</h2>
    <?php if (isset($_GET['msg']) && $_GET['msg'] === 'updated'): ?>
      <script>Swal.fire({icon:'success',title:'Success',text:'Application updated successfully!',confirmButtonColor:'#6a008a'});</script>
    <?php endif; ?>
    <div class="card shadow-sm">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-striped align-middle">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Customer</th>
                            <th>Email</th>
                            <th>National ID</th>
                            <th>Mobile</th>
                            <th>Status</th>
                            <th>Applied At</th>
                            <th>Credit Limit</th>
                            <th>Credit Terms (days)</th>
                            <th>Admin Notes</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($applications as $i => $app): ?>
                        <tr>
                            <td><?= $i+1 ?></td>
                            <td><?= htmlspecialchars($app['F_name'] . ' ' . $app['L_name']) ?></td>
                            <td><?= htmlspecialchars($app['Email']) ?></td>
                            <td><?= htmlspecialchars($app['kyc_id']) ?></td>
                            <td><?= htmlspecialchars($app['kyc_mobile']) ?></td>
                            <td><span class="badge bg-<?= $app['status']=='approved'?'success':($app['status']=='pending'?'warning text-dark':'danger') ?>"><?= ucfirst($app['status']) ?></span></td>
                            <td><?= htmlspecialchars($app['applied_at']) ?></td>
                            <td><?= $app['credit_limit'] !== null ? 'Ksh '.number_format($app['credit_limit'],2) : '-' ?></td>
                            <td><?= $app['credit_terms'] !== null ? intval($app['credit_terms']) : '-' ?></td>
                            <td><?= htmlspecialchars($app['admin_notes'] ?? '') ?></td>
                            <td class="action-btns">
                            <?php if ($app['status'] === 'pending'): ?>
                                <form method="POST" style="display:inline-block;min-width:180px;" onsubmit="return confirm('Approve this application?');">
                                    <input type="hidden" name="app_id" value="<?= $app['id'] ?>">
                                    <input type="hidden" name="action" value="approve">
                                    <input type="number" name="credit_limit" step="0.01" min="0" placeholder="Limit (Ksh)" required style="width:90px;">
                                    <input type="number" name="credit_terms" min="1" placeholder="Days" required style="width:60px;">
                                    <button type="submit" class="btn btn-success btn-sm"><i class="fas fa-check"></i> Approve</button>
                                </form>
                                <form method="POST" style="display:inline-block;min-width:120px;" onsubmit="return confirm('Reject this application?');">
                                    <input type="hidden" name="app_id" value="<?= $app['id'] ?>">
                                    <input type="hidden" name="action" value="reject">
                                    <input type="text" name="admin_notes" placeholder="Reason" required style="width:80px;">
                                    <button type="submit" class="btn btn-danger btn-sm"><i class="fas fa-times"></i> Reject</button>
                                </form>
                            <?php else: ?>
                                <span class="text-muted">-</span>
                            <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
</body>
</html> 