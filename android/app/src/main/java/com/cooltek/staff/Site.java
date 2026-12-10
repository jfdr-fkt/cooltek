package com.cooltek.staff;

import android.net.Uri;

/**
 * The Cooltek website this app opens (BuildConfig.SITE_URL), and the check that a link belongs to
 * it. Only the site's own pages open inside the app and can talk to it; every other link opens in
 * the phone's browser or app for it (calls, Messenger, maps).
 */
final class Site {

    static final Uri BASE = Uri.parse(BuildConfig.SITE_URL);

    private Site() {
    }

    /** The site's origin, e.g. "https://cooltek.onrender.com". */
    static String origin() {
        return BASE.getScheme() + "://" + BASE.getEncodedAuthority();
    }

    /** True when the link is on the site itself: same scheme, host and port, and no user name. */
    static boolean owns(Uri uri) {
        return uri != null
                && BASE.getScheme().equalsIgnoreCase(String.valueOf(uri.getScheme()))
                && BASE.getHost().equalsIgnoreCase(String.valueOf(uri.getHost()))
                && BASE.getPort() == uri.getPort()
                && uri.getUserInfo() == null;
    }

    static boolean owns(String url) {
        return url != null && !url.isEmpty() && owns(Uri.parse(url));
    }

    /** A page of the site, e.g. url("/staff/login"). */
    static String url(String path) {
        return BASE.buildUpon().encodedPath(path).clearQuery().fragment(null).build().toString();
    }
}
