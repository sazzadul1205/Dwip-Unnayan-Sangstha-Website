{{--
    ============================================================
    PRELOADER — MARKUP + HIDE LOGIC
    ============================================================
    Initial-paint loader only. It responds to a single event:

        app:ready  →  fired by <AppReady> in app.tsx after React
                      commits + browser paints two frames.

    Route-level navigation is intentionally NOT handled here.
    Inertia's built-in 2px progress bar covers that case, and each
    section renders its own skeleton while its data/chunk loads.

    Include in app.blade.php <body>:
        @include('partials.preloader', ['preloaderUrl' => $preloaderUrl])
--}}

<div id="app-loading" role="status" aria-label="Loading Dwip Unnayan Songstha" aria-busy="true">
    <div class="loader-container">
        <div class="loader-logo" aria-hidden="true">
            <img id="app-loading-logo"
                src="{{ $preloaderUrl }}"
                data-fallback="{{ asset('images/icon.png') }}"
                alt="Dwip Unnayan Songstha logo" />
        </div>
        <div class="loader-text">
            <p class="loader-title">Dwip Unnayan Songstha</p>
            <p class="loader-subtitle">Island Development Association</p>
        </div>
        <div class="loader-progress-track">
            <div class="loader-progress-cover" id="loader-progress-cover"></div>
        </div>
    </div>
</div>

<script nonce="{{ $cspNonce ?? '' }}">
    (function() {
        var loading = document.getElementById('app-loading');
        var cover = document.getElementById('loader-progress-cover');
        var logo = document.getElementById('app-loading-logo');
        if (logo) {
            logo.addEventListener('error', function() {
                var fallback = logo.getAttribute('data-fallback');
                if (fallback && logo.src !== fallback) {
                    logo.src = fallback;
                }
            }, { once: true });
        }
        if (!loading) return;

        var hidden = false;

        function hideLoader() {
            if (hidden) return;
            hidden = true;

            loading.setAttribute('aria-busy', 'false');
            if (cover) cover.classList.add('done');
            loading.classList.add('hidden');

            setTimeout(function() {
                if (loading.parentNode) loading.style.display = 'none';
            }, 250);
        }

        // Only event we care about — the very first paint of the app.
        window.addEventListener('app:ready', hideLoader, {
            once: true
        });

        // Safety net: if React never signals ready (JS crash, network hang),
        // reveal the page after 8s so the user is never stuck on a blank screen.
        setTimeout(hideLoader, 8000);
    })();
</script>
