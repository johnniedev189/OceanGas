<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: customer/login.php');
    exit;
}
$custId = $_SESSION['user_id'];
$currentPage = basename($_SERVER['PHP_SELF']);

// --- Helper to mark active sidebar link ---
function isActive($page) {
    global $currentPage;
    return $currentPage === $page ? 'bg-blue-100 text-blue-700' : '';
}

// --- Database connection ---
$host = 'localhost';
$user = 'root';
$password = '';
$dbname = 'oceangas';
$conn = new mysqli($host, $user, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// --- Fetch customer account info ---
$acctSql = "SELECT F_name, L_name, Email, Phone_number, profile_image
            FROM customers
            WHERE cust_id = ?";
$acctStmt = $conn->prepare($acctSql);
$acctStmt->bind_param('i', $custId);
$acctStmt->execute();
$acct = $acctStmt->get_result()->fetch_assoc();

// --- Fetch customer address ---
$addrSql = "SELECT delivery_location, apartment_number, phone_number AS addr_phone
            FROM customers
            WHERE cust_id = ?";
$addrStmt = $conn->prepare($addrSql);
$addrStmt->bind_param('i', $custId);
$addrStmt->execute();
$addr = $addrStmt->get_result()->fetch_assoc();

// --- Prepare ledger data (ONLY orders table) ---
$openingBalance = 20000.00;
$running = $openingBalance;

$ledgerSql = "
  SELECT
    o.order_date       AS entry_date,
    o.order_number,
    o.total_amount     AS debit_amount
  FROM orders o
  WHERE o.cust_id = ?
    AND o.order_status = 'Confirmed'
  ORDER BY o.order_date ASC
";
$ledgerStmt = $conn->prepare($ledgerSql);
$ledgerStmt->bind_param('i', $custId);
$ledgerStmt->execute();
$ledger = $ledgerStmt->get_result()->fetch_all(MYSQLI_ASSOC);

// --- Helpers for profile image ---
function getProfileImageSrc($imageBlob) {
    return 'data:image/jpeg;base64,' . base64_encode($imageBlob);
}
function hasProfileImage($imageBlob) {
    return !empty($imageBlob);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Account Statement</title>

  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.datatables.net/1.13.5/css/dataTables.bootstrap5.min.css">

  <style>
    .text-end { text-align: right; }
    .navbar {
      background: #0066cc;
      padding: 1rem 3rem;
      position: sticky;
      top: 0;
      z-index: 10;
      box-shadow: 0px 4px 6px rgba(0, 0, 0, 0.1);
    }
    .navbar .logo-text {
      font-size: 1.2rem;
      font-weight: bold;
      color: white;
    }
    .navbar img {
      height: 50px;
      margin-right: 20px;
      margin-left: 0px;
    }
    .nav-links {
      list-style: none;
      display: flex;
      gap: 20px;
      margin-left: auto;
      align-items: center;
      padding: 0;
    }
    .nav-links li a {
      text-decoration: none;
      color: black;
      font-size: 18px;
      padding: 8px 16px;
      transition: 0.3s;
      cursor: pointer;
    }
    .cart-icon {
      position: relative;
    }
    .cart-icon i {
      color: white;
    }
    .cart-icon span {
      position: absolute;
      top: -0.25rem;
      right: -0.25rem;
      background-color: #f56565;
      color: white;
      border-radius: 9999px;
      font-size: 0.7rem;
      width: 1.25rem;
      height: 1.25rem;
      display: flex;
      align-items: center;
      justify-content: center;
    }
    .navbar .profile-text {
      font-size: 1.2rem;
      color: white;
      margin-right: 10px;
    }
    .btn-delete {
      background: #dc3545;
      color: #fff;
      border: none;
      padding: 0.4rem 0.8rem;
      border-radius: 4px;
      cursor: pointer;
      font-size: 0.9rem;
      transition: background .3s;
    }
    .btn-delete:hover {
      background: #c82333;
    }
    .table-container {
      overflow-x: auto;
      background: #fff;
      border-radius: 4px;
    }
    table {
      width: 100%;
      border-collapse: collapse;
    }
    th, td {
      padding: 0.75rem 1rem;
      border-bottom: 1px solid #eee;
      text-align: left;
      vertical-align: top;
    }
    th {
      background: #f0f0f0;
      font-weight: bold;
    }
    .profile-image {
      width: 40px;
      height: 40px;
      border-radius: 50%;
      object-fit: cover;
      border: 2px solid white;
      margin-left: 10px;
      display: block;
      flex-shrink: 0;
    }
    .dropdown-toggle {
      align-items: center !important;
      display: flex !important;
    }
    .nav-links .dropdown {
      display: flex;
      align-items: center;
    }
    .nav-links img.profile-image {
      border-radius: 50% !important;
      width: 40px !important;
      height: 40px !important;
      object-fit: cover !important;
    }
  </style>
</head>
<body class="bg-gray-50">
  <!-- Navbar -->
  <nav class="navbar">
    <div class="container mx-auto flex items-center">
      <img src="assets/images/Oceangas.png" alt="Logo"/>
      <ul class="nav-links">
        <div class="dropdown"> 
          <a href="#" class="dropdown-toggle d-flex align-items-center" 
             id="profileDropdown" data-bs-toggle="dropdown" aria-expanded="false" 
             style="text-decoration: none; color: white; align-items: center;">
            <p class="profile-text">Hi, <?php echo htmlspecialchars($acct['F_name'] . ' ' . $acct['L_name']); ?></p>
            <?php if (hasProfileImage($acct['profile_image'])): ?>
              <img src="<?php echo getProfileImageSrc($acct['profile_image']); ?>" 
                   alt="Profile" class="profile-image">
            <?php else: ?>
              <i class="fas fa-user-circle fa-lg" style="margin-left: 10px; color: white;"></i>
            <?php endif; ?>
          </a>
          <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="profileDropdown" style="color:black;">
            <li><a class="dropdown-item" href="customer_acc.php"><i class="fas fa-user mr-2"></i> My Account</a></li>
            <li><a class="dropdown-item" href="customer_orders.php"><i class="fas fa-shopping-cart mr-2"></i> Orders</a></li>
            <li><a class="dropdown-item" href='customer_inquiries.php'><i class="fas fa-question-circle mr-2"></i> Help</a></li>
            <li><hr class="dropdown-divider"></li>
            <li>
              <label class="dropdown-item" style="cursor: pointer;">
                <i class="fas fa-camera mr-2"></i> Change Profile Picture
                <input type="file" id="profileImageInput" accept="image/*" style="display: none;">
              </label>
            </li>
            <?php if (hasProfileImage($acct['profile_image'])): ?>
            <li>
              <a class="dropdown-item text-danger" href="#" id="deleteProfileImage" style="cursor: pointer;">
                <i class="fas fa-trash mr-2"></i> Delete Profile Picture
              </a>
            </li>
            <?php endif; ?>
            <li><hr class="dropdown-divider"></li>
            <li>
              <a class="dropdown-item text-danger" href="/OceanGas/customer/logout.php">
                <i class="fas fa-sign-out-alt"></i> Sign Out
              </a>
            </li>
          </ul>
        </div>
        <li class="cart-icon">
          <a href="#" id="cartIcon"> 
            <i class="fas fa-shopping-cart fa-lg"></i>
            <span id="cart-count">0</span>
          </a>
        </li>
      </ul>
    </div>
  </nav>

  <div class="flex">
    <!-- Sidebar -->
    <aside class="w-64 bg-white shadow-md h-screen sticky top-0 overflow-y-auto">
      <div class="p-6">
        <h5 class="text-xl font-semibold mb-4"><i class="fas fa-user-circle mr-2"></i>My Account</h5>
        <nav class="space-y-2">
          <a href="customer_acc.php"
             class="block px-4 py-2 rounded-md font-medium <?= isActive('customer_acc.php') ?>">
             Account Overview
          </a>
          <a href="customer_orders.php"
             class="block px-4 py-2 rounded-md font-medium <?= isActive('customer_orders.php') ?>">
             Orders
          </a>
          <hr class="my-2">
          <a href="customer_inquiries.php"
             class="block px-4 py-2 rounded-md font-medium <?= isActive('customer_inquiries.php') ?>">
             Inquiries
          </a>
          <a href="customer_reviews.php"
             class="block px-4 py-2 rounded-md font-medium <?= isActive('customer_reviews.php') ?>">
             Reviews
          </a>
          <a href="customer/logout.php" class="block px-4 py-2 mt-4 text-red-600">Sign Out</a>
          <a href="shop.php"
             class="inline-block mt-4 w-full text-center px-4 py-2 bg-blue-600 text-white rounded-md">
             Back to shop
          </a>
        </nav>
      </div>
    </aside>

    <!-- Main content -->
    <main class="flex-1 p-8">
      <h2 class="text-2xl font-semibold mb-6">Account Statement</h2>
      <div class="bg-white shadow-sm rounded-lg p-6">
        <!-- Display Opening Balance -->
        <p class="mb-4"><strong>Opening Balance:</strong> Ksh <?= number_format($openingBalance, 2) ?></p>
        <table id="statementTable" class="table table-striped table-bordered">
          <thead>
            <tr>
              <th>Date</th>
              <th>Description</th>
              <th class="text-end">Debit (In)</th>
              <th class="text-end">Credit (Out)</th>
              <th class="text-end">Balance</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($ledger as $row):
              $date     = htmlspecialchars($row['entry_date']);
              $ref      = htmlspecialchars($row['order_number']);
              $amount   = floatval($row['debit_amount']);
              // Debit: Increase balance (money in)
              $running += $amount;
            ?>
              <!-- Debit row (Purchase) -->
              <tr>
                <td><?= $date ?></td>
                <td>Gas delivered – Order #<?= $ref ?></td>
                <td class="text-end"><?= number_format($amount, 2) ?></td>
                <td class="text-end">–</td>
                <td class="text-end"><?= number_format($running, 2) ?></td>
              </tr>
              <?php
                // Credit: Decrease balance (money out)
                $running -= $amount;
              ?>
              <!-- Credit row (Payment) -->
              <tr>
                <td><?= $date ?></td>
                <td>Paid via M-Pesa – Order #<?= $ref ?></td>
                <td class="text-end">–</td>
                <td class="text-end"><?= number_format($amount, 2) ?></td>
                <td class="text-end"><?= number_format($running, 2) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        <!-- Display Closing Balance -->
        <p class="mt-4"><strong>Closing Balance:</strong> Ksh <?= number_format($running, 2) ?></p>
      </div>
    </main>
  </div>

  <!-- Cart modals -->
  <div id="cartModal" class="modal" tabindex="-1">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Your Cart</h5>
          <button type="button" class="btn-close" id="closeCartBtn"></button>
        </div>
        <div class="modal-body" id="cartModalContent"></div>
        <div class="modal-footer">
          <span>Total: Ksh <strong id="cartModalTotal"></strong></span>
          <button class="btn btn-primary" id="modalCheckoutBtn">Checkout</button>
        </div>
      </div>
    </div>
  </div>
  <div id="emptyCartModal" class="modal" tabindex="-1">
    <div class="modal-dialog modal-sm">
      <div class="modal-content">
        <div class="modal-body">
          <p>Your cart is empty.</p>
          <button class="btn btn-secondary" id="closeEmptyCartBtn">Close</button>
        </div>
      </div>
    </div>
  </div>

  <!-- JS dependencies -->
  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.5/js/jquery.dataTables.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.5/js/dataTables.bootstrap5.min.js"></script>
  <script>
    // Cart functionality
    let cart = JSON.parse(localStorage.getItem('cart')) || { items: [], total: 0 };

    function saveCart() { localStorage.setItem('cart', JSON.stringify(cart)); }
    function updateCartDisplay() {
      document.getElementById('cart-count').textContent = cart.items.length;
    }
    
    function showNotification(msg) {
      let n = document.getElementById('notification');
      if (!n) {
        document.body.insertAdjacentHTML('afterbegin',
          '<div id="notification" style="position:fixed;top:5%;left:50%;transform:translateX(-50%);background:#48bb78;color:#fff;padding:.75rem 1rem;border-radius:.5rem;opacity:0;transition:.3s;z-index:300;"></div>'
        );
        n = document.getElementById('notification');
      }
      n.textContent = msg;
      n.style.opacity = 1;
      setTimeout(() => n.style.opacity = 0, 2000);
    }

    function renderCartModal() {
      const content = document.getElementById('cartModalContent');
      if (!cart.items.length) {
        content.innerHTML = '<p>Your cart is empty.</p>';
      } else {
        const summary = {};
        cart.items.forEach(i => {
          summary[i.product] = summary[i.product] || { price: i.price, qty: 0 };
          summary[i.product].qty++;
        });
        let html = '<ul class="list-disc pl-5">';
        for (let p in summary) {
          html += `<li>${summary[p].qty} x ${p} - Ksh ${summary[p].price}</li>`;
        }
        content.innerHTML = html + '</ul>';
      }
      document.getElementById('cartModalTotal').textContent = cart.total;
    }

    function showEmptyCartModal() {
      document.getElementById('emptyCartModal').style.display = 'block';
    }

    document.getElementById('cartIcon').addEventListener('click', e => {
      e.preventDefault();
      renderCartModal();
      document.getElementById('cartModal').style.display = 'block';
    });
    document.getElementById('closeCartBtn').addEventListener('click', () =>
      document.getElementById('cartModal').style.display = 'none'
    );
    document.getElementById('closeEmptyCartBtn').addEventListener('click', () =>
      document.getElementById('emptyCartModal').style.display = 'none'
    );

    document.getElementById('modalCheckoutBtn').addEventListener('click', () => {
      if (!cart.items.length) return showEmptyCartModal();
      window.location.href = 'checkout.php';
    });

    updateCartDisplay();

    // Profile image upload
    document.getElementById('profileImageInput').addEventListener('change', function(e) {
      const file = e.target.files[0];
      if (file) {
        if (file.size > 5 * 1024 * 1024) {
          alert('Image size should be less than 5MB');
          return;
        }
        if (!file.type.match('image.*')) {
          alert('Please select a valid image file');
          return;
        }
        const formData = new FormData();
        formData.append('profile_image', file);
        const loadingDiv = document.createElement('div');
        loadingDiv.innerHTML = '<div style="position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);background:rgba(0,0,0,0.8);color:white;padding:20px;border-radius:10px;z-index:9999;"><i class="fas fa-spinner fa-spin"></i> Uploading...</div>';
        document.body.appendChild(loadingDiv);
        fetch('upload_profile_image.php', {
          method: 'POST',
          body: formData
        })
        .then(response => response.json())
        .then(data => {
          document.body.removeChild(loadingDiv);
          if (data.success) {
            window.location.reload();
          } else {
            alert('Error uploading image: ' + (data.message || 'Unknown error'));
          }
        })
        .catch(error => {
          document.body.removeChild(loadingDiv);
          alert('Error uploading image: ' + error.message);
        });
      }
    });

    // Delete profile image
    const deleteBtn = document.getElementById('deleteProfileImage');
    if (deleteBtn) {
      deleteBtn.addEventListener('click', function(e) {
        e.preventDefault();
        if (confirm('Are you sure you want to delete your profile picture?')) {
          const loadingDiv = document.createElement('div');
          loadingDiv.innerHTML = '<div style="position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);background:rgba(0,0,0,0.8);color:white;padding:20px;border-radius:10px;z-index:9999;"><i class="fas fa-spinner fa-spin"></i> Deleting...</div>';
          document.body.appendChild(loadingDiv);
          fetch('delete_profile_image.php', {
            method: 'POST'
          })
          .then(response => response.json())
          .then(data => {
            document.body.removeChild(loadingDiv);
            if (data.success) {
              window.location.reload();
            } else {
              alert('Error deleting image: ' + (data.message || 'Unknown error'));
            }
          })
          .catch(error => {
            document.body.removeChild(loadingDiv);
            alert('Error deleting image: ' + error.message);
          });
        }
      });
    }

    $(document).ready(function(){
      $('#statementTable').DataTable({
        paging: true,
        searching: true,
        order: [[0, 'asc']],
        columnDefs: [
          { targets: [2, 3, 4], className: 'text-end' }
        ]
      });
    });
  </script>
</body>
</html>