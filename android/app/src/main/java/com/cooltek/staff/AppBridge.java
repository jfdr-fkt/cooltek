package com.cooltek.staff;

import android.net.Uri;
import android.webkit.WebView;

import androidx.annotation.NonNull;
import androidx.webkit.JavaScriptReplyProxy;
import androidx.webkit.WebMessageCompat;
import androidx.webkit.WebViewCompat;
import androidx.webkit.WebViewFeature;

import org.json.JSONArray;
import org.json.JSONException;
import org.json.JSONObject;

/**
 * window.CooltekStaffApp: how the staff pages talk to the app (resources/js/app.js, askApp).
 * WebView offers it only to frames whose origin is the Cooltek site, and each message is checked
 * again here. It can read the push token and the alarm settings, open the phone's settings, keep the
 * coming job alarms as backups and print: nothing that reads other apps, files or contacts.
 *
 * Messages are JSON: {"id": 1, "cmd": "status"}; the answer carries the same id.
 */
final class AppBridge implements WebViewCompat.WebMessageListener {

    private final MainActivity activity;

    AppBridge(MainActivity activity) {
        this.activity = activity;
    }

    @Override
    public void onPostMessage(@NonNull WebView view, @NonNull WebMessageCompat message, @NonNull Uri sourceOrigin,
                              boolean isMainFrame, @NonNull JavaScriptReplyProxy replyProxy) {
        if (!isMainFrame || !Site.owns(sourceOrigin) || message.getData() == null) {
            return;
        }

        try {
            JSONObject request = new JSONObject(message.getData());
            JSONObject reply = new JSONObject().put("id", request.optInt("id"));

            switch (request.optString("cmd")) {
                case "status":
                    Boolean autostart = Autostart.status(activity);
                    Boolean live = LiveJob.allowed(activity);
                    reply.put("token", PushService.savedToken(activity))
                            .put("notifications", activity.notificationsAllowed())
                            .put("fullScreen", activity.fullScreenAllowed())
                            .put("background", activity.backgroundAllowed())
                            .put("sound", AlarmSound.title(activity))
                            .put("autostart", autostart == null ? JSONObject.NULL : autostart)
                            .put("live", live == null ? JSONObject.NULL : live)
                            .put("backups", BackupAlarms.count(activity))
                            .put("version", BuildConfig.VERSION_NAME);
                    break;
                case "schedule":
                    reply.put("backups", BackupAlarms.replace(activity, request.optJSONArray("alarms")));
                    break;
                case "signedOut":
                    // The login page: what this phone kept for the last person goes.
                    BackupAlarms.replace(activity, new JSONArray());
                    LiveJob.clearAll(activity);
                    reply.put("ok", true);
                    break;
                case "confirm":
                    if ("autostart".equals(request.optString("what"))) {
                        Autostart.confirm(activity);
                    }
                    reply.put("ok", true);
                    break;
                case "open":
                    activity.openSettings(request.optString("what"));
                    reply.put("ok", true);
                    break;
                case "print":
                    activity.print(request.optString("title"));
                    reply.put("ok", true);
                    break;
                default:
                    reply.put("error", "unknown command");
                    break;
            }

            if (WebViewFeature.isFeatureSupported(WebViewFeature.WEB_MESSAGE_LISTENER)) {
                replyProxy.postMessage(reply.toString());
            }
        } catch (JSONException e) {
            // Not a message from our pages: ignored.
        }
    }
}
