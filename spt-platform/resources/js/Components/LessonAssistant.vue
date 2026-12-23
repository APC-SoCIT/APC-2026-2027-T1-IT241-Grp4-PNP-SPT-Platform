<script setup>
import axios from 'axios';
import { Bot, Send, X } from 'lucide-vue-next';
import { nextTick, ref } from 'vue';

const props = defineProps({ lessonId: Number });

const open = ref(false);
const question = ref('');
const messages = ref([]);
const asking = ref(false);
const log = ref(null);
const input = ref(null);

const scrollDown = async () => {
    await nextTick();
    if (log.value) log.value.scrollTop = log.value.scrollHeight;
};

const show = async () => {
    open.value = true;
    await nextTick();
    input.value?.focus();
    scrollDown();
};

const ask = async () => {
    const text = question.value.trim();
    if (!text || asking.value) return;

    messages.value.push({ role: 'user', text });
    question.value = '';
    asking.value = true;
    scrollDown();

    try {
        const { data } = await axios.post(`/lessons/${props.lessonId}/assistant`, { question: text });
        messages.value.push({ role: 'assistant', text: data.answer, sources: data.sources });
    } catch (error) {
        messages.value.push({
            role: 'assistant',
            text: error.response?.status === 429
                ? 'You are asking too quickly. Please wait a minute.'
                : (error.response?.data?.message ?? 'The lesson assistant is unavailable right now. Please try again.'),
        });
    } finally {
        asking.value = false;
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
                <div class="flex items-end gap-2">
                    <textarea
                        ref="input"
                        v-model="question"
                        rows="2"
                        maxlength="1000"
                        class="min-w-0 flex-1 resize-none rounded-lg border-slate-300 text-[15px]"
                        placeholder="Ask about this lesson…"
                        aria-label="Your question"
                        @keydown.enter.exact="(event) => { if (!event.isComposing) { event.preventDefault(); ask(); } }"
                    ></textarea>
                    <button type="submit" class="btn btn-primary" :disabled="asking || !question.trim()" aria-label="Send">
                        <Send :size="18" aria-hidden="true" />
                    </button>
                </div>
                <p class="mt-1.5 text-xs text-slate-500">Don't share personal or case details. Questions are sent to Google's Gemini service. AI answers can be wrong.</p>
            </form>
        </section>
    </Teleport>
</template>
