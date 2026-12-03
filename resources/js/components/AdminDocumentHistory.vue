<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Download, History } from '@lucide/vue';
import { ref, watch } from 'vue';
import RestoreDocumentVersion from '@/components/RestoreDocumentVersion.vue';
import { revision as download } from '@/routes/document-admin';

type Revision = {
    version: number;
    event: string;
    saved_by: string;
    created_at: string;
    checksum: string | null;
    restored_from_version: number | null;
};
type HistoryPage = {
    data: Revision[];
    prev_page_url: string | null;
    next_page_url: string | null;
};
const props = defineProps<{
    documentId: number;
    currentVersion: number;
    history: HistoryPage;
}>();
const restored = ref(false);
watch(
    () => props.documentId,
    () => {
        restored.value = false;
    },
);
const date = (stamp: string) =>
    new Date(
        stamp.replace(' ', 'T') + (stamp.includes('T') ? '' : 'Z'),
    ).toLocaleString();
</script>

<template>
    <section
        id="version-history"
        class="mb-5 overflow-hidden rounded-xl border border-workspace-line"
        aria-label="Version history"
    >
        <header
            class="flex items-center justify-between gap-3 border-b border-workspace-line bg-muted/50 px-4 py-3"
        >
            <h3 class="flex items-center gap-2 text-sm font-semibold">
                <History class="size-4 text-teal-ink" /> Version history
            </h3>
            <span
                class="rounded-full bg-teal-soft px-2 py-1 text-xs font-semibold text-teal-ink"
                >Current version {{ currentVersion }}</span
            >
        </header>
        <p
            v-if="restored"
            role="status"
            class="bg-teal-soft px-4 py-2.5 text-sm text-teal-ink"
        >
            Revision restored as version {{ currentVersion }}.
        </p>
        <p
            v-if="!history.data.length"
            class="px-4 py-3 text-sm text-muted-foreground"
        >
            No versions found.
        </p>
        <ol class="divide-y px-4">
            <li
                v-for="row in history.data"
                :key="row.version"
                class="flex flex-wrap items-center justify-between gap-2 py-3 text-sm"
            >
                <div>
                    <p>
                        <strong>Version {{ row.version }}</strong
                        ><span class="ml-2 text-muted-foreground"
                            >{{
                                row.restored_from_version
                                    ? 'restored from v' +
                                      row.restored_from_version
                                    : row.event
                            }}
                            by {{ row.saved_by }}</span
                        >
                    </p>
                    <p class="mt-0.5 text-xs text-muted-foreground">
                        {{ date(row.created_at) }}
                    </p>
                </div>
                <div v-if="row.checksum" class="flex items-center gap-2">
                    <RestoreDocumentVersion
                        v-if="row.version < currentVersion"
                        :document-id="documentId"
                        :version="row.version"
                        :current-version="currentVersion"
                        show-label
                        @restored="restored = true"
                    />
                    <a
                        :href="
                            download.url({
                                document: documentId,
                                version: row.version,
                            })
                        "
                        class="workspace-button workspace-button-secondary"
                        :aria-label="'Download version ' + row.version"
                        ><Download class="size-4" /> Download</a
                    >
                </div>
            </li>
        </ol>
        <nav
            v-if="history.prev_page_url || history.next_page_url"
            aria-label="Version pages"
            class="flex flex-wrap gap-4 border-t border-workspace-line px-4 py-3 text-sm"
        >
            <Link
                v-if="history.prev_page_url"
                :href="history.prev_page_url"
                preserve-scroll
                class="underline"
                >Newer versions</Link
            >
            <Link
                v-if="history.next_page_url"
                :href="history.next_page_url"
                preserve-scroll
                class="underline"
                >Older versions</Link
            >
        </nav>
    </section>
</template>
