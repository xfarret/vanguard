import { Controller } from '@hotwired/stimulus';

/*
 * Notifications en bas de l'écran (remplace livewire-toaster). Les messages flash de la
 * page sont rendus dans le gabarit, et un composant Live en ajoute avec l'événement
 * navigateur « toast » ({type, message}).
 */
export default class extends Controller {
    static targets = ['template', 'list'];

    connect() {
        this.listTarget.querySelectorAll('[data-toast]').forEach((toast) => this.schedule(toast));
    }

    add(event) {
        const { type, message } = event.detail;
        const fragment = this.templateTarget.content.cloneNode(true);
        const toast = fragment.querySelector('[data-toast]');
        toast.dataset.type = type;
        toast.querySelector('[data-message]').textContent = message;
        this.listTarget.appendChild(toast);
        this.schedule(toast);
    }

    dismiss(event) {
        event.currentTarget.closest('[data-toast]')?.remove();
    }

    schedule(toast) {
        setTimeout(() => toast.remove(), 3000);
    }
}
