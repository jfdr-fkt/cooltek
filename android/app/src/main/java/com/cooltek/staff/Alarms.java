package com.cooltek.staff;

import android.app.AlarmManager;
import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.content.Context;
import android.content.Intent;
import android.media.AudioAttributes;
import android.os.Build;
import android.os.Bundle;
import android.os.SystemClock;
import android.service.notification.StatusBarNotification;

import androidx.core.app.NotificationCompat;

import java.io.IOException;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.util.Arrays;
import java.util.Map;

/**
 * Job alarms on this phone. An alarm rings like an alarm clock: on the alarm volume (so it is heard
 * even with the ringer on silent), the chosen sound on repeat (RingService), a long vibration, and a
 * full-screen alarm over the lock screen. It rings for RING_MS, then stays as a quiet notification.
 * The server repeats it every 10 minutes until someone answers, and tells every phone to stop when
 * they do.
 */
final class Alarms {

    /** The ringing alarm. Silent itself: RingService plays the sound and the vibration. */
    static final String CHANNEL_ALARM = "job-alarms-v2";
    /** Rings with the app's siren, only when a phone will not let RingService run. */
    static final String CHANNEL_BACKUP = "job-alarms-v1";
    static final String CHANNEL_QUIET = "job-alarms-quiet";
    static final String CHANNEL_NEWS = "job-updates";
    /** A job someone is on (LiveJob): silent, kept at the top while it lasts. */
    static final String CHANNEL_LIVE = "job-live";

    static final String ACTION_ON_IT = "com.cooltek.staff.action.ON_IT";
    static final String ACTION_SILENCE = "com.cooltek.staff.action.SILENCE";
    static final String ACTION_QUIET = "com.cooltek.staff.action.QUIET";
    static final String ACTION_CLOSE = "com.cooltek.staff.action.CLOSE_ALARM";

    /** What an alarm carries (extras of every intent below). */
    static final String TAG = "tag";
    static final String TITLE = "title";
    static final String BODY = "body";
    static final String URL_PAGE = "url";
    static final String URL_ON_IT = "on_it_url";

    /** How long an alarm rings before it goes quiet. */
    static final long RING_MS = 2 * 60 * 1000L;

