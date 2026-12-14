<?php
// app/services/SmsService.php - SMS delivery facade.

require_once __DIR__ . '/sms/SmsProviderInterface.php';
require_once __DIR__ . '/sms/LocalSmsSimulator.php';
require_once __DIR__ . '/sms/SmsProviderFactory.php';

final class SmsService
{
    private SmsProviderInterface $provider;

    public function __construct(array $config)
    {
        $this->provider = SmsProviderFactory::make($config);
    }

    /**
     * @return array{success:bool,simulated:bool,provider:string,provider_message_id:?string,error:?string}
     */
    public function send(string $to, string $message): array
    {
        return $this->provider->send($to, $message);
    }

    public function isSimulator(): bool
    {
        return $this->provider instanceof LocalSmsSimulator;
    }

    public function providerName(): string
    {
        return $this->provider->name();
    }
}
