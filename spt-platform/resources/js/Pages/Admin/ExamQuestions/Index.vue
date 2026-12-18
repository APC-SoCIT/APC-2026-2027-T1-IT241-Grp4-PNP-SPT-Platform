<!-- resources/js/Pages/Admin/ExamQuestions/Index.vue -->
<script setup>
import AdminOrSupervisorLayout from '@/Layouts/AdminOrSupervisorLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import SelectMenu from '@/Components/SelectMenu.vue';
import { askConfirm, showNotice } from '@/confirm';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import { ArrowRight, Minus, Pencil, Plus, Trash2, TriangleAlert, X } from 'lucide-vue-next';
import { formatHours } from '@/duration';

const props = defineProps({ course: Object, questions: Array, settings: Object, liveQuestionCount: Number, spareQuestions: { type: Number, default: 5 } });

const settingsForm = useForm({
    time_limit_minutes: props.settings.time_limit_minutes,
    pass_threshold_percent: props.settings.pass_threshold_percent,
    question_count: props.settings.question_count ?? null, // null: whole bank
});

// Questions each attempt draws from the bank (empty: the whole bank).
const perExam = computed(() => settingsForm.question_count || props.liveQuestionCount);
const minimumBank = (count) => count + props.spareQuestions;
const bankTooSmall = (count) => !!count && props.liveQuestionCount < minimumBank(count);
// The saved setting no longer fits, e.g. questions were deleted after saving.
const savedTooBig = computed(() => bankTooSmall(props.settings.question_count));
const largestAllowed = computed(() => Math.max(0, props.liveQuestionCount - props.spareQuestions));

const requiredCorrect = computed(() =>
    Math.ceil((settingsForm.pass_threshold_percent / 100) * perExam.value)
);

const saveSettings = () => {
    if (settingsForm.question_count === '' || settingsForm.question_count === 0) settingsForm.question_count = null;
    const count = settingsForm.question_count;
    if (bankTooSmall(count)) {
        showNotice({
            title: 'Not enough questions in the bank',
            message: `The bank has ${props.liveQuestionCount} questions. To draw ${count} per exam it needs at least ${minimumBank(count)} `
                + `(${props.spareQuestions} more than the exam), so attempts get different questions. `
                + (largestAllowed.value > 0
                    ? `Add ${minimumBank(count) - props.liveQuestionCount} more questions, or set ${largestAllowed.value} or fewer per exam.`
                    : `Add more questions first.`),
        });
        return;
    }
    settingsForm.put(`/admin/courses/${props.course.id}/exam-settings`, { preserveScroll: true });
};

// Time limit: three quick presets, or "Others" for a custom number of hours
// that steps by half an hour. Stored and sent to the server in minutes.
const timePresets = [60, 90, 120];
const MIN_HOURS = 0.5;
const MAX_HOURS = 8;
const STEP_HOURS = 0.5;

const customTime = ref(!timePresets.includes(props.settings.time_limit_minutes));
const customHours = computed({
    get: () => settingsForm.time_limit_minutes / 60,
    set: (value) => {
        const n = Number(value);
        if (!Number.isFinite(n)) return;
        // Snap to the nearest half hour and keep it within the allowed range.
        const snapped = Math.round(n / STEP_HOURS) * STEP_HOURS;
        const clamped = Math.min(MAX_HOURS, Math.max(MIN_HOURS, snapped));
        settingsForm.time_limit_minutes = Math.round(clamped * 60);
    },
});
const pickPreset = (minutes) => {
    customTime.value = false;
    settingsForm.time_limit_minutes = minutes;
};
const pickCustom = () => { customTime.value = true; };
const stepHours = (direction) => { customHours.value = customHours.value + direction * STEP_HOURS; };

const showForm = ref(false);
const selectedType = ref('multiple_choice');

const form = useForm({ type: 'multiple_choice', question: '', answer_data: {} });

const resetForType = (type) => {
    selectedType.value = type;
    form.type = type;
    form.answer_data = {
        multiple_choice: { choices: ['', ''], correct_choice: '' },
        true_false: { correct_choice: 'True' },
        matching: { pairs: [{ left: '', right: '' }] },
        identification: { correct_answer: '' },
    }[type];
};
resetForType('multiple_choice');

const addChoice = () => form.answer_data.choices.push('');
const removeChoice = (i) => form.answer_data.choices.splice(i, 1);
const addPair = () => form.answer_data.pairs.push({ left: '', right: '' });
const removePair = (i) => form.answer_data.pairs.splice(i, 1);

const editingQuestionId = ref(null);

