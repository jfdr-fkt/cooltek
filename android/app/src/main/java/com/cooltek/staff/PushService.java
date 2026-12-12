package com.cooltek.staff;

import android.annotation.SuppressLint;
import android.content.Context;
import android.content.SharedPreferences;

import androidx.annotation.NonNull;

import com.google.firebase.messaging.FirebaseMessaging;
import com.google.firebase.messaging.FirebaseMessagingService;
import com.google.firebase.messaging.RemoteMessage;

import org.json.JSONArray;
import org.json.JSONException;

import java.util.Map;

/**
 * Messages from the Cooltek server, through Firebase. Only the server holds the key to send them.
 * Each one is data only, so the app decides what to do even when it is closed:
 * "alarm" rings (Alarms.ring), "stop" silences it because someone answered, "notice" is a plain
 * notification (for example, "You were sent to a job"), "sync" brings the coming job alarms
 * this phone keeps as backups (BackupAlarms), and "live" shows or ends a job the crew is on as a
 * Live Update (LiveJob).
 *
 * This phone's push address (its Firebase installation ID) is kept here until a staff page hands
 * it to the server. (onRegistered replaces the retired onNewToken, which lint still asks for.)
 */
@SuppressLint("MissingFirebaseInstanceTokenRefresh")
public class PushService extends FirebaseMessagingService {

    private static final String PREFS = "push";
    private static final String TOKEN = "token";

    @Override
    public void onRegistered(@NonNull String installationId) {
        save(this, installationId);
    }

    @Override
    public void onUnregistered(@NonNull String installationId) {
        save(this, "");
    }

    @Override
    public void onMessageReceived(@NonNull RemoteMessage message) {
        Map<String, String> data = message.getData();
        String type = String.valueOf(data.get("type"));

        switch (type) {
            case "alarm":
                Alarms.ring(this, Alarms.fromMessage(data));
                break;
            case "stop":
                Alarms.stop(this, data.get("tag"));
                break;
            case "notice":
                Alarms.notice(this, Alarms.fromMessage(data));
                break;
            case "live":
                LiveJob.show(this, data);
                break;
            case "sync":
                try {
                    BackupAlarms.replace(this, new JSONArray(String.valueOf(data.get("alarms"))));
                } catch (JSONException e) {
                    // A list this app cannot read: the one it has stays.
                }
                break;
            default:
                // Unknown types are ignored.
                break;
        }
    }

    /** Registers this phone with Firebase; onRegistered then gets its ID (new after a reinstall). */
    static void refreshToken(Context context) {
        try {
            FirebaseMessaging.getInstance().register();
        } catch (IllegalStateException e) {
            // Built without google-services.json: the site works, alarms do not reach this phone.
        }
    }

    static String savedToken(Context context) {
        return prefs(context).getString(TOKEN, "");
    }

    private static void save(Context context, String token) {
        prefs(context).edit().putString(TOKEN, token).apply();
    }

    private static SharedPreferences prefs(Context context) {
        return context.getApplicationContext().getSharedPreferences(PREFS, Context.MODE_PRIVATE);
    }
}
