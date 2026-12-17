import { Controller } from '@hotwired/stimulus';

/*
 * Affiche ou cache des éléments (menu mobile, bandeau qu'on ferme...).
 * Les cibles « content » basculent la classe « hidden » ; les cibles « hide » se cachent.
 */
export default class extends Controller {
    static targets = ['content'];

    toggle() {
        this.contentTargets.forEach((element) => element.classList.toggle('hidden'));
    }

    hide() {
        this.element.classList.add('hidden');
    }
}
