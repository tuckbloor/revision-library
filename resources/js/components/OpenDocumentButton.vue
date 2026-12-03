<script setup lang="ts">
import { ArrowRight } from '@lucide/vue';
import { ref } from 'vue';
import { launch } from '@/routes/document-open';

const props = withDefaults(defineProps<{ id: number; label?: string }>(), {
    label: 'Open',
});
const emit = defineEmits<{ opened: [] }>();
const opening = ref(false);
const message = ref('');
const failed = ref(false);

async function open() {
    opening.value = true;
    message.value = '';
    failed.value = false;
    try {
        const cookie = document.cookie
            .split('; ')
            .find((value) => value.startsWith('XSRF-TOKEN='));
        const xsrf = cookie
            ? decodeURIComponent(cookie.slice('XSRF-TOKEN='.length))
            : '';
        const response = await fetch(launch.url(props.id), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-XSRF-TOKEN': xsrf,
            },
            body: JSON.stringify({
                desktop:
                    ['localhost', '127.0.0.1'].includes(location.hostname) &&
                    location.port === '8013',
            }),
        });
        const data = await response.json();
        if (!response.ok)
            throw new Error(data.message ?? 'Could not open this document.');
        if (!data.local) {
            const address = new URL(data.address);
            if (
                address.protocol !== 'https:' ||
                address.origin !== location.origin
            ) {
                throw new Error(
                    'Open this library through its approved HTTPS gateway.',
                );
            }
            location.href =
                'document-server://' +
                data.editor +
                '/' +
                address.pathname.replace(/^\/dav\/edit\//, '');
        }
        emit('opened');
        message.value =
            data.editor === 'office'
                ? 'Sent to Microsoft Office.'
                : 'Sent to LibreOffice.';
    } catch (error) {
        failed.value = true;
        message.value =
            error instanceof Error
                ? error.message
                : 'Could not open this document.';
    } finally {
        opening.value = false;
    }
}
</script>

<template>
    <div class="flex flex-col items-start gap-1">
        <button
            type="button"
            data-open-file
            :disabled="opening"
            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 px-3 py-1.5 text-sm font-semibold whitespace-nowrap text-[#126a5b] hover:border-teal-300 hover:bg-teal-50 disabled:opacity-60 dark:border-slate-600 dark:text-teal-200 dark:hover:bg-teal-950"
            @click="open"
        >
            {{ opening ? 'Opening…' : label }} <ArrowRight class="size-4" />
        </button>

        <span
            v-if="message"
            role="status"
            class="max-w-56 text-xs"
            :class="
                failed
                    ? 'text-red-700 dark:text-red-300'
                    : 'text-slate-500 dark:text-slate-400'
            "
            >{{ message }}</span
        >
    </div>
</template>
