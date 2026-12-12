<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Firebase Cloud Messaging (HTTP v1) for the Cooltek Staff app, addressed to the app's Firebase
 * installation ID (message.fid). The server signs in with a service account key (FCM_CREDENTIALS: a file path, or the key file's JSON in base64), gets a one-hour
 * access token, and sends data-only messages so the app decides how to ring.
 *
 * Only Google's fixed addresses are ever called, never one taken from the key file or a request.
 */
class FcmSender implements AppPushSender
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const SEND_URL = 'https://fcm.googleapis.com/v1/projects/%s/messages:send';

    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    private const CACHE_KEY = 'fcm.access_token';

    /** @var array{project_id: string, client_email: string, private_key: string}|false|null */
    private array|false|null $credentials = null;

    public function isConfigured(): bool
    {
        return $this->credentials() !== null;
    }

    public function send(string $token, array $message): string
    {
        $credentials = $this->credentials();

        if ($credentials === null) {
            return 'failed';
        }

        try {
            $response = Http::withToken($this->accessToken($credentials))
                ->timeout(10)
                ->connectTimeout(5)
                ->post(sprintf(self::SEND_URL, rawurlencode($credentials['project_id'])), [
                    'message' => [
                        'fid' => $token,
                        'data' => self::data($message),
                        // Alarms are delivered at once even when the phone is idle, and are useless
                        // after 10 minutes, when the next repeat replaces it. "Stop", "sync" and the
                        // end of a Live Update show nothing, so they go as normal: Google demotes apps
                        // sent urgent messages they hide. A sync (the coming alarms) still matters hours later.
                        'android' => [
                            'priority' => self::showsNothing($message) ? 'NORMAL' : 'HIGH',
                            'ttl' => ($message['type'] ?? null) === 'sync' ? '43200s' : '600s',
                            'collapse_key' => substr(preg_replace('/[^A-Za-z0-9_-]/', '', $message['tag'] ?? 'cooltek'), 0, 32),
                        ],
                    ],
                ]);
        } catch (Throwable $e) {
            Log::warning('App push failed: '.$e->getMessage());

            return 'failed';
        }

        if ($response->successful()) {
            return 'sent';
        }

        if ($response->status() === 401) {
            Cache::forget(self::CACHE_KEY);
        }

        $code = collect($response->json('error.details', []))->pluck('errorCode')->filter()->first();

        if ($response->status() === 404 || $code === 'UNREGISTERED') {
            return 'expired';
        }

        Log::warning('App push failed: HTTP '.$response->status().' '.($code ?? $response->json('error.status', '')));

        return 'failed';
    }

    /** Messages the app acts on without showing anything. */
    private static function showsNothing(array $message): bool
    {
        $type = $message['type'] ?? null;

        return in_array($type, ['stop', 'sync'], true) || ($type === 'live' && ($message['state'] ?? null) === 'end');
    }

    /**
     * Firebase data values must be strings. Only what the app shows goes out: the lock-screen text
     * (the customer's name already masked), the page to open, the signed "On it" link, and for a
     * sync the coming alarms in the same words.
     *
     * @return array<string, string>
     */
    public static function data(array $message): array
    {
        $type = $message['type'] ?? (empty($message['alarm']) ? 'notice' : 'alarm');

        return array_filter([
            'type' => $type,
            'tag' => (string) ($message['tag'] ?? ''),
            'title' => (string) ($message['title'] ?? ''),
            'body' => (string) ($message['body'] ?? ''),
            'url' => (string) ($message['url'] ?? ''),
            'on_it_url' => (string) ($message['onItUrl'] ?? ''),
            'alarms' => (string) ($message['alarms'] ?? ''),
            'state' => (string) ($message['state'] ?? ''),
            'at' => (string) ($message['at'] ?? ''),
        ], fn (string $value): bool => $value !== '');
    }

    /**
     * The service account key, or null when it is missing or not a service account key.
     *
     * @return array{project_id: string, client_email: string, private_key: string}|null
     */
    private function credentials(): ?array
    {
        if ($this->credentials === null) {
            $this->credentials = self::readCredentials((string) config('cooltek.push.app_credentials')) ?? false;
        }

        return $this->credentials ?: null;
    }

    /** @return array{project_id: string, client_email: string, private_key: string}|null */
    public static function readCredentials(string $setting): ?array
    {
        $setting = trim($setting);

        if ($setting === '') {
            return null;
        }

        $json = is_file($setting) ? (string) file_get_contents($setting) : (string) base64_decode($setting, true);
        $key = json_decode($json, true);

        if (! is_array($key) || ($key['type'] ?? '') !== 'service_account') {
            return null;
        }

        foreach (['project_id', 'client_email', 'private_key'] as $field) {
            if (! is_string($key[$field] ?? null) || $key[$field] === '') {
                return null;
            }
        }

        return ['project_id' => $key['project_id'], 'client_email' => $key['client_email'], 'private_key' => $key['private_key']];
    }

    /**
     * A Google access token for sending, kept (encrypted) for 50 of its 60 minutes.
     *
     * @param  array{project_id: string, client_email: string, private_key: string}  $credentials
     */
    private function accessToken(array $credentials): string
    {
        $cached = Cache::get(self::CACHE_KEY);

        if (is_string($cached)) {
            try {
                return Crypt::decryptString($cached);
            } catch (Throwable) {
                Cache::forget(self::CACHE_KEY);
            }
        }

        $response = Http::asForm()->timeout(10)->connectTimeout(5)->post(self::TOKEN_URL, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => self::signedAssertion($credentials),
        ]);

        $token = $response->json('access_token');

        if (! $response->successful() || ! is_string($token) || $token === '') {
            throw new ConnectionException('Google sign-in for push failed (HTTP '.$response->status().').');
        }

        Cache::put(self::CACHE_KEY, Crypt::encryptString($token), now()->addMinutes(50));

        return $token;
    }

    /**
     * The sign-in request: a JWT signed with the service account's private key (RS256).
     *
     * @param  array{project_id: string, client_email: string, private_key: string}  $credentials
     */
    public static function signedAssertion(array $credentials, ?int $now = null): string
    {
        $now ??= time();
        $encode = fn (array $part): string => rtrim(strtr(base64_encode(json_encode($part, JSON_UNESCAPED_SLASHES)), '+/', '-_'), '=');
        $unsigned = $encode(['alg' => 'RS256', 'typ' => 'JWT']).'.'.$encode([
            'iss' => $credentials['client_email'],
            'scope' => self::SCOPE,
            'aud' => self::TOKEN_URL,
            'iat' => $now,
            'exp' => $now + 3600,
        ]);

        $key = openssl_pkey_get_private($credentials['private_key']);

        if ($key === false || ! openssl_sign($unsigned, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new ConnectionException('The push service account key could not sign in.');
        }

        return $unsigned.'.'.rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');
    }
}
