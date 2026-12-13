{{--
    Runs before the page is drawn, so nothing flashes:
    - marks "JavaScript on" (the booking wizard does not show all steps first);
    - applies dark mode when the person chose it with the switch (saved in this browser only)
      or, until they choose, when the phone itself is set to dark;
    - page motion (app.js, initPageTransitions): "same-page" when the same page opens again (another
      day, list or page number), so only its lists move; "tab-same" when the tab bar highlight is
      already on this page's tab (it slid there on the tap), so it does not grow in a second time;
      data-slide when that glide was still under way as the page changed, so this page carries it on
      from the same point (CSS tab-slide; 340 ms, as SLIDE_MS in app.js).
      All use sessionStorage: this tab only, gone when it is closed, never sent anywhere.
    - "calm-motion" on a phone that drops frames (app.js, initMotionCheck; kept in localStorage), or
      when set by hand with ?motion=calm (?motion=full forces the full motion, ?motion=auto measures again).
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
            // ?motion=calm or ?motion=full sets it by hand on this phone; ?motion=auto lets app.js decide again.
            var forced = /[?&]motion=(calm|full|auto)(&|$)/.exec(location.search);
            if (forced && forced[1] === 'auto') localStorage.removeItem('cooltek_motion');
            else if (forced) localStorage.setItem('cooltek_motion', JSON.stringify({ runs: 0, slow: 0, mode: forced[1] }));
            var motion = JSON.parse(localStorage.getItem('cooltek_motion') || 'null');
            if (motion && motion.mode === 'calm') root.classList.add('calm-motion');
        } catch (e) {}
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
            var slide = JSON.parse(sessionStorage.getItem('cooltek_slide') || 'null');
            sessionStorage.removeItem('cooltek_slide');
            var elapsed = slide ? Date.now() - slide.at : -1;
            if (elapsed >= 0 && elapsed < 340 && (slide.group === 'tabs' || slide.group === 'seg') && isFinite(slide.shift)) {
                root.setAttribute('data-slide', slide.group);
                root.style.setProperty('--slide-dx', Number(slide.shift) + 'px');
                root.style.setProperty('--slide-delay', -elapsed + 'ms');
            }
        } catch (e) {}
    })(document.documentElement);
</script>
