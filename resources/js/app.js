import Alpine from 'alpinejs';

Alpine.data('submissionUpload', () => ({
    file: null,
    dragging: false,
    dropError: '',
    submitting: false,

    choose() {
        this.file = this.$refs.attachment.files[0] ?? null;
        this.dropError = '';
    },

    drop(event) {
        this.dragging = false;
        const files = event.dataTransfer.files;

        if (files.length !== 1) {
            this.dropError = 'Choose one file per submission.';
            return;
        }

        this.$refs.attachment.files = files;
        this.choose();
    },

    remove() {
        this.$refs.attachment.value = '';
        this.choose();
        this.$refs.attachment.focus();
    },

    get fileSize() {
        const size = this.file?.size ?? 0;

        if (size >= 1024 * 1024) {
            return `${(size / (1024 * 1024)).toFixed(1)} MB`;
        }

        if (size >= 1024) {
            return `${(size / 1024).toFixed(1)} KB`;
        }

        return `${size} B`;
    },
}));

Alpine.data('reservationCountdown', (seconds) => ({
    remaining: seconds,
    timer: null,

    get display() {
        return `${Math.floor(this.remaining / 60)}:${String(this.remaining % 60).padStart(2, '0')}`;
    },

    init() {
        const endsAt = performance.now() + seconds * 1000;
        this.timer = setInterval(() => {
            this.remaining = Math.max(0, Math.ceil((endsAt - performance.now()) / 1000));
            if (this.remaining === 0) this.destroy();
        }, 250);
    },

    destroy() {
        clearInterval(this.timer);
    },
}));

Alpine.data('dispenserMonitor', () => ({
    timer: null,
    stale: false,

    init() {
        this.timer = setInterval(() => this.refresh(), 10000);
    },

    async refresh() {
        if (document.hidden) return;

        const overview = this.$refs.overview;
        try {
            const response = await fetch(this.$el.dataset.statusUrl, {
                cache: 'no-store',
                redirect: 'error',
                signal: AbortSignal.timeout(5000),
            });
            if (!response.ok) {
                this.stale = true;
                return;
            }

            const html = (await response.text()).trim();
            if (overview.isConnected && overview.innerHTML.trim() !== html) {
                overview.innerHTML = html;
            }
            this.stale = false;
        } catch {
            this.stale = true;
        }
    },

    destroy() {
        clearInterval(this.timer);
    },
}));

Alpine.start();
