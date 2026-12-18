const alertSelector = '[role="alert"]:not([data-alert-persist]), .dui-alert:not([data-alert-persist])';
const timers = new WeakMap();

function startTimer(alert) {
    clearTimeout(timers.get(alert));
    alert.removeAttribute('data-alert-expired');
    timers.set(alert, setTimeout(() => {
        if (alert.isConnected) {
            alert.setAttribute('data-alert-expired', '');
        }
        timers.delete(alert);
    }, 7000));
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

        if (container?.matches(alertSelector)) {
            startTimer(container);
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
    // Una nueva respuesta puede contener el mismo mensaje de validación.
    Livewire.hook('morphed', ({ el }) => scan(el));
});

document.addEventListener('livewire:navigated', () => scan(document));