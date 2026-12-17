import { Controller } from '@hotwired/stimulus';

/*
 * Journal de la sauvegarde en cours (StreamBackupTaskLogEvent de Laravel) : chaque message
 * Mercure porte le journal complet, qui remplace le contenu de la cible « output ».
 */
export default class extends Controller {
    static targets = ['output', 'streaming'];
    static values = { url: String };

    connect() {
        this.source = new EventSource(this.urlValue, { withCredentials: true });
        this.source.onmessage = (event) => {
            const { logOutput } = JSON.parse(event.data);
            this.outputTarget.value = logOutput;
            this.outputTarget.scrollTop = this.outputTarget.scrollHeight;
            this.streamingTarget.classList.remove('hidden');
        };
    }

    disconnect() {
        this.source?.close();
    }
}
