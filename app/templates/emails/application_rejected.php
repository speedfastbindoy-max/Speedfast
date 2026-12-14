<?php
// app/templates/emails/application_rejected.php - Rejection notification content.
/** @var array<string,mixed> $brand */
/** @var string $reference */
/** @var string $customer_name */
/** @var string $plan_name */
/** @var float $monthly_rate */
/** @var string $decision_date */
/** @var string $remarks */
/** @var string $rejection_reason */
/** @var string $tracking_url */
$e = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
$firstName = trim(explode(' ', $customer_name)[0] ?? $customer_name);
?>
<span style="display:inline-block;padding:6px 10px;border-radius:999px;background:#fff0f2;color:#c7374f;font-size:10px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;">Not approved</span>
<h1 style="margin:16px 0 0;color:#10233f;font-family:'Manrope',Arial,sans-serif;font-size:28px;line-height:1.18;font-weight:800;letter-spacing:-.04em;">An update on your application.</h1>
<p style="margin:12px 0 0;color:#5b6b84;font-size:14px;line-height:1.75;">Hello <?= $e($firstName) ?>, your SPEEDFAST subscription application <strong style="color:#10233f;"><?= $e($reference) ?></strong> was reviewed by our administration team and was <strong style="color:#c7374f;">not approved</strong>.</p>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:22px 0;background:#fff5f6;border:1px solid #f5ccd4;border-radius:14px;">
  <tr>
    <td style="padding:16px 18px;">
      <strong style="display:block;color:#a92b41;font-size:10px;letter-spacing:.08em;text-transform:uppercase;margin-bottom:6px;">Reason provided by the administrator</strong>
      <span style="color:#7d2536;font-size:13px;line-height:1.7;"><?= nl2br($e($rejection_reason)) ?></span>
    </td>
  </tr>
</table>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border:1px solid #e8eef7;border-radius:14px;overflow:hidden;">
  <tr>
    <td style="padding:12px 16px;background:#f7f9fd;color:#8290a5;font-size:10px;font-weight:800;letter-spacing:.07em;text-transform:uppercase;border-bottom:1px solid #e8eef7;">Application details</td>
  </tr>
  <tr>
    <td style="padding:0 16px;">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
        <tr>
          <td style="padding:12px 0;color:#8290a5;font-size:11px;border-bottom:1px solid #f0f4fa;">Reference number</td>
          <td align="right" style="padding:12px 0;color:#10233f;font-size:12px;font-weight:800;border-bottom:1px solid #f0f4fa;"><?= $e($reference) ?></td>
        </tr>
        <tr>
          <td style="padding:12px 0;color:#8290a5;font-size:11px;border-bottom:1px solid #f0f4fa;">Plan requested</td>
          <td align="right" style="padding:12px 0;color:#10233f;font-size:12px;font-weight:800;border-bottom:1px solid #f0f4fa;"><?= $e($plan_name) ?></td>
        </tr>
        <tr>
          <td style="padding:12px 0;color:#8290a5;font-size:11px;border-bottom:1px solid #f0f4fa;">Monthly fee</td>
          <td align="right" style="padding:12px 0;color:#10233f;font-size:12px;font-weight:800;border-bottom:1px solid #f0f4fa;">PHP <?= number_format($monthly_rate, 2) ?> / month</td>
        </tr>
        <tr>
          <td style="padding:12px 0;color:#8290a5;font-size:11px;">Decision date</td>
          <td align="right" style="padding:12px 0;color:#10233f;font-size:12px;font-weight:800;"><?= $e(date('M d, Y g:i A', strtotime($decision_date))) ?></td>
        </tr>
      </table>
    </td>
  </tr>
</table>

<?php if ($remarks !== ''): ?>
<div style="margin:18px 0 0;padding:14px 16px;background:#f7f9fd;border-left:3px solid #2867ee;border-radius:0 12px 12px 0;">
  <strong style="display:block;color:#10233f;font-size:11px;margin-bottom:4px;">Additional administrator remarks</strong>
  <span style="color:#5b6b84;font-size:12px;line-height:1.7;"><?= nl2br($e($remarks)) ?></span>
</div>
<?php endif; ?>

<h2 style="margin:24px 0 10px;color:#10233f;font-family:'Manrope',Arial,sans-serif;font-size:15px;font-weight:800;letter-spacing:-.02em;">What you can do</h2>
<p style="margin:0;color:#5b6b84;font-size:12px;line-height:1.8;">If you believe this decision needs another look, or if you would like to clarify any of the details you submitted, please contact our office. Our team can explain the decision and discuss the available options with you.</p>

<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:26px 0 10px;">
  <tr>
    <td style="border-radius:10px;background:#2867ee;">
      <a href="<?= $e($tracking_url) ?>" style="display:inline-block;padding:13px 22px;color:#ffffff;font-size:12px;font-weight:800;text-decoration:none;border-radius:10px;">View application status &rarr;</a>
    </td>
  </tr>
</table>
<p style="margin:0;color:#96a3b6;font-size:10px;line-height:1.6;">You can review this update using your reference number and registered email address.</p>
