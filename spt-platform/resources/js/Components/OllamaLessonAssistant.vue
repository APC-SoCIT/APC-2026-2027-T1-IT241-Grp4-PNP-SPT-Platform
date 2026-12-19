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
let warmRequest;

const scrollDown = async () => {
    await nextTick();
    if (log.value) log.value.scrollTop = log.value.scrollHeight;
};

const isFilipino = (text) => /\b(?:ano|ang|mga|hindi|paano|bakit|magbigay|ipaliwanag|aralin|sige|oo|opo)\b/iu.test(text);

const warm = async () => {
    if (!warmRequest) {
        warmRequest = axios.post(`/lessons/${props.lessonId}/ollama-assistant/warm`)
            .catch((error) => {
                console.warn('Ollama assistant warm-up failed', error.response?.status ?? error.code ?? 'NETWORK_ERROR');
            })
            .finally(() => {
                warmRequest = undefined;
            });
    }

    return warmRequest;
};

const show = async () => {
    open.value = true;
    warm();
    await nextTick();
    input.value?.focus();
    scrollDown();
};

const ask = async (suggestion = null) => {
    const text = suggestion ? '' : question.value.trim();
    if ((!text && !suggestion) || asking.value) return;

    messages.value.forEach((message) => {
        message.suggestions = [];
    });
    messages.value.push({
        role: 'user',
        text: suggestion?.label ?? text,
    });
    question.value = '';
    asking.value = true;
    scrollDown();

    try {
        if (warmRequest) await warmRequest;
        const { data } = await axios.post(
            `/lessons/${props.lessonId}/ollama-assistant`,
            suggestion ? { suggestion_id: suggestion.id } : { question: text },
            { timeout: 35000 }
        );
        messages.value.push({
            role: 'assistant',
            text: data.answer,
            suggestions: Array.isArray(data.suggestions) ? data.suggestions : [],
        });
    } catch (error) {
        const filipino = isFilipino(suggestion?.label ?? text);
        messages.value.push({
            role: 'assistant',
            text: error.response?.status === 429
                ? (filipino ? 'Pakihintay muna bago magtanong muli tungkol sa lesson.' : 'Please wait a moment before asking another lesson question.')
                : (filipino ? 'Pansamantalang hindi available ang lesson assistant. Pakisubukan ulit.' : 'The lesson assistant is temporarily unavailable. Please try again.'),
        });
    } finally {
        asking.value = false;
        scrollDown();
    }
};
</script>

<template>
    <Teleport to="body">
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
                    <div v-if="message.role === 'assistant' && message.suggestions?.length" class="mt-2 flex flex-wrap gap-1.5">
                        <button
                            v-for="suggestion in message.suggestions"
                            :key="suggestion.id"
                            type="button"
                            class="rounded-full border border-blue-200 bg-white px-2.5 py-1 text-[11px] text-blue-700 hover:bg-blue-50"
                            @click="ask(suggestion)"
                        >
                            {{ suggestion.label }}
                        </button>
                    </div>
                </div>
                <p v-if="asking" class="text-sm text-slate-500">Reading your lessons…</p>
            </div>

            <form class="border-t border-slate-200 p-3" @submit.prevent="ask()">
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
                <p class="mt-1.5 text-xs text-slate-500">Don't share personal or case details. AI answers can be wrong.</p>
            </form>
        </section>
    </Teleport>
</template>
