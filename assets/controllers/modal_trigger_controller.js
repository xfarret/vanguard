import { Controller } from '@hotwired/stimulus';

/*
 * Ouvre ou ferme une modale par son nom :
 * data-controller="modal-trigger" data-action="modal-trigger#open" data-modal-trigger-name-param="nom".
 */
export default class extends Controller {
    open({ params: { name } }) {
        window.dispatchEvent(new CustomEvent('open-modal', { detail: name }));
    }

    close({ params: { name } }) {
        window.dispatchEvent(new CustomEvent('close-modal', { detail: name }));
    }
}
