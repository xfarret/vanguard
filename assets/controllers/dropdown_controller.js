import { Controller } from '@hotwired/stimulus';

/*
 * Menu déroulant (composant x-dropdown de Laravel) : s'ouvre au clic, se ferme au clic
 * en dehors, sur Échap ou au clic sur un lien du menu.
 */
export default class extends Controller {
    static targets = ['menu'];

    toggle(event) {
        event.stopPropagation();
        this.menuTarget.classList.contains('hidden') ? this.open() : this.close();
    }

    open() {
        this.menuTarget.classList.remove('hidden');
        this.element.dataset.open = 'true';
    }

    close() {
        this.menuTarget.classList.add('hidden');
        delete this.element.dataset.open;
    }

    closeOutside(event) {
        if (!this.element.contains(event.target)) {
            this.close();
        }
    }
}
