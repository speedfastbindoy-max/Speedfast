<?php
// change-password.php - Change the password of the signed-in staff account
if (session_status() === PHP_SESSION_NONE) session_start();

require_once __DIR__ . '/config/csrf.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: /SPEEDFAST/index.php?page=signin');
    exit();
}

require_once __DIR__ . '/config/db.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
        !is_string($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $error = 'Security token expired. Refresh the page and try again.';
    } else {
        $current_pass = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
        $new_pass = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
        $confirm_pass = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';

        // Validate inputs
        if ($current_pass === '' || $new_pass === '' || $confirm_pass === '') {
            $error = 'All fields are required.';
        } elseif ($new_pass !== $confirm_pass) {
            $error = 'New passwords do not match.';
        } elseif (strlen($new_pass) < 8) {
            $error = 'New password must be at least 8 characters.';
        } else {
            try {
                // Verify current password
                $userId = (int) $_SESSION['user_id'];
                $stmt = $conn->prepare("SELECT password FROM users WHERE user_id = ? LIMIT 1");
                $stmt->bind_param('i', $userId);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$row) {
                    $error = 'User not found.';
                } elseif (!password_verify($current_pass, $row['password'])) {
                    $error = 'Current password is incorrect.';
                } else {
                    // Update password
                    $newHashed = password_hash($new_pass, PASSWORD_DEFAULT);
                    $stmt = $conn->prepare("UPDATE users SET password = ?, password_changed = 1 WHERE user_id = ?");
                    $stmt->bind_param('si', $newHashed, $userId);
                    $stmt->execute();
                    $stmt->close();

                    $success = 'Password updated successfully.';
                    unset($_SESSION['password_must_change']);
                    rotate_csrf_token();
                    session_regenerate_id(true);
                }
            } catch (Throwable $e) {
                error_log('[RaySirPay password change] ' . $e->getMessage());
                $error = 'Failed to update password. Please try again.';
            }
        }
    }
}

$backUrl = (($_SESSION['role'] ?? '') === 'Admin')
    ? '/SPEEDFAST/modules/accounts/dashboard.php'
    : '/SPEEDFAST/index.php?page=pay';

$page_title = 'Change password | RaySirPay';
$page_description = 'Update the password for your RaySirPay staff account.';
$page_robots = 'noindex,nofollow';
$needs_sweetalert = false;

include __DIR__ . '/src/header.php';
?>
<main id="main-content" class="sf-page">
  <div class="sf-page-inner">
    <div class="sf-auth-card sf-reveal">
      <div class="sf-page-heading">
        <div>
          <span class="sf-eyebrow">Account security</span>
          <h1>Change password</h1>
          <p>Choose a new password for your signed-in staff account. Use at least eight characters, and do not reuse a password from another service.</p>
        </div>
      </div>

      <section class="sf-panel" aria-labelledby="password-heading">
        <div class="sf-panel-heading">
          <div>
            <h2 id="password-heading" class="sf-panel-title">Password details</h2>
            <p class="sf-panel-subtitle">You will stay signed in after the update.</p>
          </div>
        </div>

        <?php if ($error !== ''): ?>
          <div class="sf-inline-alert error" role="alert"><span aria-hidden="true">!</span><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <?php if ($success !== ''): ?>
          <div class="sf-inline-alert success" role="status"><span aria-hidden="true">✓</span><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>

        <form method="POST" class="sf-apply-form">
          <?= csrf_field() ?>

          <div class="sf-field">
            <label for="current_password">Current password <span class="sf-required" aria-hidden="true">*</span></label>
            <div class="sf-password-wrap">
              <input type="password" id="current_password" name="current_password" placeholder="Enter your current password"
                     autocomplete="current-password" required>
              <button type="button" class="sf-password-toggle" data-password-toggle="current_password" data-label-show="Show" data-label-hide="Hide">Show</button>
            </div>
          </div>

          <div class="sf-field">
            <label for="new_password">New password <span class="sf-required" aria-hidden="true">*</span></label>
            <div class="sf-password-wrap">
              <input type="password" id="new_password" name="new_password" placeholder="Enter a new password"
                     autocomplete="new-password" minlength="8" required>
              <button type="button" class="sf-password-toggle" data-password-toggle="new_password" data-label-show="Show" data-label-hide="Hide">Show</button>
            </div>
            <small class="sf-field-hint">At least 8 characters.</small>
          </div>

          <div class="sf-field">
            <label for="confirm_password">Confirm new password <span class="sf-required" aria-hidden="true">*</span></label>
            <div class="sf-password-wrap">
              <input type="password" id="confirm_password" name="confirm_password" placeholder="Re-enter the new password"
                     autocomplete="new-password" minlength="8" required>
              <button type="button" class="sf-password-toggle" data-password-toggle="confirm_password" data-label-show="Show" data-label-hide="Hide">Show</button>
            </div>
          </div>

          <div class="sf-form-actions">
            <a href="<?= htmlspecialchars($backUrl, ENT_QUOTES, 'UTF-8') ?>" class="sf-btn sf-btn-ghost">Back to workspace</a>
            <button type="submit" class="sf-btn sf-btn-primary">Update password</button>
          </div>
        </form>
      </section>
    </div>
  </div>
</main>
<?php include __DIR__ . '/src/footer.php'; ?>
