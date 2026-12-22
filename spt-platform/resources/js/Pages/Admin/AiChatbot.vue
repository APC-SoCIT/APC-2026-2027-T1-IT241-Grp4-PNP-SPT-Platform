<!-- resources/js/Pages/Admin/AiChatbot.vue: admin tab showing how much the
     Groq lesson chatbot is used (today's requests, monthly figures, last 14
     days, notes). Counts come from this platform only, so they are estimates.
     Without a `chatbot` prop every section shows an empty state. -->
<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import StatCard from '@/Components/StatCard.vue';
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Coins, Gauge, MessageSquare, TriangleAlert } from 'lucide-vue-next';

const props = defineProps({ chatbot: { type: Object, default: null } });

const settings = computed(() => props.chatbot?.settings ?? {});
const today = computed(() => props.chatbot?.today ?? {});
const month = computed(() => props.chatbot?.month ?? {});
const days = computed(() => props.chatbot?.days ?? []);

const has = (value) => value !== undefined && value !== null;
const n = (value) => (has(value) ? Number(value).toLocaleString() : null);
const usd = (value) => (has(value) ? `$${value < 1 ? Number(value).toFixed(4) : Number(value).toFixed(2)}` : null);

const connected = computed(() => has(props.chatbot));
const isFree = computed(() => settings.value.tier === 'free');
const limit = computed(() => settings.value.dailyLimit ?? null);
const percent = computed(() => (limit.value && has(today.value.questions) ? Math.min(100, Math.round((today.value.questions / limit.value) * 100)) : null));
const costValue = computed(() => {
    if (!connected.value) return null;
    return isFree.value ? 'Free' : usd(month.value.cost) ?? 'Prices not set';
});
const costHint = computed(() => {
    if (!connected.value) return undefined;
    const ifPaid = usd(month.value.costIfPaid);
    if (isFree.value) return ifPaid ? `Would be about ${ifPaid} at paid prices` : 'Set token prices to see a paid estimate';
    return 'Estimate from tokens used';
});
const busiest = computed(() => Math.max(1, ...days.value.map((d) => d.questions ?? 0)));
</script>

