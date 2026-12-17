import { Controller } from '@hotwired/stimulus';

/*
 * Affiche ou masque un mot de passe : bascule le type du champ et les icônes.
 */
export default class extends Controller {
    static targets = ['shown', 'hidden'];

    toggle() {
        const input = this.element.querySelector('input');
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        this.shownTargets.forEach((element) => element.classList.toggle('hidden', !show));
        this.hiddenTargets.forEach((element) => element.classList.toggle('hidden', show));
    }
}
