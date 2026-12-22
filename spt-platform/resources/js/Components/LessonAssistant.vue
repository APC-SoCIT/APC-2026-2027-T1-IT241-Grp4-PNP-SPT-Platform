<script setup>
import axios from 'axios';
import { BookOpen, Bot, CircleAlert, Clock, Send, X } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({ lessonId: Number });

const open = ref(false);
const question = ref('');
const messages = ref([]);
const asking = ref(false);
const log = ref(null);
const input = ref(null);
const chathead = ref(null);

// Ways to start that work on any lesson.
const suggestions = ['Summarize this lesson', 'Explain this lesson in simple words', 'What are the key terms in this lesson?'];
// The ones not asked yet: offered at the start and again after each answer.
const unasked = computed(() => suggestions.filter((prompt) => !messages.value.some((m) => m.role === 'user' && m.text === prompt)));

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

const reduceMotion = typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
const scrollDown = async () => {
    await nextTick();
    log.value?.scrollTo({ top: log.value.scrollHeight, behavior: reduceMotion ? 'auto' : 'smooth' });
};

// The question box grows with the text, up to about six lines.
const grow = () => {
    const box = input.value;
    if (!box) return;
    box.style.height = 'auto';
    box.style.height = `${Math.min(box.scrollHeight, 160)}px`;
};
watch(question, () => nextTick(grow));

const show = async () => {
    open.value = true;
    loadAllowance();
    await nextTick();
    input.value?.focus();
    scrollDown();
};

const close = async () => {
    open.value = false;
    await nextTick();
    chathead.value?.focus();
};

// Answers put list items on lines starting with "- " (rule 6 of the assistant's
// rules): show those as a list, and every other line as a paragraph.
const blocksOf = (text) => {
    const blocks = [];
    for (const line of text.split('\n')) {
        const item = line.match(/^\s*[-•]\s+(.+)$/);
        if (item && blocks.at(-1)?.items) {
            blocks.at(-1).items.push(item[1]);
        } else if (item) {
            blocks.push({ items: [item[1]] });
        } else if (line.trim()) {
            blocks.push({ text: line });
        }
    }
    return blocks;
};

