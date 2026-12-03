<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ArrowRight,
    Info,
    LayoutGrid,
    List,
    LockKeyhole,
    Search,
    ShieldCheck,
} from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import AddLibraryFile from '@/components/AddLibraryFile.vue';
import DocumentTypeIcon from '@/components/DocumentTypeIcon.vue';
import LibreOfficeDocument from '@/components/LibreOfficeDocument.vue';
import OpenDocumentButton from '@/components/OpenDocumentButton.vue';
import { dashboard } from '@/routes';
import { show as adminDocument } from '@/routes/document-admin';

type DocumentRow = {
    id: number;
    name: string;
    version: number;
    size: number;
    saved_by: string | null;
    updated_at: string;
    deleted: boolean;
    restricted: boolean;
    can_edit: boolean;
};
type Page<T> = {
    data: T[];
    current_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};
const props = defineProps<{
    staff: boolean;
    uploadLimit: number;
    role: 'admin' | 'editor' | 'viewer' | null;
    hasKey: boolean;
    search: string;
    fileType: string;
    davUrl: string;
    documents: Page<DocumentRow> & { total: number; last_page: number };
    summary: { total: number; word: number; spreadsheets: number; pdf: number };
    selected: number | null;
    selectedDocument: Pick<
        DocumentRow,
        | 'id'
        | 'name'
        | 'version'
        | 'saved_by'
        | 'deleted'
        | 'can_edit'
        | 'restricted'
    > | null;
    view: 'table' | 'grid';
}>();
defineOptions({
    layout: { breadcrumbs: [{ title: 'Documents', href: dashboard() }] },
});

const detailPanel = ref<HTMLElement>();
watch(
    () => props.selectedDocument?.id,
    async (selected, previous) => {
        await nextTick();
        if (selected) {
            detailPanel.value?.focus({ preventScroll: true });
            detailPanel.value?.scrollIntoView({ block: 'nearest' });
        } else if (previous) {
            document
                .querySelector<HTMLElement>(
                    '[data-details-id="' + previous + '"]',
                )
                ?.focus();
        }
    },
);

const query = ref(props.search);
const filters = [
    { value: '', label: 'All files' },
    { value: 'docx', label: 'Word' },
    { value: 'xlsx', label: 'Excel' },
    { value: 'pdf', label: 'PDF' },
    { value: 'odt', label: 'ODT' },
    { value: 'ods', label: 'ODS' },
];
watch(
    () => props.search,
    (value) => {
        query.value = value;
    },
);
const roleName = computed(
    () =>
        ({ admin: 'Administrator', editor: 'Editor', viewer: 'Read only' })[
            props.role ?? 'viewer'
        ],
);
const type = (name: string) => name.split('.').at(-1)?.toUpperCase() ?? '';
const size = (bytes: number) =>
    bytes < 1024
        ? bytes + ' B'
        : bytes < 1048576
          ? (bytes / 1024).toFixed(1) + ' KB'
          : (bytes / 1048576).toFixed(1) + ' MB';
