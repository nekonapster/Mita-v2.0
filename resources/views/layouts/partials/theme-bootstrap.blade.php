<script>
    (() => {
        let preference;
        try {
            preference = localStorage.getItem('mita_theme');
        } catch {
            return;
        }

        const root = document.documentElement;
        root.classList.toggle('light', preference === 'light');
        if (/^daisy:[a-z]+$/.test(preference ?? '')) {
            root.dataset.theme = preference.slice(6);
        }
    })();
</script>
