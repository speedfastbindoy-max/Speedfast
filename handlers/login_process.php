<?php
// handlers/login_process.php - Login with rate limiting
if (session_status() === PHP_SESSION_NONE) session_start();

$is_ajax = isset($_SERVER['HTTP_X_REQUESTED_WITH'])
    && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if ($is_ajax) {
        http_response_code(405);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Use the sign-in form to continue.']);
    } else {
        header('Location: /SPEEDFAST/index.php?page=signin', true, 303);
    }
    exit;
}

require_once __DIR__ . '/../config/db.php';

// Rate limiting for login - max 5 attempts per 15 minutes per session
$login_key = 'login_attempts_' . (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : 'unknown');
$max_attempts = 5;
$lockout_minutes = 15;

if (isset($_SESSION['login_attempts'][$login_key])) {
    $attempts = $_SESSION['login_attempts'][$login_key];
    if ($attempts >= $max_attempts) {
        $first_attempt = $_SESSION['login_first_attempt'][$login_key] ?? time();
        $elapsed = time() - $first_attempt;
        $lockout_seconds = ($lockout_minutes * 60) - $elapsed;
        if ($lockout_seconds > 0) {
            $message = 'Too many login attempts. Please try again in ' . ceil($lockout_seconds / 60) . ' minutes.';
            if ($is_ajax) {
                http_response_code(429);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'message' => $message]);
            } else {
                $_SESSION['login_error'] = $message;
                header('Location: /SPEEDFAST/index.php?page=signin', true, 303);
            }
            exit;
        }
        // Reset after lockout period
        unset($_SESSION['login_attempts'][$login_key]);
        unset($_SESSION['login_first_attempt'][$login_key]);
    }
}
$_SESSION['login_attempts'][$login_key] = ($_SESSION['login_attempts'][$login_key] ?? 0) + 1;
if (!isset($_SESSION['login_first_attempt'][$login_key])) {
    $_SESSION['login_first_attempt'][$login_key] = time();
}

$post_user = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
$post_pass = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

try {
    if ($post_user === '' || $post_pass === '') {
        throw new DomainException('Please enter both username and password.');
    }

    $stmt = $conn->prepare("SELECT user_id, username, password, role FROM users WHERE username = ? LIMIT 1");
    $stmt->bind_param("s", $post_user);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();

    // Verify password (hashes from speedfast_db.sql use bcrypt-style $2y$12$)
    if (!$user || !password_verify($post_pass, $user['password'])) {
        throw new DomainException('Invalid username or password.');
    }

    if (!in_array($user['role'], ['Admin', 'Cashier'], true)) {
        throw new DomainException('This account is not authorized to sign in.');
    }

    // Prevent session fixation and discard any stale pre-login session data.
    session_regenerate_id(true);
    $_SESSION = [];

    // Set session variables from the database, never from client input
    $_SESSION['user_id'] = (int) $user['user_id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['role'] = $user['role'];

    // Clear attempt counter on successful login
    unset($_SESSION['login_attempts'][$login_key]);
    unset($_SESSION['login_first_attempt'][$login_key]);

    // Send staff to the correct landing page after login
    $redirect = ($_SESSION['role'] === 'Admin')
        ? '/SPEEDFAST/modules/accounts/dashboard.php'
        : '/SPEEDFAST/index.php?page=pay';

    if ($is_ajax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => true,
            'redirect' => $redirect
        ]);
    } else {
        header('Location: ' . $redirect, true, 303);
    }
} catch (DomainException $e) {
    if ($is_ajax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ]);
    } else {
        $_SESSION['login_error'] = $e->getMessage();
        header('Location: /SPEEDFAST/index.php?page=signin', true, 303);
    }
} catch (Throwable $e) {
    error_log('[Login Error] ' . $e->getMessage());
    $message = 'Sign-in is temporarily unavailable. Please try again later.';
    if ($is_ajax) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'message' => $message
        ]);
    } else {
        $_SESSION['login_error'] = $message;
        header('Location: /SPEEDFAST/index.php?page=signin', true, 303);
    }
}