const openEditQuestion = (q) => {
    editingQuestionId.value = q.id;
    resetForType(q.type);
    form.question = q.question;
    form.answer_data = JSON.parse(JSON.stringify(q.answer_data));
    showForm.value = true;
    window.scrollTo({ top: 0, behavior: 'smooth' });
};

const cancelQuestionForm = () => {
    showForm.value = false;
    editingQuestionId.value = null;
    resetForType('multiple_choice');
    form.question = '';
};

const submit = () => {
    if (editingQuestionId.value) {
        form.put(`/admin/exam-questions/${editingQuestionId.value}`, { onSuccess: cancelQuestionForm });
    } else {
        form.post(`/admin/courses/${props.course.id}/exam-questions`, { onSuccess: cancelQuestionForm });
    }
};

const remove = (question) => {
    askConfirm({
        title: 'Delete this exam question?',
        message: question.question,
        confirmLabel: 'Delete question',
        tone: 'danger',
    }).then((ok) => ok && router.delete(`/admin/exam-questions/${question.id}`));
};

const openCreateQuestion = () => {
    editingQuestionId.value = null;
    resetForType('multiple_choice');
    form.question = '';
    form.clearErrors();
    showForm.value = true;
};

const typeLabel = (t) => ({ multiple_choice: 'Multiple Choice', true_false: 'True / False', matching: 'Matching Type', identification: 'Identification' }[t]);
</script>

