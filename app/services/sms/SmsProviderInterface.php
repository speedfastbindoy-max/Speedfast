<?php
// app/services/sms/SmsProviderInterface.php - Contract for future real SMS providers.

interface SmsProviderInterface
{
    /**
     * @return array{success:bool,simulated:bool,provider:string,provider_message_id:?string,error:?string}
     */
    public function send(string $to, string $message): array;

    public function name(): string;
}
