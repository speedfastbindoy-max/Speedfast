<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../config/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: /SPEEDFAST/index.php?page=subscribe");
    exit();
}

require_once __DIR__ . '/../config/db.php';

if (!isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
    !is_string($_POST['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    $_SESSION['error_msg'] = "Security violation. Please refresh and try again.";
    header("Location: /SPEEDFAST/index.php?page=subscribe");
    exit();
}

$full_name  = post_string('full_name');
$contact_no = post_string('contact_no');
$email      = strtolower(post_string('email'));
$address    = post_string('address');
$birthdate  = post_string('birthdate');
$service_id = filter_input(INPUT_POST, 'service_id', FILTER_VALIDATE_INT);

$errors = [];

foreach (['full_name' => $full_name, 'contact_no' => $contact_no, 'email' => $email,
          'address' => $address, 'birthdate' => $birthdate] as $field => $val) {
    if ($val === '') $errors[] = ucfirst(str_replace('_', ' ', $field)) . " is required.";
}

if ($full_name  && !preg_match("/^[\p{L}\s'\-\.]{1,100}$/u", $full_name))
    $errors[] = "Full name contains invalid characters or exceeds 100 characters.";

if ($email      && !filter_var($email, FILTER_VALIDATE_EMAIL))
    $errors[] = "Please provide a valid email address.";
elseif ($email && strlen($email) > 100)
    $errors[] = "Email address must not exceed 100 characters.";

if ($contact_no && !preg_match('/^09\d{9}$/', $contact_no))
    $errors[] = "Contact number must be 11 digits starting with 09.";

if (strlen($address) > 255)
    $errors[] = "Address must not exceed 255 characters.";

if (!$service_id || $service_id <= 0)
    $errors[] = "Please select a valid service plan.";

if ($birthdate) {
    $dob   = DateTime::createFromFormat('Y-m-d', $birthdate);
    $today = new DateTime('today');
    if (!$dob || $dob->format('Y-m-d') !== $birthdate)
        $errors[] = "Invalid birthdate format.";
    elseif ($dob > $today)
        $errors[] = "Birthdate cannot be in the future.";
    else {
        $age = $dob->diff($today)->y;
        if ($age < 18)       $errors[] = "You must be at least 18 years old to apply.";
        elseif ($age > 120)  $errors[] = "Please enter a valid birthdate.";
    }
}

if (empty($errors)) {
    $checks = [
        ["SELECT service_id FROM services WHERE service_id = ? LIMIT 1", "i", $service_id,  "The selected service plan does not exist.",   false],
        ["SELECT customer_id FROM customers WHERE email = ? LIMIT 1", "s", $email,        "This email is already registered.",           true],
        ["SELECT customer_id FROM customers WHERE contact_no = ? LIMIT 1", "s", $contact_no,   "This contact number is already registered.",  true],
    ];

    foreach ($checks as [$query, $type, $value, $msg, $shouldBeEmpty]) {
        $stmt = $conn->prepare($query);
        $stmt->bind_param($type, $value);
        $stmt->execute();
        $found = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        if ($shouldBeEmpty && $found)   $errors[] = $msg;
        if (!$shouldBeEmpty && !$found) $errors[] = $msg;
    }
}

if (!empty($errors)) {
    $_SESSION['error_msg'] = implode("\n", $errors);
    $_SESSION['form_data'] = compact('full_name', 'contact_no', 'email', 'address', 'birthdate')
                             + ['service_id' => is_scalar($_POST['service_id'] ?? null) ? (string) $_POST['service_id'] : ''];
    header("Location: /SPEEDFAST/index.php?page=subscribe");
    exit();
}

$conn->begin_transaction();

try {
    $stmt = $conn->prepare("INSERT INTO customers (full_name, address, contact_no, email, birthdate) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("sssss", $full_name, $address, $contact_no, $email, $birthdate);
    $stmt->execute();
    $customer_id = $conn->insert_id;
    $stmt->close();

    $account_no = null;
    for ($i = 0; $i < 5; $i++) {
        $candidate = "ACC-" . date('Y') . "-" . str_pad(mt_rand(1, 99999), 5, '0', STR_PAD_LEFT);
        $stmt = $conn->prepare("SELECT account_id FROM accounts WHERE account_number = ? LIMIT 1");
        $stmt->bind_param("s", $candidate);
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        if (!$exists) { $account_no = $candidate; break; }
    }
    if (!$account_no) throw new Exception("Failed to generate a unique account number.");

    $stmt = $conn->prepare("INSERT INTO accounts (customer_id, service_id, account_number, start_date, status, application_status, submitted_at) VALUES (?, ?, ?, ?, 'Pending', 'Pending', NOW())");
    $stmt->bind_param("iiss", $customer_id, $service_id, $account_no, date('Y-m-d'));
    $stmt->execute();
    $account_id = $conn->insert_id;
    $stmt->close();

    $billing_day = min((int)date('d'), 28);
    $stmt = $conn->prepare("INSERT INTO billing_schedules (account_id, billing_day) VALUES (?, ?)");
    $stmt->bind_param("ii", $account_id, $billing_day);
    $stmt->execute();
    $stmt->close();

    $conn->commit();
    unset($_SESSION['form_data']);

    // Open a read-only tracking session so the customer can see the new
    // application immediately without creating a second password system.
    session_regenerate_id(true);
    $_SESSION['customer_portal'] = [
        'customer_id' => (int) $customer_id,
        'account_id' => (int) $account_id,
        'reference' => $account_no,
        'verified_at' => time(),
        'last_seen' => time(),
    ];
    $_SESSION['track_success'] = "Application submitted successfully. Your reference number is $account_no. Keep it safe — you will need it, together with your registered email address, to view your application status again.";
    header("Location: /SPEEDFAST/index.php?page=track");
    exit();
} catch (Throwable $e) {
    try { $conn->rollback(); } catch (Throwable $ignored) {}
    error_log("[Subscribe Error] " . $e->getMessage() . " | " . date('Y-m-d H:i:s'));
    $_SESSION['error_msg'] = "An internal error occurred. Please try again later.";
    header("Location: /SPEEDFAST/index.php?page=subscribe");
    exit();
}