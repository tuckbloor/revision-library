<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Check, LockKeyhole, PencilLine, UsersRound } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { grant, update } from '@/routes/document-admin';

type Person = { email: string; name: string };
type Grant = Person & { level: 'read' | 'edit' | 'none' };
const props = defineProps<{
    file: { id: number; name: string; restricted: boolean };
    grants: Grant[];
    people: Person[];
}>();
const saved = ref('');
const split = computed(() => {
    const offset = props.file.name.lastIndexOf('.');
    return {
        stem: props.file.name.slice(0, offset),
        extension: props.file.name.slice(offset),
    };
});
const identity = useForm({
    name: split.value.stem,
    restricted: props.file.restricted,
});
const access = useForm<{
    email: string;
    level: 'read' | 'edit' | 'none' | 'inherit';
}>({ email: '', level: 'read' });
const levels = {
    read: 'Read only',
    edit: 'Read and edit',
    none: 'Blocked',
    inherit: 'Use role default',
};
watch(
    () => [props.file.id, props.file.name, props.file.restricted] as const,
    () => {
        identity.defaults({
            name: split.value.stem,
            restricted: props.file.restricted,
        });
        identity.reset();
    },
);
watch(
    () => props.file.id,
    () => {
        saved.value = '';
        access.reset();
        access.clearErrors();
    },
);
function saveIdentity() {
    saved.value = '';
    identity
        .transform((data) => ({
            ...data,
            name: data.name.trim() + split.value.extension,
        }))
        .patch(update.url(props.file.id), {
            preserveScroll: true,
            onSuccess: () => {
                saved.value = 'File settings saved.';
            },
        });
}
function saveAccess() {
    saved.value = '';
    access.put(grant.url(props.file.id), {
        preserveScroll: true,
        onSuccess: () => {
            saved.value = 'Sharing permission saved.';
            access.reset();
        },
    });
}
</script>

<template>
    <section
        class="overflow-hidden rounded-xl border border-workspace-line bg-card"
        aria-label="Manage file"
    >
        <header class="border-b border-workspace-line bg-muted/45 px-4 py-3">
            <h3 class="text-sm font-semibold">Manage file</h3>
        </header>
        <div class="grid gap-4 p-4">
            <form class="grid gap-3" @submit.prevent="saveIdentity">
                <label class="grid gap-1.5 text-sm font-medium"
                    ><span class="flex items-center gap-2"
                        ><PencilLine class="size-4 text-teal-ink" /> File
                        name</span
                    >
                    <span class="flex"
                        ><input
                            v-model="identity.name"
                            required
                            maxlength="175"
                            class="workspace-input min-w-0 flex-1 rounded-r-none"
                        /><span
                            class="grid min-w-15 place-items-center rounded-r-lg border border-l-0 bg-muted px-2 font-mono text-xs text-muted-foreground"
                            >{{ split.extension }}</span
                        ></span
                    >
                </label>
                <p
                    v-if="identity.errors.name"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    {{ identity.errors.name }}
                </p>
                <label class="flex items-center gap-2 text-sm font-medium"
                    ><input
                        v-model="identity.restricted"
                        type="checkbox"
                        class="size-4 accent-primary"
                    /><LockKeyhole class="size-4 text-teal-ink" /> Require an
                    individual grant</label
                >
                <button
                    class="workspace-button workspace-button-secondary w-fit"
                    :disabled="identity.processing"
                >
                    Save file settings
                </button>
            </form>
            <div class="grid gap-3 border-t border-workspace-line pt-4">
                <h4 class="flex items-center gap-2 text-sm font-semibold">
                    <UsersRound class="size-4 text-teal-ink" /> Share with staff
                </h4>
                <p class="text-xs leading-relaxed text-muted-foreground">
                    Choose someone with a staff role and set their access to
                    this file.
                </p>
                <ul v-if="grants.length" class="divide-y">
                    <li
                        v-for="item in grants"
                        :key="item.email"
                        class="flex min-w-0 items-center justify-between gap-2 py-2 text-xs"
                    >
                        <span class="min-w-0"
                            ><strong class="block truncate">{{
                                item.name
                            }}</strong
                            ><span
                                class="block truncate text-muted-foreground"
                                >{{ item.email }}</span
                            ></span
                        >
                        <button
                            type="button"
                            class="rounded-full bg-teal-soft px-2 py-1 whitespace-nowrap text-teal-ink"
                            :aria-label="'Change access for ' + item.email"
                            @click="
                                access.email = item.email;
                                access.level = item.level;
                            "
                        >
                            {{ levels[item.level] }}
                        </button>
                    </li>
                </ul>
                <form class="grid gap-2.5" @submit.prevent="saveAccess">
                    <label class="grid gap-1.5 text-sm font-medium"
                        >Staff email<input
                            v-model="access.email"
                            list="library-staff-options"
                            type="email"
                            required
                            placeholder="Choose or enter a staff email"
                            class="workspace-input w-full"
                    /></label>
                    <datalist id="library-staff-options">
                        <option
                            v-for="person in people"
                            :key="person.email"
                            :value="person.email"
                        >
                            {{ person.name }}
                        </option>
                    </datalist>
                    <p
                        v-if="access.errors.email"
                        role="alert"
                        class="text-sm text-destructive"
                    >
                        {{ access.errors.email }}
                    </p>
                    <label class="grid gap-1.5 text-sm font-medium"
                        >Permission level<select
                            v-model="access.level"
                            class="workspace-input"
                        >
                            <option
                                v-for="(label, value) in levels"
                                :key="value"
                                :value="value"
                            >
                                {{ label }}
                            </option>
                        </select></label
                    >
                    <button
                        class="workspace-button workspace-button-primary w-fit"
                        :disabled="access.processing"
                    >
                        Save permission
                    </button>
                </form>
            </div>
            <p
                v-if="saved"
                role="status"
                class="flex items-center gap-2 text-sm font-medium text-teal-ink"
            >
                <Check class="size-4" />{{ saved }}
            </p>
        </div>
    </section>
</template>
