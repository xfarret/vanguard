import { Controller } from '@hotwired/stimulus';
import { renderSVG } from 'uqr';

/*
 * QR code du secret de la 2FA (toQr() de laragear), dessiné dans le navigateur à partir de
 * l'URI otpauth://.
 */
export default class extends Controller {
    static values = { uri: String };

    connect() {
        this.element.innerHTML = renderSVG(this.uriValue, { border: 1 });
    }

    uriValueChanged() {
        this.connect();
    }
}
