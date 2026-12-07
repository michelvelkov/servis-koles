(() => {
    const root = document.documentElement;
    const storageKey = 'servis-koles-tema';
    const system = window.matchMedia('(prefers-color-scheme: dark)');

    function applyPreference(theme) {
        if (theme === 'light' || theme === 'dark') {
            root.dataset.theme = theme;
        } else {
            delete root.dataset.theme;
        }
    }

    try {
        applyPreference(localStorage.getItem(storageKey));
    } catch {
        // Nastavitev sistema je na voljo tudi brez dostopa do shrambe.
    }

    document.addEventListener('DOMContentLoaded', () => {
        const buttons = document.querySelectorAll('[data-theme-toggle]');

        function nextTheme() {
            const current = root.dataset.theme ?? (system.matches ? 'dark' : 'light');
            return current === 'dark' ? 'light' : 'dark';
        }

        function updateButtons() {
            const target = nextTheme();
            const label = target === 'dark' ? 'Temni način' : 'Svetli način';

            for (const button of buttons) {
                button.dataset.targetTheme = target;
                button.querySelector('.theme-label').textContent = label;
                button.title = label;
                button.hidden = false;
            }
        }

        for (const button of buttons) {
            button.addEventListener('click', () => {
                const theme = nextTheme();
                applyPreference(theme);
                try {
                    localStorage.setItem(storageKey, theme);
                } catch {
                    // Izbira še vedno velja na trenutni strani.
                }
                updateButtons();
            });
        }

        system.addEventListener('change', updateButtons);
        window.addEventListener('storage', event => {
            if (event.storageArea === localStorage && (event.key === storageKey || event.key === null)) {
                applyPreference(event.newValue);
                updateButtons();
            }
        });
        updateButtons();
    });
})();
