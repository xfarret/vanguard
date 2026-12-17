import { Controller } from '@hotwired/stimulus';

/*
 * Copie le texte de la cible « source » (ou la valeur « text ») et affiche la cible
 * « copied » pendant deux secondes.
 */
export default class extends Controller {
    static targets = ['source', 'idle', 'copied'];
    static values = { text: String };

    async copy() {
        const text = this.hasTextValue && this.textValue !== '' ? this.textValue : this.sourceTarget.textContent.trim();
        await navigator.clipboard.writeText(text);
        this.idleTargets.forEach((element) => element.classList.add('hidden'));
        this.copiedTargets.forEach((element) => element.classList.remove('hidden'));
        setTimeout(() => {
            this.idleTargets.forEach((element) => element.classList.remove('hidden'));
            this.copiedTargets.forEach((element) => element.classList.add('hidden'));
        }, 2000);
    }
}
