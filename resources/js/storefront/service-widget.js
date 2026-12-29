/* Floating customer service buttons (components/service-widget.blade.php).
 * Live chat scripts (Tawk.to / Crisp) load only when the visitor first clicks "Live chat",
 * so pages stay fast and no chat cookies are set before that. The provider's own
 * launcher bubble is hidden; our button opens the chat window. */
export default function (Alpine) {
    Alpine.data('serviceWidget', ({ chat = null, emailOpen = false }) => ({
        open: emailOpen,
        panel: emailOpen ? 'email' : null,
        chat,
        chatLoading: false,

        toggle() {
            this.open = !this.open;

            if (!this.open) {
                this.panel = null;
            }
        },

        show(panel) {
            this.panel = this.panel === panel ? null : panel;
        },

        openChat() {
            if (!this.chat) {
                return;
            }

            this.open = false;
            this.panel = null;

            if (this.chat.provider === 'tawk') {
                this.openTawk();
            } else if (this.chat.provider === 'crisp') {
                this.openCrisp();
            }
        },

        loadScript(src) {
            const script = document.createElement('script');
            script.async = true;
            script.src = src;
            script.charset = 'UTF-8';
            script.setAttribute('crossorigin', '*');
            document.head.appendChild(script);
        },

        openTawk() {
            if (window.Tawk_API && window.Tawk_API.maximize && window.__tawkLoaded) {
                window.Tawk_API.showWidget();
                window.Tawk_API.maximize();

                return;
            }

            if (this.chatLoading) {
                return;
            }

            this.chatLoading = true;
            window.Tawk_API = window.Tawk_API || {};
            window.Tawk_LoadStart = new Date();
            window.Tawk_API.onLoad = () => {
                window.__tawkLoaded = true;
                this.chatLoading = false;
                window.Tawk_API.showWidget();
                window.Tawk_API.maximize();
            };
            // Back to our own button when the visitor closes the chat window.
            window.Tawk_API.onChatMinimized = () => window.Tawk_API.hideWidget();
            const property = encodeURIComponent(this.chat.property);
            const widget = encodeURIComponent(this.chat.widget || 'default');
            this.loadScript(`https://embed.tawk.to/${property}/${widget}`);
        },

        openCrisp() {
            if (!window.$crisp) {
                window.$crisp = [];
                window.CRISP_WEBSITE_ID = this.chat.property;
                window.$crisp.push(['on', 'chat:closed', () => window.$crisp.push(['do', 'chat:hide'])]);
                this.loadScript('https://client.crisp.chat/l.js');
            }

            window.$crisp.push(['do', 'chat:show']);
            window.$crisp.push(['do', 'chat:open']);
        },
    }));
}
