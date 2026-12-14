package com.cooltek.staff;

import android.Manifest;
import android.annotation.SuppressLint;
import android.app.DownloadManager;
import android.app.NotificationManager;
import android.content.ActivityNotFoundException;
import android.content.ClipData;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.media.RingtoneManager;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.os.Environment;
import android.os.PowerManager;
import android.print.PrintAttributes;
import android.print.PrintManager;
import android.provider.Settings;
import android.view.View;
import android.view.ViewGroup;
import android.webkit.CookieManager;
import android.webkit.MimeTypeMap;
import android.webkit.RenderProcessGoneDetail;
import android.webkit.URLUtil;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.Toast;

import androidx.activity.ComponentActivity;
import androidx.activity.EdgeToEdge;
import androidx.activity.OnBackPressedCallback;
import androidx.activity.result.ActivityResultLauncher;
import androidx.activity.result.contract.ActivityResultContracts;
import androidx.core.app.NotificationManagerCompat;
import androidx.core.content.IntentCompat;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;
import androidx.webkit.WebViewCompat;
import androidx.webkit.WebViewFeature;

import java.util.ArrayList;
import java.util.Collections;
import java.util.LinkedHashSet;
import java.util.List;
import java.util.Locale;
import java.util.Set;

/**
 * The app's one screen: the Cooltek staff pages in a WebView, full screen with no browser bar.
 * Only the Cooltek site opens here (Site.owns); calls, Messenger, maps and other sites open in the
 * phone's own apps. Pages on the site can reach the app through AppBridge.
 */
public class MainActivity extends ComponentActivity {

    static final String EXTRA_URL = "com.cooltek.staff.extra.URL";

    private WebView web;
    private View loading;
    private View slowNote;
    private View offline;
    private boolean mainFrameFailed;
    private ValueCallback<Uri[]> pendingFiles;
    private boolean openSettingsIfRefused;

    private final ActivityResultLauncher<Intent> pickFiles = registerForActivityResult(
            new ActivityResultContracts.StartActivityForResult(),
            result -> {
                if (pendingFiles != null) {
                    pendingFiles.onReceiveValue(pickedFiles(result.getResultCode(), result.getData()));
                    pendingFiles = null;
                }
            });

    private final ActivityResultLauncher<String> askNotifications = registerForActivityResult(
            new ActivityResultContracts.RequestPermission(),
            granted -> {
                if (!granted && openSettingsIfRefused) {
                    openAppSettings(Settings.ACTION_APP_NOTIFICATION_SETTINGS);
                }
                openSettingsIfRefused = false;
            });

