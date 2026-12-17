import { Controller } from '@hotwired/stimulus';
import { getComponent } from '@symfony/ux-live-component';

/*
 * Abonne un composant Live à un sujet Mercure (les canaux privés Echo de Laravel) : chaque
 * message appelle l'action donnée, ou redessine le composant.
 */
export default class extends Controller {
    static values = { url: String, action: String };

    async connect() {
        this.component = await getComponent(this.element);
        this.source = new EventSource(this.urlValue, { withCredentials: true });
        this.source.onmessage = () => {
            if (this.actionValue) {
                this.component.action(this.actionValue);
            } else {
                this.component.render();
            }
        };
    }

    disconnect() {
        this.source?.close();
    }
}
