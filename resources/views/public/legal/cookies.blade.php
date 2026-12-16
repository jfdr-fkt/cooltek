@extends('layouts.public')

@section('title', 'Cookie Policy')

@section('content')
    <article class="prose-legal" lang="en">
        <h1 class="text-2xl font-semibold">Cookie Policy</h1>
        <p class="text-sm text-slate-600">Last updated: {{ \Carbon\Carbon::parse(config('cooltek.privacy.policy_updated'))->format('F j, Y') }}</p>
        @include('partials.legal-language')

        <p>
            A cookie is a small file a website stores in your browser. Cooltek uses <strong>only cookies that are strictly
            necessary</strong> for the website to work securely. We do not use analytics, advertising, social media or
            tracking cookies, and no third party sets cookies through this website. Because of this, there is nothing to
            switch on or off.
        </p>

        <table>
            <thead>
                <tr><th scope="col">Name</th><th scope="col">Purpose</th><th scope="col">How long</th></tr>
            </thead>
            <tbody>
                <tr>
                    <td><code>{{ $sessionCookie }}</code></td>
                    <td>Keeps your session: remembers the booking you just sent or looked up, and keeps staff logged in. Encrypted and not readable by scripts.</td>
                    <td>{{ $lifetime }} minutes after your last visit</td>
                </tr>
                <tr>
                    <td><code>XSRF-TOKEN</code></td>
                    <td>Security: proves that a form was sent from this website and not from another site (protection against cross-site request forgery).</td>
                    <td>{{ $lifetime }} minutes</td>
                </tr>
                <tr>
                    <td><code>cooltek_lang</code></td>
                    <td>Remembers the language you picked with the language button (English, Bisaya or Filipino). Set only when you pick one. Contains no personal data.</td>
                    <td>1 year</td>
                </tr>
            </tbody>
        </table>

        <h2>Local storage</h2>
        <p>
            When you tap "OK" on the cookie notice, your browser remembers it in local storage (<code>cooltek_cookie_notice_v1</code>)
            so the notice is not shown again. If you use the light/dark switch, your choice is remembered the same way
            (<code>cooltek_theme</code>). On a phone that struggles with the page animations, the site also notes
            that it should use calmer motion (<code>cooltek_motion</code>). On a staff phone with the Cooltek app, it also
            notes that the alarm setup page was shown once (<code>cooltek_alarm_setup</code>). None of these contains
            personal data, and none is ever sent to us.
        </p>
        <p>
            So that moving between pages looks smooth, each browser tab also remembers the address of the last page you
            opened, without the part after the "?", and where the menu's highlight was (session storage:
            <code>cooltek_path</code>, <code>cooltek_enter</code>, <code>cooltek_slide</code>, and <code>cooltek_tab</code>
            for staff). On staff phones it also notes when it last told the server which alarm settings the phone allows
            (<code>cooltek_check_in</code>), so it does not repeat this more than once a minute. All of this is deleted when
            you close the tab, and none of it is sent to us.
        </p>

        <h2>Saved site files</h2>
        <p>
            The site also keeps a copy of its own files (styles, scripts, fonts, icons and a small "No connection" page) in
            your browser, so pages open faster and the shop's number still shows when you are offline. Pages with your
            details are never saved.
        </p>

        <h2>Blocking cookies</h2>
        <p>
            You can block or delete cookies in your browser settings. If you block the cookies above, the booking and tracking
            forms will not work, because the website cannot confirm that the form came from you.
        </p>

        <p>Questions? See the <a class="link" href="{{ route('legal.privacy') }}">Privacy Policy</a> or contact the shop.</p>
    </article>
@endsection
