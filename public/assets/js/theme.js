(() => {
    'use strict';

    const storageKey = 'contact-manager.theme';
    const root = document.documentElement;
    const themeChoices = ['light', 'dark', 'system'];
    const systemTheme = window.matchMedia('(prefers-color-scheme: dark)');

    /** @returns {'light' | 'dark' | 'system'} */
    function readPreference() {
        try {
            const saved = window.localStorage.getItem(storageKey);
            return themeChoices.includes(saved) ? saved : 'light';
        } catch {
            return 'light';
        }
    }

    let preference = readPreference();

    function resolveTheme() {
        return preference === 'dark' || (preference === 'system' && systemTheme.matches) ? 'dark' : 'light';
    }

    root.dataset.bsTheme = resolveTheme();

    document.addEventListener('DOMContentLoaded', () => {
        const picker = document.querySelector('[data-theme-picker]');
        const button = document.getElementById('theme-toggle');
        const menu = document.getElementById('theme-menu');
        const preferenceLabel = document.getElementById('theme-preference');
        const buttonIcon = button.querySelector('[data-theme-icon]');
        const options = Array.from(menu.querySelectorAll('[data-theme-option]'));
        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

        function updateSelection() {
            options.forEach((option) => {
                const selected = option.dataset.themeOption === preference;
                option.setAttribute('aria-checked', String(selected));
                if (selected) {
                    preferenceLabel.textContent = option.querySelector('span').textContent;
                    buttonIcon.setAttribute('href', option.querySelector('use').getAttribute('href'));
                }
            });
        }

        function applyTheme() {
            if (root.dataset.bsTheme === resolveTheme()) {
                return;
            }

            const changeTheme = () => {
                root.dataset.bsTheme = resolveTheme();
            };
            if (!reducedMotion.matches && typeof document.startViewTransition === 'function') {
                document.startViewTransition(changeTheme);
            } else {
                changeTheme();
            }
        }

        function openMenu(index) {
            menu.hidden = false;
            button.setAttribute('aria-expanded', 'true');
            options[index].focus();
        }

        function closeMenu(restoreFocus = false) {
            if (menu.hidden) {
                return;
            }

            button.setAttribute('aria-expanded', 'false');
            if (restoreFocus) {
                button.focus();
            }
            menu.hidden = true;
        }

        button.addEventListener('click', () => {
            if (menu.hidden) {
                openMenu(0);
            } else {
                closeMenu(true);
            }
        });

        button.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                openMenu(event.key === 'ArrowDown' ? 0 : options.length - 1);
            }
        });

        menu.addEventListener('keydown', (event) => {
            const index = options.indexOf(document.activeElement);
            let nextIndex;

            switch (event.key) {
                case 'ArrowDown':
                    nextIndex = (index + 1) % options.length;
                    break;
                case 'ArrowUp':
                    nextIndex = (index + options.length - 1) % options.length;
                    break;
                case 'Home':
                    nextIndex = 0;
                    break;
                case 'End':
                    nextIndex = options.length - 1;
                    break;
                case 'Escape':
                    event.preventDefault();
                    closeMenu(true);
                    return;
                case 'Tab':
                    closeMenu(true);
                    return;
                default:
                    return;
            }

            event.preventDefault();
            options[nextIndex].focus();
        });

        menu.addEventListener('click', (event) => {
            const option = event.target.closest('[data-theme-option]');
            if (!option) {
                return;
            }

            preference = option.dataset.themeOption;
            try {
                window.localStorage.setItem(storageKey, preference);
            } catch {
                // The theme remains usable when storage is unavailable.
            }

            closeMenu(true);
            updateSelection();
            applyTheme();
        });

        picker.addEventListener('focusout', (event) => {
            if (event.relatedTarget && !picker.contains(event.relatedTarget)) {
                closeMenu();
            }
        });

        document.addEventListener('click', (event) => {
            if (!picker.contains(event.target)) {
                closeMenu(menu.contains(document.activeElement));
            }
        });

        systemTheme.addEventListener('change', () => {
            if (preference === 'system') {
                applyTheme();
            }
        });

        applyTheme();
        updateSelection();
        picker.hidden = false;
    });
})();
