<?php

namespace App\Services;

use GuzzleHttp\Client;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Web Push with VAPID keys (minishlink/web-push). The message is encrypted for the phone, so the
 * push service (Google, Mozilla, Apple, Microsoft) carries it without being able to read it.
 */
class WebPushSender implements PushSender
{
    private ?WebPush $webPush = null;

    public function isConfigured(): bool
    {
        return filled(config('cooltek.push.public_key')) && filled(config('cooltek.push.private_key'));
    }

    public function send(array $subscription, array $message): string
    {
        if (! $this->isConfigured() || ! self::allowedEndpoint($subscription['endpoint'])) {
            return 'failed';
        }

        try {
            $report = $this->webPush()->sendOneNotification(
                Subscription::create([
                    'endpoint' => $subscription['endpoint'],
                    'publicKey' => $subscription['keys']['p256dh'],
                    'authToken' => $subscription['keys']['auth'],
                ]),
                json_encode($message, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                // An alarm is urgent and useless after 10 minutes (the next repeat replaces it).
                ['TTL' => 600, 'urgency' => 'high', 'topic' => substr(preg_replace('/[^A-Za-z0-9_-]/', '', $message['tag'] ?? 'cooltek'), 0, 32)],
            );
        } catch (Throwable $e) {
            Log::warning('Push failed: '.$e->getMessage());

            return 'failed';
        }

        if ($report->isSuccess()) {
            return 'sent';
        }

        return $report->isSubscriptionExpired() ? 'expired' : 'failed';
    }

    /** Only the browsers' own push services: https and a known host (see cooltek.push.hosts). */
    public static function allowedEndpoint(string $endpoint): bool
    {
        $parts = parse_url($endpoint);

        if (($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['port']) || isset($parts['user'])) {
            return false;
        }

        $host = strtolower($parts['host']);

        foreach ((array) config('cooltek.push.hosts') as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.'.$allowed)) {
                return true;
            }
        }

        return false;
    }

    private function webPush(): WebPush
    {
        return $this->webPush ??= new WebPush(
            ['VAPID' => [
                'subject' => rtrim((string) config('app.url'), '/') ?: 'https://cooltek.example',
                'publicKey' => config('cooltek.push.public_key'),
                'privateKey' => config('cooltek.push.private_key'),
            ]],
            // A slow push service must not hold up the next alarms (they run every minute).
            client: new Client(['timeout' => 10, 'connect_timeout' => 5]),
            logger: app(LoggerInterface::class),
        );
    }
}
