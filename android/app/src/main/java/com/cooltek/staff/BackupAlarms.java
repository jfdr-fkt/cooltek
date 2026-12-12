package com.cooltek.staff;

import android.app.AlarmManager;
import android.app.PendingIntent;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.os.Build;
import android.os.Bundle;

import org.json.JSONArray;
import org.json.JSONException;
import org.json.JSONObject;

import java.util.Iterator;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

/**
 * Job alarms this phone keeps itself, in case the server's alarm does not arrive: phones such as
 * Tecno, Infinix and itel hold back messages to apps they did not start, and a free server can be
 * asleep. The server hands over the first ring of each coming job (when a staff page checks in, and
 * in a "sync" message when they change). Each is set as an alarm clock GRACE_MS after the server's
 * own ring. When it goes off, it rings only if the server's alarm for that job has not rung here.
 *
 * Kept in the app's private storage; set again after a restart or an update (BootReceiver).
 */
final class BackupAlarms {

    /** How long after the server's ring a backup waits for it. */
    static final long GRACE_MS = 2 * 60 * 1000L;
    /** A backup that goes off this late (the phone was off) is dropped: the server's repeats take over. */
    private static final long TOO_LATE_MS = 30 * 60 * 1000L;
    /** A ring of the same job this close before a backup's time means the server's alarm came. */
    private static final long SAME_RING_MS = 20 * 60 * 1000L;
    private static final int MAX = 20;

    static final String ACTION_FIRE = "com.cooltek.staff.action.BACKUP_ALARM";

    private static final String PREFS = "backup-alarms";
    private static final String LIST = "list";
    private static final String RANG = "rang:";
    private static final Pattern JOB_TAG = Pattern.compile("job-([0-9]{1,10})");

    private BackupAlarms() {
    }

    /**
     * The server's list replaces the one kept here. Each entry: {"tag": "job-12", "at": when the
     * server rings, in ms since 1970, "title": ..., "body": ...}. Returns how many are set.
     */
    static int replace(Context context, JSONArray alarms) {
        cancelAll(context);

        JSONArray kept = new JSONArray();
        long now = System.currentTimeMillis();

        for (int i = 0; alarms != null && i < alarms.length() && kept.length() < MAX; i++) {
            JSONObject entry = alarms.optJSONObject(i);

            if (entry == null) {
                continue;
            }

            String tag = Alarms.cleanTag(entry.optString("tag"));
            long at = entry.optLong("at", 0);

            // Only job alarms still to come.
            if (!JOB_TAG.matcher(tag).matches() || at + GRACE_MS <= now) {
                continue;
            }

            try {
                kept.put(new JSONObject()
                        .put("tag", tag)
                        .put("at", at)
                        .put("title", text(entry.optString("title"), 120))
                        .put("body", text(entry.optString("body"), 400)));
            } catch (JSONException e) {
                // Skipped.
            }
        }

        SharedPreferences.Editor edit = prefs(context).edit().putString(LIST, kept.toString());
        forgetOldRings(prefs(context), edit, now);
        edit.apply();

        for (int i = 0; i < kept.length(); i++) {
            set(context, kept.optJSONObject(i));
        }

        return kept.length();
    }

    /** After a restart or an app update: the phone forgot its alarm clocks. */
    static void restore(Context context) {
        JSONArray list = list(context);

        for (int i = 0; i < list.length(); i++) {
            JSONObject entry = list.optJSONObject(i);

            if (entry != null && entry.optLong("at") + GRACE_MS > System.currentTimeMillis()) {
                set(context, entry);
            }
        }
    }

    /** Someone answered this job: its backup will not ring. */
    static void cancel(Context context, String tag) {
        context.getSystemService(AlarmManager.class).cancel(fire(context, tag));
        save(context, without(list(context), tag));
    }

    /** How many backups are still to go off. */
    static int count(Context context) {
        JSONArray list = list(context);
        int count = 0;

        for (int i = 0; i < list.length(); i++) {
            JSONObject entry = list.optJSONObject(i);

            if (entry != null && entry.optLong("at") + GRACE_MS > System.currentTimeMillis()) {
                count++;
            }
        }

        return count;
    }

    /** Alarms.ring notes each ring, so a backup knows the server's alarm came. */
    static void noteRang(Context context, String tag) {
        prefs(context).edit().putLong(RANG + tag, System.currentTimeMillis()).apply();
    }

