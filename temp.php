<?php
    session_start();
    include 'db_connect.php';

    // If not logged in, redirect
    if (!isset($_SESSION['staff_username']) || !isset($_SESSION['staff_role'])) {
        header("Location: staff_login.php");
        exit;
    }

    // Read filter from URL; default = 'all'
    $filter = (isset($_GET['filter']) && $_GET['filter'] === 'invoice')
                ? 'invoice' 
                : 'all';

    // Build SQL based on filter
    if ($filter === 'invoice') {
        $sql = "
            SELECT d.delivery_id,
                   d.order_id,
                   d.assigned_to,
                   d.delivery_date,
                   d.notes,
                   o.order_number,
                   o.invoice_summary
            FROM deliveries d
            INNER JOIN orders o 
                ON d.order_id = o.order_id
            WHERE o.invoice_summary <> '' 
              AND o.invoice_summary IS NOT NULL
            ORDER BY d.delivery_date DESC
        ";
    } else {
        $sql = "
            SELECT d.delivery_id,
                   d.order_id,
                   d.assigned_to,
                   d.delivery_date,
                   d.notes,
                   o.order_number,
                   o.invoice_summary
            FROM deliveries d
            LEFT JOIN orders o 
                ON d.order_id = o.order_id
            ORDER BY d.delivery_date DESC
        ";
    }

    $result = $conn->query($sql);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>View Deliveries</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .filter-btn {
            margin-right: 10px;
        }
        .filter-btn.active {
            font-weight: bold;
        }
    </style>
</head>
<body>
<nav class="sidebar"> 
    <h2>Admin Panel</h2>
    <a href="/OceanGas/staff/admin_dashboard.php" class="<?php echo ($current_page === 'admin_dashboard.php') ? 'active' : ''; ?>"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
    <a href="/OceanGas/staff/stock_admin.php"><i class="fas fa-box"></i> Stock/Inventory</a>
    <a href="/OceanGas/staff/users.php"><i class="fas fa-users"></i> Manage Users</a>
    <a href="/OceanGas/staff/finance.php"><i class="fas fa-dollar-sign"></i> Finance</a>
<div class="dropdown">
    <button class="dropdown-btn">
  <i class="fas fa-truck"></i>
  <span>Deliveries</span>
  <i class="fas fa-caret-down ms-auto"></i>
</button>
<div class="dropdown-container">
  <a href="/OceanGas/staff/add_delivery.php?embedded=1" onclick=" document.getElementById('mainContent').style.display = 'none';
    var f = document.getElementById('mainFrame');
    f.src = this.href;
    f.style.display = 'block';
    return false;"
    target="main-frame"
    class="active">Add Delivery
 </a>
  <a href="view_deliveries.php">View Deliveries</a>
</div>

            </div>
    <div class="dropdown">
    <button class="dropdown-btn" id="btnProcurement">
        <i class="fas fa-truck"></i> Procurement <i class="fas fa-caret-down"></i>
    </button>
        <div class="dropdown-container">

<a href="/OceanGas/staff/procurement_staff_dashboard.php?embedded=1" onclick=" document.getElementById('mainContent').style.display = 'none';
    var f = document.getElementById('mainFrame');
    f.src = this.href;
    f.style.display = 'block';
    return false;"
    target="main-frame">Dashboard
</a>

<a href="/OceanGas/staff/purchase_history_reports.php?embedded=1" onclick=" document.getElementById('mainContent').style.display = 'none';
    var f = document.getElementById('mainFrame');
    f.src = this.href;
    f.style.display = 'block';
    return false;"
    target="main-frame">Purchase History
</a>

<a href="/OceanGas/staff/suppliers.php?embedded=1" onclick=" document.getElementById('mainContent').style.display = 'none';
    var f = document.getElementById('mainFrame');
    f.src = this.href;
    f.style.display = 'block';
    return false;"
    target="main-frame">Suppliers
</a>

  <a href="/OceanGas/staff/financial_overview.php?embedded=1" onclick=" document.getElementById('mainContent').style.display = 'none';
    var f = document.getElementById('mainFrame');
    f.src = this.href;
    f.style.display = 'block';
    return false;"
  target="main-frame">Financial Overview </a>

        </div>
    </div>
    <div class="dropdown">
        <button class="dropdown-btn">
            <i class="fas fa-shopping-cart"></i> Sales <i class="fas fa-caret-down"></i>
        </button>
        <div class="dropdown-container">
