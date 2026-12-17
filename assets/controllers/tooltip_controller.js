import { Controller } from '@hotwired/stimulus';
import tippy from 'tippy.js';
import 'tippy.js/dist/tippy.min.css';

/*
 * Info-bulle Tippy, comme les x-tooltip / tippy() des vues Laravel :
 * data-controller="tooltip" data-tooltip-content-value="texte".
 */
export default class extends Controller {
    static values = { content: String };

    connect() {
        this.tippy = tippy(this.element, { content: this.contentValue });
    }

    disconnect() {
        this.tippy?.destroy();
    }
}