<template>
    <Head title="AI chatbot" />
    <AdminLayout>
        <PageHeader title="AI chatbot"
            
            :description="connected
                ? 'Use of the Groq lesson chatbot. These figures count only the questions sent through this platform, so treat them as estimates.'
                : 'Use of the lesson chatbot. This page isn\'t connected to the chatbot yet, so there is nothing to show.'" />

        <section aria-labelledby="today-heading">
            <div class="mb-3 flex flex-wrap items-center gap-2">
                <h2 id="today-heading" class="section-title">Today</h2>
                <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold"
                    :class="!connected ? 'bg-slate-100 text-slate-700' : isFree ? 'bg-amber-100 text-amber-800' : 'bg-green-100 text-green-800'">
                    {{ !connected ? 'Not connected' : isFree ? 'Free tier' : 'Paid tier' }}
                </span>
                <span v-if="settings.model" class="text-xs text-slate-500">Model: {{ settings.model }}</span>
            </div>

            <div class="card p-4 sm:p-5">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <p class="text-[28px] font-semibold tabular-nums text-navy-900">
                        {{ n(today.questions) ?? '—' }}<span v-if="limit" class="text-lg font-medium text-slate-500"> of {{ n(limit) }} requests</span>
                        <span v-else class="text-lg font-medium text-slate-500"> requests</span>
                    </p>
                    <p v-if="!limit" class="text-sm text-slate-600">Daily limit not known yet</p>
                </div>
                <div class="mt-3 h-2.5 overflow-hidden rounded-full bg-slate-100"
                    role="progressbar" :aria-valuenow="percent ?? 0" aria-valuemin="0" aria-valuemax="100" aria-label="Share of today's request limit used">
                    <div v-if="percent !== null" class="h-full rounded-full" :class="percent >= 90 ? 'bg-red-500' : percent >= 70 ? 'bg-amber-500' : 'bg-blue-600'" :style="{ width: percent + '%' }"></div>
                </div>
                <p v-if="!connected" class="mt-2 text-sm text-slate-600">Once the chatbot is connected, today's requests and the share of the daily limit used will appear here.</p>
                <p v-else-if="percent === null" class="mt-2 text-sm text-slate-600">
                    The plan's daily limit appears here after the first question, from what Groq reports for the API key's plan.
                    To set it yourself, add <code>GROQ_DAILY_LIMIT</code>.
                </p>
                <p v-else-if="percent >= 90" class="mt-2 text-sm font-medium text-red-700">Almost at the daily limit. Once it runs out, trainees are told to try again in a few minutes, as Groq frees requests again.</p>
                <p v-if="connected && settings.perTrainee" class="mt-2 text-sm text-slate-600">
                    Shared equally by {{ n(settings.trainees) }} trainee{{ settings.trainees === 1 ? '' : 's' }}:
                    {{ n(settings.perTrainee) }} question{{ settings.perTrainee === 1 ? '' : 's' }} each per day.
                    <template v-if="settings.maxPerDay > settings.perTrainee">
                        After their share, a trainee can ask up to {{ n(settings.maxPerDay) }} a day in all while Groq has more than
                        {{ n(settings.reserve) }} request{{ settings.reserve === 1 ? '' : 's' }} free. Those are kept for trainees who haven't asked yet.
                    </template>
                </p>
            </div>
        </section>

        <section aria-labelledby="month-heading">
            <h2 id="month-heading" class="section-title mb-3">{{ month.label ?? 'This month' }}</h2>
            <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
                <StatCard label="Questions" :value="n(month.questions)" :icon="MessageSquare" tone="blue"
                    :hint="has(month.answered) ? `${n(month.answered)} answered, ${n(month.rejected ?? 0)} out of scope` : undefined" />
                <StatCard label="Tokens used" :value="n(month.tokens)" :icon="Gauge" tone="purple"
                    :hint="has(month.promptTokens) ? `${n(month.promptTokens)} in, ${n(month.outputTokens ?? 0)} out` : undefined" />
                <StatCard label="Estimated cost" :value="costValue" :icon="Coins" tone="green" :hint="costHint" />
                <StatCard label="Problems" :value="n(month.problems)" :icon="TriangleAlert" :tone="month.limitHits ? 'red' : 'amber'"
                    :hint="has(month.limitHits) ? `${n(month.limitHits)} times Groq's limit was hit` : undefined" />
            </div>
        </section>

        <section aria-labelledby="days-heading">
            <h2 id="days-heading" class="section-title mb-3">Last 14 days</h2>
            <div class="card overflow-x-auto">
                <table class="data-table w-full text-sm">
                    <thead>
                        <tr>
                            <th scope="col" class="text-left">Day</th>
                            <th scope="col" class="text-left">Requests</th>
                            <th scope="col" class="text-right">Tokens</th>
                            <th scope="col" class="text-right">Out of scope</th>
                            <th scope="col" class="text-right">Failed</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="!days.length">
                            <td colspan="5" class="py-8 text-center text-slate-500">No chatbot activity to show yet.</td>
                        </tr>
                        <tr v-for="day in [...days].reverse()" :key="day.date">
                            <td class="whitespace-nowrap">{{ day.label }}</td>
                            <td>
                                <div class="flex items-center gap-2">
                                    <span class="w-8 tabular-nums">{{ day.questions }}</span>
                                    <span class="h-2 rounded-full bg-blue-600" :style="{ width: (day.questions / busiest) * 120 + 'px' }" aria-hidden="true"></span>
                                </div>
                            </td>
                            <td class="text-right tabular-nums">{{ n(day.tokens) }}</td>
                            <td class="text-right tabular-nums">{{ day.rejected }}</td>
                            <td class="text-right tabular-nums">{{ day.failed }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section aria-labelledby="notes-heading" class="card p-4 text-sm text-slate-600 sm:p-5">
            <h2 id="notes-heading" class="section-title mb-2">{{ connected ? 'About these figures' : 'About this page' }}</h2>
            <ul v-if="connected" class="list-disc space-y-1 pl-5">
                <li>Only counts, never what trainees typed, are stored.</li>
                <li>Only questions answered by the model shown above are counted, because Groq's limits are per model. Questions sent earlier to other models are left out.</li>
                <li>Cost is tokens times the prices set in the server settings. Groq's billing page has the actual charge.</li>
                <li>The count also includes any questions asked with this same key outside the platform, which this page can't see. Use a key dedicated to this platform.</li>
                <li>Change the tier, daily limit and prices in the server settings (<code>GROQ_TIER</code>, <code>GROQ_DAILY_LIMIT</code>, <code>GROQ_PRICE_INPUT</code>, <code>GROQ_PRICE_OUTPUT</code>), then redeploy.</li>
                <li>Trainees can ask at any time, with no limit per minute. Their daily limits are server settings too: the most a day with spare questions (<code>CHATBOT_MAX_PER_DAY</code>) and the share of the plan kept in reserve (<code>CHATBOT_RESERVE_PERCENT</code>).</li>
            </ul>
            <ul v-else class="list-disc space-y-1 pl-5">
                <li>This tab is a placeholder for the lesson chatbot's usage and settings.</li>
                <li>It doesn't read from, or send anything to, a chatbot, a database or an API.</li>
                <li>Figures will show here once the page is given data.</li>
            </ul>
        </section>
    </AdminLayout>
</template>