<a href="/OceanGas/staff/sales_staff_dashboard.php?embedded=1"
  onclick="
    document.getElementById('mainContent').style.display = 'none';
    var f = document.getElementById('mainFrame');
    f.src = this.href;
    f.style.display = 'block';
    return false;"
  target="main-frame"> Dashboard
</a>            

<a href="/OceanGas/staff/sales_invoice.php?embedded=1" onclick=" document.getElementById('mainContent').style.display = 'none';
    var f = document.getElementById('mainFrame');
    f.src = this.href;
    f.style.display = 'block';
    return false;"
  target="main-frame"> Sales Invoice 
</a>

 <a href="/OceanGas/staff/reports.php?embedded=1" onclick=" document.getElementById('mainContent').style.display = 'none';
    var f = document.getElementById('mainFrame');
    f.src = this.href;
    f.style.display = 'block';
    return false;"
  target="main-frame">Reports 
</a>

        </div>
    </div>
        </div>
    </nav>
    <div class="content" style=" padding: 20px; width: calc(100% - 250px);">
<iframe 
  id="mainFrame"
  name="main-frame"
  src="/OceanGas/staff/procurement_staff_dashboard.php?embedded=1"
  style="display:none; width:100%; height:1500px; border:none;"
></iframe>

    <div class="container mt-4">
        <h2>Deliveries</h2>

        <!-- Toggle “All” vs “Invoice” -->
        <div class="mb-3">
            <a href="view_deliveries.php?filter=all"
               class="btn filter-btn <?= $filter === 'all' ? 'btn-primary active' : 'btn-outline-primary' ?>">
               All Deliveries
            </a>
            <a href="view_deliveries.php?filter=invoice"
               class="btn filter-btn <?= $filter === 'invoice' ? 'btn-primary active' : 'btn-outline-primary' ?>">
               Invoice Deliveries
            </a>
        </div>

        <?php if ($result && $result->num_rows > 0): ?>
            <table class="table table-striped">
                <thead>
                    <tr>
                        <th>Delivery ID</th>
                        <th>Order #</th>
                        <th>Assigned To</th>
                        <th>Delivery Date</th>
                        <th><?= $filter === 'invoice' ? 'Invoice Summary' : 'Has Invoice?' ?></th>
                        <th>Notes</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php while ($row = $result->fetch_assoc()): ?>
                    <tr>
                        <td><?= htmlspecialchars($row['delivery_id']) ?></td>
                        <td><?= htmlspecialchars($row['order_number'] ?: 'N/A') ?></td>
                        <td><?= htmlspecialchars($row['assigned_to']) ?></td>
                        <td><?= htmlspecialchars(date('Y-m-d', strtotime($row['delivery_date']))) ?></td>
                        <td>
                            <?php if ($filter === 'invoice'): ?>
                                <?= nl2br(htmlspecialchars($row['invoice_summary'])) ?>
                            <?php else: ?>
                                <?php if (!empty($row['invoice_summary'])): ?>
                                    <span class="text-success">Yes</span>
                                <?php else: ?>
                                    <span class="text-muted">No</span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td><?= nl2br(htmlspecialchars($row['notes'])) ?></td>
                        <td>
                            <a href="edit_delivery.php?delivery_id=<?= $row['delivery_id'] ?>" 
                               class="btn btn-sm btn-outline-secondary">Edit</a>
                            <a href="delete_delivery.php?delivery_id=<?= $row['delivery_id'] ?>" 
                               class="btn btn-sm btn-outline-danger"
                               onclick="return confirm('Are you sure you want to delete this delivery?');">
                               Delete
                            </a>
                        </td>
                    </tr>
                <?php endwhile; ?>
                </tbody>
            </table>
        <?php else: ?>
            <div class="alert alert-info">
                <?php if ($filter === 'invoice'): ?>
                    There are no invoice deliveries at the moment.
                <?php else: ?>
                    There are no deliveries at the moment.
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
