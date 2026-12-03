<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { History, RotateCcw } from '@lucide/vue';
import { ref } from 'vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { restore } from '@/routes/document-admin';

const props = defineProps<{
    documentId: number;
    version: number;
    currentVersion: number;
    showLabel?: boolean;
}>();
const emit = defineEmits<{ restored: [] }>();
const open = ref(false);
const form = useForm({ current_version: props.currentVersion });
function submit() {
    form.current_version = props.currentVersion;
    form.post(
        restore.url({ document: props.documentId, version: props.version }),
        {
            preserveScroll: true,
            onSuccess: () => {
                open.value = false;
                emit('restored');
            },
        },
    );
}
</script>

<template>
    <Dialog
        :open="open"
        @update:open="
            (value) => {
                if (!form.processing) {
                    open = value;
                    form.clearErrors();
                }
            }
        "
    >
        <DialogTrigger as-child>
            <button
                type="button"
                :aria-label="'Restore version ' + version"
                :title="'Restore version ' + version"
                :class="
                    showLabel
                        ? 'workspace-button workspace-button-secondary'
                        : 'library-detail-button'
                "
            >
                <RotateCcw class="size-4" /><span v-if="showLabel"
                    >Restore</span
                >
            </button>
        </DialogTrigger>
        <DialogContent
            class="gap-0 rounded-2xl border-workspace-line bg-card p-0 sm:max-w-md"
        >
            <DialogHeader class="p-5 text-left sm:p-6">
                <span
                    class="mb-2 grid size-10 place-items-center rounded-xl bg-teal-soft text-teal-ink"
                    ><History class="size-5"
                /></span>
                <DialogTitle>Restore version {{ version }}?</DialogTitle>
                <DialogDescription
                    >Version {{ version }} will become a new version of this
                    file. The current version and earlier revisions stay in
                    history.</DialogDescription
                >
            </DialogHeader>
            <form @submit.prevent="submit">
                <p
                    v-if="Object.values(form.errors)[0]"
                    role="alert"
                    class="px-5 pb-4 text-sm text-destructive sm:px-6"
                >
                    {{ Object.values(form.errors)[0] }}
                </p>
                <div
                    class="flex flex-wrap justify-end gap-2 border-t border-workspace-line bg-muted/45 px-5 py-4 sm:px-6"
                >
                    <button
                        type="button"
                        class="workspace-button workspace-button-secondary"
                        :disabled="form.processing"
                        @click="open = false"
                    >
                        Cancel
                    </button>
                    <button
                        class="workspace-button workspace-button-primary"
                        :disabled="form.processing"
                    >
                        {{
                            form.processing
                                ? 'Restoring…'
                                : 'Restore as new version'
                        }}
                    </button>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