// preset: a suggested question; otherwise what is typed in the box.
const ask = async (preset) => {
    const fromBox = typeof preset !== 'string';
    const text = (fromBox ? question.value : preset).trim();
    if (!text || asking.value || blocked.value) return;

    messages.value.push({ role: 'user', text });
    if (fromBox) question.value = '';
    asking.value = true;
    scrollDown();

    try {
        const { data } = await axios.post(`/lessons/${props.lessonId}/assistant`, { question: text });
        messages.value.push({ role: 'assistant', blocks: blocksOf(data.answer), sources: data.sources });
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
        messages.value.push({ role: 'assistant', kind: 'notice', text: reply });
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
        <Transition
            enter-active-class="transition duration-150 ease-out"
            enter-from-class="scale-75 opacity-0"
            leave-active-class="transition duration-100 ease-in"
            leave-to-class="scale-75 opacity-0"
        >
            <button
                v-if="!open"
                ref="chathead"
                type="button"
                class="fixed bottom-6 right-6 z-40 flex h-14 w-14 items-center justify-center rounded-full bg-blue-600 text-white shadow-popover ring-4 ring-white transition-colors hover:bg-blue-700"
                aria-label="Open lesson assistant"
                title="Lesson assistant"
                @click="show"
            >
                <Bot :size="26" aria-hidden="true" />
            </button>
        </Transition>

        <!-- Right-side panel over the lesson -->
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="translate-x-full"
            leave-active-class="transition duration-150 ease-in"
            leave-to-class="translate-x-full"
        >
            <section
                v-if="open"
                class="fixed inset-y-0 right-0 z-50 flex w-full flex-col border-l border-slate-200 bg-slate-50 shadow-popover sm:w-[26rem]"
                aria-labelledby="lesson-assistant-title"
                @keydown.esc="close"
            >
                <header class="flex items-center gap-3 border-b border-slate-200 bg-white px-4 py-3">
                    <span class="icon-tile tint-blue" aria-hidden="true"><Bot :size="20" /></span>
                    <div class="min-w-0">
                        <h2 id="lesson-assistant-title" class="text-base font-semibold leading-tight">Lesson assistant</h2>
                        <p class="text-xs text-slate-500">Answers from your unlocked lessons</p>
                    </div>
                    <button type="button" class="btn-icon ml-auto" aria-label="Close lesson assistant" title="Close" @click="close">
                        <X :size="18" aria-hidden="true" />
                    </button>
                </header>

                <div ref="log" class="min-h-0 flex-1 overflow-y-auto px-4 py-5">
                    <!-- Before the first question: what it does, and a few ways to start. -->
                    <div v-if="!messages.length" class="flex flex-col gap-4">
                        <div>
                            <h3 class="text-base font-semibold">Ask about your lessons</h3>
                            <p class="mt-1 text-slate-600">
                                I answer from this lesson and any lesson you've unlocked, in the language you write in.
                            </p>
                        </div>
                        <ul v-if="!blocked" class="flex flex-col gap-2" aria-label="Suggested questions">
                            <li v-for="prompt in unasked" :key="prompt">
                                <button
                                    type="button"
                                    class="w-full rounded-lg border border-slate-200 bg-white px-3.5 py-2.5 text-left text-slate-700 shadow-card transition-colors hover:border-blue-300 hover:bg-blue-50 hover:text-blue-800"
                                    @click="ask(prompt)"
                                >
                                    {{ prompt }}
                                </button>
                            </li>
                        </ul>
                    </div>

                    <!-- Only the conversation is read out as it changes, not the suggestions under it. -->
                    <div v-else role="log" aria-live="polite" aria-label="Conversation">
                        <ol class="flex flex-col gap-4">
                            <li v-for="(message, index) in messages" :key="index" :class="message.role === 'user' ? 'flex justify-end' : ''">
                                <!-- The trainee's question -->
                                <p
                                    v-if="message.role === 'user'"
                                    class="max-w-[85%] whitespace-pre-line break-words rounded-2xl rounded-br-md bg-blue-600 px-3.5 py-2 text-white"
                                >
                                    {{ message.text }}
                                </p>

                                <!-- A limit or an error: what happened and when to try again -->
                                <div
                                    v-else-if="message.kind === 'notice'"
                                    class="flex items-start gap-2 rounded-xl bg-amber-50 px-3.5 py-2.5 text-amber-900 ring-1 ring-inset ring-amber-600/20"
                                >
                                    <Clock :size="16" class="mt-[3px] shrink-0" aria-hidden="true" />
                                    <p class="break-words">{{ message.text }}</p>
                                </div>

                                <!-- An answer, with the lessons it came from -->
                                <div v-else class="rounded-xl rounded-tl-md border border-slate-200 bg-white px-3.5 py-3 shadow-card">
                                    <div class="space-y-2 break-words text-slate-800">
                                        <template v-for="(block, b) in message.blocks" :key="b">
                                            <ul v-if="block.items" class="list-disc space-y-1 pl-5 marker:text-slate-400">
                                                <li v-for="(item, i) in block.items" :key="i">{{ item }}</li>
                                            </ul>
                                            <p v-else>{{ block.text }}</p>
                                        </template>
                                    </div>
                                    <div v-if="message.sources?.length" class="mt-3 flex flex-wrap gap-1.5 border-t border-slate-100 pt-2.5">
                                        <span class="sr-only">From the lessons:</span>
                                        <span v-for="source in message.sources" :key="source" class="badge badge-slate max-w-full font-medium" :title="source">
                                            <BookOpen :size="13" class="shrink-0" aria-hidden="true" />
                                            <span class="truncate">{{ source }}</span>
                                        </span>
                                    </div>
                                </div>
                            </li>

                            <li v-if="asking">
                                <div class="inline-flex rounded-xl rounded-tl-md border border-slate-200 bg-white px-4 py-3.5 shadow-card">
                                    <span class="sr-only">Reading your lessons…</span>
                                    <span class="flex gap-1.5" aria-hidden="true">
                                        <span
                                            v-for="dot in 3"
                                            :key="dot"
                                            class="h-1.5 w-1.5 animate-bounce rounded-full bg-slate-400"
                                            :style="{ animationDelay: `${(dot - 1) * 150}ms` }"
                                        ></span>
                                    </span>
                                </div>
                            </li>
                        </ol>
                    </div>

                    <!-- After an answer: the suggested questions not asked yet. -->
                    <ul
                        v-if="messages.length && !asking && !blocked && unasked.length"
                        class="mt-4 flex flex-wrap gap-2"
                        aria-label="Suggested questions"
                    >
                        <li v-for="prompt in unasked" :key="prompt">
                            <button
                                type="button"
                                class="rounded-full border border-slate-200 bg-white px-3 py-1.5 text-left text-[14px] leading-5 text-slate-700 shadow-card transition-colors hover:border-blue-300 hover:bg-blue-50 hover:text-blue-800"
                                @click="ask(prompt)"
                            >
                                {{ prompt }}
                            </button>
                        </li>
                    </ul>
                </div>

                <form class="border-t border-slate-200 bg-white px-4 py-3" @submit.prevent="ask()">
                    <!-- Shown only when it matters: few questions left, share used, or a wait. -->
                    <div
                        v-if="allowance && notice"
                        class="mb-3 flex items-start gap-2 rounded-lg px-3 py-2 text-xs ring-1 ring-inset"
                        :class="blocked ? 'bg-red-50 text-red-800 ring-red-600/20' : 'bg-amber-50 text-amber-800 ring-amber-600/25'"
                        role="status"
                    >
                        <component :is="blocked ? Clock : CircleAlert" :size="15" class="mt-0.5 shrink-0" aria-hidden="true" />
                        <div>
                            <p v-if="allowance.waitSeconds" class="font-semibold">
                                The assistant has used up its questions for now. Try again in about {{ about(allowance.waitSeconds) }}.
                            </p>
                            <p v-else-if="reachedMax" class="font-semibold">
                                You have asked today's {{ plural(allowance.maxPerDay, 'question') }}. You can ask again tomorrow.
                            </p>
                            <template v-else-if="waitingForSpare">
                                <p class="font-semibold">You have used your share of {{ plural(allowance.perDay, 'question') }} today.</p>
                                <p class="mt-0.5">
                                    The rest are kept for trainees who haven't asked yet. More free up in about {{ about(allowance.spareInSeconds) }}.
                                </p>
                            </template>
                            <template v-else>
                                <p class="font-semibold">Only {{ plural(remaining, 'question') }} left today.</p>
                                <p v-if="allowance.planPerDay < allowance.trainees" class="mt-0.5">
                                    The assistant can answer {{ plural(allowance.planPerDay, 'question') }} a day for all
                                    {{ plural(allowance.trainees, 'trainee') }}, so questions are answered first come, first served.
                                </p>
                                <p v-else class="mt-0.5">The daily limit is shared equally by {{ plural(allowance.trainees, 'trainee') }}.</p>
                            </template>
                        </div>
                    </div>

                    <div
                        class="flex items-end gap-2 rounded-xl border border-slate-300 py-1.5 pl-3.5 pr-1.5 transition-colors focus-within:border-blue-600 focus-within:ring-1 focus-within:ring-blue-600"
                        :class="blocked ? 'bg-slate-50' : 'bg-white'"
                    >
                        <textarea
                            ref="input"
                            v-model="question"
                            rows="1"
                            maxlength="1000"
                            :disabled="blocked"
                            class="block max-h-40 min-h-9 flex-1 resize-none border-0 bg-transparent px-0 py-1.5 text-[15px] focus:ring-0 disabled:cursor-not-allowed"
                            placeholder="Ask about this lesson…"
                            aria-label="Your question"
                            @keydown.enter.exact="(event) => { if (!event.isComposing) { event.preventDefault(); ask(); } }"
                        ></textarea>
                        <button
                            type="submit"
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-blue-600 text-white transition-colors hover:bg-blue-700 disabled:cursor-not-allowed disabled:bg-slate-200 disabled:text-slate-400"
                            :disabled="asking || blocked || !question.trim()"
                            aria-label="Send question"
                            title="Send"
                        >
                            <Send :size="17" aria-hidden="true" />
                        </button>
                    </div>
                    <div class="mt-2 flex justify-between gap-3 text-xs text-slate-500">
                        <p>Don't share personal or case details. AI answers can be wrong.</p>
                        <p v-if="question.length > 800" class="shrink-0 tabular-nums" :class="{ 'font-semibold text-red-700': question.length >= 1000 }">
                            {{ question.length }}/1000
                        </p>
                    </div>
                </form>
            </section>
        </Transition>
    </Teleport>
</template>
