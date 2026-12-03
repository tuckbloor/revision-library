<script setup lang="ts">
import {
    CheckCircle2,
    Copy,
    ExternalLink,
    LockKeyhole,
    RefreshCw,
} from '@lucide/vue';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import OpenDocumentButton from '@/components/OpenDocumentButton.vue';
import { preview } from '@/routes/document-open';

const props = defineProps<{
    id: number;
    name: string;
    davUrl: string;
    canEdit: boolean;
    hasKey: boolean;
    version: number;
    savedBy?: string | null;
}>();
const emit = defineEmits<{ refresh: [] }>();
const extension = computed(
    () => props.name.split('.').at(-1)?.toUpperCase() ?? '',
);
const address = computed(
    () =>
        new URL(
            encodeURIComponent(props.name),
            props.davUrl.replace(/\/?$/, '/'),
        ).href,
);
const copied = ref(false);
const saved = ref(false);
const opened = ref(false);
watch(
    () => props.id,
    () => {
        copied.value = false;
        saved.value = false;
        opened.value = false;
    },
);
watch(
    () => props.version,
    (version, previous) => {
        if (version > previous) saved.value = true;
    },
);
function refreshOnFocus() {
    if (opened.value) emit('refresh');
}
onMounted(() => window.addEventListener('focus', refreshOnFocus));
onUnmounted(() => window.removeEventListener('focus', refreshOnFocus));
async function copy() {
    try {
        await navigator.clipboard.writeText(address.value);
        copied.value = true;
    } catch {
        copied.value = false;
    }
}
</script>

<template>
    <section
        aria-label="Document editor"
        class="overflow-hidden rounded-xl border border-[#c6e4de] bg-[#f4fbf9] dark:border-teal-900 dark:bg-[#162d30]"
    >
        <div
            class="flex flex-wrap items-center justify-between gap-4 px-4 py-4 sm:px-5"
        >
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h3
                        class="text-sm font-semibold text-[#193c36] dark:text-teal-100"
                    >
                        Version {{ version }}
                    </h3>
                    <span
                        class="rounded-full bg-white px-2 py-0.5 text-xs font-medium text-slate-500 ring-1 ring-slate-200 dark:bg-slate-900 dark:text-slate-300 dark:ring-slate-700"
                        >{{ extension }}</span
                    >
                </div>
                <p
                    v-if="savedBy"
                    class="mt-1 text-xs text-slate-600 dark:text-slate-300"
                >
                    Last saved by {{ savedBy }}
                </p>
            </div>
        </div>

        <div
            class="grid gap-3 border-t border-[#d6ece8] bg-white px-4 py-4 sm:px-5 dark:border-teal-900 dark:bg-slate-900/60"
        >
            <div class="flex flex-wrap items-start gap-3">
                <OpenDocumentButton
                    :id="id"
                    :label="canEdit ? 'Open editor' : 'Open read-only'"
                    @opened="opened = true"
                />
                <a
                    v-if="extension === 'PDF'"
                    :href="preview.url(id)"
                    target="_blank"
                    rel="noopener"
                    class="inline-flex items-center gap-2 rounded-lg border px-3 py-1.5 text-sm font-medium hover:bg-slate-50 dark:hover:bg-slate-800"
                    >Preview PDF <ExternalLink class="size-3.5"
                /></a>
            </div>
            <p
                v-if="saved"
                role="status"
                class="flex items-center gap-2 text-sm font-medium text-[#126a5b] dark:text-teal-200"
            >
                <CheckCircle2 class="size-4" /> Saved to the library as version
                {{ version }}.
            </p>
            <p
                v-if="canEdit"
                class="text-sm text-slate-600 dark:text-slate-300"
            >
                Press
                <kbd
                    class="rounded border bg-slate-50 px-1.5 py-0.5 text-xs font-medium dark:bg-slate-800"
                    >Ctrl+S</kbd
                >
                in your editor. Changes save to this file in its original
                format, and the previous revision stays in history.
            </p>
            <p
                v-else
                class="flex items-center gap-2 text-sm text-slate-600 dark:text-slate-300"
            >
                <LockKeyhole class="size-4" /> You have read-only access to this
                file.
            </p>
            <details
                v-if="hasKey"
                class="text-sm text-slate-600 dark:text-slate-300"
            >
                <summary class="cursor-pointer">
                    Manual WebDAV connection
                </summary>
                <div class="mt-2 flex flex-wrap gap-2">
                    <input
                        :value="address"
                        readonly
                        aria-label="WebDAV file address"
                        class="min-w-0 flex-1 rounded-md border bg-background px-2 py-1.5 font-mono text-xs"
                    /><button
                        type="button"
                        class="inline-flex items-center gap-2 rounded-md border bg-background px-3 py-1.5"
                        @click="copy"
                    >
                        <Copy class="size-4" />{{
                            copied ? 'Copied' : 'Copy address'
                        }}
                    </button>
                </div>
            </details>
        </div>
    </section>
</template>
