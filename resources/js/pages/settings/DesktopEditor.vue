<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Check, FileText, Grid2X2, MonitorCog } from '@lucide/vue';
import { update } from '@/routes/desktop-editor';

const props = defineProps<{ editor: 'libreoffice' | 'office' }>();
const form = useForm({ editor: props.editor });
const options = [
    {
        value: 'libreoffice' as const,
        name: 'LibreOffice',
        description: 'Writer and Calc',
        icon: FileText,
        tone: 'bg-teal-soft text-teal-ink',
    },
    {
        value: 'office' as const,
        name: 'Microsoft Office',
        description: 'Requires Word and Excel on this PC',
        icon: Grid2X2,
        tone: 'bg-sky-50 text-sky-700 dark:bg-sky-950 dark:text-sky-200',
    },
];
</script>

<template>
    <Head title="Default editor" />
    <div>
        <div class="flex items-start gap-3.5">
            <span
                class="grid size-10 shrink-0 place-items-center rounded-lg bg-teal-soft text-teal-ink"
                ><MonitorCog class="size-5"
            /></span>
            <div>
                <h2 class="text-xl font-semibold tracking-tight">
                    Default editor
                </h2>
                <p
                    class="mt-1 max-w-md text-sm leading-relaxed text-muted-foreground"
                >
                    Choose the app that opens Word and Excel files on this
                    Windows PC.
                </p>
            </div>
        </div>
        <form
            class="mt-6 grid gap-4"
            @submit.prevent="form.patch(update.url(), { preserveScroll: true })"
        >
            <fieldset class="grid gap-3 sm:grid-cols-2">
                <legend class="sr-only">Choose the default editor</legend>
                <label
                    v-for="item in options"
                    :key="item.value"
                    class="relative grid min-w-0 cursor-pointer gap-3 rounded-xl border border-input bg-card p-4 transition-colors hover:border-ring/60 has-[:checked]:border-ring has-[:checked]:bg-teal-soft has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-ring"
                >
                    <input
                        v-model="form.editor"
                        type="radio"
                        name="editor"
                        :value="item.value"
                        class="peer sr-only"
                    />
                    <span
                        class="grid size-9 place-items-center rounded-lg"
                        :class="item.tone"
                        ><component :is="item.icon" class="size-5"
                    /></span>
                    <span
                        class="absolute top-4 right-4 grid size-5 place-items-center rounded-full border bg-card text-transparent peer-checked:border-ring peer-checked:bg-primary peer-checked:text-primary-foreground"
                        ><Check class="size-3.5"
                    /></span>
                    <span
                        ><strong class="block text-sm">{{ item.name }}</strong
                        ><span
                            class="mt-1 block text-xs leading-relaxed text-muted-foreground"
                            >{{ item.description }}</span
                        ></span
                    >
                </label>
            </fieldset>
            <p class="text-sm text-muted-foreground">
                PDFs open in LibreOffice Draw. OpenDocument files use
                LibreOffice.
            </p>
            <p v-if="form.errors.editor" class="text-sm text-destructive">
                {{ form.errors.editor }}
            </p>
            <div
                class="flex flex-wrap items-center gap-3 border-t border-workspace-line pt-4"
            >
                <button
                    class="workspace-button workspace-button-primary"
                    :disabled="form.processing"
                >
                    Save default
                </button>
                <span
                    v-if="form.recentlySuccessful"
                    role="status"
                    class="inline-flex items-center gap-1.5 text-sm font-medium text-teal-ink"
                    ><Check class="size-4" /> Default editor saved.</span
                >
            </div>
        </form>
    </div>
</template>
