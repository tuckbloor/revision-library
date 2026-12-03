<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    FileSpreadsheet,
    FolderOpen,
    History,
    LibraryBig,
    ShieldCheck,
} from '@lucide/vue';
import { dashboard, login } from '@/routes';

const page = usePage();
const capabilities = [
    {
        title: 'Shared files',
        detail: 'Word documents, spreadsheets, and PDFs in one searchable library.',
        icon: FileSpreadsheet,
    },
    {
        title: 'Version history',
        detail: 'See who saved each change and retrieve an earlier revision.',
        icon: History,
    },
    {
        title: 'Staff access',
        detail: 'Give an individual file read-only or edit permissions.',
        icon: ShieldCheck,
    },
];
</script>

<template>
    <Head title="Document Server" />
    <main
        class="auth-illustration relative isolate min-h-svh overflow-hidden text-white"
    >
        <div
            class="relative mx-auto flex min-h-svh max-w-7xl flex-col px-5 sm:px-10 lg:px-12"
        >
            <header
                class="flex items-center gap-3 border-b border-white/15 py-6 font-semibold"
            >
                <span
                    class="grid size-9 place-items-center rounded-lg bg-[#75e6cd] text-[#112b3d]"
                    ><LibraryBig class="size-5"
                /></span>
                Document Server
            </header>

            <div
                class="my-auto grid items-center gap-10 py-10 lg:grid-cols-[1.04fr_0.96fr] lg:gap-16 lg:py-20"
            >
                <section class="max-w-xl">
                    <FolderOpen class="mb-5 size-8 text-[#82ebd3]" />
                    <h1
                        class="text-[clamp(2.65rem,5.6vw,5.35rem)] leading-[0.98] font-semibold tracking-[-0.055em] text-balance"
                    >
                        Staff document library
                    </h1>
                    <p
                        class="mt-5 max-w-md text-base leading-relaxed text-slate-200 sm:text-lg"
                    >
                        Open files in your desktop editor, save back to the
                        library, and keep every revision.
                    </p>
                    <Link
                        :href="page.props.auth.user ? dashboard() : login()"
                        class="mt-7 inline-flex items-center gap-2.5 rounded-lg bg-[#86eed7] px-5 py-3 text-sm font-semibold text-[#102b3d] shadow-lg shadow-black/15 transition-colors hover:bg-[#b2f6e7]"
                    >
                        {{
                            page.props.auth.user
                                ? 'Open document library'
                                : 'Staff sign in'
                        }}
                        <ArrowRight class="size-4" />
                    </Link>
                </section>

                <ul
                    class="divide-y divide-white/15 rounded-2xl border border-white/25 bg-[#102d42]/70 p-3 shadow-[0_24px_80px_#081a2770] backdrop-blur-sm sm:p-5"
                >
                    <li
                        v-for="feature in capabilities"
                        :key="feature.title"
                        class="flex items-start gap-3.5 px-2 py-4 sm:gap-4 sm:py-5"
                    >
                        <span
                            class="grid size-10 shrink-0 place-items-center rounded-xl border border-[#a5f5e1]/20 bg-[#9eefdc]/10 text-[#9eefdc]"
                            ><component :is="feature.icon" class="size-5"
                        /></span>
                        <div>
                            <h2 class="text-sm font-semibold">
                                {{ feature.title }}
                            </h2>
                            <p
                                class="mt-1 text-sm leading-relaxed text-slate-300"
                            >
                                {{ feature.detail }}
                            </p>
                        </div>
                    </li>
                </ul>
            </div>
        </div>
    </main>
</template>
