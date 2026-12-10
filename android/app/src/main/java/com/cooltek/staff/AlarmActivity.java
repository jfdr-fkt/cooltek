package com.cooltek.staff;

import android.app.KeyguardManager;
import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;
import android.content.IntentFilter;
import android.os.Build;
import android.os.Bundle;
import android.view.View;
import android.view.WindowManager;
import android.widget.TextView;

import androidx.activity.ComponentActivity;
import androidx.core.content.ContextCompat;

import java.util.Objects;

/**
 * The full-screen alarm, shown over the lock screen like an alarm clock or an incoming call:
 * On it (answers without unlocking), Open the job (unlock, then Delay or Send a technician), and
 * Silence. It closes by itself when someone else answers.
 */
public class AlarmActivity extends ComponentActivity {

    private Bundle alarm = new Bundle();

    private final BroadcastReceiver closer = new BroadcastReceiver() {
        @Override
        public void onReceive(Context context, Intent intent) {
            if (Objects.equals(intent.getStringExtra(Alarms.TAG), alarm.getString(Alarms.TAG))) {
                finish();
            }
        }
    };

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);

        showOverLockScreen();

        setContentView(R.layout.activity_alarm);
        show(getIntent());

        findViewById(R.id.on_it).setOnClickListener(view -> {
            sendBroadcast(new Intent(this, AlarmActionReceiver.class).setAction(Alarms.ACTION_ON_IT).putExtras(alarm));
            finish();
        });
        findViewById(R.id.open).setOnClickListener(view -> openJob());
        findViewById(R.id.silence).setOnClickListener(view -> {
            Alarms.quiet(this, alarm);
            finish();
        });

        ContextCompat.registerReceiver(this, closer, new IntentFilter(Alarms.ACTION_CLOSE), ContextCompat.RECEIVER_NOT_EXPORTED);
    }

    /** Over the lock screen, turning the screen on. Android 8.0 only has the older window flags. */
    @SuppressWarnings("deprecation")
    private void showOverLockScreen() {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O_MR1) {
            setShowWhenLocked(true);
            setTurnScreenOn(true);
        } else {
            getWindow().addFlags(WindowManager.LayoutParams.FLAG_SHOW_WHEN_LOCKED | WindowManager.LayoutParams.FLAG_TURN_SCREEN_ON);
        }
        getWindow().addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON);
    }

    @Override
    protected void onNewIntent(Intent intent) {
        super.onNewIntent(intent);
        setIntent(intent);
        show(intent);
    }

    @Override
    protected void onDestroy() {
        unregisterReceiver(closer);
        super.onDestroy();
    }

    private void show(Intent intent) {
        alarm = intent.getExtras() != null ? intent.getExtras() : new Bundle();

        ((TextView) findViewById(R.id.title)).setText(alarm.getString(Alarms.TITLE, getString(R.string.app_name)));
        ((TextView) findViewById(R.id.body)).setText(alarm.getString(Alarms.BODY, ""));
        findViewById(R.id.on_it).setVisibility(alarm.containsKey(Alarms.URL_ON_IT) ? View.VISIBLE : View.GONE);
    }

    /** Unlocks (the phone asks for the PIN or fingerprint), then opens the alarm page in the app. */
    private void openJob() {
        Alarms.quiet(this, alarm);

        Intent open = new Intent(this, MainActivity.class)
                .putExtra(MainActivity.EXTRA_URL, alarm.getString(Alarms.URL_PAGE))
                .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TOP);
        KeyguardManager keyguard = getSystemService(KeyguardManager.class);

        if (keyguard != null && keyguard.isKeyguardLocked()) {
            keyguard.requestDismissKeyguard(this, new KeyguardManager.KeyguardDismissCallback() {
                @Override
                public void onDismissSucceeded() {
                    startActivity(open);
                    finish();
                }
            });
        } else {
            startActivity(open);
            finish();
        }
    }
}
