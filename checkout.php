<?php
session_start();
require_once 'includes/db.php'; // creates $conn

// Prevent re‐checkout after order
if (!empty($_SESSION['order_placed'])) {
    // Instead of blocking, clear the flag so user can start a new order
    unset($_SESSION['order_placed']);
    // Optionally, you can also clear the cart here if you store it in session
    // unset($_SESSION['cart']);
    // Redirect to shop to start a new order
    header('Location: shop.php');
    exit;
}

// Require login
if (empty($_SESSION['user_id'])) {
    header("Location: customer/login.php");
    exit;
}
$user_id = $_SESSION['user_id'];

// Fetch customer info
$stmt = $conn->prepare("SELECT F_name, L_name, Email, Phone_number, credit_limit, credit_terms, current_balance, credit_status FROM customers WHERE cust_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$stmt->bind_result($F_name, $L_name, $billing_email, $billing_phone, $credit_limit, $credit_terms, $current_balance, $credit_status);
$stmt->fetch();
$stmt->close();

$billing_name = trim("$F_name $L_name");
$available_credit = $credit_limit - $current_balance;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Checkout – OceanGas Enterprise</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body { background: #f8f9fa; font-family: 'Segoe UI', sans-serif; }
    .card { border: none; border-radius: 10px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
    .card-header { background: #007bff; color: #fff; border-top-left-radius: 10px; border-top-right-radius: 10px; }
  </style>
</head>
<body class="bg-light">
  <nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow mb-4">
    <div class="container">
      <a class="navbar-brand d-flex align-items-center" href="shop.php">
        <img src="images/logo.png" alt="Logo" height="50" class="me-2">
        <span class="fw-bold">OceanGas Enterprise</span>
      </a>
      <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav">
        <span class="navbar-toggler-icon"></span>
      </button>
      <div class="collapse navbar-collapse" id="nav">
        <ul class="navbar-nav ms-auto"><li class="nav-item"><a class="nav-link" href="shop.php">Back to Shop</a></li></ul>
      </div>
    </div>
  </nav>

  <div class="container mb-5">
    <div class="row justify-content-center">
      <div class="col-lg-8">
        <div class="card">
          <div class="card-header text-center"><h2>Billing & Delivery Details</h2></div>
          <div class="card-body">
            <form action="place_order.php" method="POST" id="checkoutForm">
              <!-- Billing -->
              <h4 class="section-title">Billing Details</h4>
              <div class="mb-3">
                <label class="form-label" for="billing_name">Name</label>
                <input type="text" id="billing_name" name="billing_name" class="form-control"
                       value="<?=htmlspecialchars($billing_name)?>" required>
              </div>
              <div class="mb-3">
                <label class="form-label" for="billing_email">Email</label>
                <input type="email" id="billing_email" name="billing_email" class="form-control"
                       value="<?=htmlspecialchars($billing_email)?>" required>
              </div>
              <div class="mb-3">
                <label class="form-label" for="billing_phone">Phone</label>
                <input type="tel" id="billing_phone" name="billing_phone" class="form-control"
                       value="<?=htmlspecialchars($billing_phone)?>" required>
              </div>

              <!-- Delivery -->
              <h4 class="section-title">Delivery Details</h4>
              <div class="mb-3">
                <label class="form-label" for="delivery_address">County</label>
                <select id="delivery_address" name="delivery_address" class="form-select" required>
                  <option value="">Select your county</option>
                  <?php 
                    $counties = ['Nairobi','Mombasa','Kisumu','Nakuru','Eldoret','Thika','Limuru','Machakos','Naivasha','Nyeri'];
                    foreach($counties as $c) {
                      echo "<option value=\"$c\">$c</option>";
                    }
                  ?>
                </select>
              </div>
              <div class="mb-3">
                <label class="form-label" for="apartmentNumber">Apt/House No. (Optional)</label>
                <input type="text" id="apartmentNumber" name="apartmentNumber" class="form-control">
              </div>

              <!-- Cart Summary -->
              <h4 class="section-title">Cart Summary</h4>
              <div id="cart-summary" class="border rounded p-3 mb-3"></div>
              <input type="hidden" name="cart" id="cartData">

              <p>Delivery fee of Ksh 200 (up to 5km; extra beyond). Payment required before delivery.</p>
              <div class="alert alert-success text-center">M‑PESA ONLY</div>

              <!-- Credit & Payment -->
              <div class="mb-4">
                <div class="alert alert-info text-center">
                  <strong>Credit available:</strong> Ksh <?=number_format($available_credit,2)?>
                </div>
                <label class="form-label">Payment Method</label>
                <div class="form-check form-check-inline">
                  <input class="form-check-input" type="radio" name="payment_method" id="mpesaOption" value="MPESA" checked>
                  <label class="form-check-label" for="mpesaOption">M‑PESA</label>
                </div>
                <?php if ($credit_status === 'approved'): ?>
                  <div class="form-check form-check-inline">
                    <input class="form-check-input" type="radio" name="payment_method" id="creditOption" value="CREDIT">
                    <label class="form-check-label" for="creditOption">Buy Now, Pay Later</label>
                  </div>
                  <div id="creditWarning" class="text-danger mt-2" style="display:none;"></div>
                <?php endif; ?>
              </div>

              <div class="d-grid">
                <button type="submit" class="btn btn-primary btn-lg" id="placeOrderBtn">Place Order</button>
              </div>
            </form>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- JS: Bootstrap, SweetAlert -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

  <script>
  (function(){
    // Load cart from localStorage
    let raw = localStorage.getItem('cart');
    let cart = [];
    let parsingFailed = false;
    try {
      let parsed = JSON.parse(raw);
      cart = Array.isArray(parsed) ? parsed : (parsed.items || []);
    } catch(e) {
      parsingFailed = true;
    }

    // Populate hidden input
    document.getElementById('cartData').value = JSON.stringify(cart);

    // Build summary
    let summaryEl = document.getElementById('cart-summary');
    let placeOrderBtn = document.getElementById('placeOrderBtn');
    let total = 0;

    if (parsingFailed) {
      summaryEl.innerHTML = '<p>Invalid cart data. Please <a href="shop.php">return to the shop</a> and try again.</p>';
      placeOrderBtn.disabled = true;
      placeOrderBtn.textContent = 'Invalid Cart';
    } else if (cart.length === 0) {
      summaryEl.innerHTML = '<p>Your cart is empty. <a href="shop.php">Go back to shop</a></p>';
      placeOrderBtn.disabled = true;
      placeOrderBtn.textContent = 'Cart is Empty';
    } else {
      let map = {};
      cart.forEach(item => {
        let name = item.product_name || item.name || 'Unnamed';
        let qty = parseInt(item.quantity || 1, 10);
        let price = parseFloat(item.price || 0);
        if (!map[name]) map[name] = { qty: 0, sum: 0 };
        map[name].qty += qty;
        map[name].sum += price * qty;
        total += price * qty;
      });
      let html = '<ul class="list-group mb-3">';
      for (let name in map) {
        html += `<li class="list-group-item d-flex justify-content-between">
                   ${map[name].qty} × ${name}
                   <span>Ksh ${map[name].sum.toLocaleString()}</span>
                 </li>`;
      }
      html += '</ul><h5 class="text-end">Total: Ksh ' + total.toLocaleString() + '</h5>';
      summaryEl.innerHTML = html;
      placeOrderBtn.disabled = false;
      placeOrderBtn.textContent = 'Place Order';
    }

    // Credit logic
    let creditOption = document.getElementById('creditOption');
    let creditWarning = document.getElementById('creditWarning');
    let available = <?=json_encode($available_credit)?>;
    if (creditOption && total > available) {
      creditOption.disabled = true;
      creditWarning.style.display = 'block';
      creditWarning.textContent = 'Credit limit exceeded — please pay outstanding balance first.';
    }

    // Pay‑on‑account confirmation
    document.getElementById('checkoutForm').addEventListener('submit', function(e){
      if (creditOption && creditOption.checked) {
        e.preventDefault();
        Swal.fire({
          title: 'Confirm Pay on Account',
          text: 'You must pay within your terms. Continue?',
          icon: 'info',
          showCancelButton: true,
          confirmButtonText: 'Yes, Place Order'
        }).then(res => {
          if (res.isConfirmed) this.submit();
        });
      }
    });
  })();
  </script>
</body>
</html>