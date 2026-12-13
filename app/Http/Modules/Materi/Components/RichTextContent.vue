<script setup lang="ts">
/**
 * Menampilkan HTML materi yang SUDAH disanitasi di server (RichTextSanitizer, daftar putih ketat).
 * Jangan pakai komponen ini untuk HTML yang belum melewati sanitizer server.
 */
defineProps<{ html: string }>();
</script>

<template>
    <!-- eslint-disable-next-line vue/no-v-html -- disanitasi di server -->
    <div class="rich-text" v-html="html" />
</template>

<style scoped>
.rich-text :deep(> * + *) {
    margin-top: 0.75rem;
}
.rich-text :deep(h2) {
    font-size: 1.25rem;
    font-weight: 600;
}
.rich-text :deep(h3) {
    font-size: 1.125rem;
    font-weight: 600;
}
.rich-text :deep(h4) {
    font-weight: 600;
}
.rich-text :deep(ul) {
    list-style: disc;
    padding-left: 1.5rem;
}
.rich-text :deep(ol) {
    list-style: decimal;
    padding-left: 1.5rem;
}
.rich-text :deep(a) {
    text-decoration: underline;
    text-underline-offset: 2px;
}
.rich-text :deep(blockquote) {
    border-left: 3px solid var(--border);
    padding-left: 1rem;
    color: var(--muted-foreground);
}
.rich-text :deep(code) {
    border-radius: 0.25rem;
    background: var(--muted);
    padding: 0.1rem 0.3rem;
    font-size: 0.875em;
}
.rich-text :deep(pre) {
    overflow-x: auto;
    border-radius: 0.5rem;
    background: var(--muted);
    padding: 0.75rem 1rem;
}
.rich-text :deep(pre code) {
    background: transparent;
    padding: 0;
}
.rich-text :deep(hr) {
    border-color: var(--border);
}
</style>
