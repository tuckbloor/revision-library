<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { FolderUp, LockKeyhole, Plus, UploadCloud, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import DocumentTypeIcon from '@/components/DocumentTypeIcon.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { store } from '@/routes/document-upload';

const props = defineProps<{ limit: number; canRestrict: boolean }>();
const open = ref(false);
const dragging = ref(false);
const picker = ref<HTMLInputElement>();
const warning = ref('');
const form = useForm<{ file: File | null; name: string; restricted: boolean }>({
    file: null,
    name: '',
    restricted: false,
});
const extension = computed(
    () => form.file?.name.split('.').at(-1)?.toLowerCase() ?? '',
);
const limitLabel = computed(
    () =>
        (props.limit / 1048576).toLocaleString(undefined, {
            maximumFractionDigits: 1,
        }) + ' MB',
);
const selectedSize = computed(() =>
    form.file
        ? (form.file.size / 1024).toLocaleString(undefined, {
              maximumFractionDigits: 1,
          }) + ' KB'
        : '',
);

function select(file?: File) {
    dragging.value = false;
    form.clearErrors();
    warning.value = '';
    if (!file) return;
    form.file = null;
    form.name = '';
    if (!/\.(docx|xlsx|pdf|odt|ods)$/i.test(file.name)) {
        warning.value = 'Choose a DOCX, XLSX, PDF, ODT, or ODS file.';
        return;
    }
    if (file.size > props.limit) {
        warning.value =
            'This file exceeds the ' + limitLabel.value + ' upload limit.';
        return;
    }
    form.file = file;
    form.name = file.name.replace(/\.[^.]+$/, '');
}
function reset() {
    form.reset();
    form.clearErrors();
    warning.value = '';
    dragging.value = false;
    if (picker.value) picker.value.value = '';
}
function resetOnClose(value: boolean) {
    if (form.processing) return;
    open.value = value;
    if (!value) reset();
}
function submit() {
    if (!form.file || form.processing) return;
    form.post(store.url(), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            reset();
        },
    });
}
</script>

<template>
    <Dialog :open="open" @update:open="resetOnClose">
        <DialogTrigger as-child>
            <button
                type="button"
                class="library-action library-action-primary gap-2"
            >
                <Plus class="size-[18px]" /> Add file
            </button>
        </DialogTrigger>
        <DialogContent
            class="max-h-[calc(100svh-2rem)] gap-0 overflow-y-auto rounded-2xl border border-workspace-line bg-card p-0 shadow-2xl sm:max-w-[530px]"
        >
            <DialogHeader
                class="border-b border-workspace-line p-5 text-left sm:p-6"
            >
                <span
                    class="mb-2 grid size-10 place-items-center rounded-xl bg-teal-soft text-teal-ink"
                    ><FolderUp class="size-5"
                /></span>
                <DialogTitle class="text-xl font-semibold"
                    >Add a file</DialogTitle
                >
                <DialogDescription
                    >Start a new file in the library. This upload becomes
                    version 1.</DialogDescription
                >
            </DialogHeader>
            <form class="grid gap-5" @submit.prevent="submit">
                <div class="grid gap-4 px-5 pt-5 sm:px-6">
                    <input
                        ref="picker"
                        type="file"
                        class="hidden"
                        accept=".docx,.xlsx,.pdf,.odt,.ods"
                        @change="
                            select(
                                ($event.target as HTMLInputElement).files?.[0],
                            )
                        "
                    />
                    <button
                        v-if="!form.file"
                        type="button"
                        class="grid w-full place-items-center gap-2 rounded-xl border border-dashed border-input bg-muted/60 px-4 py-8 text-center transition-colors hover:border-ring hover:bg-teal-soft"
                        :class="{ 'border-ring bg-teal-soft': dragging }"
                        @click="picker?.click()"
                        @dragenter.prevent="dragging = true"
                        @dragover.prevent
                        @dragleave.prevent="dragging = false"
                        @drop.prevent="select($event.dataTransfer?.files[0])"
                    >
                        <UploadCloud class="size-7 text-teal-ink" />
                        <span class="text-sm font-semibold"
                            >Drop a file here or choose a file</span
                        >
                        <span class="text-xs text-muted-foreground"
                            >Word, Excel, PDF, ODT, ODS · Up to
                            {{ limitLabel }}</span
                        >
                    </button>
                    <div
                        v-else
                        class="flex items-center gap-3 rounded-xl border bg-muted/55 p-3"
                    >
                        <DocumentTypeIcon :name="form.file.name" />
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold">
                                {{ form.file.name }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ selectedSize }}
                            </p>
                        </div>
                        <button
                            type="button"
                            aria-label="Remove selected file"
                            class="rounded-md p-2 hover:bg-background"
                            :disabled="form.processing"
                            @click="reset"
                        >
                            <X class="size-4" />
                        </button>
                    </div>
                    <p
                        v-if="warning || form.errors.file"
                        role="alert"
                        class="text-sm text-destructive"
                    >
                        {{ warning || form.errors.file }}
                    </p>
                    <label
                        v-if="form.file"
                        class="grid gap-1.5 text-sm font-medium"
                        >Name in the library
                        <span class="flex"
                            ><input
                                v-model="form.name"
                                required
                                maxlength="175"
                                class="workspace-input min-w-0 flex-1 rounded-r-none"
                                :disabled="form.processing"
                            /><span
                                class="grid min-w-15 place-items-center rounded-r-lg border border-l-0 bg-muted px-2 font-mono text-xs text-muted-foreground"
                                >.{{ extension }}</span
                            ></span
                        >
                    </label>
                    <p
                        v-if="form.errors.name"
                        role="alert"
                        class="text-sm text-destructive"
                    >
                        {{ form.errors.name }}
                    </p>
                    <label
                        v-if="canRestrict"
                        class="flex items-start gap-3 rounded-xl border border-workspace-line px-3.5 py-3"
                    >
                        <input
                            v-model="form.restricted"
                            type="checkbox"
                            class="mt-0.5 size-4 accent-primary"
                            :disabled="form.processing"
                        />
                        <span class="grid gap-1"
                            ><span
                                class="flex items-center gap-2 text-sm font-semibold"
                                ><LockKeyhole class="size-4 text-teal-ink" />
                                Restrict access</span
                            ><span class="text-xs text-muted-foreground"
                                >Only administrators and staff you explicitly
                                grant access to can open it.</span
                            ></span
                        >
                    </label>
                    <p
                        v-if="form.progress"
                        role="status"
                        class="text-xs text-muted-foreground"
                    >
                        Uploading… {{ form.progress.percentage }}%
                    </p>
                </div>
                <footer
                    class="flex flex-wrap justify-end gap-2 border-t border-workspace-line bg-muted/45 px-5 py-4 sm:px-6"
                >
                    <button
                        type="button"
                        class="workspace-button workspace-button-secondary"
                        :disabled="form.processing"
                        @click="resetOnClose(false)"
                    >
                        Cancel
                    </button>
                    <button
                        class="workspace-button workspace-button-primary"
                        :disabled="!form.file || form.processing"
                    >
                        {{ form.processing ? 'Adding…' : 'Add to library' }}
                    </button>
                </footer>
            </form>
        </DialogContent>
    </Dialog>
</template>
