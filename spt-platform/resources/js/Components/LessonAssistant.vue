<script setup>
import axios from 'axios';
import { Bot, Send, X } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, ref } from 'vue';

const props = defineProps({ lessonId: Number });

const open = ref(false);
const question = ref('');
const messages = ref([]);
const asking = ref(false);
const log = ref(null);
const input = ref(null);

// This trainee's share of the Groq plan today (App\Services\GroqQuota): an equal
// share, then spare questions up to a daily maximum while Groq has enough free.
const allowance = ref(null);
const plural = (count, word) => `${count} ${word}${count === 1 ? '' : 's'}`;
// Rounded up like the server's messages: "7 seconds", "15 minutes", "3 hours".
const about = (seconds) =>
    seconds < 60 ? plural(seconds, 'second') : seconds < 5400 ? plural(Math.ceil(seconds / 60), 'minute') : plural(Math.ceil(seconds / 3600), 'hour');

// Questions this trainee can still ask today, spare ones included (null: no daily limit yet).
const remaining = computed(() => (allowance.value?.maxPerDay == null ? null : Math.max(0, allowance.value.maxPerDay - allowance.value.used)));
const reachedMax = computed(() => remaining.value === 0);
const waitingForSpare = computed(() => allowance.value?.left === 0 && !reachedMax.value && allowance.value.spareInSeconds > 0);
const blocked = computed(() => allowance.value?.waitSeconds > 0 || reachedMax.value || waitingForSpare.value);
const runningLow = computed(() => remaining.value > 0 && remaining.value <= 3);
// Trainees aren't shown a count: only a warning when 3 or fewer are left, or when they must wait.
const notice = computed(() => blocked.value || runningLow.value);

let recheck = null;
const loadAllowance = async () => {
    clearTimeout(recheck);
    try {
        allowance.value = (await axios.get('/assistant/allowance')).data;
    } catch {
        allowance.value = null; // the chat still works without it
    }
    // While waiting for the plan or for spare questions, look again once the wait is over.
    const wait = allowance.value?.waitSeconds || (waitingForSpare.value ? allowance.value.spareInSeconds : 0);
    if (wait > 0) recheck = setTimeout(loadAllowance, (wait + 1) * 1000);
};
onBeforeUnmount(() => clearTimeout(recheck));

const scrollDown = async () => {
    await nextTick();
    if (log.value) log.value.scrollTop = log.value.scrollHeight;
};

const show = async () => {
    open.value = true;
    loadAllowance();
    await nextTick();
    input.value?.focus();
    scrollDown();
};

const ask = async () => {
    const text = question.value.trim();
    if (!text || asking.value || blocked.value) return;

    messages.value.push({ role: 'user', text });
    question.value = '';
    asking.value = true;
    scrollDown();

    try {
        const { data } = await axios.post(`/lessons/${props.lessonId}/assistant`, { question: text });
        messages.value.push({ role: 'assistant', text: data.answer, sources: data.sources });
    } catch (error) {
        let reply = 'The lesson assistant is unavailable right now. Please try again.';
        if (error.response?.status === 429) {
            // The server says which limit: the share or day used, or Groq used up or busy.
            reply = error.response.data?.message ?? 'You cannot ask more questions right now. Please try again later.';
        } else {
            // If Groq had too many questions this minute, say how long to wait.
            await loadAllowance();
            if (allowance.value?.busySeconds > 0) {
                reply = `The lesson assistant is busy right now. Please try again in about ${about(allowance.value.busySeconds)}.`;
            }
        }
        messages.value.push({ role: 'assistant', text: reply });
    } finally {
        asking.value = false;
        loadAllowance();
        scrollDown();
    }
};
</script>

