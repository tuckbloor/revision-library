<script setup lang="ts">
import { File, FileSpreadsheet, FileText, ScanText } from '@lucide/vue';
import { computed } from 'vue';
const props = defineProps<{ name: string }>();
const style = computed(() => {
    const type = props.name.split('.').at(-1)?.toLowerCase();
    if (type === 'pdf')
        return {
            icon: ScanText,
            color: 'bg-rose-50 text-rose-700 dark:bg-rose-950 dark:text-rose-300',
        };
    if (type === 'xlsx' || type === 'ods')
        return {
            icon: FileSpreadsheet,
            color: 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300',
        };
    if (type === 'docx' || type === 'odt')
        return {
            icon: FileText,
            color: 'bg-sky-50 text-sky-700 dark:bg-sky-950 dark:text-sky-300',
        };
    return {
        icon: File,
        color: 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300',
    };
});
</script>

<template>
    <span
        aria-hidden="true"
        :class="style.color"
        class="grid size-10 shrink-0 place-items-center rounded-lg"
    >
        <component :is="style.icon" class="size-5" :stroke-width="1.8" />
    </span>
</template>
