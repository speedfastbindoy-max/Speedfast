<?php
// app/services/sms/LocalSmsSimulator.php - Development-only SMS simulator.
// It never contacts an SMS gateway and never claims delivery.

final class LocalSmsSimulator implements SmsProviderInterface
{
    public function __construct(private array $config)
    {
    }

    public function name(): string
    {
        return 'local_simulator';
    }

    public function send(string $to, string $message): array
    {
        $digits = preg_replace('/\D+/', '', $to) ?? '';
        if (!preg_match('/^09\d{9}$/', $digits)) {
            return [
                'success' => false,
                'simulated' => true,
                'provider' => $this->name(),
                'provider_message_id' => null,
                'error' => 'The customer does not have a valid mobile number on file.',
            ];
        }

        $messageId = 'SIM-' . date('YmdHis') . '-' . bin2hex(random_bytes(4));
        $maskedPhone = substr($digits, 0, 4) . str_repeat('*', 5) . substr($digits, -2);
        $logPath = (string) ($this->config['log_path'] ?? '');
        if ($logPath !== '') {
            $directory = dirname($logPath);
            if (!is_dir($directory)) {
                @mkdir($directory, 0775, true);
            }
            $entry = [
                'time' => date('c'),
                'provider' => $this->name(),
                'message_id' => $messageId,
                'to' => $maskedPhone,
                'status' => 'simulated',
                'message' => $message,
            ];
            @file_put_contents(
                $logPath,
                json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL,
                FILE_APPEND | LOCK_EX
            );
        }

        return [
            'success' => true,
            'simulated' => true,
            'provider' => $this->name(),
            'provider_message_id' => $messageId,
            'error' => null,
        ];
    }
}