<template>
    <!-- On <body>, so the page layout's spacing can't push the fixed chathead or panel around. -->
    <Teleport to="body">
        <!-- Chathead -->
        <button
            v-if="!open"
            type="button"
            class="fixed bottom-6 right-6 z-40 flex h-14 w-14 items-center justify-center rounded-full bg-blue-600 text-white shadow-lg hover:bg-blue-700"
            aria-label="Open lesson assistant"
            title="Lesson assistant"
            @click="show"
        >
            <Bot :size="26" aria-hidden="true" />
        </button>

        <!-- Right-side panel over the lesson -->
        <section
            v-else
            class="fixed inset-y-0 right-0 z-50 flex w-full flex-col border-l border-slate-200 bg-white shadow-2xl sm:w-[26rem]"
            aria-label="Lesson assistant"
            @keydown.esc="open = false"
        >
            <header class="flex items-center gap-3 bg-blue-600 px-4 py-3 text-white">
                <Bot :size="22" aria-hidden="true" />
                <div>
                    <h2 class="font-semibold text-white">Lesson Assistant</h2>
                    <p class="text-xs text-blue-100">Answers from your unlocked lessons only</p>
                </div>
                <button type="button" class="ml-auto rounded-lg p-1.5 hover:bg-white/15" aria-label="Close lesson assistant" @click="open = false">
                    <X :size="18" aria-hidden="true" />
                </button>
            </header>

            <div ref="log" class="min-h-0 flex-1 space-y-3 overflow-y-auto p-4 text-[15px]" aria-live="polite">
                <p class="text-slate-600">Ask me about this lesson or any lesson you have already unlocked.</p>
                <div
                    v-for="(message, index) in messages"
                    :key="index"
                    :class="message.role === 'user' ? 'ml-8 rounded-2xl rounded-tr-sm bg-blue-50 px-3 py-2 text-slate-900' : 'mr-4 text-slate-800'"
                >
                    <p class="whitespace-pre-line break-words">{{ message.text }}</p>
                    <p v-if="message.sources?.length" class="mt-1 text-xs text-slate-500">Source: {{ message.sources.join(', ') }}</p>
                </div>
                <p v-if="asking" class="text-sm text-slate-500">Reading your lessons…</p>
            </div>

            <form class="border-t border-slate-200 p-3" @submit.prevent="ask">
                <!-- Shown only when it matters: few questions left, share used, or a wait. -->
                <div
                    v-if="allowance && notice"
                    class="mb-2 rounded-lg px-3 py-2 text-xs"
                    :class="blocked ? 'bg-red-50 text-red-700' : 'bg-amber-50 text-amber-800'"
                    role="status"
                >
                    <p v-if="allowance.waitSeconds" class="font-medium">
                        The assistant has used up its questions for now. Try again in about {{ about(allowance.waitSeconds) }}.
                    </p>
                    <p v-else-if="reachedMax" class="font-medium">
                        You have asked today's {{ plural(allowance.maxPerDay, 'question') }}. You can ask again tomorrow.
                    </p>
                    <template v-else-if="waitingForSpare">
                        <p class="font-medium">You have used your share of {{ plural(allowance.perDay, 'question') }} today.</p>
                        <p class="mt-0.5">
                            The rest are kept for trainees who haven't asked yet. More free up in about {{ about(allowance.spareInSeconds) }}.
                        </p>
                    </template>
                    <template v-else>
                        <p class="font-medium">Only {{ plural(remaining, 'question') }} left today.</p>
                        <p v-if="allowance.planPerDay < allowance.trainees" class="mt-0.5">
                            The assistant can answer {{ plural(allowance.planPerDay, 'question') }} a day for all
                            {{ plural(allowance.trainees, 'trainee') }}, so questions are answered first come, first served.
                        </p>
                        <p v-else class="mt-0.5">The daily limit is shared equally by {{ plural(allowance.trainees, 'trainee') }}.</p>
                    </template>
                </div>
                <div class="flex items-end gap-2">
                    <textarea
                        ref="input"
                        v-model="question"
                        rows="2"
                        maxlength="1000"
                        :disabled="blocked"
                        class="min-w-0 flex-1 resize-none rounded-lg border-slate-300 text-[15px]"
                        placeholder="Ask about this lesson…"
                        aria-label="Your question"
                        @keydown.enter.exact="(event) => { if (!event.isComposing) { event.preventDefault(); ask(); } }"
                    ></textarea>
                    <button type="submit" class="btn btn-primary" :disabled="asking || blocked || !question.trim()" aria-label="Send">
                        <Send :size="18" aria-hidden="true" />
                    </button>
                </div>
                <p class="mt-1.5 text-xs text-slate-500">Don't share personal or case details. AI answers can be wrong.</p>
            </form>
        </section>
    </Teleport>
</template>
