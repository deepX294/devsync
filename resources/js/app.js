import Alpine from 'alpinejs';

// While a sync is active, ask the server every few seconds and reload the page
// once it has finished.
Alpine.data('syncWatcher', (url) => ({
    timer: null,
    unreachable: false,

    init() {
        this.timer = setInterval(() => this.check(), 4000);
    },

    async check() {
        if (document.hidden) return;

        try {
            const response = await fetch(url, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error(`Status ${response.status}`);
            this.unreachable = false;
            if (!(await response.json()).active) window.location.reload();
        } catch {
            this.unreachable = true;
        }
    },

    destroy() {
        clearInterval(this.timer);
    },
}));

Alpine.start();
