{{--
    Runs before the page is drawn, so nothing flashes:
    - marks "JavaScript on" (the booking wizard does not show all steps first);
    - applies dark mode when the person chose it with the switch (saved in this browser only)
      or, until they choose, when the phone itself is set to dark;
    - page motion (app.js, initPageTransitions): "same-page" when the same page opens again (another
      day, list or page number), so only its lists move; "tab-same" when the tab bar highlight is
      already on this page's tab (it slid there on the tap), so it does not grow in a second time.
      Both use sessionStorage: this tab only, gone when it is closed, never sent anywhere.
    Allowed by the CSP through the per-request nonce. The switch itself is in app.js.
--}}
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    (function (root) {
        root.classList.add('js');
        var saved = null;
        try {
            saved = localStorage.getItem('cooltek_theme');
        } catch (e) {}
        if (saved === 'dark' || (saved !== 'light' && window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches)) {
            root.classList.add('dark');
            var meta = document.querySelector('meta[name="theme-color"]');
            if (meta) meta.content = meta.getAttribute('data-dark');
        }
        try {
            var path = location.pathname;
            if (sessionStorage.getItem('cooltek_path') === path && sessionStorage.getItem('cooltek_enter') !== 'page') {
                root.classList.add('same-page');
            }
            sessionStorage.setItem('cooltek_path', path);
            sessionStorage.removeItem('cooltek_enter');
            var tab = root.getAttribute('data-tab');
            if (tab) {
                if (sessionStorage.getItem('cooltek_tab') === tab) root.classList.add('tab-same');
                sessionStorage.setItem('cooltek_tab', tab);
            }
        } catch (e) {}
    })(document.documentElement);
</script>
