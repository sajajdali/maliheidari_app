<?php

namespace App\Services\AI;

use App\Domain\Billing\Models\Setting;

/**
 * Builds a Guzzle/cURL SOCKS5 proxy URL from encrypted admin settings.
 * Used for all outbound OpenAI HTTP calls when SOCKS is enabled.
 */
class AiSocksProxy
{
    /**
     * @return array{
     *   enabled: bool,
     *   host: string,
     *   port: int|null,
     *   username: string,
     *   has_password: bool
     * }
     */
    public static function settingsSnapshot(): array
    {
        $enabled = filter_var(Setting::getValue('ai.socks_enabled', false), FILTER_VALIDATE_BOOLEAN);
        $host = trim((string) Setting::getValue('ai.socks_host', ''));
        $portRaw = Setting::getValue('ai.socks_port', null);
        $port = is_numeric($portRaw) ? (int) $portRaw : null;
        $username = (string) (Setting::getValue('ai.socks_username', '') ?? '');

        return [
            'enabled' => $enabled,
            'host' => $host,
            'port' => $port && $port > 0 ? $port : null,
            'username' => $username,
            'has_password' => Setting::hasSecret('ai.socks_password'),
        ];
    }

    /**
     * socks5h URL (DNS resolved through the proxy) or null when disabled / incomplete.
     */
    public static function proxyUrl(): ?string
    {
        $snap = self::settingsSnapshot();
        if (! $snap['enabled'] || $snap['host'] === '' || $snap['port'] === null) {
            return null;
        }

        $auth = '';
        $user = trim($snap['username']);
        $pass = (string) (Setting::getValue('ai.socks_password', '') ?? '');
        if ($user !== '' || $pass !== '') {
            $auth = rawurlencode($user).':'.rawurlencode($pass).'@';
        }

        // socks5h = resolve hostnames via the SOCKS proxy (correct for VPN egress)
        return sprintf('socks5h://%s%s:%d', $auth, $snap['host'], $snap['port']);
    }
}