    /** The phone's sound picker, for the job alarm's sound (AlarmSound). */
    private final ActivityResultLauncher<Intent> pickSound = registerForActivityResult(
            new ActivityResultContracts.StartActivityForResult(),
            result -> {
                if (result.getResultCode() == RESULT_OK && result.getData() != null) {
                    AlarmSound.save(this, IntentCompat.getParcelableExtra(result.getData(), RingtoneManager.EXTRA_RINGTONE_PICKED_URI, Uri.class));
                }
            });

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        EdgeToEdge.enable(this);
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_main);

        // The page fits between the status bar, the navigation bar and the keyboard.
        ViewCompat.setOnApplyWindowInsetsListener(findViewById(R.id.root), (view, insets) -> {
            Insets bars = insets.getInsets(WindowInsetsCompat.Type.systemBars() | WindowInsetsCompat.Type.displayCutout() | WindowInsetsCompat.Type.ime());
            view.setPadding(bars.left, bars.top, bars.right, bars.bottom);
            return WindowInsetsCompat.CONSUMED;
        });

        web = findViewById(R.id.web);
        loading = findViewById(R.id.loading);
        slowNote = findViewById(R.id.slow_note);
        offline = findViewById(R.id.offline);
        findViewById(R.id.retry).setOnClickListener(view -> {
            offline.setVisibility(View.GONE);
            loading.setVisibility(View.VISIBLE);
            web.reload();
        });

        Alarms.createChannels(this);
        BackupAlarms.restore(this);
        PushService.refreshToken(this);
        setUpWebView();

        getOnBackPressedDispatcher().addCallback(this, new OnBackPressedCallback(true) {
            @Override
            public void handleOnBackPressed() {
                if (web.canGoBack()) {
                    web.goBack();
                } else {
                    moveTaskToBack(true);
                }
            }
        });

        if (savedInstanceState == null || web.restoreState(savedInstanceState) == null) {
            web.loadUrl(startUrl(getIntent()));
        }

        // The free server sleeps when nobody uses it; waking it takes up to a minute.
        slowNote.postDelayed(() -> slowNote.setVisibility(View.VISIBLE), 6000);

        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU
                && checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) {
            askNotifications.launch(Manifest.permission.POST_NOTIFICATIONS);
        }
    }

    @Override
    protected void onNewIntent(Intent intent) {
        super.onNewIntent(intent);
        setIntent(intent);
        String url = intent.getStringExtra(EXTRA_URL);

        if (Site.owns(url)) {
            web.loadUrl(url);
        }
    }

    @Override
    protected void onSaveInstanceState(Bundle outState) {
        super.onSaveInstanceState(outState);
        if (web != null) {
            web.saveState(outState);
        }
    }

    @Override
    protected void onDestroy() {
        if (web != null) {
            web.destroy();
        }
        super.onDestroy();
    }

    private String startUrl(Intent intent) {
        String url = intent != null ? intent.getStringExtra(EXTRA_URL) : null;

        // The login page sends someone already logged in straight to their home page.
        return Site.owns(url) ? url : Site.url("/staff/login");
    }

    /*
     * JavaScript is needed by the staff pages. Only the Cooltek site over https loads here (other
     * links open outside), so no other page's script ever runs in this WebView.
     */
    @SuppressLint("SetJavaScriptEnabled")
    private void setUpWebView() {
        // Pulling past the top or bottom does not stretch the page (and its tab bar) like a rubber band.
        web.setOverScrollMode(View.OVER_SCROLL_NEVER);

        WebSettings settings = web.getSettings();
        settings.setJavaScriptEnabled(true);
        settings.setDomStorageEnabled(true);
        settings.setAllowFileAccess(false);
        settings.setAllowContentAccess(false);
        settings.setGeolocationEnabled(false);
        settings.setSupportMultipleWindows(false);
        settings.setMixedContentMode(WebSettings.MIXED_CONTENT_NEVER_ALLOW);
        // Lets the site show the app's own settings (App\Support\StaffApp). It grants nothing.
        settings.setUserAgentString(settings.getUserAgentString() + " CooltekStaffApp/" + BuildConfig.VERSION_NAME);

        WebView.setWebContentsDebuggingEnabled(BuildConfig.DEBUG);
        CookieManager.getInstance().setAcceptCookie(true);
        CookieManager.getInstance().setAcceptThirdPartyCookies(web, false);

        // window.CooltekStaffApp exists only in frames from the Cooltek site itself.
        if (WebViewFeature.isFeatureSupported(WebViewFeature.WEB_MESSAGE_LISTENER)) {
            WebViewCompat.addWebMessageListener(web, "CooltekStaffApp", Collections.singleton(Site.origin()), new AppBridge(this));
        }

        web.setWebViewClient(new WebViewClient() {
            @Override
            public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
                if (Site.owns(request.getUrl())) {
                    return false;
                }
                openOutside(request.getUrl());
                return true;
            }

            @Override
            public void onPageStarted(WebView view, String url, android.graphics.Bitmap favicon) {
                mainFrameFailed = false;
            }

            @Override
            public void onPageFinished(WebView view, String url) {
                loading.setVisibility(View.GONE);
                if (!mainFrameFailed) {
                    offline.setVisibility(View.GONE);
                }
            }

            @Override
            public void onReceivedError(WebView view, WebResourceRequest request, WebResourceError error) {
                if (request.isForMainFrame()) {
                    mainFrameFailed = true;
                    loading.setVisibility(View.GONE);
                    offline.setVisibility(View.VISIBLE);
                }
            }

            @Override
            public boolean onRenderProcessGone(WebView view, RenderProcessGoneDetail detail) {
                // The page's engine crashed or was closed for memory: start the screen again.
                ((ViewGroup) view.getParent()).removeView(view);
                view.destroy();
                web = null;
                recreate();
                return true;
            }
        });

        web.setWebChromeClient(new WebChromeClient() {
            @Override
            public boolean onShowFileChooser(WebView view, ValueCallback<Uri[]> callback, FileChooserParams params) {
                if (pendingFiles != null) {
                    pendingFiles.onReceiveValue(null);
                }
                pendingFiles = callback;

                try {
                    pickFiles.launch(fileChooser(params));
                } catch (ActivityNotFoundException e) {
                    pendingFiles = null;
                    return false;
                }

                return true;
            }
        });

        web.setDownloadListener((url, userAgent, contentDisposition, mimeType, length) -> download(url, userAgent, contentDisposition, mimeType));
    }

    /**
     * The phone's file picker for a file box on the page. WebView's own createIntent() asks only for
     * the first accepted type (so "image/*,video/*" hid videos) and never allows picking several.
     */
    private static Intent fileChooser(WebChromeClient.FileChooserParams params) {
        Set<String> types = new LinkedHashSet<>();
        for (String accepted : params.getAcceptTypes()) {
            for (String type : accepted.split(",")) {
                String clean = type.trim().toLowerCase(Locale.ROOT);
                if (clean.startsWith(".")) {
                    clean = MimeTypeMap.getSingleton().getMimeTypeFromExtension(clean.substring(1));
                }
                if (clean != null && clean.contains("/")) {
                    types.add(clean);
                }
            }
        }

        Intent intent = new Intent(Intent.ACTION_GET_CONTENT);
        intent.addCategory(Intent.CATEGORY_OPENABLE);
        if (types.size() == 1) {
            intent.setType(types.iterator().next());
        } else {
            intent.setType("*/*");
            if (!types.isEmpty()) {
                intent.putExtra(Intent.EXTRA_MIME_TYPES, types.toArray(new String[0]));
            }
        }
        intent.putExtra(Intent.EXTRA_ALLOW_MULTIPLE, params.getMode() == WebChromeClient.FileChooserParams.MODE_OPEN_MULTIPLE);

        return intent;
    }

    /**
     * The files the picker gave back. Several come in the ClipData, which WebView's own parseResult()
     * ignores, so picking more than one used to give the page nothing.
     */
    private static Uri[] pickedFiles(int resultCode, Intent data) {
        if (resultCode != RESULT_OK || data == null) {
            return null;
        }

        List<Uri> files = new ArrayList<>();
        ClipData clip = data.getClipData();
        if (clip != null) {
            for (int i = 0; i < clip.getItemCount(); i++) {
                Uri uri = clip.getItemAt(i).getUri();
                if (uri != null) {
                    files.add(uri);
                }
            }
        }
        if (files.isEmpty() && data.getData() != null) {
            files.add(data.getData());
        }

        return files.isEmpty() ? null : files.toArray(new Uri[0]);
    }

    /** CSV exports and other files from the site go to Downloads, with this login's cookie. */
    private void download(String url, String userAgent, String contentDisposition, String mimeType) {
        Uri uri = Uri.parse(url);

        if (!Site.owns(uri)) {
            openOutside(uri);
            return;
        }

        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.Q) {
            Toast.makeText(this, R.string.download_on_computer, Toast.LENGTH_LONG).show();
            return;
        }

        String name = URLUtil.guessFileName(url, contentDisposition, mimeType);
        DownloadManager.Request request = new DownloadManager.Request(uri)
                .addRequestHeader("Cookie", String.valueOf(CookieManager.getInstance().getCookie(url)))
                .addRequestHeader("User-Agent", userAgent)
                .setMimeType(mimeType)
                .setTitle(name)
                .setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED)
                .setDestinationInExternalPublicDir(Environment.DIRECTORY_DOWNLOADS, name);

        getSystemService(DownloadManager.class).enqueue(request);
        Toast.makeText(this, getString(R.string.downloading, name), Toast.LENGTH_SHORT).show();
    }

    /** Links that are not on the site: the phone's own apps. Anything else (intent:, file:, javascript:) is ignored. */
    private void openOutside(Uri uri) {
        String scheme = uri.getScheme() == null ? "" : uri.getScheme().toLowerCase(Locale.ROOT);

        switch (scheme) {
            case "https":
            case "http":
            case "tel":
            case "sms":
            case "mailto":
            case "geo":
                try {
                    startActivity(new Intent(Intent.ACTION_VIEW, uri).addCategory(Intent.CATEGORY_BROWSABLE));
                } catch (ActivityNotFoundException e) {
                    Toast.makeText(this, R.string.no_app_for_link, Toast.LENGTH_SHORT).show();
                }
                break;
            default:
                break;
        }
    }

    /* ---- Asked for by pages through AppBridge ---- */

    /** What the alarm page shows: the push token, and whether the phone lets alarms through. */
    boolean notificationsAllowed() {
        NotificationManager manager = getSystemService(NotificationManager.class);
        android.app.NotificationChannel ring = manager.getNotificationChannel(Alarms.CHANNEL_ALARM);

        return NotificationManagerCompat.from(this).areNotificationsEnabled()
                && (ring == null || ring.getImportance() >= NotificationManager.IMPORTANCE_HIGH);
    }

    boolean fullScreenAllowed() {
        return Build.VERSION.SDK_INT < Build.VERSION_CODES.UPSIDE_DOWN_CAKE
                || getSystemService(NotificationManager.class).canUseFullScreenIntent();
    }

    boolean backgroundAllowed() {
        return getSystemService(PowerManager.class).isIgnoringBatteryOptimizations(getPackageName());
    }

    /**
     * The phone's settings screen for one thing the alarm page lists. Asking to skip battery saving
     * is what an alarm app needs (BatteryLife is a Play Store rule; this app is installed directly).
     */
    @SuppressLint("BatteryLife")
    void openSettings(String what) {
        switch (what) {
            case "notifications":
                if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU
                        && checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) {
                    openSettingsIfRefused = true;
                    askNotifications.launch(Manifest.permission.POST_NOTIFICATIONS);
                } else if (!NotificationManagerCompat.from(this).areNotificationsEnabled()) {
                    openAppSettings(Settings.ACTION_APP_NOTIFICATION_SETTINGS);
                } else {
                    openChannelSettings();
                }
                break;
            case "fullScreen":
                if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.UPSIDE_DOWN_CAKE) {
                    tryToOpen(new Intent(Settings.ACTION_MANAGE_APP_USE_FULL_SCREEN_INTENT, Uri.parse("package:" + getPackageName())));
                }
                break;
            case "background":
                // Allowed for this app's purpose: alarms must arrive while the phone sleeps.
                tryToOpen(new Intent(Settings.ACTION_REQUEST_IGNORE_BATTERY_OPTIMIZATIONS, Uri.parse("package:" + getPackageName())));
                break;
            case "sound":
                try {
                    pickSound.launch(AlarmSound.picker(this));
                } catch (ActivityNotFoundException e) {
                    openChannelSettings();
                }
                break;
            case "live":
                // Android 16: the switch for this app's Live Updates.
                if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.BAKLAVA) {
                    openAppSettings(Settings.ACTION_APP_NOTIFICATION_PROMOTION_SETTINGS);
                }
                break;
            case "autostart":
                // The phone maker's Auto-start list; the app's info page on phones without one.
                Intent autostart = Autostart.screen(this);
                tryToOpen(autostart != null ? autostart : new Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.parse("package:" + getPackageName())));
                break;
            default:
                break;
        }
    }

    /** Prints the page on screen (sticker sheets, the flyer) through the phone's printing. */
    void print(String title) {
        String name = title == null || title.isEmpty() ? getString(R.string.app_name) : title;
        PrintManager printing = getSystemService(PrintManager.class);
        printing.print(name, web.createPrintDocumentAdapter(name), new PrintAttributes.Builder().build());
    }

    private void openChannelSettings() {
        tryToOpen(new Intent(Settings.ACTION_CHANNEL_NOTIFICATION_SETTINGS)
                .putExtra(Settings.EXTRA_APP_PACKAGE, getPackageName())
                .putExtra(Settings.EXTRA_CHANNEL_ID, Alarms.CHANNEL_ALARM));
    }

    private void openAppSettings(String action) {
        tryToOpen(new Intent(action).putExtra(Settings.EXTRA_APP_PACKAGE, getPackageName()));
    }

    /** Some phones lack a settings screen: the app's info page is the fallback. */
    private void tryToOpen(Intent intent) {
        try {
            startActivity(intent);
        } catch (ActivityNotFoundException | SecurityException e) {
            startActivity(new Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.parse("package:" + getPackageName())));
        }
    }
}
