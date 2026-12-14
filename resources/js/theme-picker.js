// import themes from 'daisyui/functions/themeOrder';

const themes = ['light', 'dark', 'cupcake', 'dracula', 'forest'];

const daisyThemes = new Set(themes.map(theme => 'daisy:' + theme));
const root = document.documentElement;

function applyTheme(preference) {
    root.classList.toggle('light', preference === 'light');
    if (daisyThemes.has(preference)) {
        root.dataset.theme = preference.slice(6);
    } else {
        delete root.dataset.theme;
    }
}

function initializeThemePicker() {
    const preference = root.dataset.theme
        ? 'daisy:' + root.dataset.theme
        : (root.classList.contains('light') ? 'light' : 'dark');
    const selected = daisyThemes.has(preference) || preference === 'light' ? preference : 'dark';
    applyTheme(selected);

    document.querySelectorAll('[data-mita-theme-picker]').forEach(picker => {
        const group = picker.querySelector('[data-mita-daisy-themes]');
        group.replaceChildren(...themes.map(theme => new Option(
            theme[0].toUpperCase() + theme.slice(1), 'daisy:' + theme
        )));
        picker.value = selected;
    });
}

initializeThemePicker();
document.addEventListener('livewire:navigated', initializeThemePicker);
document.addEventListener('change', event => {
    if (!event.target.matches('[data-mita-theme-picker]')) return;

    const preference = event.target.value;
    applyTheme(preference);
    try {
        localStorage.setItem('mita_theme', preference);
    } catch {
        // The current page can still use the chosen theme.
    }
});
