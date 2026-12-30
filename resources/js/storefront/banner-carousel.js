/* Homepage banner carousel (storefront/partials/banner-carousel.blade.php).
 * Autoplay pauses on hover and keyboard focus, and is off for visitors who prefer reduced motion. */
export default function (Alpine) {
    Alpine.data('bannerCarousel', ({ count, interval = 6000 }) => ({
        count,
        current: 0,
        timer: null,
        paused: false,
        reduced: window.matchMedia('(prefers-reduced-motion: reduce)').matches,

        init() {
            this.start();
            document.addEventListener('visibilitychange', () => (document.hidden ? this.stop() : this.start()));
        },

        start() {
            this.stop();

            if (this.count > 1 && !this.reduced) {
                this.timer = setInterval(() => {
                    if (!this.paused) {
                        this.next();
                    }
                }, interval);
            }
        },

        stop() {
            clearInterval(this.timer);
            this.timer = null;
        },

        go(index) {
            this.current = (index + this.count) % this.count;
        },

        next() {
            this.go(this.current + 1);
        },

        prev() {
            this.go(this.current - 1);
        },
    }));
}
