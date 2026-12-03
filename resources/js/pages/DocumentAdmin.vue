<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { FileCog, KeyRound, ShieldCheck } from '@lucide/vue';
import { ref, watch } from 'vue';
import DocumentTypeIcon from '@/components/DocumentTypeIcon.vue';
import AdminDocumentHistory from '@/components/AdminDocumentHistory.vue';
import LibreOfficeDocument from '@/components/LibreOfficeDocument.vue';
import { dashboard } from '@/routes';
import { grant, index, key, role, show, update } from '@/routes/document-admin';

type FileEntry = {
    id: number;
    name: string;
    restricted: boolean | number;
    deleted: boolean | number;
    version: number;
    saved_by: string | null;
};
type StaffEntry = {
    id: number;
    name: string;
    email: string;
    document_role: string | null;
};
type Page<T> = {
    data: T[];
    prev_page_url: string | null;
    next_page_url: string | null;
};

const props = defineProps<{
    documents: Page<FileEntry>;
    document: FileEntry | null;
    history:
        | InstanceType<typeof AdminDocumentHistory>['$props']['history']
        | null;
    grants: { email: string; name: string; level: string }[];
    staff: Page<StaffEntry>;
    search: string;
    issuedKey: { email: string; value: string } | null;
    davUrl: string;
    hasKey: boolean;
}>();

const query = ref(props.search);
const status = ref('');
const error = ref('');
const selectedRoles = ref<Record<number, string>>({});
const roles = {
    none: 'No access',
    viewer: 'Read-only',
    editor: 'Editor',
    admin: 'Administrator',
};
const levels = {
    inherit: 'Use role default',
    none: 'No access',
    read: 'Read only',
    edit: 'Read and edit',
};
const file = useForm({ name: '', restricted: false });
const permission = useForm({ email: '', level: 'read' });
watch(
    () => props.document,
    (entry) => {
        file.name = entry?.name ?? '';
        file.restricted = !!entry?.restricted;
        file.clearErrors();
        permission.reset();
        permission.clearErrors();
    },
    { immediate: true },
);

function saveFile() {
    if (!props.document) return;
    file.patch(update.url(props.document.id), {
        preserveScroll: true,
        onSuccess: () => {
            status.value = 'File settings saved.';
        },
    });
}

function savePermission() {
    if (!props.document) return;
    permission.put(grant.url(props.document.id), {
        preserveScroll: true,
        onSuccess: () => {
            status.value = 'File permission saved.';
        },
    });
}

function saveRole(person: StaffEntry) {
    error.value = '';
    router.patch(
        role.url(person.id),
        {
            role:
                selectedRoles.value[person.id] ??
                person.document_role ??
                'none',
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                status.value = 'Staff role saved.';
            },
            onError: (errors) => {
                error.value = errors.role ?? 'Could not save the staff role.';
            },
        },
    );
}

function changeKey(person: StaffEntry, action: 'issue' | 'revoke') {
    router.post(
        key.url(person.id),
        { action },
        {
            preserveScroll: true,
            onSuccess: () => {
                status.value =
                    action === 'issue'
                        ? 'A new WebDAV key was issued.'
                        : 'WebDAV key revoked.';
            },
        },
    );
}

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Documents', href: dashboard() },
            { title: 'Administration', href: index() },
        ],
    },
});
</script>

