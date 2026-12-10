<?php

namespace App\Enums;

/**
 * One alarm to one person. Pending: shown on the dashboard but not delivered to a phone (no phone
 * set up, or the push failed). Sent: delivered to the phone. Acknowledged: someone answered.
 */
enum ReminderStatus: string
{
    case Pending = 'pending';
    case Sent = 'sent';
    case Acknowledged = 'acknowledged';
    case Snoozed = 'snoozed';
}
