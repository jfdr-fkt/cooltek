package com.cooltek.staff;

import android.app.Notification;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.content.Context;
import android.content.Intent;
import android.os.Build;
import android.service.notification.StatusBarNotification;

import androidx.core.app.NotificationCompat;
import androidx.core.app.NotificationManagerCompat;

import java.util.Map;

/**
 * A job the crew is on, as a Live Update (Android 16): a chip in the status bar, the first card in
 * the notifications and on the lock screen. Phones whose maker shows Live Updates in its own island
 * (Xiaomi's Super Island, vivo's Origin Island) show it there. Before Android 16, or when the person
 * turned Live Updates off, it is an ordinary notification that stays until the job ends.
 *
 * "coming": someone is on the job; the chip counts down to its start. "working": a technician
 * started it; the chip shows the time on site. The server sends "end" when it is done, moved or
 * cancelled, and the card also leaves by itself (setTimeoutAfter) if that message never comes.
 */
final class LiveJob {

    private static final int ID = 2;
    private static final long COMING_FOR_MS = 90 * 60 * 1000L;
    private static final long WORKING_FOR_MS = 8 * 60 * 60 * 1000L;

    private LiveJob() {
    }

    /** A "live" message from the server. */
    static void show(Context context, Map<String, String> data) {
        String tag = Alarms.cleanTag(data.get("tag"));
        String state = String.valueOf(data.get("state"));
        long at = number(data.get("at"));

        if (!"coming".equals(state) && !"working".equals(state) || at <= 0) {
            manager(context).cancel(tag, ID);
            return;
        }

        boolean working = "working".equals(state);
        long now = System.currentTimeMillis();
        long leaveAfter = working ? WORKING_FOR_MS : Math.max(60_000L, at + COMING_FOR_MS - now);
        String body = text(data.get("body"), 300);
        String page = data.get("url");

        Alarms.createChannels(context);
        Notification notification = new NotificationCompat.Builder(context, Alarms.CHANNEL_LIVE)
                .setSmallIcon(R.drawable.ic_stat_cooltek)
                .setColor(context.getColor(R.color.brand))
                .setContentTitle(text(data.get("title"), 120))
                .setContentText(body)
                .setStyle(new NotificationCompat.BigTextStyle().bigText(body))
                .setCategory(NotificationCompat.CATEGORY_PROGRESS)
                // The server already hides the customer's name and address from the lock screen.
                .setVisibility(NotificationCompat.VISIBILITY_PUBLIC)
                .setOngoing(true)
                .setOnlyAlertOnce(true)
                .setRequestPromotedOngoing(true)
                // The chip's text. Coming: the job's start, shown as a countdown ("25min").
                // Working: when it started, shown as a running timer (the time on site).
                .setWhen(at)
                .setShowWhen(true)
                .setUsesChronometer(working)
                .setTimeoutAfter(leaveAfter)
                .setContentIntent(openPage(context, tag, Site.owns(page) ? page : Site.url("/staff/login")))
                .build();

        try {
            manager(context).notify(tag, ID, notification);
        } catch (SecurityException e) {
            // Notifications not allowed: the alarm page in the app says how to allow them.
        }
    }

    /** Logged out: the jobs on screen were the last person's. */
    static void clearAll(Context context) {
        for (StatusBarNotification shown : manager(context).getActiveNotifications()) {
            if (shown.getId() == ID) {
                manager(context).cancel(shown.getTag(), ID);
            }
        }
    }

    /** Null before Android 16 (no Live Updates); else whether this app may show them. */
    static Boolean allowed(Context context) {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.BAKLAVA) {
            return null;
        }

        return NotificationManagerCompat.from(context).canPostPromotedNotifications();
    }

    private static PendingIntent openPage(Context context, String tag, String url) {
        Intent intent = new Intent(context, MainActivity.class)
                .putExtra(MainActivity.EXTRA_URL, url)
                .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TOP);

        return PendingIntent.getActivity(context, ("live|" + tag).hashCode(), intent, PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_IMMUTABLE);
    }

    private static long number(String value) {
        try {
            return value == null ? 0 : Long.parseLong(value);
        } catch (NumberFormatException e) {
            return 0;
        }
    }

    private static String text(String value, int max) {
        String clean = value == null ? "" : value.trim();

        return clean.length() > max ? clean.substring(0, max) : clean;
    }

    private static NotificationManager manager(Context context) {
        return context.getSystemService(NotificationManager.class);
    }
}
