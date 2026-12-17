import { Controller } from '@hotwired/stimulus';
import { getComponent } from '@symfony/ux-live-component';

/*
 * Bouton « Get my Telegram ID » (components/telegram-form.blade.php de Laravel) : le widget
 * de connexion Telegram rend l'identifiant, qui remplit le champ « value » du formulaire.
 */
export default class extends Controller {
    static values = { botId: String, messages: Object };

    async connect() {
        this.component = await getComponent(this.element.closest('[data-controller~="live"]'));
        if (!document.querySelector('script[data-telegram-widget]')) {
            const script = document.createElement('script');
            script.src = 'https://telegram.org/js/telegram-widget.js?2';
            script.async = true;
            script.dataset.telegramWidget = '';
            document.head.appendChild(script);
        }
    }

    loadData() {
        if (!window.Telegram) {
            this.fail(this.messagesValue.missing, 'There is no Telegram object when trying to authenticate Telegram user.');
            return;
        }
        try {
            window.Telegram.Login.auth({ bot_id: this.botIdValue, request_access: true }, (data) => {
                if (!data) {
                    this.fail(this.messagesValue.failed, 'Authorization failed on Telegram side');
                } else {
                    this.component.set('notification_stream.value', String(data.id), true);
                }
            });
        } catch (error) {
            this.fail(this.messagesValue.error, error.message);
        }
    }

    fail(message, logMessage) {
        window.dispatchEvent(new CustomEvent('toast', { detail: { type: 'error', message } }));
        this.component.action('logJsError', { message: logMessage });
    }
}
