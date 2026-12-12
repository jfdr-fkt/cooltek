<?php

namespace App\Services;

/**
 * Delivers one message to the Cooltek Staff Android app on one phone (its Firebase installation
 * ID). The app rings job alarms itself: on the alarm volume, over the lock screen, until someone
 * answers.
 * FcmSender does it for real; tests use a fake that records what would be sent.
 */
interface AppPushSender
{
    /** True when the server holds a Firebase service account key, so the app can be reached. */
    public function isConfigured(): bool;

    /**
     * The type says what the app does: alarm rings, notice is a plain notification, stop silences
     * the alarm with the same tag (someone answered), sync replaces the coming alarms the phone
     * keeps (alarms: their JSON list), live shows or ends a job someone is on as a Live Update
     * (state: coming or working, at: its start, in ms; or end). Without a type, alarm => true means alarm.
     *
     * @param  array{type?: 'alarm'|'notice'|'stop'|'sync'|'live', title?: string, body?: string, url?: string, tag?: string, alarm?: bool, onItUrl?: string, alarms?: string, state?: 'coming'|'working'|'end', at?: int}  $message
     * @return 'sent'|'expired'|'failed' expired: the app was uninstalled or its data cleared
     */
    public function send(string $token, array $message): string;
}
