<script setup lang="ts">
import {
    Bold,
    Code,
    Heading2,
    Heading3,
    Italic,
    Link2,
    List,
    ListOrdered,
    Quote,
    Redo2,
    Strikethrough,
    Underline,
    Undo2,
} from '@lucide/vue';
import StarterKit from '@tiptap/starter-kit';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import type { Component } from 'vue';
import { onBeforeUnmount, watch } from 'vue';
import { Button } from '@/components/ui/button';

/**
 * Editor teks berformat (Tiptap). Elemen yang dihasilkan sengaja dibatasi agar cocok dengan
 * daftar putih RichTextSanitizer di server; server tetap menyanitasi ulang semua isi.
 */
const model = defineModel<string>({ default: '' });

defineProps<{ invalid?: boolean; id?: string }>();

const editor = useEditor({
    content: model.value,
    extensions: [
        StarterKit.configure({
            heading: { levels: [2, 3, 4] },
            link: {
                openOnClick: false,
                autolink: true,
                defaultProtocol: 'https',
                protocols: ['http', 'https', 'mailto'],
                isAllowedUri: (url) => /^(https?:|mailto:)/i.test(url),
            },
        }),
    ],
    editorProps: {
        attributes: {
            class: 'min-h-48 px-3 py-2 outline-none',
        },
    },
    onUpdate: ({ editor: e }) => {
        model.value = e.isEmpty ? '' : e.getHTML();
    },
});

watch(model, (value) => {
    if (
        editor.value &&
        value !== editor.value.getHTML() &&
        !(value === '' && editor.value.isEmpty)
    ) {
        editor.value.commands.setContent(value, { emitUpdate: false });
    }
});

onBeforeUnmount(() => editor.value?.destroy());

function setLink(): void {
    if (!editor.value) {
        return;
    }

    const previous = editor.value.getAttributes('link').href as
        | string
        | undefined;
    const url = window.prompt(
        'Alamat tautan (https://…)',
        previous ?? 'https://',
    );

    if (url === null) {
        return;
    }

    if (url.trim() === '') {
        editor.value.chain().focus().extendMarkRange('link').unsetLink().run();

        return;
    }

    editor.value
        .chain()
        .focus()
        .extendMarkRange('link')
        .setLink({ href: url.trim() })
        .run();
}

type Tool = {
    label: string;
    icon: Component;
    active?: () => boolean;
    run: () => void;
};

const tools: Tool[] = [
    {
        label: 'Tebal',
        icon: Bold,
        active: () => !!editor.value?.isActive('bold'),
        run: () => editor.value?.chain().focus().toggleBold().run(),
    },
    {
        label: 'Miring',
        icon: Italic,
        active: () => !!editor.value?.isActive('italic'),
        run: () => editor.value?.chain().focus().toggleItalic().run(),
    },
    {
        label: 'Garis bawah',
        icon: Underline,
        active: () => !!editor.value?.isActive('underline'),
        run: () => editor.value?.chain().focus().toggleUnderline().run(),
    },
    {
        label: 'Coret',
        icon: Strikethrough,
        active: () => !!editor.value?.isActive('strike'),
        run: () => editor.value?.chain().focus().toggleStrike().run(),
    },
    {
        label: 'Judul',
        icon: Heading2,
        active: () => !!editor.value?.isActive('heading', { level: 2 }),
        run: () =>
            editor.value?.chain().focus().toggleHeading({ level: 2 }).run(),
    },
    {
        label: 'Subjudul',
        icon: Heading3,
        active: () => !!editor.value?.isActive('heading', { level: 3 }),
        run: () =>
            editor.value?.chain().focus().toggleHeading({ level: 3 }).run(),
    },
    {
        label: 'Daftar berpoin',
        icon: List,
        active: () => !!editor.value?.isActive('bulletList'),
        run: () => editor.value?.chain().focus().toggleBulletList().run(),
    },
    {
        label: 'Daftar bernomor',
        icon: ListOrdered,
        active: () => !!editor.value?.isActive('orderedList'),
        run: () => editor.value?.chain().focus().toggleOrderedList().run(),
    },
    {
        label: 'Kutipan',
        icon: Quote,
        active: () => !!editor.value?.isActive('blockquote'),
        run: () => editor.value?.chain().focus().toggleBlockquote().run(),
    },
    {
        label: 'Blok kode',
        icon: Code,
        active: () => !!editor.value?.isActive('codeBlock'),
        run: () => editor.value?.chain().focus().toggleCodeBlock().run(),
    },
    {
        label: 'Tautan',
        icon: Link2,
        active: () => !!editor.value?.isActive('link'),
        run: setLink,
    },
    {
        label: 'Urungkan',
        icon: Undo2,
        run: () => editor.value?.chain().focus().undo().run(),
    },
    {
        label: 'Ulangi',
        icon: Redo2,
        run: () => editor.value?.chain().focus().redo().run(),
    },
];
</script>

<template>
    <div
        class="rounded-md border border-input shadow-xs focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/50 dark:bg-input/30"
        :class="{ 'border-destructive': invalid }"
    >
        <div
            class="flex flex-wrap gap-0.5 border-b p-1"
            role="toolbar"
            aria-label="Format teks"
        >
            <Button
                v-for="tool in tools"
                :key="tool.label"
                type="button"
                size="icon"
                variant="ghost"
                class="size-8"
                :class="{ 'bg-accent text-accent-foreground': tool.active?.() }"
                :aria-label="tool.label"
                :title="tool.label"
                :aria-pressed="tool.active ? tool.active() : undefined"
                @click="tool.run"
            >
                <component :is="tool.icon" class="size-4" />
            </Button>
        </div>
        <EditorContent :id="id" :editor="editor" class="rich-text-editor" />
    </div>
</template>

<style scoped>
.rich-text-editor :deep(.tiptap > * + *) {
    margin-top: 0.75rem;
}
.rich-text-editor :deep(h2) {
    font-size: 1.25rem;
    font-weight: 600;
}
.rich-text-editor :deep(h3) {
    font-size: 1.125rem;
    font-weight: 600;
}
.rich-text-editor :deep(h4) {
    font-weight: 600;
}
.rich-text-editor :deep(ul) {
    list-style: disc;
    padding-left: 1.5rem;
}
.rich-text-editor :deep(ol) {
    list-style: decimal;
    padding-left: 1.5rem;
}
.rich-text-editor :deep(a) {
    text-decoration: underline;
}
.rich-text-editor :deep(blockquote) {
    border-left: 3px solid var(--border);
    padding-left: 1rem;
    color: var(--muted-foreground);
}
.rich-text-editor :deep(pre) {
    border-radius: 0.5rem;
    background: var(--muted);
    padding: 0.75rem 1rem;
}
.rich-text-editor :deep(code) {
    border-radius: 0.25rem;
    background: var(--muted);
    padding: 0.1rem 0.3rem;
}
</style>
