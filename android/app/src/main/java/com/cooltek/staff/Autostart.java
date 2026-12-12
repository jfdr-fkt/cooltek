package com.cooltek.staff;

import android.content.ComponentName;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.ActivityInfo;
import android.content.pm.PackageManager;
import android.content.pm.ResolveInfo;

/**
 * The phone maker's own "Auto-start" switch. Tecno, Infinix and itel (Phone Master), vivo, Xiaomi,
 * OPPO, realme and Huawei add one: while it is off, an app that is not open is kept from waking up
 * for its alarms and messages. Android cannot read it, so the person turns it on and says so on the
 * alarm page ("It's on"), which is remembered here.
 */
final class Autostart {

    /** Each maker's Auto-start screen; the first one this phone has is used (manifest: queries). */
    private static final ComponentName[] SCREENS = {
            // Tecno, Infinix, itel
            new ComponentName("com.transsion.phonemaster", "com.cyin.himgr.autostart.AutoStartActivity"),
            // vivo, iQOO
            new ComponentName("com.vivo.permissionmanager", "com.vivo.permissionmanager.activity.BgStartUpManagerActivity"),
            new ComponentName("com.iqoo.secure", "com.iqoo.secure.ui.phoneoptimize.AddWhiteListActivity"),
            new ComponentName("com.iqoo.secure", "com.iqoo.secure.ui.phoneoptimize.BgStartUpManager"),
            // Xiaomi, Redmi, POCO
            new ComponentName("com.miui.securitycenter", "com.miui.permcenter.autostart.AutoStartManagementActivity"),
            // OPPO, realme
            new ComponentName("com.coloros.safecenter", "com.coloros.safecenter.permission.startup.StartupAppListActivity"),
            new ComponentName("com.coloros.safecenter", "com.coloros.safecenter.startupapp.StartupAppListActivity"),
            new ComponentName("com.oppo.safe", "com.oppo.safe.permission.startup.StartupAppListActivity"),
            // Huawei
            new ComponentName("com.huawei.systemmanager", "com.huawei.systemmanager.startupmgr.ui.StartupNormalAppListActivity"),
            new ComponentName("com.huawei.systemmanager", "com.huawei.systemmanager.optimize.process.ProtectActivity"),
    };

    private static final String PREFS = "autostart";
    private static final String CONFIRMED = "confirmed";

    private Autostart() {
    }

    /** Null on phones without such a switch; else whether the person said it is on. */
    static Boolean status(Context context) {
        return screen(context) == null ? null : prefs(context).getBoolean(CONFIRMED, false);
    }

    static void confirm(Context context) {
        prefs(context).edit().putBoolean(CONFIRMED, true).apply();
    }

    /** The Auto-start screen on this phone, or null when it has none that others may open. */
    static Intent screen(Context context) {
        PackageManager packages = context.getPackageManager();

        for (ComponentName screen : SCREENS) {
            Intent intent = new Intent().setComponent(screen).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
            ResolveInfo found = packages.resolveActivity(intent, 0);
            ActivityInfo activity = found == null ? null : found.activityInfo;

            if (activity != null && activity.exported && activity.enabled) {
                return intent;
            }
        }

        return null;
    }

    private static SharedPreferences prefs(Context context) {
        return context.getApplicationContext().getSharedPreferences(PREFS, Context.MODE_PRIVATE);
    }
}