<template>
    <Head title="Document administration" />
    <main class="mx-auto grid max-w-[1440px] gap-6 px-5 py-8 sm:px-8 lg:py-10">
        <header
            class="workspace-hero flex flex-wrap items-end justify-between gap-4"
        >
            <div>
                <ShieldCheck class="mb-3 size-7 text-cyan-300" />
                <h1 class="text-3xl font-semibold tracking-tight">
                    Document administration
                </h1>
                <p class="mt-2 text-sm text-slate-300">
                    Manage staff roles, WebDAV keys, and access to individual
                    files.
                </p>
            </div>
            <Link
                :href="dashboard()"
                class="workspace-button border-white/25 bg-white/10 text-white hover:bg-white/20"
                >Back to library</Link
            >
        </header>
        <p
            v-if="status"
            role="status"
            class="rounded-lg border border-teal-ink/20 bg-teal-soft p-3 text-sm text-teal-ink"
        >
            {{ status }}
        </p>
        <p v-if="error" role="alert" class="text-sm text-destructive">
            {{ error }}
        </p>

        <section class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
            <section class="workspace-card p-5 sm:p-6">
                <div class="mb-4 flex items-center gap-2">
                    <FileCog class="size-5" />
                    <h2 class="font-semibold">Files</h2>
                </div>
                <form
                    class="mb-3 flex flex-wrap gap-2"
                    @submit.prevent="
                        router.get(
                            index.url(),
                            query.trim() ? { q: query.trim() } : {},
                        )
                    "
                >
                    <input
                        v-model="query"
                        aria-label="Search files"
                        placeholder="Search file names"
                        class="workspace-input min-w-0 flex-1"
                    />
                    <button class="workspace-button workspace-button-secondary">
                        Search
                    </button>
                </form>
                <ul class="divide-y">
                    <li v-for="entry in documents.data" :key="entry.id">
                        <Link
                            :href="
                                show(
                                    entry.id,
                                    search
                                        ? { query: { q: search } }
                                        : undefined,
                                )
                            "
                            preserve-scroll
                            class="flex items-center justify-between gap-3 rounded-lg px-2 py-2.5 text-sm hover:bg-muted"
                            :class="{
                                'bg-teal-soft font-semibold text-teal-ink':
                                    document?.id === entry.id,
                            }"
                        >
                            <span class="flex min-w-0 items-center gap-3"
                                ><DocumentTypeIcon
                                    :name="entry.name"
                                    class="size-8"
                                /><span class="min-w-0"
                                    ><span class="break-all">{{
                                        entry.name
                                    }}</span
                                    ><span
                                        class="mt-0.5 block text-xs font-semibold text-teal-ink"
                                        >Version {{ entry.version }}</span
                                    ></span
                                ></span
                            ><span
                                class="shrink-0 rounded-full bg-secondary px-2 py-1 text-xs font-medium text-muted-foreground"
                                >{{
                                    entry.deleted
                                        ? 'Archived'
                                        : entry.restricted
                                          ? 'Restricted'
                                          : 'Shared'
                                }}</span
                            >
                        </Link>
                    </li>
                </ul>
                <p
                    v-if="!documents.data.length"
                    class="py-4 text-sm text-muted-foreground"
                >
                    No matching files.
                </p>
                <nav class="mt-3 flex gap-4 text-sm" aria-label="File pages">
                    <Link
                        v-if="documents.prev_page_url"
                        :href="documents.prev_page_url"
                        class="underline"
                        >Previous</Link
                    ><Link
                        v-if="documents.next_page_url"
                        :href="documents.next_page_url"
                        class="underline"
                        >Next</Link
                    >
                </nav>
            </section>

            <section class="workspace-card p-5 sm:p-6">
                <div
                    v-if="!document"
                    class="grid place-items-center rounded-xl border border-dashed border-workspace-line bg-workspace/60 p-10 text-center"
                >
                    <div>
                        <span
                            class="mx-auto mb-3 grid size-10 place-items-center rounded-lg bg-teal-soft text-teal-ink"
                            ><FileCog class="size-5"
                        /></span>
                        <p class="text-sm font-medium">
                            Select a file to manage
                        </p>
                        <p class="mt-1 text-xs text-muted-foreground">
                            Edit its name, access, or individual permissions.
                        </p>
                    </div>
                </div>
                <template v-else>
                    <div class="mb-5">
                        <p class="mb-2 text-xs font-semibold text-teal-ink">
                            Current version {{ document.version }}
                        </p>
                        <h2 class="font-semibold break-all">
                            {{ document.name }}
                        </h2>
                    </div>
                    <LibreOfficeDocument
                        v-if="!document.deleted"
                        class="mb-5"
                        :id="document.id"
                        :name="document.name"
                        :dav-url="davUrl"
                        :can-edit="true"
                        :has-key="hasKey"
                        :version="document.version"
                        :saved-by="document.saved_by"
                        @refresh="
                            router.reload({
                                only: ['document', 'history'],
                                onSuccess: () => {
                                    status = 'Latest document version checked.';
                                },
                            })
                        "
                    />
                    <AdminDocumentHistory
                        v-if="history"
                        :document-id="document.id"
                        :current-version="document.version"
                        :history="history"
                    />
                    <form class="grid gap-3" @submit.prevent="saveFile">
                        <label class="grid gap-1 text-sm"
                            >File name<input
                                v-model="file.name"
                                required
                                maxlength="180"
                                class="workspace-input"
                        /></label>
                        <p
                            v-if="file.errors.name"
                            class="text-sm text-destructive"
                        >
                            {{ file.errors.name }}
                        </p>
                        <label class="flex items-center gap-2 text-sm"
                            ><input v-model="file.restricted" type="checkbox" />
                            Restrict to staff with an individual grant</label
                        >
                        <button
                            :disabled="file.processing"
                            class="workspace-button workspace-button-primary w-fit"
                        >
                            Save file settings
                        </button>
                    </form>
                    <div class="mt-6 border-t pt-5">
                        <h3 class="font-semibold">Individual access</h3>
                        <ul v-if="grants.length" class="my-3 divide-y text-sm">
                            <li
                                v-for="entry in grants"
                                :key="entry.email"
                                class="flex flex-wrap items-center justify-between gap-2 py-2"
                            >
                                <span>{{ entry.name }} · {{ entry.email }}</span
                                ><button
                                    type="button"
                                    class="underline"
                                    @click="
                                        permission.email = entry.email;
                                        permission.level = entry.level;
                                    "
                                >
                                    {{
                                        levels[
                                            entry.level as keyof typeof levels
                                        ]
                                    }}
                                </button>
                            </li>
                        </ul>
                        <form
                            class="mt-3 grid gap-3"
                            @submit.prevent="savePermission"
                        >
                            <label class="grid gap-1 text-sm"
                                >Staff email<input
                                    v-model="permission.email"
                                    required
                                    type="email"
                                    class="workspace-input"
                            /></label>
                            <p
                                v-if="permission.errors.email"
                                class="text-sm text-destructive"
                            >
                                {{ permission.errors.email }}
                            </p>
                            <label class="grid gap-1 text-sm"
                                >Access<select
                                    v-model="permission.level"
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
                                :disabled="permission.processing"
                                class="workspace-button workspace-button-secondary w-fit"
                            >
                                Save permission
                            </button>
                        </form>
                    </div>
                </template>
            </section>
        </section>

        <section class="workspace-card p-5 sm:p-6">
            <div class="mb-4 flex items-center gap-2">
                <KeyRound class="size-5" />
                <h2 class="font-semibold">Staff and WebDAV access</h2>
            </div>
            <p class="mb-4 text-sm text-muted-foreground">
                Readers can open shared files. Editors can create and update
                shared files. Restricted files require an individual grant.
                Issuing a new key replaces the old one.
            </p>
            <div
                v-if="issuedKey"
                class="mb-4 rounded-lg border border-teal-ink/20 bg-teal-soft p-3 text-sm text-teal-ink"
            >
                <p>
                    Copy this key for {{ issuedKey.email }} now. It is shown
                    once.
                </p>
                <code class="mt-2 block break-all">{{ issuedKey.value }}</code>
            </div>
            <div class="divide-y">
                <div
                    v-for="person in staff.data"
                    :key="person.id"
                    class="flex flex-wrap items-center justify-between gap-3 py-3"
                >
                    <div class="min-w-48">
                        <p class="text-sm font-medium">{{ person.name }}</p>
                        <p class="text-xs text-muted-foreground">
                            {{ person.email }}
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <select
                            :aria-label="'Role for ' + person.email"
                            :value="
                                selectedRoles[person.id] ??
                                person.document_role ??
                                'none'
                            "
                            class="workspace-input"
                            @change="
                                selectedRoles[person.id] = (
                                    $event.target as HTMLSelectElement
                                ).value
                            "
                        >
                            <option
                                v-for="(label, value) in roles"
                                :key="value"
                                :value="value"
                            >
                                {{ label }}
                            </option>
                        </select>
                        <button
                            type="button"
                            class="workspace-button workspace-button-secondary"
                            @click="saveRole(person)"
                        >
                            Save role
                        </button>
                        <template v-if="person.document_role"
                            ><button
                                type="button"
                                class="workspace-button workspace-button-secondary"
                                @click="changeKey(person, 'issue')"
                            >
                                Issue key</button
                            ><button
                                type="button"
                                class="px-2 py-1.5 text-sm underline"
                                @click="changeKey(person, 'revoke')"
                            >
                                Revoke key
                            </button></template
                        >
                    </div>
                </div>
            </div>
            <nav class="mt-3 flex gap-4 text-sm" aria-label="Staff pages">
                <Link
                    v-if="staff.prev_page_url"
                    :href="staff.prev_page_url"
                    class="underline"
                    >Previous</Link
                ><Link
                    v-if="staff.next_page_url"
                    :href="staff.next_page_url"
                    class="underline"
                    >Next</Link
                >
            </nav>
        </section>
    </main>
</template>
