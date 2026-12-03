<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    ChevronDown,
    FolderOpen,
    LibraryBig,
    Settings2,
    ShieldCheck,
} from '@lucide/vue';
import UserMenuContent from '@/components/UserMenuContent.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Toaster } from '@/components/ui/sonner';
import { dashboard } from '@/routes';
import { edit as editorSettings } from '@/routes/desktop-editor';
import { index as admin } from '@/routes/document-admin';
import type { BreadcrumbItem } from '@/types';

defineProps<{ breadcrumbs?: BreadcrumbItem[] }>();
const page = usePage();
</script>

<template>
    <div
        class="min-h-screen bg-workspace text-foreground"
        :class="{ 'library-canvas': page.component === 'Dashboard' }"
    >
        <header class="app-topbar">
            <div
                class="mx-auto flex max-w-[1440px] flex-wrap items-center gap-x-7 gap-y-2 px-5 py-3 sm:px-8"
            >
                <Link
                    :href="dashboard()"
                    class="flex shrink-0 items-center gap-3 rounded-md font-semibold tracking-tight"
                >
                    <span
                        class="grid size-9 place-items-center rounded-lg bg-[#284a3a] text-[#eaf5e9]"
                        ><LibraryBig class="size-5"
                    /></span>
                    <span>Document Server</span>
                </Link>
                <nav
                    aria-label="Main navigation"
                    class="order-3 flex w-full flex-wrap items-center gap-1 border-t border-border pt-2 sm:order-0 sm:w-auto sm:border-0 sm:pt-0"
                >
                    <Link
                        :href="dashboard()"
                        :aria-current="
                            page.component === 'Dashboard' ? 'page' : undefined
                        "
                        class="app-topbar-link"
                    >
                        <FolderOpen class="size-4" /> Library
                    </Link>
                    <Link
                        v-if="page.props.auth.user?.document_role === 'admin'"
                        :href="admin()"
                        :aria-current="
                            page.component === 'DocumentAdmin'
                                ? 'page'
                                : undefined
                        "
                        class="app-topbar-link"
                    >
                        <ShieldCheck class="size-4" /> Administration
                    </Link>
                    <Link
                        :href="editorSettings()"
                        :aria-current="
                            page.component === 'settings/DesktopEditor'
                                ? 'page'
                                : undefined
                        "
                        class="app-topbar-link"
                    >
                        <Settings2 class="size-4" /> Default editor
                    </Link>
                </nav>
                <DropdownMenu v-if="page.props.auth.user">
                    <DropdownMenuTrigger as-child>
                        <button
                            type="button"
                            aria-label="Account menu"
                            class="ml-auto flex items-center gap-2.5 rounded-md px-2 py-1.5 hover:bg-muted"
                        >
                            <span
                                class="grid size-8 place-items-center rounded-full bg-accent text-xs font-semibold text-accent-foreground"
                                >{{
                                    page.props.auth.user.name
                                        .trim()
                                        .split(/\s+/)
                                        .slice(0, 2)
                                        .map((word) => word[0])
                                        .join('')
                                        .toUpperCase()
                                }}</span
                            >
                            <span
                                class="hidden max-w-32 truncate text-sm sm:block"
                                >{{ page.props.auth.user.name }}</span
                            >
                            <ChevronDown class="size-4 text-muted-foreground" />
                        </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        align="end"
                        :side-offset="8"
                        class="min-w-56"
                        ><UserMenuContent :user="page.props.auth.user"
                    /></DropdownMenuContent>
                </DropdownMenu>
            </div>
        </header>
        <slot />
        <Toaster />
    </div>
</template>
