package com.cooltek.staff;

import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.widget.Toast;

/**
 * The alarm's buttons (On it, Silence) and the timer that quiets a ringing alarm. Only this app can
 * send these (the receiver is not exported, and the buttons' intents cannot be changed).
 */
public class AlarmActionReceiver extends BroadcastReceiver {

    @Override
    public void onReceive(Context context, Intent intent) {
        Bundle alarm = intent.getExtras();
        String action = intent.getAction();

        if (alarm == null || action == null) {
            return;
        }

        switch (action) {
            case Alarms.ACTION_SILENCE:
            case Alarms.ACTION_QUIET:
                Alarms.quiet(context, alarm);
                break;
            case Alarms.ACTION_ON_IT:
                answerOnIt(context, alarm);
                break;
            default:
                break;
        }
    }

    /** The sound stops at once; the answer goes to the server in the background. */
    private void answerOnIt(Context context, Bundle alarm) {
        Alarms.quiet(context, alarm);

        Context app = context.getApplicationContext();
        String url = alarm.getString(Alarms.URL_ON_IT);
        PendingResult pending = goAsync();

        new Thread(() -> {
            boolean answered = Alarms.answerOnIt(url);

            if (answered) {
                Alarms.stop(app, alarm.getString(Alarms.TAG));
            }

            new Handler(Looper.getMainLooper()).post(() -> Toast.makeText(app, answered ? R.string.on_it_done : R.string.on_it_failed, Toast.LENGTH_LONG).show());
            pending.finish();
        }, "cooltek-on-it").start();
    }
}
