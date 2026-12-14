<?php
// app/services/MailService.php - PHPMailer wrapper using the existing Gmail SMTP
// configuration. No additional mail library or SMTP configuration is created.

require_once __DIR__ . '/../../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;

final class MailService
{
    public function __construct(private array $config)
    {
    }

    /**
     * @return array{success:bool,provider:string,provider_message_id:?string,error:?string}
     */
    public function send(string $to, string $subject, string $html, string $altBody = ''): array
    {
        $to = trim($to);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return [
                'success' => false,
                'provider' => 'gmail_smtp',
                'provider_message_id' => null,
                'error' => 'The customer does not have a valid email address on file.',
            ];
        }

        $required = ['host', 'port', 'username', 'password', 'from_email', 'from_name'];
        foreach ($required as $key) {
            if (!isset($this->config[$key]) || trim((string) $this->config[$key]) === '') {
                return [
                    'success' => false,
                    'provider' => 'gmail_smtp',
                    'provider_message_id' => null,
                    'error' => 'Mail configuration is incomplete: ' . $key . '.',
                ];
            }
        }

        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = (string) $this->config['host'];
            $mail->Port = (int) $this->config['port'];
            $mail->SMTPAuth = true;
            $mail->Username = (string) $this->config['username'];
            $mail->Password = (string) $this->config['password'];
            $mail->SMTPSecure = ((string) ($this->config['encryption'] ?? 'tls')) === 'ssl'
                ? PHPMailer::ENCRYPTION_SMTPS
                : PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Timeout = 15;
            $mail->SMTPDebug = 0;
            $mail->CharSet = 'UTF-8';
            $mail->XMailer = 'SPEEDFAST Mailer';

            $mail->setFrom((string) $this->config['from_email'], (string) $this->config['from_name']);
            $mail->addReplyTo((string) $this->config['from_email'], (string) $this->config['from_name']);
            $mail->addAddress($to);

            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $html;
            $mail->AltBody = $altBody !== '' ? $altBody : trim(strip_tags($html));

            $mail->send();
            $messageId = $mail->getLastMessageID();

            return [
                'success' => true,
                'provider' => 'gmail_smtp',
                'provider_message_id' => $messageId !== '' ? $messageId : null,
                'error' => null,
            ];
        } catch (Throwable $e) {
            $error = trim((string) $mail->ErrorInfo);
            if ($error === '') {
                $error = $e->getMessage();
            }
            return [
                'success' => false,
                'provider' => 'gmail_smtp',
                'provider_message_id' => null,
                'error' => self::truncate($error, 950),
            ];
        }
    }

    private static function truncate(string $value, int $length): string
    {
        return function_exists('mb_substr')
            ? mb_substr($value, 0, $length)
            : substr($value, 0, $length);
    }
}