<template>
    <Head :title="`Final exam: ${course.title}`" />
    <AdminOrSupervisorLayout>
        <PageHeader back-href="/admin/courses" back-label="Back to courses"
            :title="`Final exam: ${course.title}`"
            description="Set the time limit and pass mark, and manage the question bank.">
            <template #actions>
                <Link :href="`/admin/courses/${course.id}/exam-questions/preview`" class="btn btn-secondary">Preview exam</Link>
                <button type="button" @click="openCreateQuestion" class="btn btn-primary">Add question</button>
            </template>
        </PageHeader>

        <!-- Settings panel -->
        <section class="card">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-4 py-3 sm:px-6">
                <h2 class="section-title">Exam settings</h2>
                <div class="flex flex-wrap gap-2">
                    <span class="badge badge-blue">{{ liveQuestionCount }} in bank</span>
                    <span class="badge badge-slate">{{ settings.question_count ? `${settings.question_count} per exam` : 'Whole bank per exam' }}</span>
                    <span class="badge badge-green">{{ settingsForm.pass_threshold_percent }}% pass mark</span>
                </div>
            </div>

            <div v-if="savedTooBig" role="alert" class="mx-4 mt-4 flex items-start gap-2.5 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900 sm:mx-6">
                <TriangleAlert :size="18" class="mt-0.5 shrink-0" aria-hidden="true" />
                <p>
                    Bank has {{ liveQuestionCount }} questions, exam is set to {{ settings.question_count }}.
                    It needs at least {{ minimumBank(settings.question_count) }}. Until you add questions or lower the number,
                    trainees get {{ Math.min(settings.question_count, liveQuestionCount) }} questions and attempts may repeat the same ones.
                </p>
            </div>

            <div class="grid grid-cols-1 gap-6 px-4 py-4 sm:px-6 lg:grid-cols-3">
                <div>
                    <p class="text-sm font-medium text-slate-700">Time limit</p>
                    <p class="mt-1 text-xl font-semibold tabular-nums text-navy-900">{{ formatHours(settingsForm.time_limit_minutes) }}</p>
                    <div class="mt-2 inline-flex flex-wrap rounded-lg border border-slate-300 bg-white p-0.5">
                        <button v-for="preset in timePresets" :key="preset" type="button" @click="pickPreset(preset)"
                            :aria-pressed="!customTime && settingsForm.time_limit_minutes === preset"
                            :class="!customTime && settingsForm.time_limit_minutes === preset ? 'bg-blue-800 text-white' : 'text-slate-600 hover:bg-slate-50'"
                            class="rounded px-2.5 py-1 text-xs font-medium">{{ formatHours(preset) }}</button>
                        <button type="button" @click="pickCustom" :aria-pressed="customTime"
                            :class="customTime ? 'bg-blue-800 text-white' : 'text-slate-600 hover:bg-slate-50'"
                            class="rounded px-2.5 py-1 text-xs font-medium">Others</button>
                    </div>
                    <div v-if="customTime" class="mt-3">
                        <label for="custom-hours" class="text-sm font-medium text-slate-700">Custom time limit (hours)</label>
                        <div class="mt-1 flex items-center gap-2">
                            <button type="button" class="btn btn-secondary btn-sm" @click="stepHours(-1)"
                                :disabled="customHours <= MIN_HOURS" aria-label="Decrease by half an hour">
                                <Minus :size="16" aria-hidden="true" />
                            </button>
                            <input id="custom-hours" type="number" inputmode="decimal" :min="MIN_HOURS" :max="MAX_HOURS" :step="STEP_HOURS"
                                :value="customHours" @change="customHours = $event.target.value; $event.target.value = customHours"
                                class="block w-24 px-3 py-2 text-center text-sm tabular-nums shadow-sm" />
                            <button type="button" class="btn btn-secondary btn-sm" @click="stepHours(1)"
                                :disabled="customHours >= MAX_HOURS" aria-label="Increase by half an hour">
                                <Plus :size="16" aria-hidden="true" />
                            </button>
                            <span class="text-sm text-slate-600">hours</span>
                        </div>
                        <p class="mt-1 text-xs text-slate-500">Half-hour steps, from 30 min up to {{ MAX_HOURS }} hrs.</p>
                    </div>
                    <p v-if="settingsForm.errors.time_limit_minutes" class="mt-1 text-xs text-red-700">{{ settingsForm.errors.time_limit_minutes }}</p>
                </div>
                <div>
                    <label for="question-count" class="text-sm font-medium text-slate-700">Questions per exam</label>
                    <input id="question-count" v-model.number="settingsForm.question_count" type="number" min="1" :max="largestAllowed || undefined"
                        placeholder="Whole bank" class="mt-1 block w-32 px-3 py-2 text-sm tabular-nums shadow-sm" />
                    <p class="mt-1 text-xs text-slate-500">
                        Drawn at random and shuffled every attempt. The bank needs {{ spareQuestions }} more than this
                        <template v-if="largestAllowed > 0">(up to {{ largestAllowed }} now)</template>.
                        Leave empty to use the whole bank, shuffled.
                    </p>
                    <p v-if="settingsForm.errors.question_count" class="mt-1 text-xs text-red-700">{{ settingsForm.errors.question_count }}</p>
                </div>
                <div>
                    <label for="pass-threshold" class="text-sm font-medium text-slate-700">Pass mark (%)</label>
                    <input id="pass-threshold" v-model.number="settingsForm.pass_threshold_percent" type="number" min="1" max="100" class="mt-1 block w-28 px-3 py-2 text-sm shadow-sm" />
                    <p class="mt-1 text-xs text-slate-500">{{ requiredCorrect }} / {{ perExam }} correct required</p>
                </div>
            </div>

            <div class="flex justify-end border-t border-slate-200 px-4 py-3 sm:px-6">
                <button type="button" @click="saveSettings" :disabled="settingsForm.processing" class="btn btn-primary">
                    Save exam settings
                </button>
            </div>
        </section>

        <form v-if="showForm" @submit.prevent="submit" class="card space-y-4 p-4 sm:p-6">
            <h2 class="section-title">{{ editingQuestionId ? 'Edit question' : 'New question' }}</h2>

            <fieldset>
                <legend class="text-sm font-medium text-slate-700">Question type</legend>
                <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
                    <button v-for="t in ['multiple_choice', 'true_false', 'matching', 'identification']" :key="t" type="button"
                        @click="resetForType(t)" :aria-pressed="selectedType === t"
                        :class="selectedType === t ? 'border-blue-600 bg-blue-50 text-blue-900 ring-1 ring-blue-600' : 'border-slate-300 bg-white text-slate-600 hover:bg-slate-50'"
                        class="rounded-lg border py-2 text-xs font-medium">{{ typeLabel(t) }}</button>
                </div>
            </fieldset>

            <div>
                <label for="exam-question" class="block text-sm font-medium text-slate-700">Question</label>
                <textarea id="exam-question" v-model="form.question" rows="2" class="mt-1 block w-full px-3 py-2 text-sm shadow-sm" required></textarea>
            </div>

            <!-- Multiple Choice -->
            <div v-if="selectedType === 'multiple_choice'" class="space-y-2">
                <p class="text-sm font-medium text-slate-700">Choices</p>
                <div v-for="(c, i) in form.answer_data.choices" :key="i" class="flex gap-2">
                    <input v-model="form.answer_data.choices[i]" type="text" :placeholder="`Choice ${i + 1}`" :aria-label="`Choice ${i + 1}`" class="block min-w-0 flex-1 px-2.5 py-1.5 text-sm" required />
                    <button type="button" @click="removeChoice(i)" aria-label="Remove choice" title="Remove choice" class="btn-icon hover:bg-red-50 hover:text-red-700"><X :size="16" :stroke-width="1.75" /></button>
                </div>
                <button type="button" @click="addChoice" class="btn btn-ghost btn-sm"><Plus :size="14" :stroke-width="2" /> Add choice</button>

                <label for="mc-correct" class="mt-2 block text-sm font-medium text-slate-700">Correct answer</label>
                <SelectMenu id="mc-correct" v-model="form.answer_data.correct_choice" :options="form.answer_data.choices.filter(Boolean)"
                    label="Correct answer" placeholder="Select the correct choice" />
            </div>

            <!-- True / False -->
            <div v-if="selectedType === 'true_false'">
                <p class="text-sm font-medium text-slate-700">Correct answer</p>
                <div class="mt-1 inline-flex rounded-lg border border-slate-300 bg-white p-0.5">
                    <button v-for="v in ['True', 'False']" :key="v" type="button" @click="form.answer_data.correct_choice = v"
                        :aria-pressed="form.answer_data.correct_choice === v"
                        :class="form.answer_data.correct_choice === v ? 'bg-blue-800 text-white' : 'text-slate-600 hover:bg-slate-50'"
                        class="rounded px-5 py-1.5 text-sm font-medium">{{ v }}</button>
                </div>
            </div>

            <!-- Matching -->
            <div v-if="selectedType === 'matching'" class="space-y-2">
                <p class="text-sm font-medium text-slate-700">Pairs (column A matches column B)</p>
                <div v-for="(pair, i) in form.answer_data.pairs" :key="i" class="flex flex-col gap-2 rounded-lg border border-slate-200 p-2 sm:flex-row sm:items-center sm:border-0 sm:p-0">
                    <input v-model="pair.left" type="text" placeholder="Column A" aria-label="Column A" class="block min-w-0 flex-1 px-2.5 py-1.5 text-sm" required />
                    <ArrowRight :size="16" :stroke-width="1.75" class="hidden shrink-0 text-slate-400 sm:block" />
                    <div class="flex flex-1 gap-2">
                        <input v-model="pair.right" type="text" placeholder="Column B" aria-label="Column B" class="block min-w-0 flex-1 px-2.5 py-1.5 text-sm" required />
                        <button type="button" @click="removePair(i)" aria-label="Remove pair" title="Remove pair" class="btn-icon hover:bg-red-50 hover:text-red-700"><X :size="16" :stroke-width="1.75" /></button>
                    </div>
                </div>
                <button type="button" @click="addPair" class="btn btn-ghost btn-sm"><Plus :size="14" :stroke-width="2" /> Add pair</button>
            </div>

            <!-- Identification -->
            <div v-if="selectedType === 'identification'">
                <label for="id-answer" class="block text-sm font-medium text-slate-700">Correct answer</label>
                <input id="id-answer" v-model="form.answer_data.correct_answer" type="text" class="mt-1 block w-full px-3 py-2 text-sm shadow-sm" required />
                <p class="mt-1 text-xs text-slate-500">Matching is case-insensitive; extra spaces are trimmed.</p>
            </div>

            <div class="flex flex-col-reverse gap-2 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end">
                <button type="button" @click="cancelQuestionForm" class="btn btn-secondary">Cancel</button>
                <button type="submit" :disabled="form.processing" class="btn btn-primary">
                    {{ editingQuestionId ? 'Save changes' : 'Save question' }}
                </button>
            </div>
        </form>

        <section class="card">
            <h2 class="section-title border-b border-slate-200 px-4 py-3 sm:px-6">Question bank ({{ questions.length }})</h2>
            <p v-if="questions.length === 0" class="px-4 py-6 text-sm text-slate-500 sm:px-6">No questions yet.</p>
            <ol v-else class="divide-y divide-slate-200">
                <li v-for="(q, i) in questions" :key="q.id" class="flex items-start justify-between gap-3 px-4 py-3 sm:px-6">
                    <div class="min-w-0">
                        <span class="badge bg-slate-100 text-slate-600">{{ typeLabel(q.type) }}</span>
                        <p class="mt-1 text-sm text-slate-800">{{ i + 1 }}. {{ q.question }}</p>
                    </div>
                    <div class="flex shrink-0 gap-0.5">
                        <button @click="openEditQuestion(q)" class="btn-icon" aria-label="Edit question" title="Edit"><Pencil :size="15" :stroke-width="1.75" /></button>
                        <button @click="remove(q)" class="btn-icon hover:bg-red-50 hover:text-red-700" aria-label="Delete question" title="Delete"><Trash2 :size="15" :stroke-width="1.75" /></button>
                    </div>
                </li>
            </ol>
        </section>
    </AdminOrSupervisorLayout>
</template>
