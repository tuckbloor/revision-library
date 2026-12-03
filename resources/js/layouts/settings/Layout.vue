<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { MonitorCog, Palette, ShieldCheck, UserRound } from '@lucide/vue';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { edit as appearance } from '@/routes/appearance';
import { edit as profile } from '@/routes/profile';
import { edit as security } from '@/routes/security';
import { edit as desktopEditor } from '@/routes/desktop-editor';

const { isCurrentOrParentUrl } = useCurrentUrl();
const tabs = [
    { name: 'Profile', href: profile(), icon: UserRound },
    { name: 'Security', href: security(), icon: ShieldCheck },
    { name: 'Appearance', href: appearance(), icon: Palette },
    { name: 'Default editor', href: desktopEditor(), icon: MonitorCog },
];
</script>

<template>
    <main class="mx-auto max-w-5xl space-y-5 px-5 py-8 sm:px-8 lg:py-10">
        <header class="workspace-hero">
            <h1 class="text-3xl font-semibold tracking-tight">Settings</h1>
            <p class="mt-2 text-sm text-slate-200">
                Manage your account and document editor preferences.
            </p>
        </header>

        <section class="workspace-card overflow-hidden">
            <nav
                aria-label="Settings navigation"
                class="flex flex-wrap gap-1.5 border-b border-workspace-line px-3 py-2.5 sm:px-5"
            >
                <Link
                    v-for="tab in tabs"
                    :key="tab.name"
                    :href="tab.href"
                    :aria-current="
                        isCurrentOrParentUrl(tab.href) ? 'page' : undefined
                    "
                    class="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium text-muted-foreground hover:bg-secondary hover:text-foreground aria-[current=page]:bg-teal-soft aria-[current=page]:text-teal-ink"
                >
                    <component :is="tab.icon" class="size-4" />{{ tab.name }}
                </Link>
            </nav>
            <div class="max-w-2xl space-y-8 p-5 sm:p-8"><slot /></div>
        </section>
    </main>
</template>
