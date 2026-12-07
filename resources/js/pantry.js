/**
 * Pantry page: client-side search, place tabs that follow the scrolled place, and a periodic
 * check for changes made on other devices while the page is in front.
 */

const CHECK_EVERY_MS = 30_000;

/** Lower case without accents, as the data-name attributes written by the server. */
export function searchKey(text) {
    return String(text ?? '')
        .normalize('NFD')
        .replace(/\p{Mn}+/gu, '')
        .toLowerCase()
        .trim();
}

export function comeloPantry() {
    return {
        query: '',
        active: null,
        timer: null,
        observer: null,
        onVisibilityChange: null,
        onUserScroll: null,
        pinned: null,

        init() {
            this.active = this.$root.querySelector('[data-place-group]')?.dataset.placeGroup ?? null;

            this.timer = setInterval(() => this.check(), CHECK_EVERY_MS);
            this.onVisibilityChange = () => this.check();
            document.addEventListener('visibilitychange', this.onVisibilityChange);

            // A place chosen from its tab stays highlighted until the person scrolls on their own,
            // also when the end of the page keeps it from reaching the top.
            this.onUserScroll = () => {
                this.pinned = null;
            };
            for (const type of ['wheel', 'touchmove', 'keydown']) {
                window.addEventListener(type, this.onUserScroll, { passive: true });
            }

            if ('IntersectionObserver' in window) {
                // Fires when a place crosses the line at 30% of the viewport's height.
                this.observer = new IntersectionObserver(() => this.track(), {
                    rootMargin: '0px 0px -70% 0px',
                });
            }
        },

        destroy() {
            clearInterval(this.timer);
            document.removeEventListener('visibilitychange', this.onVisibilityChange);
            for (const type of ['wheel', 'touchmove', 'keydown']) {
                window.removeEventListener(type, this.onUserScroll);
            }
            this.observer?.disconnect();
        },

        check() {
            if (document.visibilityState === 'visible') {
                this.$wire.checkForChanges();
            }
        },

        watchPlace(el) {
            this.observer?.observe(el);
        },

        /** The place being read is the last one that starts above the line. */
        track() {
            if (this.pinned !== null) {
                return;
            }

            const line = window.innerHeight * 0.3;
            const groups = [...this.$root.querySelectorAll('[data-place-group]')];
            const current = groups.filter((el) => el.getBoundingClientRect().top <= line).pop() ?? groups[0];

            if (current) {
                this.active = current.dataset.placeGroup;
            }
        },

        go(placeId) {
            const target = document.getElementById(`place-${placeId}`);

            if (!target) {
                return;
            }

            const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            this.pinned = placeId;
            this.active = placeId;
            target.scrollIntoView({ behavior: still ? 'auto' : 'smooth', block: 'start' });
        },

        matches(name) {
            const wanted = searchKey(this.query);

            return wanted === '' || String(name ?? '').includes(wanted);
        },
    };
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('comeloPantry', comeloPantry);
});
