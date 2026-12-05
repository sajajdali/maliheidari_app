<?php

namespace App\Services\Sms;

interface SmsClientInterface
{
    /**
     * Send using an approved template/pattern name and positional string parameters.
     *
     * @param  array<int, string>  $params  0-indexed positional params matching %param1%, %param2%, ...
     * @return array{ok:bool, provider:string, provider_id:?string, http_status:?int, is_sandbox:bool, request_payload:array<string,mixed>, error:?string}
     */
    public function sendPattern(string $mobile, string $templateName, array $params): array;

    /**
     * @return array{status:string}
     */
    public function checkDelivery(string $providerId): array;

    public function providerName(): string;
}
