<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import { Head, router } from '@inertiajs/vue3';

const props = defineProps({
    showTestTraffic: Boolean,
    pendingMigrations: {
        type: Array,
        default: () => [],
    },
    today: Object,
    month: Object,
    days: Array,
    down: Boolean,
    recentFailures: Number,
});

const toggleTestTraffic = (event) => {
    router.get('/admin/ollama-ai-chatbot', {
        show_test_traffic: event.target.checked ? '1' : '0',
    }, { preserveScroll: true, preserveState: true, replace: true });
};

const number = (value) => new Intl.NumberFormat().format(value ?? 0);
const maxRequests = Math.max(1, ...props.days.map((day) => day.requests));
</script>

<template>
    <Head title="AI chatbot analytics" />
    <AdminLayout>
        <div class="space-y-5">
            <PageHeader title="AI chatbot" description="Read-only usage and reliability estimates for the lesson assistant." />
            <p class="text-sm font-medium text-slate-500">Manage Platforms · Usage Analytics</p>

            <div
                v-for="migration in pendingMigrations"
                :key="migration"
                class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900"
                role="alert"
            >
                Pending migration: {{ migration }}
            </div>

            <p class="rounded-lg border border-blue-100 bg-blue-50 p-4 text-sm text-blue-900">
                These figures count only the questions sent through this platform, so treat them as estimates.
            </p>

            <div
                v-if="down"
                class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm font-medium text-red-800"
                role="status"
            >
                The chatbot appears down: {{ recentFailures }} failures in the last five minutes.
            </div>

            <section class="rounded-xl border bg-white p-5">
                <div class="flex flex-col justify-between gap-4 md:flex-row md:items-start">
                    <div>
                        <h2 class="text-lg font-semibold text-gray-900">Today</h2>
                        <p class="mt-1 text-sm text-gray-600">Local model (Ollama)</p>
                        <p class="mt-2 text-sm text-gray-700">Tutor: {{ today.tutorModel }}</p>
                        <p class="text-sm text-gray-700">Classifier: {{ today.classifierModel }}</p>
                    </div>
                    <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                        <input
                            type="checkbox"
                            :checked="showTestTraffic"
                            class="rounded border-gray-300 text-blue-700 focus:ring-blue-600"
                            @change="toggleTestTraffic"
                        >
                        Show test traffic
                    </label>
                </div>
                <div class="mt-4">
                    <div class="flex justify-between text-sm">
                        <span class="font-medium text-gray-800">
                            {{ number(today.requests) }} requests
                            <template v-if="today.limit > 0">of {{ number(today.limit) }}</template>
                        </span>
                        <span class="text-gray-500">{{ today.limit > 0 ? `${today.progress}%` : 'No daily limit' }}</span>
                    </div>
                    <div v-if="today.limit > 0" class="mt-2 h-2 overflow-hidden rounded-full bg-gray-100">
                        <div class="h-full rounded-full bg-blue-700" :style="{ width: `${today.progress}%` }"></div>
                    </div>
                    <p class="mt-2 text-xs text-gray-500">{{ today.resetLabel }}</p>
                </div>
            </section>

            <section>
                <h2 class="mb-3 text-lg font-semibold text-gray-900">This month</h2>
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <article class="rounded-xl border bg-white p-4">
                        <p class="text-sm text-gray-500">Questions</p>
                        <p class="mt-1 text-2xl font-bold text-gray-900">{{ number(month.questions) }}</p>
                        <p class="mt-2 text-xs text-gray-600">
                            {{ number(month.answered) }} answered · {{ number(month.outOfScope) }} out of scope
                        </p>
                    </article>
                    <article class="rounded-xl border bg-white p-4">
                        <p class="text-sm text-gray-500">Tokens used</p>
                        <p class="mt-1 text-2xl font-bold text-gray-900">{{ number(month.tokensIn + month.tokensOut) }}</p>
                        <p class="mt-2 text-xs text-gray-600">
                            {{ number(month.tokensIn) }} in · {{ number(month.tokensOut) }} out
                        </p>
                    </article>
                    <article class="rounded-xl border bg-white p-4">
                        <p class="text-sm text-gray-500">Context usage</p>
                        <p class="mt-1 text-2xl font-bold text-gray-900">{{ month.averageContextPercent }}%</p>
                        <p class="mt-2 text-xs text-gray-600">
                            Average prompt context · {{ number(month.contextTruncated) }} truncated events
                        </p>
                    </article>
                    <article class="rounded-xl border bg-white p-4">
                        <p class="text-sm text-gray-500">Problems</p>
                        <p class="mt-1 text-2xl font-bold text-gray-900">
                            {{ number(month.timeouts + month.errors + month.rateLimited) }}
                        </p>
                        <p class="mt-2 text-xs text-gray-600">
                            {{ number(month.timeouts) }} timeouts · {{ number(month.errors) }} errors ·
                            {{ number(month.rateLimited) }} rate limited
                        </p>
                    </article>
                </div>
            </section>

            <section class="overflow-hidden rounded-xl border bg-white">
                <div class="border-b p-4">
                    <h2 class="text-lg font-semibold text-gray-900">Last 14 days</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[900px] text-left text-sm">
                        <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                            <tr>
                                <th class="px-4 py-3">Day</th>
                                <th class="px-4 py-3">Requests</th>
                                <th class="px-4 py-3">Tokens</th>
                                <th class="px-4 py-3">Out of scope</th>
                                <th class="px-4 py-3">Blocked (security)</th>
                                <th class="px-4 py-3">Bridge</th>
                                <th class="px-4 py-3">Failed</th>
                                <th class="px-4 py-3">Avg latency</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="day in days" :key="day.day">
                                <td class="whitespace-nowrap px-4 py-3 text-gray-700">{{ day.day }}</td>
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-2">
                                        <span class="w-10">{{ number(day.requests) }}</span>
                                        <div class="h-2 w-24 overflow-hidden rounded-full bg-gray-100">
                                            <div
                                                class="h-full rounded-full bg-blue-700"
                                                :style="{ width: `${Math.round((day.requests / maxRequests) * 100)}%` }"
                                            ></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3">{{ number(day.tokens) }}</td>
                                <td class="px-4 py-3">{{ number(day.outOfScope) }}</td>
                                <td class="px-4 py-3">{{ number(day.blocked) }}</td>
                                <td class="px-4 py-3">{{ number(day.bridge) }}</td>
                                <td class="px-4 py-3">{{ number(day.failed) }}</td>
                                <td class="px-4 py-3">{{ number(day.averageLatency) }} ms</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </AdminLayout>
</template>
