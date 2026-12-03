/** Handles the one open action menu in the directory. */
export function setupContactMenu(list, onAction, canOpen) {
    const template = document.getElementById('contact-menu-template');

    function close(restoreFocus = false) {
        const menu = list.querySelector('.contact-menu[data-open="true"]');
        if (!menu) return;
        const trigger = menu.previousElementSibling;
        if (restoreFocus) trigger.focus({ preventScroll: true });
        trigger.setAttribute('aria-expanded', 'false');
        menu.dataset.open = 'false';
        menu.inert = true;
    }

    function open(trigger, last = false) {
        if (!canOpen()) return;
        close();
        const menu = trigger.nextElementSibling;
        // Measure before opening while the closed menu remains in layout.
        menu.classList.toggle('menu-above', trigger.getBoundingClientRect().bottom + menu.offsetHeight + 8
            > document.documentElement.clientHeight);
        menu.inert = false;
        menu.dataset.open = 'true';
        trigger.setAttribute('aria-expanded', 'true');
        const items = menu.querySelectorAll('[role="menuitem"]');
        items[last ? items.length - 1 : 0].focus({ preventScroll: true });
    }

    list.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-contact-menu]');
        const action = event.target.closest('[data-contact-action]');
        if (trigger) {
            if (trigger.getAttribute('aria-expanded') === 'true') close(true);
            else open(trigger);
        }
        if (action) {
            const row = action.closest('[data-contact-id]');
            close(true);
            if (canOpen()) onAction(action.dataset.contactAction, Number(row.dataset.contactId));
        }
    });

    list.addEventListener('keydown', (event) => {
        const trigger = event.target.closest('[data-contact-menu]');
        if (trigger && ['ArrowDown', 'ArrowUp'].includes(event.key)) {
            event.preventDefault();
            open(trigger, event.key === 'ArrowUp');
            return;
        }

        const menu = event.target.closest('.contact-menu[data-open="true"]');
        if (!menu) return;
        if (event.key === 'Escape' || event.key === 'Tab') {
            if (event.key === 'Escape') event.preventDefault();
            close(true);
            return;
        }
        const items = [...menu.querySelectorAll('[role="menuitem"]')];
        const current = items.indexOf(document.activeElement);
        const next = {
            ArrowDown: (current + 1) % items.length,
            ArrowUp: (current + items.length - 1) % items.length,
            Home: 0,
            End: items.length - 1,
        }[event.key];
        if (next !== undefined) {
            event.preventDefault();
            items[next].focus({ preventScroll: true });
        }
    });

    document.addEventListener('click', (event) => {
        if (event.target.closest('.contact-actions')) return;
        const active = document.activeElement;
        close(active === document.body || !!active?.closest('.contact-menu'));
    });

    list.addEventListener('focusout', (event) => {
        const group = event.target.closest('.contact-actions');
        if (group && event.relatedTarget && !group.contains(event.relatedTarget)) close();
    });

    return {
        close,
        add(row, contact) {
            const actions = template.content.firstElementChild.cloneNode(true);
            const trigger = actions.firstElementChild;
            const menu = actions.lastElementChild;
            trigger.setAttribute('aria-label', `Acciones de ${contact.name}`);
            menu.id = `contact-menu-${contact.id}`;
            trigger.id = `contact-menu-button-${contact.id}`;
            trigger.setAttribute('aria-controls', menu.id);
            menu.setAttribute('aria-labelledby', trigger.id);
            row.dataset.contactId = String(contact.id);
            row.append(actions);
        },
    };
}
