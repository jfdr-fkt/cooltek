package com.cooltek.staff;

import android.content.Context;
import android.content.SharedPreferences;

import androidx.annotation.NonNull;

import com.google.firebase.messaging.FirebaseMessaging;
import com.google.firebase.messaging.FirebaseMessagingService;
import com.google.firebase.messaging.RemoteMessage;

import java.util.Map;

/**
 * Messages from the Cooltek server, through Firebase. Only the server holds the key to send them.
 * Each one is data only, so the app decides what to do even when it is closed:
 * "alarm" rings (Alarms.ring), "stop" silences it because someone answered, "notice" is a plain
 * notification (for example, "You were sent to a job").
 *
 * The token (this phone's push address) is kept here until a staff page hands it to the server.
 */
public class PushService extends FirebaseMessagingService {

    private static final String PREFS = "push";
    private static final String TOKEN = "token";

    @Override
    public void onNewToken(@NonNull String token) {
        save(this, token);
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
            default:
                // Unknown types are ignored.
                break;
        }
    }

    /** Asks Firebase for this phone's token (it changes when the app is reinstalled). */
    static void refreshToken(Context context) {
        Context app = context.getApplicationContext();
        FirebaseMessaging.getInstance().getToken().addOnSuccessListener(token -> save(app, token));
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
