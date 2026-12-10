package com.cooltek.staff;

import android.app.Service;
import android.content.Context;
import android.content.Intent;
import android.content.pm.ServiceInfo;
import android.media.Ringtone;
import android.media.RingtoneManager;
import android.os.Build;
import android.os.Bundle;
import android.os.Handler;
import android.os.IBinder;
import android.os.Looper;
import android.os.VibrationAttributes;
import android.os.VibrationEffect;
import android.os.Vibrator;
import android.os.VibratorManager;

import androidx.core.app.ServiceCompat;
import androidx.core.content.ContextCompat;

import java.util.Objects;

/**
 * A ringing job alarm, played the way an alarm clock plays it: the chosen sound (AlarmSound) on the
 * alarm volume and on repeat, with a long repeating vibration, for Alarms.RING_MS. It is a
 * foreground service, so the phone keeps it going with the screen off, and the per-app notification
 * sound and vibration switches (off by default on some phones) cannot mute it. Its notification is
 * the alarm itself: full screen over the lock screen, with On it and Silence.
 *
 * Android lets an app with the exact-alarm permission (USE_EXACT_ALARM) keep alarms going this way
 * (foreground service type "systemExempted").
 */
public class RingService extends Service {

    private static final String ACTION_RING = "com.cooltek.staff.action.RING";
    private static final String ACTION_STOP = "com.cooltek.staff.action.STOP_RINGING";
    private static final int NOTIFICATION_ID = 2;

    /** The alarm that should be ringing now, or null. Set before the service hears about it. */
    private static volatile String ringing;

    private Bundle alarm;
    private Ringtone sound;
    private Vibrator vibrator;

    private final Handler handler = new Handler(Looper.getMainLooper());
    private final Runnable goQuiet = () -> {
        if (alarm != null) {
            Alarms.quiet(this, alarm);
        }
    };
    private final Runnable replay = new Runnable() {
        @Override
        public void run() {
            // Android 8 has no looping ringtones: start it again whenever it ends.
            if (sound != null && !sound.isPlaying()) {
                sound.play();
            }
            handler.postDelayed(this, 1000);
        }
    };

    /** Starts ringing. False when the phone does not allow it right now (Alarms then uses the backup). */
    static boolean ring(Context context, Bundle alarm) {
        ringing = alarm.getString(Alarms.TAG);

        try {
            ContextCompat.startForegroundService(context, new Intent(context, RingService.class).setAction(ACTION_RING).putExtras(alarm));
            return true;
        } catch (IllegalStateException | SecurityException e) {
            ringing = null;
            return false;
        }
    }

    /** Stops the sound if this alarm is the one ringing. True when it was. */
    static boolean stop(Context context, String tag) {
        if (tag == null || !tag.equals(ringing)) {
            return false;
        }

        ringing = null;

        try {
            context.startService(new Intent(context, RingService.class).setAction(ACTION_STOP));
        } catch (IllegalStateException | SecurityException e) {
            // Not running (yet): when it starts, it sees this alarm is no longer wanted.
        }

        return true;
    }

    @Override
    public int onStartCommand(Intent intent, int flags, int startId) {
        Bundle next = intent == null ? null : intent.getExtras();

        if (intent != null && ACTION_RING.equals(intent.getAction()) && next != null) {
            start(next, startId);
        } else if (alarm == null || !Objects.equals(alarm.getString(Alarms.TAG), ringing)) {
            finish(startId);
        }

        return START_NOT_STICKY;
    }

    private void start(Bundle next, int startId) {
        Bundle previous = alarm;
        alarm = next;

        try {
            int type = Build.VERSION.SDK_INT >= Build.VERSION_CODES.UPSIDE_DOWN_CAKE ? ServiceInfo.FOREGROUND_SERVICE_TYPE_SYSTEM_EXEMPTED : 0;
            ServiceCompat.startForeground(this, NOTIFICATION_ID, Alarms.ringing(this, next), type);
        } catch (RuntimeException e) {
            // This phone would not let it ring this way: the alarm rings with the backup sound instead.
            alarm = previous;
            ringing = previous == null ? null : previous.getString(Alarms.TAG);
            Alarms.ringWithBackupSound(this, next);
            if (previous == null) {
                stopSelfResult(startId);
            }
            return;
        }

        String tag = next.getString(Alarms.TAG);

        // A newer alarm takes over the sound; the older one stays as a quiet notification.
        if (previous != null && !Objects.equals(previous.getString(Alarms.TAG), tag)) {
            Alarms.leaveQuiet(this, previous);
        }

        if (!Objects.equals(tag, ringing)) {
            // Answered before it could start.
            finish(startId);
            return;
        }

        play();
        vibrate();
        handler.removeCallbacks(goQuiet);
        handler.postDelayed(goQuiet, Alarms.RING_MS);
    }

    private void finish(int startId) {
        silence();
        ServiceCompat.stopForeground(this, ServiceCompat.STOP_FOREGROUND_REMOVE);
        alarm = null;
        // Keeps running only if another alarm is already on its way.
        stopSelfResult(startId);
    }

    private void play() {
        stopSound();

        Ringtone tone = RingtoneManager.getRingtone(this, AlarmSound.chosen(this));
        if (tone == null) {
            tone = RingtoneManager.getRingtone(this, AlarmSound.siren(this));
        }
        if (tone == null) {
            return;
        }

        tone.setAudioAttributes(Alarms.ALARM_VOLUME);
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.P) {
            tone.setLooping(true);
        } else {
            handler.postDelayed(replay, 1000);
        }
        tone.play();
        sound = tone;
    }

    private void vibrate() {
        vibrator = Build.VERSION.SDK_INT >= Build.VERSION_CODES.S
                ? getSystemService(VibratorManager.class).getDefaultVibrator()
                : getSystemService(Vibrator.class);

        if (vibrator == null || !vibrator.hasVibrator()) {
            return;
        }

        // Repeats from the first buzz until the alarm stops.
        VibrationEffect pattern = VibrationEffect.createWaveform(Alarms.VIBRATION, 1);

        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            vibrator.vibrate(pattern, VibrationAttributes.createForUsage(VibrationAttributes.USAGE_ALARM));
        } else {
            vibrateAsAlarm(pattern);
        }
    }

    /** Android 8 to 12 mark an alarm's vibration with its audio attributes. */
    @SuppressWarnings("deprecation")
    private void vibrateAsAlarm(VibrationEffect pattern) {
        vibrator.vibrate(pattern, Alarms.ALARM_VOLUME);
    }

    private void silence() {
        handler.removeCallbacks(goQuiet);
        stopSound();

        if (vibrator != null) {
            vibrator.cancel();
            vibrator = null;
        }
    }

    private void stopSound() {
        handler.removeCallbacks(replay);

        if (sound != null) {
            sound.stop();
            sound = null;
        }
    }

    @Override
    public void onDestroy() {
        silence();
        if (alarm != null && Objects.equals(alarm.getString(Alarms.TAG), ringing)) {
            ringing = null;
        }
        super.onDestroy();
    }

    @Override
    public IBinder onBind(Intent intent) {
        return null;
    }
}
