package com.cooltek.staff;

import android.content.ContentResolver;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.media.Ringtone;
import android.media.RingtoneManager;
import android.net.Uri;
import android.provider.Settings;

/**
 * The sound a job alarm plays: the phone's own alarm sound unless the person picks another of the
 * phone's sounds on the alarm page (the phone's ringtone picker). Kept on this phone only.
 */
final class AlarmSound {

    private static final String PREFS = "alarm";
    private static final String CHOSEN = "sound";

    private AlarmSound() {
    }

    /** What to play. Falls back to the app's own siren when the phone has no alarm sound set. */
    static Uri chosen(Context context) {
        String saved = prefs(context).getString(CHOSEN, "");

        if (!saved.isEmpty()) {
            return Uri.parse(saved);
        }

        return RingtoneManager.getActualDefaultRingtoneUri(context, RingtoneManager.TYPE_ALARM) != null
                ? Settings.System.DEFAULT_ALARM_ALERT_URI
                : siren(context);
    }

    /** The app's own siren (res/raw/job_alarm): the last resort, and the backup channel's sound. */
    static Uri siren(Context context) {
        return Uri.parse(ContentResolver.SCHEME_ANDROID_RESOURCE + "://" + context.getPackageName() + "/" + R.raw.job_alarm);
    }

    /** The phone's sound picker: alarm sounds and ringtones, no "Silent" (an alarm must be heard). */
    static Intent picker(Context context) {
        return new Intent(RingtoneManager.ACTION_RINGTONE_PICKER)
                .putExtra(RingtoneManager.EXTRA_RINGTONE_TYPE, RingtoneManager.TYPE_ALARM | RingtoneManager.TYPE_RINGTONE)
                .putExtra(RingtoneManager.EXTRA_RINGTONE_TITLE, context.getString(R.string.sound_picker_title))
                .putExtra(RingtoneManager.EXTRA_RINGTONE_SHOW_DEFAULT, true)
                .putExtra(RingtoneManager.EXTRA_RINGTONE_DEFAULT_URI, Settings.System.DEFAULT_ALARM_ALERT_URI)
                .putExtra(RingtoneManager.EXTRA_RINGTONE_SHOW_SILENT, false)
                .putExtra(RingtoneManager.EXTRA_RINGTONE_EXISTING_URI, chosen(context));
    }

    /** Saves the picked sound. Only the phone's own sounds (content://) are kept. */
    static void save(Context context, Uri picked) {
        if (picked != null && ContentResolver.SCHEME_CONTENT.equals(picked.getScheme())) {
            prefs(context).edit().putString(CHOSEN, picked.toString()).apply();
        }
    }

    /** The sound's name for the alarm page, e.g. "Morning dew". */
    static String title(Context context) {
        Ringtone tone = RingtoneManager.getRingtone(context, chosen(context));

        if (tone == null) {
            return "";
        }

        String title = tone.getTitle(context);
        // Newer Android versions get a player ready with the ringtone: stop() lets it go.
        tone.stop();

        return title;
    }

    private static SharedPreferences prefs(Context context) {
        return context.getApplicationContext().getSharedPreferences(PREFS, Context.MODE_PRIVATE);
    }
}