    /** Alarm volume: heard even with the ringer on silent. */
    static final AudioAttributes ALARM_VOLUME = new AudioAttributes.Builder()
            .setUsage(AudioAttributes.USAGE_ALARM)
            .setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION)
            .build();
    static final long[] VIBRATION = {0, 900, 400, 900, 400, 900, 1200};

    private static final int ID = 1;

    private Alarms() {
    }

    /** An alarm from a server message. Links are kept only when they are on the Cooltek site. */
    static Bundle fromMessage(Map<String, String> data) {
        Bundle alarm = new Bundle();
        alarm.putString(TAG, cleanTag(data.get("tag")));
        alarm.putString(TITLE, text(data.get("title"), 120));
        alarm.putString(BODY, text(data.get("body"), 400));

        String page = data.get("url");
        alarm.putString(URL_PAGE, Site.owns(page) ? page : Site.url("/staff/login"));

        String onIt = data.get("on_it_url");
        if (Site.owns(onIt)) {
            alarm.putString(URL_ON_IT, onIt);
        }

        return alarm;
    }

    static void createChannels(Context context) {
        NotificationChannel ring = new NotificationChannel(CHANNEL_ALARM, context.getString(R.string.channel_ring), NotificationManager.IMPORTANCE_HIGH);
        ring.setDescription(context.getString(R.string.channel_ring_about));
        ring.setSound(null, null);
        ring.enableVibration(false);
        ring.setLockscreenVisibility(Notification.VISIBILITY_PUBLIC);

        NotificationChannel backup = new NotificationChannel(CHANNEL_BACKUP, context.getString(R.string.channel_backup), NotificationManager.IMPORTANCE_HIGH);
        backup.setDescription(context.getString(R.string.channel_backup_about));
        backup.setSound(AlarmSound.siren(context), ALARM_VOLUME);
        backup.enableVibration(true);
        backup.setVibrationPattern(VIBRATION);
        backup.setLockscreenVisibility(Notification.VISIBILITY_PUBLIC);

        NotificationChannel quiet = new NotificationChannel(CHANNEL_QUIET, context.getString(R.string.channel_quiet), NotificationManager.IMPORTANCE_LOW);
        quiet.setDescription(context.getString(R.string.channel_quiet_about));
        quiet.setSound(null, null);
        quiet.enableVibration(false);

        NotificationChannel news = new NotificationChannel(CHANNEL_NEWS, context.getString(R.string.channel_news), NotificationManager.IMPORTANCE_DEFAULT);
        news.setDescription(context.getString(R.string.channel_news_about));

        // Not "min" importance, which Live Updates do not allow; silent, as it changes while it lasts.
        NotificationChannel live = new NotificationChannel(CHANNEL_LIVE, context.getString(R.string.channel_live), NotificationManager.IMPORTANCE_DEFAULT);
        live.setDescription(context.getString(R.string.channel_live_about));
        live.setSound(null, null);
        live.enableVibration(false);
        live.setLockscreenVisibility(Notification.VISIBILITY_PUBLIC);

        manager(context).createNotificationChannels(Arrays.asList(ring, backup, quiet, news, live));
    }

    /** Rings: the chosen sound on repeat (RingService), and the alarm screen over the lock screen. */
    static void ring(Context context, Bundle alarm) {
        createChannels(context);
        BackupAlarms.noteRang(context, alarm.getString(TAG));
        // An earlier, quiet copy of the same alarm makes way for this one.
        manager(context).cancel(alarm.getString(TAG), ID);

        if (!RingService.ring(context, alarm)) {
            ringWithBackupSound(context, alarm);
        }
    }

    /** The ringing alarm's notification (RingService's): tapping it opens the alarm screen. */
    static Notification ringing(Context context, Bundle alarm) {
        return builder(context, CHANNEL_ALARM, alarm, NotificationCompat.CATEGORY_ALARM)
                .setContentIntent(screen(context, alarm))
                .setFullScreenIntent(screen(context, alarm), true)
                .setAutoCancel(false)
                .setOngoing(true)
                // Swiped away: silenced, like the Silence button.
                .setDeleteIntent(action(context, ACTION_SILENCE, alarm))
                .addAction(0, context.getString(R.string.silence), action(context, ACTION_SILENCE, alarm))
                .build();
    }

    /** When a phone will not let RingService run: the backup channel's siren on repeat. */
    static void ringWithBackupSound(Context context, Bundle alarm) {
        Notification notification = builder(context, CHANNEL_BACKUP, alarm, NotificationCompat.CATEGORY_ALARM)
                .setFullScreenIntent(screen(context, alarm), true)
                .addAction(0, context.getString(R.string.silence), action(context, ACTION_SILENCE, alarm))
                .build();
        // Repeat the sound until the alarm is answered, silenced or goes quiet.
        notification.flags |= Notification.FLAG_INSISTENT;

        post(context, alarm, notification);
        goQuietLater(context, alarm);
    }

    /** Stops the sound but keeps the alarm in the notifications, without a sound of its own. */
    static void quiet(Context context, Bundle alarm) {
        String tag = alarm.getString(TAG);
        cancelQuietLater(context, alarm);
        boolean wasRinging = RingService.stop(context, tag);

        if (!wasRinging && !isShowing(context, tag)) {
            return;
        }

        // Taken away first: that is what reliably stops a repeating backup sound.
        manager(context).cancel(tag, ID);
        leaveQuiet(context, alarm);
    }

    /** The alarm as a quiet notification: it still needs an answer, but no longer rings. */
    static void leaveQuiet(Context context, Bundle alarm) {
        post(context, alarm, builder(context, CHANNEL_QUIET, alarm, NotificationCompat.CATEGORY_ALARM).setOnlyAlertOnce(true).build());
    }

    /** Someone answered (here or on another phone): the alarm and its screen go away. */
    static void stop(Context context, String rawTag) {
        Bundle alarm = new Bundle();
        alarm.putString(TAG, cleanTag(rawTag));

        cancelQuietLater(context, alarm);
        BackupAlarms.cancel(context, alarm.getString(TAG));
        RingService.stop(context, alarm.getString(TAG));
        manager(context).cancel(alarm.getString(TAG), ID);
        context.sendBroadcast(new Intent(ACTION_CLOSE).setPackage(context.getPackageName()).putExtra(TAG, alarm.getString(TAG)));
    }

    /** A plain notification, e.g. "You were sent to a job at 9:00 AM". */
    static void notice(Context context, Bundle alarm) {
        createChannels(context);
        post(context, alarm, builder(context, CHANNEL_NEWS, alarm, NotificationCompat.CATEGORY_MESSAGE).build());
    }

    /**
     * "On it" without unlocking: the signed link from the server answers this one alarm. Runs off
     * the main thread. True when the server took the answer.
     */
    static boolean answerOnIt(String url) {
        if (!Site.owns(url)) {
            return false;
        }

        HttpURLConnection connection = null;

        try {
            connection = (HttpURLConnection) new URL(url).openConnection();
            connection.setRequestMethod("POST");
            connection.setConnectTimeout(10_000);
            connection.setReadTimeout(20_000);
            connection.setInstanceFollowRedirects(false);
            connection.setRequestProperty("Accept", "application/json");
            connection.setRequestProperty("User-Agent", "CooltekStaffApp/" + BuildConfig.VERSION_NAME);
            connection.setDoOutput(true);
            connection.setFixedLengthStreamingMode(0);

            try (OutputStream ignored = connection.getOutputStream()) {
                // An empty body: the link itself is the answer.
            }

            return connection.getResponseCode() == HttpURLConnection.HTTP_OK;
        } catch (IOException | ClassCastException e) {
            return false;
        } finally {
            if (connection != null) {
                connection.disconnect();
            }
        }
    }

    private static NotificationCompat.Builder builder(Context context, String channel, Bundle alarm, String category) {
        String body = alarm.getString(BODY, "");
        NotificationCompat.Builder builder = new NotificationCompat.Builder(context, channel)
                .setSmallIcon(R.drawable.ic_stat_cooltek)
                .setColor(context.getColor(R.color.brand))
                .setContentTitle(alarm.getString(TITLE, context.getString(R.string.app_name)))
                .setContentText(body)
                .setStyle(new NotificationCompat.BigTextStyle().bigText(body))
                .setCategory(category)
                // The server already hides the customer's name and address from the lock screen.
                .setVisibility(NotificationCompat.VISIBILITY_PUBLIC)
                .setAutoCancel(true)
                .setContentIntent(openPage(context, alarm));

        if (alarm.containsKey(URL_ON_IT)) {
            builder.addAction(0, context.getString(R.string.on_it), action(context, ACTION_ON_IT, alarm));
        }

        return builder;
    }

    private static void post(Context context, Bundle alarm, Notification notification) {
        try {
            manager(context).notify(alarm.getString(TAG), ID, notification);
        } catch (SecurityException e) {
            // Notifications not allowed: the alarm page in the app says how to allow them.
        }
    }

    /** Opens the alarm's page in the app (for Delay or Send a technician). */
    private static PendingIntent openPage(Context context, Bundle alarm) {
        Intent intent = new Intent(context, MainActivity.class)
                .putExtra(MainActivity.EXTRA_URL, alarm.getString(URL_PAGE))
                .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TOP);

        return PendingIntent.getActivity(context, requestCode("open", alarm), intent, PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_IMMUTABLE);
    }

    /** The full-screen alarm (AlarmActivity), shown over the lock screen. */
    private static PendingIntent screen(Context context, Bundle alarm) {
        Intent intent = new Intent(context, AlarmActivity.class)
                .putExtras(alarm)
                .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_NO_USER_ACTION);

        return PendingIntent.getActivity(context, requestCode("screen", alarm), intent, PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_IMMUTABLE);
    }

    /** A button on the alarm (On it, Silence) or the timer that quiets it, handled by AlarmActionReceiver. */
    static PendingIntent action(Context context, String action, Bundle alarm) {
        Intent intent = new Intent(context, AlarmActionReceiver.class).setAction(action).putExtras(alarm);

        return PendingIntent.getBroadcast(context, requestCode(action, alarm), intent, PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_IMMUTABLE);
    }

    private static void goQuietLater(Context context, Bundle alarm) {
        AlarmManager timer = context.getSystemService(AlarmManager.class);
        PendingIntent quietNow = action(context, ACTION_QUIET, alarm);
        long at = SystemClock.elapsedRealtime() + RING_MS;

        try {
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S && !timer.canScheduleExactAlarms()) {
                timer.setAndAllowWhileIdle(AlarmManager.ELAPSED_REALTIME_WAKEUP, at, quietNow);
            } else {
                timer.setExactAndAllowWhileIdle(AlarmManager.ELAPSED_REALTIME_WAKEUP, at, quietNow);
            }
        } catch (SecurityException e) {
            timer.setAndAllowWhileIdle(AlarmManager.ELAPSED_REALTIME_WAKEUP, at, quietNow);
        }
    }

    private static void cancelQuietLater(Context context, Bundle alarm) {
        context.getSystemService(AlarmManager.class).cancel(action(context, ACTION_QUIET, alarm));
    }

    private static boolean isShowing(Context context, String tag) {
        for (StatusBarNotification shown : manager(context).getActiveNotifications()) {
            if (shown.getId() == ID && tag != null && tag.equals(shown.getTag())) {
                return true;
            }
        }

        return false;
    }

    private static int requestCode(String kind, Bundle alarm) {
        return (kind + "|" + alarm.getString(TAG)).hashCode();
    }

    /** Tags like "job-12": letters, digits, - and _ only. */
    static String cleanTag(String tag) {
        String clean = tag == null ? "" : tag.replaceAll("[^A-Za-z0-9_-]", "");

        return clean.isEmpty() ? "cooltek" : clean.substring(0, Math.min(clean.length(), 40));
    }

    private static String text(String value, int max) {
        String clean = value == null ? "" : value.trim();

        return clean.length() > max ? clean.substring(0, max) : clean;
    }

    private static NotificationManager manager(Context context) {
        return context.getSystemService(NotificationManager.class);
    }
}