const stamp = (date: string) =>
    new Date(
        date.replace(' ', 'T') + (date.includes('T') ? '' : 'Z'),
    ).toLocaleDateString(undefined, {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
function findFiles() {
    router.get(
        dashboard.url(),
        { q: query.value, type: props.fileType, view: props.view },
        { preserveScroll: true },
    );
}
function libraryLink(view = props.view, history?: number) {
    return dashboard({
        query: {
            view,
            q: props.search,
            type: props.fileType,
            page: props.documents.current_page,
            history,
        },
    });
}
</script>

<template>
    <Head title="Document Library" />
    <main
        class="library-shell mx-auto max-w-[1280px] px-5 pt-8 pb-12 sm:px-9 sm:pt-12"
    >
        <header
            class="mb-7 flex flex-wrap items-end justify-between gap-4 sm:mb-8"
        >
            <div>
                <h1 class="library-title">Document library</h1>
                <p v-if="staff" class="mt-2.5 text-sm text-muted-foreground">
                    {{ summary.total }} active
                    {{ summary.total === 1 ? 'file' : 'files' }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-3 sm:gap-4">
                <span
                    v-if="staff"
                    class="mb-0.5 inline-flex items-center gap-2 text-sm font-medium text-muted-foreground"
                    ><ShieldCheck class="size-4 text-teal-ink" />{{
                        roleName
                    }}</span
                >
                <AddLibraryFile
                    v-if="role === 'admin' || role === 'editor'"
                    :limit="uploadLimit"
                    :can-restrict="role === 'admin'"
                />
            </div>
        </header>

        <p v-if="!staff" class="library-surface p-5 text-sm">
            Ask your administrator to grant document access to your account.
        </p>
        <template v-else>
            <section
                v-if="selectedDocument"
                ref="detailPanel"
                tabindex="-1"
                aria-labelledby="library-details-title"
                class="library-surface mb-5 outline-none focus-visible:ring-2 focus-visible:ring-ring"
            >
                <header
                    class="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--library-line)] px-4 py-4 sm:px-5"
                >
                    <div class="flex min-w-0 items-center gap-3">
                        <DocumentTypeIcon :name="selectedDocument.name" />
                        <h2
                            id="library-details-title"
                            class="font-semibold break-all"
                        >
                            {{ selectedDocument.name }}
                        </h2>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <Link
                            v-if="role === 'admin'"
                            :href="adminDocument(selectedDocument.id)"
                            class="workspace-button workspace-button-secondary"
                            >Manage in Administration</Link
                        >
                        <Link
                            :href="libraryLink()"
                            preserve-scroll
                            class="workspace-button workspace-button-secondary"
                            >Close details</Link
                        >
                    </div>
                </header>
                <div class="px-4 py-4 sm:px-5">
                    <LibreOfficeDocument
                        v-if="!selectedDocument.deleted"
                        :id="selectedDocument.id"
                        :name="selectedDocument.name"
                        :dav-url="davUrl"
                        :can-edit="selectedDocument.can_edit"
                        :has-key="hasKey"
                        :version="selectedDocument.version"
                        :saved-by="selectedDocument.saved_by"
                        @refresh="
                            router.reload({
                                only: ['documents', 'selectedDocument'],
                            })
                        "
                    />
                    <p v-else class="text-sm text-muted-foreground">
                        Archived · Version {{ selectedDocument.version }}
                    </p>
                </div>
            </section>

            <section aria-label="Files" class="library-surface">
                <div class="grid gap-3 p-3.5 sm:gap-4 sm:p-5">
                    <div
                        class="flex flex-wrap items-center justify-between gap-3 sm:flex-nowrap"
                    >
                        <form
                            class="flex min-w-0 flex-1 items-center gap-2"
                            @submit.prevent="findFiles"
                        >
                            <label class="library-search group">
                                <Search
                                    class="size-[17px] shrink-0 text-muted-foreground"
                                />
                                <span class="sr-only"
                                    >Search document names</span
                                >
                                <input
                                    v-model="query"
                                    type="search"
                                    placeholder="Search by file name"
                                    class="min-w-0 flex-1 bg-transparent text-sm outline-none focus-visible:outline-none"
                                />
                            </label>
                            <button
                                class="library-action library-action-primary"
                            >
                                Search
                            </button>
                            <Link
                                v-if="search"
                                :href="
                                    dashboard({
                                        query: { view, type: fileType },
                                    })
                                "
                                class="rounded px-1 text-sm text-muted-foreground underline-offset-4 hover:underline"
                                >Clear</Link
                            >
                        </form>
                        <nav
                            aria-label="Document layout"
                            class="library-view-toggle"
                        >
                            <Link
                                v-for="option in [
                                    {
                                        mode: 'table' as const,
                                        label: 'Table',
                                        icon: List,
                                    },
                                    {
                                        mode: 'grid' as const,
                                        label: 'Grid',
                                        icon: LayoutGrid,
                                    },
                                ]"
                                :key="option.mode"
                                :href="
                                    libraryLink(
                                        option.mode,
                                        selected ?? undefined,
                                    )
                                "
                                :aria-current="
                                    view === option.mode ? 'page' : undefined
                                "
                                class="library-view-option"
                                ><component
                                    :is="option.icon"
                                    class="size-4"
                                />{{ option.label }}</Link
                            >
                        </nav>
                    </div>
                    <nav
                        aria-label="Filter by file type"
                        class="flex flex-wrap gap-1.5"
                    >
                        <Link
                            v-for="item in filters"
                            :key="item.value"
                            :href="
                                dashboard({
                                    query: {
                                        view,
                                        q: search,
                                        type: item.value,
                                    },
                                })
                            "
                            :aria-current="
                                fileType === item.value ? 'page' : undefined
                            "
                            class="library-filter"
                        >
                            {{ item.label }}
                        </Link>
                    </nav>
                </div>

                <div v-if="!documents.data.length" class="library-empty">
                    <Search class="size-7 text-muted-foreground" />
                    <p class="font-semibold">No matching files</p>
                    <Link
                        :href="dashboard({ query: { view } })"
                        class="text-sm font-medium text-teal-ink underline underline-offset-4"
                        >Clear search and filters</Link
                    >
                </div>

                <table
                    v-else-if="view === 'table'"
                    class="w-full table-fixed text-left text-sm"
                >
                    <colgroup>
                        <col />
                        <col class="hidden w-[15%] md:table-column" />
                        <col class="hidden w-[12%] md:table-column" />
                        <col class="hidden w-[21%] lg:table-column" />
                        <col class="w-38 sm:w-46" />
                    </colgroup>
                    <thead class="library-table-head">
                        <tr>
                            <th scope="col" class="px-3.5 py-3 sm:px-5">
                                File name
                            </th>
                            <th
                                scope="col"
                                class="hidden px-4 py-3 md:table-cell"
                            >
                                Access
                            </th>
                            <th
                                scope="col"
                                class="hidden px-4 py-3 md:table-cell"
                            >
                                Version
                            </th>
                            <th
                                scope="col"
                                class="hidden px-4 py-3 lg:table-cell"
                            >
                                Last updated
                            </th>
                            <th
                                scope="col"
                                class="px-3.5 py-3 text-right sm:px-5"
                            >
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="file in documents.data"
                            :key="file.id"
                            class="library-row"
                        >
                            <td class="px-3.5 py-3 sm:px-5">
                                <Link
                                    :href="libraryLink(view, file.id)"
                                    preserve-scroll
                                    class="flex min-w-0 items-center gap-2.5 rounded sm:gap-3"
                                >
                                    <DocumentTypeIcon
                                        :name="file.name"
                                        class="size-9 sm:size-10"
                                    />
                                    <span class="min-w-0">
                                        <span
                                            class="block truncate font-semibold"
                                            :title="file.name"
                                            >{{ file.name }}</span
                                        >
                                        <span
                                            class="mt-0.5 block truncate text-xs text-muted-foreground"
                                            >{{ type(file.name) }} ·
                                            {{ size(file.size) }}
                                            <strong
                                                class="ml-1 font-medium text-teal-ink md:hidden"
                                                >· Version
                                                {{ file.version }}</strong
                                            ></span
                                        >
                                    </span>
                                </Link>
                            </td>
                            <td class="hidden px-4 py-3 md:table-cell">
                                <span
                                    class="library-badge"
                                    :class="{
                                        'library-badge-edit':
                                            file.can_edit && !file.deleted,
                                    }"
                                    >{{
                                        file.deleted
                                            ? 'Archived'
                                            : file.can_edit
                                              ? 'Can edit'
                                              : 'Read only'
                                    }}</span
                                ><LockKeyhole
                                    v-if="file.restricted"
                                    aria-label="Restricted"
                                    class="ml-2 inline size-3.5 text-muted-foreground"
                                />
                            </td>
                            <td class="hidden px-4 py-3 md:table-cell">
                                <span
                                    class="rounded-full bg-teal-soft px-2 py-1 text-xs font-semibold whitespace-nowrap text-teal-ink"
                                    >v{{ file.version }}</span
                                >
                            </td>
                            <td class="hidden px-4 py-3 lg:table-cell">
                                <span class="block truncate">{{
                                    stamp(file.updated_at)
                                }}</span
                                ><span
                                    class="mt-0.5 block truncate text-xs text-muted-foreground"
                                    >{{ file.saved_by }}</span
                                >
                            </td>
                            <td class="px-3.5 py-3 sm:px-5">
                                <div
                                    class="flex items-start justify-end gap-1.5 sm:gap-2"
                                >
                                    <OpenDocumentButton
                                        v-if="!file.deleted"
                                        :id="file.id"
                                        class="library-open"
                                    />
                                    <Link
                                        :href="libraryLink(view, file.id)"
                                        preserve-scroll
                                        :data-details-id="file.id"
                                        :aria-label="'Details for ' + file.name"
                                        title="File details"
                                        class="library-detail-button library-details-label"
                                        ><Info class="size-3.5" /> Details</Link
                                    >
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <div v-else class="library-grid">
                    <article
                        v-for="file in documents.data"
                        :key="file.id"
                        class="library-file-card"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <DocumentTypeIcon :name="file.name" /><span
                                    class="rounded-full bg-teal-soft px-2 py-1 text-xs font-semibold whitespace-nowrap text-teal-ink"
                                    >Version {{ file.version }}</span
                                >
                            </div>
                            <span
                                class="library-badge"
                                :class="{
                                    'library-badge-edit':
                                        file.can_edit && !file.deleted,
                                }"
                                >{{
                                    file.deleted
                                        ? 'Archived'
                                        : file.can_edit
                                          ? 'Can edit'
                                          : 'Read only'
                                }}</span
                            >
                        </div>
                        <div class="min-w-0">
                            <Link
                                :href="libraryLink(view, file.id)"
                                preserve-scroll
                                class="block truncate rounded font-semibold hover:underline"
                                :title="file.name"
                                >{{ file.name }}</Link
                            >
                            <p class="mt-1 text-xs text-muted-foreground">
                                {{ type(file.name) }} · {{ size(file.size) }}
                            </p>
                        </div>
                        <div class="flex items-start justify-between gap-2">
                            <OpenDocumentButton
                                v-if="!file.deleted"
                                :id="file.id"
                                class="library-open"
                            />
                            <Link
                                :href="libraryLink(view, file.id)"
                                preserve-scroll
                                :data-details-id="file.id"
                                :aria-label="'Details for ' + file.name"
                                title="File details"
                                class="library-detail-button library-details-label ml-auto"
                                ><Info class="size-3.5" /> Details</Link
                            >
                        </div>
                    </article>
                </div>

                <footer class="library-footer">
                    <p class="text-xs text-muted-foreground sm:text-sm">
                        {{ documents.total }}
                        {{ documents.total === 1 ? 'file' : 'files'
                        }}<span v-if="search || fileType"> found</span>
                    </p>
                    <nav
                        v-if="documents.last_page > 1"
                        aria-label="Document pages"
                        class="flex items-center gap-2 sm:gap-3"
                    >
                        <Link
                            v-if="documents.prev_page_url"
                            :href="documents.prev_page_url"
                            aria-label="Previous page"
                            class="library-detail-button"
                            ><ArrowLeft class="size-4"
                        /></Link>
                        <span
                            class="text-xs whitespace-nowrap text-muted-foreground sm:text-sm"
                            >Page {{ documents.current_page }} of
                            {{ documents.last_page }}</span
                        >
                        <Link
                            v-if="documents.next_page_url"
                            :href="documents.next_page_url"
                            aria-label="Next page"
                            class="library-detail-button"
                            ><ArrowRight class="size-4"
                        /></Link>
                    </nav>
                </footer>
            </section>
        </template>
    </main>
</template>
