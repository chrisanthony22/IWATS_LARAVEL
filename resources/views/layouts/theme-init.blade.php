{{-- resources/views/layouts/theme-init.blade.php
     Runs in <head> before the page paints, so there is no flash of the wrong theme. --}}
<script>
    (function () {
        function apply() {
            var theme = 'light';
            try {
                var saved = localStorage.getItem('theme');
                if (saved === 'light' || saved === 'dark') theme = saved;
            } catch (e) {}
            document.documentElement.setAttribute('data-theme', theme);
        }
        apply();
        window.addEventListener('pageshow', apply);   // back/forward cache
        window.addEventListener('storage', apply);    // changed in another tab
    })();
</script>