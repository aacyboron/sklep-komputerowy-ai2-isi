const button = document.querySelector('[data-theme-toggle]');

function updateThemeButton() {
    if (!button) return;
    const light = document.documentElement.dataset.theme === 'light';
    button.setAttribute('aria-pressed', String(light));
    button.setAttribute('aria-label', light ? 'Włącz ciemny motyw' : 'Włącz jasny motyw');
    button.querySelector('[data-theme-icon]').textContent = light ? '☾' : '☀';
    button.querySelector('[data-theme-label]').textContent = light ? 'Ciemny motyw' : 'Jasny motyw';
}

updateThemeButton();
button?.addEventListener('click', () => {
    const next = document.documentElement.dataset.theme === 'light' ? 'dark' : 'light';
    document.documentElement.dataset.theme = next;
    try { localStorage.setItem('techblef-theme', next); } catch (_) { /* Choice still works for this page. */ }
    updateThemeButton();
});
