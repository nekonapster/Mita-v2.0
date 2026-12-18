const alertSelector = '[role="alert"]:not([data-alert-persist]), .dui-alert:not([data-alert-persist])';
const timers = new WeakMap();

function startTimer(alert) {
    const message = alert.textContent.trim();
    const key = alert.getAttribute('data-alert-key');
    const previous = timers.get(alert);

    if (previous && previous.message === message && previous.key === key) {
        // Livewire puede volver a escribir los atributos durante una búsqueda.
        alert.toggleAttribute('data-alert-expired', previous.expired);
        return;
    }

    if (previous) clearTimeout(previous.timeout);
    alert.removeAttribute('data-alert-expired');

    const state = { message, key, expired: false, timeout: null };
    state.timeout = setTimeout(() => {
        state.expired = true;
        if (alert.isConnected) {
            alert.setAttribute('data-alert-expired', '');
        }
    }, 7000);
    timers.set(alert, state);
}

function scan(root) {
    if (root instanceof Element && root.matches(alertSelector)) {
        startTimer(root);
    }

    root.querySelectorAll?.(alertSelector).forEach(startTimer);
}

const observer = new MutationObserver(records => {
    for (const record of records) {
        const container = record.target instanceof Element
            ? record.target
            : record.target.parentElement;

        const alert = container?.closest(alertSelector);
        if (alert) {
            startTimer(alert);
        }

        for (const node of record.addedNodes) {
            if (node instanceof Element) scan(node);
        }
    }
});

function initializeAlerts() {
    scan(document);
    observer.observe(document.body, { childList: true, subtree: true, characterData: true });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeAlerts, { once: true });
} else {
    initializeAlerts();
}

document.addEventListener('livewire:init', () => {
    // Conserva el vencimiento de cada aviso al actualizar la pantalla.
    Livewire.hook('morphed', ({ el }) => scan(el));
});

document.addEventListener('livewire:navigated', () => scan(document));