    /** A backup went off (BackupAlarmReceiver): rings, unless the server's alarm already did. */
    static void onFire(Context context, String rawTag) {
        String tag = Alarms.cleanTag(rawTag);
        JSONArray list = list(context);
        JSONObject entry = find(list, tag);

        if (entry == null) {
            return;
        }

        save(context, without(list, tag));

        long at = entry.optLong("at");
        long now = System.currentTimeMillis();

        if (now > at + GRACE_MS + TOO_LATE_MS || prefs(context).getLong(RANG + tag, 0) >= at - SAME_RING_MS) {
            return;
        }

        Matcher job = JOB_TAG.matcher(tag);

        if (!job.matches()) {
            return;
        }

        Bundle alarm = new Bundle();
        alarm.putString(Alarms.TAG, tag);
        alarm.putString(Alarms.TITLE, entry.optString("title"));
        alarm.putString(Alarms.BODY, entry.optString("body"));
        // The server's page for this job's alarm (route alarms.job): it records the ring if the
        // server missed it, then shows the alarm with its answers.
        alarm.putString(Alarms.URL_PAGE, Site.url("/alarms/job/" + job.group(1)));

        Alarms.ring(context, alarm);
    }

    private static void set(Context context, JSONObject entry) {
        AlarmManager timer = context.getSystemService(AlarmManager.class);
        String tag = entry.optString("tag");
        long when = entry.optLong("at") + GRACE_MS;
        PendingIntent fire = fire(context, tag);

        try {
            // An alarm clock: goes off on time even when the phone is idle, like the clock app's.
            PendingIntent show = PendingIntent.getActivity(context, 0, new Intent(context, MainActivity.class), PendingIntent.FLAG_IMMUTABLE);
            timer.setAlarmClock(new AlarmManager.AlarmClockInfo(when, show), fire);
        } catch (SecurityException e) {
            // Exact alarms refused: the closest the phone allows.
            timer.setAndAllowWhileIdle(AlarmManager.RTC_WAKEUP, when, fire);
        }
    }

    private static void cancelAll(Context context) {
        AlarmManager timer = context.getSystemService(AlarmManager.class);
        JSONArray list = list(context);

        for (int i = 0; i < list.length(); i++) {
            JSONObject entry = list.optJSONObject(i);

            if (entry != null) {
                timer.cancel(fire(context, entry.optString("tag")));
            }
        }
    }

    /** The intent a backup sends when it goes off: only to this app's own receiver. */
    private static PendingIntent fire(Context context, String tag) {
        Intent intent = new Intent(context, BackupAlarmReceiver.class)
                .setAction(ACTION_FIRE)
                .putExtra(Alarms.TAG, tag);
        int flags = PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_IMMUTABLE;

        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
            intent.setIdentifier(tag);
        }

        return PendingIntent.getBroadcast(context, ("backup|" + tag).hashCode(), intent, flags);
    }

    private static JSONObject find(JSONArray list, String tag) {
        for (int i = 0; i < list.length(); i++) {
            JSONObject entry = list.optJSONObject(i);

            if (entry != null && tag.equals(entry.optString("tag"))) {
                return entry;
            }
        }

        return null;
    }

    private static JSONArray without(JSONArray list, String tag) {
        JSONArray rest = new JSONArray();

        for (int i = 0; i < list.length(); i++) {
            JSONObject entry = list.optJSONObject(i);

            if (entry != null && !tag.equals(entry.optString("tag"))) {
                rest.put(entry);
            }
        }

        return rest;
    }

    /** Ring times older than a day are no longer needed. */
    private static void forgetOldRings(SharedPreferences prefs, SharedPreferences.Editor edit, long now) {
        Iterator<String> keys = prefs.getAll().keySet().iterator();

        while (keys.hasNext()) {
            String key = keys.next();

            if (key.startsWith(RANG) && prefs.getLong(key, 0) < now - 24 * 60 * 60 * 1000L) {
                edit.remove(key);
            }
        }
    }

    private static JSONArray list(Context context) {
        try {
            return new JSONArray(prefs(context).getString(LIST, "[]"));
        } catch (JSONException e) {
            return new JSONArray();
        }
    }

    private static void save(Context context, JSONArray list) {
        prefs(context).edit().putString(LIST, list.toString()).apply();
    }

    private static String text(String value, int max) {
        String clean = value == null ? "" : value.trim();

        return clean.length() > max ? clean.substring(0, max) : clean;
    }

    private static SharedPreferences prefs(Context context) {
        return context.getApplicationContext().getSharedPreferences(PREFS, Context.MODE_PRIVATE);
    }
}
