<?php
// app/services/sms/SmsProviderFactory.php - Chooses the configured SMS provider.
// Only the free local simulator is implemented. Real providers can be added later
// without changing the approval workflow.

final class SmsProviderFactory
{
    public static function make(array $config): SmsProviderInterface
    {
        $mode = strtolower(trim((string) ($config['mode'] ?? 'simulator')));
        if ($mode === 'simulator') {
            return new LocalSmsSimulator($config);
        }

        throw new RuntimeException(
            'Unsupported SMS mode "' . $mode . '". Configure a real provider adapter before enabling live SMS.'
        );
    }
}
