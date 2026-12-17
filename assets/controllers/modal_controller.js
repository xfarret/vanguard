import { Controller } from '@hotwired/stimulus';

/*
 * Fenêtre modale (composant x-modal de Laravel). Elle s'ouvre avec l'événement
 * « open-modal » dont le détail est son nom, comme $dispatch('open-modal', 'nom') :
 * voir le contrôleur modal-trigger. Échap, le fond et le bouton de fermeture la ferment.
 * Un composant Live envoie le nom dans un objet : dispatchBrowserEvent('close-modal', {name}).
 */
export default class extends Controller {
    static values = { name: String, show: Boolean };

    connect() {
        if (this.showValue) {
            this.open();
        }
    }

    openFromEvent(event) {
        if (this.isNamed(event)) {
            this.open();
        }
    }

    closeFromEvent(event) {
        if (this.isNamed(event)) {
            this.close();
        }
    }

    open() {
        this.element.classList.remove('hidden');
        document.body.classList.add('overflow-y-hidden');
        setTimeout(() => this.element.querySelector('[autofocus]')?.focus(), 100);
    }

    close() {
        if (this.element.classList.contains('hidden')) {
            return;
        }
        this.element.classList.add('hidden');
        document.body.classList.remove('overflow-y-hidden');
    }

    isNamed(event) {
        return event.detail === this.nameValue || event.detail?.name === this.nameValue;
    }

    disconnect() {
        document.body.classList.remove('overflow-y-hidden');
    }
}
