/* Storefront script: Alpine for the banner carousel, quote calculator and customer service widget. */
import Alpine from 'alpinejs';

// Components register themselves with Alpine.data().
const modules = import.meta.glob('./storefront/*.js', { eager: true });
Object.values(modules).forEach((mod) => {
    if (typeof mod.default === 'function') {
        mod.default(Alpine);
    }
});

window.Alpine = Alpine;
Alpine.start();
