import { Controller } from '@hotwired/stimulus';

/*
 * Thème clair, sombre ou système, gardé dans localStorage.theme comme dans Laravel
 * (valeur vide pour « système »). Les boutons portent data-theme-value-param.
 */
export default class extends Controller {
    static targets = ['option'];

    connect() {
        this.media = window.matchMedia('(prefers-color-scheme: dark)');
        this.listener = () => this.apply();
        this.media.addEventListener('change', this.listener);
        this.apply();
    }

    disconnect() {
        this.media.removeEventListener('change', this.listener);
    }

    set({ params: { value } }) {
        localStorage.theme = value === 'system' ? '' : value;
        this.apply();
    }

    apply() {
        const theme = localStorage.theme || 'system';
        const dark = theme === 'dark' || (theme === 'system' && this.media.matches);
        document.documentElement.classList.toggle('dark', dark);
        this.optionTargets.forEach((option) => {
            option.dataset.selected = option.dataset.themeValueParam === theme ? 'true' : 'false';
        });
        window.dispatchEvent(new CustomEvent('themeChanged', { detail: theme }));
    }
}
