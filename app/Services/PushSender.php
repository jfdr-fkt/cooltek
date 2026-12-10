<?php

namespace App\Services;

/**
 * Delivers one notification to one phone (a Web Push subscription). WebPushSender does it for real;
 * tests use a fake that records what would be sent.
 */
interface PushSender
{
    /** True when the push services hold keys for this site, so phones can receive alarms. */
    public function isConfigured(): bool;

    /**
     * @param  array{endpoint: string, keys: array{p256dh: string, auth: string}}  $subscription
     * @param  array{title: string, body: string, url: string, tag?: string, alarm?: bool, actions?: list<array{action: string, title: string}>, onItUrl?: string}  $message
     * @return 'sent'|'expired'|'failed' expired: the phone unsubscribed or the browser data was cleared
     */
    public function send(array $subscription, array $message): string;
}
