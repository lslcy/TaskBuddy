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

Alpine.start();
