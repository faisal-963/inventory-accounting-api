{{-- Applies the saved language and theme before anything is painted (see resources/js/kit/prefs.js). --}}
<script>
    (function (root, store) {
        var locale = store.getItem('locale') || ((navigator.language || '').indexOf('ar') === 0 ? 'ar' : 'en');
        var theme = store.getItem('theme') || 'auto';
        root.lang = locale;
        root.dir = locale === 'ar' ? 'rtl' : 'ltr';
        root.dataset.theme = theme === 'auto' ? (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light') : theme;
    })(document.documentElement, localStorage);
</script>
