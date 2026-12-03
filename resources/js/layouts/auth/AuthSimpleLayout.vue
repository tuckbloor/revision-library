<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Check,
    FileSpreadsheet,
    FileText,
    LibraryBig,
    LockKeyhole,
    ScanText,
} from '@lucide/vue';
import { home } from '@/routes';

defineProps<{ title?: string; description?: string }>();
</script>

<template>
    <main
        class="grid min-h-svh bg-workspace text-foreground lg:grid-cols-[minmax(0,1fr)_minmax(0,0.88fr)]"
    >
        <section
            class="flex min-w-0 flex-col px-5 py-6 sm:px-10 sm:py-8 lg:px-12"
        >
            <Link
                :href="home()"
                class="flex w-fit items-center gap-3 rounded-md text-sm font-semibold"
            >
                <span
                    class="grid size-9 place-items-center rounded-lg bg-[#102d43] text-[#79e6cd]"
                    ><LibraryBig class="size-5"
                /></span>
                Document Server
            </Link>

            <div
                class="mx-auto flex w-full max-w-md flex-1 items-center py-10 sm:py-14"
            >
                <div class="workspace-card w-full px-5 py-7 sm:px-9 sm:py-9">
                    <header class="mb-7">
                        <h1
                            class="text-2xl font-semibold tracking-tight sm:text-3xl"
                        >
                            {{ title }}
                        </h1>
                        <p
                            v-if="description"
                            class="mt-2 text-sm leading-relaxed text-muted-foreground"
                        >
                            {{ description }}
                        </p>
                    </header>
                    <slot />
                </div>
            </div>
            <Link
                :href="home()"
                class="inline-flex w-fit items-center gap-2 rounded-md text-sm font-medium text-muted-foreground hover:text-teal-ink"
                ><ArrowLeft class="size-4" /> Back to home</Link
            >
        </section>

        <aside
            class="auth-illustration relative isolate hidden min-w-0 items-center justify-center overflow-hidden p-10 text-white lg:flex"
            aria-hidden="true"
        >
            <div class="relative w-full max-w-[365px]">
                <div
                    class="rounded-[25px] border border-white/30 bg-[#0d263a]/65 p-5 shadow-[0_26px_70px_#081c2c80] backdrop-blur-sm"
                >
                    <div class="mb-5 flex items-center gap-3 px-1">
                        <span
                            class="grid size-10 place-items-center rounded-xl bg-[#49d6bd] text-[#102538]"
                            ><LockKeyhole class="size-5"
                        /></span>
                        <div>
                            <p class="font-semibold">Staff document library</p>
                            <p class="text-xs text-slate-300">
                                Private workspace
                            </p>
                        </div>
                    </div>
                    <div class="space-y-2">
                        <div
                            v-for="file in [
                                {
                                    name: 'Operations handbook',
                                    extension: 'DOCX',
                                    icon: FileText,
                                    tone: 'bg-sky-100 text-sky-800',
                                },
                                {
                                    name: 'Finance workbook',
                                    extension: 'XLSX',
                                    icon: FileSpreadsheet,
                                    tone: 'bg-emerald-100 text-emerald-800',
                                },
                                {
                                    name: 'Site reference',
                                    extension: 'PDF',
                                    icon: ScanText,
                                    tone: 'bg-rose-100 text-rose-800',
                                },
                            ]"
                            :key="file.name"
                            class="flex items-center gap-3 rounded-xl border border-white/15 bg-white/10 p-3"
                        >
                            <span
                                :class="file.tone"
                                class="grid size-9 shrink-0 place-items-center rounded-lg"
                                ><component :is="file.icon" class="size-4"
                            /></span>
                            <p class="text-sm font-medium">{{ file.name }}</p>
                            <span
                                class="ml-auto rounded-md bg-white/10 px-1.5 py-1 text-[10px] font-semibold text-white/85"
                                >{{ file.extension }}</span
                            >
                        </div>
                    </div>
                </div>
                <div
                    class="absolute -right-5 -bottom-7 flex items-center gap-2 rounded-xl border border-[#81e6ce]/60 bg-[#dff9f1] px-3.5 py-2.5 text-xs font-semibold text-[#104d42] shadow-lg"
                >
                    <Check class="size-4" /> Revision saved
                </div>
            </div>
        </aside>
    </main>
</template>
