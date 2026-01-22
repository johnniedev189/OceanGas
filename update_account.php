<?php
// update_account.php

ini_set('display_errors', 0);
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');

session_start();
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Not authenticated. Please log in again.']);
    exit;
}

// The path to your connection file is critical. Double-check that it is correct.
$host = 'localhost'; $user = 'root'; $password = ''; $dbname = 'oceangas';
$conn = new mysqli($host, $user, $password, $dbname);
if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);

// 1. Check if the database connection object exists and is valid.
// A common cause of a 500 error is the script failing to include or run connection.php correctly.
if (!isset($conn) || $conn->connect_error) {
    // Log the actual error for your own debugging.
    error_log('Database connection failed: ' . ($conn->connect_error ?? 'Unknown error'));
    // Send a generic message to the user.
    echo json_encode(['success' => false, 'message' => 'Error: Could not connect to the database.']);
    exit;
}

$userId   = (int) $_SESSION['user_id'];
$first    = trim($_POST['first_name']   ?? '');
$last     = trim($_POST['last_name']    ?? '');
$email    = trim($_POST['email']        ?? '');
$phone    = trim($_POST['phone_number'] ?? '');
$password = $_POST['password'] ?? '';

// Validate inputs
if (!$first || !$last || !filter_var($email, FILTER_VALIDATE_EMAIL) || !$phone) {
    echo json_encode(['success' => false, 'message' => 'Please fill in all required fields correctly.']);
    exit;
}

$fields = [];
$params = [];
$types  = '';

// Build the query dynamically
$fields[] = 'F_name = ?';       $types .= 's'; $params[] = $first;
$fields[] = 'L_name = ?';       $types .= 's'; $params[] = $last;
$fields[] = 'Email = ?';        $types .= 's'; $params[] = $email;
$fields[] = 'Phone_number = ?'; $types .= 's'; $params[] = $phone;

if ($password !== '') {
    $fields[] = 'Password = ?';
    $types   .= 's';
    $params[] = password_hash($password, PASSWORD_DEFAULT);
}

// 2. Handle the image upload more safely.
if (!empty($_FILES['profile_image']['tmp_name']) && $_FILES['profile_image']['error'] === UPLOAD_ERR_OK) {
    // Prevent memory errors by checking file size before reading it.
    if ($_FILES['profile_image']['size'] > 5 * 1024 * 1024) { // 5MB limit
        echo json_encode(['success' => false, 'message' => 'Image is too large. Max size is 5MB.']);
        exit;
    }

    $imgData = file_get_contents($_FILES['profile_image']['tmp_name']);
    if ($imgData !== false) {
        $fields[] = 'profile_image = ?';
        $types   .= 'b'; // 'b' is for BLOB
        $params[] = $imgData;
    }
}

if (count($fields) <= 4 && empty($imgData) && $password === '') {
    echo json_encode(['success' => false, 'message' => 'No changes were detected.']);
    exit;
}

// Finalize the SQL query and parameters
$sql = 'UPDATE customers SET ' . implode(', ', $fields) . ' WHERE cust_id = ?';
$types   .= 'i'; // Add the type for the user ID
$params[] = $userId; // Add the user ID as the final parameter

$stmt = $conn->prepare($sql);
if (!$stmt) {
    error_log('DB Prepare Failed: ' . $conn->error);
    echo json_encode(['success' => false, 'message' => 'A server error occurred during statement preparation.']);
    exit;
}

// 3. Use modern argument unpacking (...) for binding parameters.
// This is much safer and cleaner than the old call_user_func_array method.
$stmt->bind_param($types, ...$params);

if ($stmt->execute()) {
    echo json_encode(['success' => true]);
} else {
    error_log('DB Execute Failed: ' . $stmt->error);
    echo json_encode(['success' => false, 'message' => 'Could not update your account information.']);
}

$stmt->close();
$conn->close();
exit;