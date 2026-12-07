{{--
    Runs before the page is drawn, so nothing flashes:
    - marks "JavaScript on" (the booking wizard does not show all steps first);
    - applies dark mode when the person chose it with the switch (saved in this browser only)
      or, until they choose, when the phone itself is set to dark.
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
    })(document.documentElement);
</script>
