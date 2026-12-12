package com.cooltek.staff;

import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;

/**
 * A backup job alarm going off (BackupAlarms). Only this app can send it: the receiver is not
 * exported, and the alarm's intent cannot be changed.
 */
public class BackupAlarmReceiver extends BroadcastReceiver {

    @Override
    public void onReceive(Context context, Intent intent) {
        if (BackupAlarms.ACTION_FIRE.equals(intent.getAction())) {
            BackupAlarms.onFire(context, intent.getStringExtra(Alarms.TAG));
        }
    }
}
