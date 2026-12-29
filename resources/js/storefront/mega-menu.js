/*
 * Category mega menu (storefront/partials/mega-menu.blade.php): hovering or focusing a category on
 * the left shows its sub-categories on the right. Hover switches after a short pause, so moving the
 * mouse diagonally towards the right column does not flip through the categories on the way.
 */
export default function (Alpine) {
    Alpine.data('megaMenu', (initial = 0) => ({
        active: initial,
        timer: null,
        hover(index) {
            clearTimeout(this.timer);
            this.timer = setTimeout(() => {
                this.active = index;
            }, 90);
        },
        pick(index) {
            clearTimeout(this.timer);
            this.active = index;
        },
        hold() {
            clearTimeout(this.timer);
        },
        destroy() {
            clearTimeout(this.timer);
        },
    }));
}
