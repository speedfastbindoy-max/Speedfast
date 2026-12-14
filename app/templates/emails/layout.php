<?php
// app/templates/emails/layout.php - Shared responsive SPEEDFAST email shell.
/** @var array<string,mixed> $brand */
/** @var string $emailTitle */
/** @var string $preheader */
/** @var string $emailContent */
$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
$supportEmail = (string) ($brand['support_email'] ?? '');
$supportPhone = (string) ($brand['support_phone'] ?? '');
$appUrl = (string) ($brand['app_url'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="x-apple-disable-message-reformatting">
  <title><?= $escape($emailTitle) ?></title>
</head>
<body style="margin:0;padding:0;background:#eef3fa;color:#10233f;font-family:'DM Sans',Arial,Helvetica,sans-serif;-webkit-font-smoothing:antialiased;">
  <div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;"><?= $escape($preheader) ?></div>
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#eef3fa;">
    <tr>
      <td align="center" style="padding:30px 12px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:640px;width:100%;background:#ffffff;border-radius:20px;overflow:hidden;box-shadow:0 12px 40px rgba(16,35,63,.10);">
          <tr>
            <td style="background:#102958;padding:24px 30px;">
              <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                <tr>
                  <td style="vertical-align:middle;">
                    <span style="display:inline-block;width:40px;height:40px;border-radius:12px;background:#f5b544;color:#102958;font-size:23px;font-weight:800;line-height:40px;text-align:center;vertical-align:middle;">&#9889;</span>
                    <span style="display:inline-block;margin-left:11px;vertical-align:middle;">
                      <span style="display:block;color:#ffffff;font-family:'Manrope',Arial,sans-serif;font-size:20px;font-weight:800;letter-spacing:-.02em;line-height:1.1;"><?= $escape((string) ($brand['name'] ?? 'SPEEDFAST')) ?></span>
                      <span style="display:block;margin-top:3px;color:#b9c9e8;font-size:10px;font-weight:600;letter-spacing:.1em;text-transform:uppercase;"><?= $escape((string) ($brand['legal_name'] ?? 'SpeedFast Bindoy')) ?></span>
                    </span>
                  </td>
                  <td align="right" style="color:#b9c9e8;font-size:10px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;vertical-align:middle;">Application update</td>
                </tr>
              </table>
            </td>
          </tr>
          <tr>
            <td style="padding:34px 30px 10px;">
              <?= $emailContent ?>
            </td>
          </tr>
          <tr>
            <td style="padding:8px 30px 34px;">
              <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-top:1px solid #e8eef7;">
                <tr>
                  <td style="padding-top:20px;color:#687891;font-size:12px;line-height:1.7;">
                    Need help? Contact us at <a href="mailto:<?= $escape($supportEmail) ?>" style="color:#2867ee;text-decoration:none;font-weight:700;"><?= $escape($supportEmail) ?></a>
                    or <a href="tel:<?= $escape(preg_replace('/[^\d+]/', '', $supportPhone) ?? '') ?>" style="color:#2867ee;text-decoration:none;font-weight:700;"><?= $escape($supportPhone) ?></a>.<br>
                    <?= $escape((string) ($brand['office_hours'] ?? '')) ?>
                  </td>
                </tr>
                <tr>
                  <td style="padding-top:18px;color:#96a3b6;font-size:10px;line-height:1.6;">
                    This is an automated service message from <?= $escape((string) ($brand['name'] ?? 'SPEEDFAST')) ?>. Please do not reply directly to this email.
                    <?php if ($appUrl !== ''): ?>
                    <br><a href="<?= $escape($appUrl) ?>" style="color:#8290a5;text-decoration:underline;"><?= $escape($appUrl) ?></a>
                    <?php endif; ?>
                  </td>
                </tr>
              </table>
            </td>
          </tr>
        </table>
        <p style="max-width:560px;margin:16px auto 0;color:#96a3b6;font-size:10px;line-height:1.6;text-align:center;">SPEEDFAST subscription applications are reviewed by authorized administrators. Application approval is separate from internet service activation.</p>
      </td>
    </tr>
  </table>
</body>
</html>
