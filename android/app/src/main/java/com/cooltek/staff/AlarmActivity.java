package com.cooltek.staff;

import android.animation.ObjectAnimator;
import android.animation.PropertyValuesHolder;
import android.animation.ValueAnimator;
import android.app.KeyguardManager;
import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;
import android.content.IntentFilter;
import android.graphics.Color;
import android.os.Build;
import android.os.Bundle;
import android.view.View;
import android.view.WindowManager;
import android.view.animation.DecelerateInterpolator;
import android.widget.TextView;

import androidx.activity.ComponentActivity;
import androidx.activity.EdgeToEdge;
import androidx.activity.SystemBarStyle;
import androidx.core.content.ContextCompat;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;

import java.util.Objects;

/**
 * The full-screen alarm, shown over the lock screen like an alarm clock or an incoming call:
 * On it (answers without unlocking), Open the job (unlock, then Delay or Send a technician), and
 * Silence. It closes by itself when someone else answers.
 */
public class AlarmActivity extends ComponentActivity {

    private Bundle alarm = new Bundle();
    private ObjectAnimator pulse;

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
        // Dark all the way to the edges, with light status and navigation bar icons.
        EdgeToEdge.enable(this, SystemBarStyle.dark(Color.TRANSPARENT), SystemBarStyle.dark(Color.TRANSPARENT));
        super.onCreate(savedInstanceState);

        showOverLockScreen();

        setContentView(R.layout.activity_alarm);
        // The buttons stay clear of the status bar, the camera cutout and the navigation bar.
        ViewCompat.setOnApplyWindowInsetsListener(findViewById(R.id.root), (view, insets) -> {
            Insets bars = insets.getInsets(WindowInsetsCompat.Type.systemBars() | WindowInsetsCompat.Type.displayCutout());
            view.setPadding(bars.left, bars.top, bars.right, bars.bottom);
            return WindowInsetsCompat.CONSUMED;
        });
        show(getIntent());
        startPulse();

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
        if (pulse != null) {
            pulse.cancel();
        }
        unregisterReceiver(closer);
        super.onDestroy();
    }

    /**
     * A ring that grows out from the bell and fades, over and over, while the alarm is up. Animations
     * follow the phone's animation setting: with animations off, the ring stays hidden.
     */
    private void startPulse() {
        pulse = ObjectAnimator.ofPropertyValuesHolder(findViewById(R.id.pulse),
                PropertyValuesHolder.ofFloat(View.SCALE_X, 0.74f, 1f),
                PropertyValuesHolder.ofFloat(View.SCALE_Y, 0.74f, 1f),
                PropertyValuesHolder.ofFloat(View.ALPHA, 0.4f, 0f));
        pulse.setDuration(1600);
        pulse.setRepeatCount(ValueAnimator.INFINITE);
        pulse.setInterpolator(new DecelerateInterpolator());
        pulse.start();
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
