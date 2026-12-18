<!-- resources/js/Pages/Supervisor/AnalyticsMasterList.vue
     Analytics > Trainee master list: every trainee's lesson quiz and final exam
     results in one list (App\Services\TraineeMasterList). Filters run on the
     server and are kept in the address, so a filtered view can be bookmarked;
     the Excel and PDF exports use the same filters. -->
<script setup>
import AnalyticsTabs from '@/Components/AnalyticsTabs.vue';
import EmptyState from '@/Components/EmptyState.vue';
import PageHeader from '@/Components/PageHeader.vue';
import SearchField from '@/Components/SearchField.vue';
import SelectMenu from '@/Components/SelectMenu.vue';
import StatCard from '@/Components/StatCard.vue';
import SupervisorLayout from '@/Layouts/SupervisorLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import { ChevronLeft, ChevronRight, CircleCheck, CircleX, Clock, FileSpreadsheet, FileText, ListChecks, SearchX, Users } from 'lucide-vue-next';

const props = defineProps({
    rows: Array, summary: Object, page: Number, lastPage: Number, perPage: Number,
    filters: Object, courses: Array, modules: Array, lessons: Array, regionOptions: Array, pdfMaxRows: Number,
});

const str = (v) => (v === undefined || v === null ? '' : String(v));
const f = reactive({
    course_id: str(props.filters.course_id),
    module_id: str(props.filters.module_id),
    lesson_id: str(props.filters.lesson_id),
    type: str(props.filters.type),
    result: str(props.filters.result),
    region: str(props.filters.region),
    q: str(props.filters.q),
    all_attempts: !!props.filters.all_attempts,
});

// ---------- options (course > module > lesson narrow each other) ----------
const courseOptions = computed(() => [{ value: '', label: 'All courses' }, ...props.courses.map((c) => ({ value: String(c.id), label: c.title }))]);
const moduleOptions = computed(() => [
    { value: '', label: f.course_id ? 'All modules' : 'Choose a course first' },
    ...props.modules.filter((m) => String(m.course_id) === f.course_id).map((m) => ({ value: String(m.id), label: m.title })),
]);
const lessonOptions = computed(() => [
    { value: '', label: f.course_id ? 'All lessons' : 'Choose a course first' },
    ...props.lessons
        .filter((l) => String(l.course_id) === f.course_id && (!f.module_id || String(l.module_id) === f.module_id))
        .map((l) => ({ value: String(l.id), label: l.title })),
]);
const TYPE_OPTIONS = [
    { value: '', label: 'Quizzes and final exams' },
    { value: 'quiz', label: 'Lesson quizzes' },
    { value: 'exam', label: 'Final exams' },
];
const RESULT_OPTIONS = [
    { value: '', label: 'Any result' },
    { value: 'passed', label: 'Passed' },
    { value: 'failed', label: 'Failed' },
    { value: 'not_taken', label: 'Not taken' },
];
const regionSelect = computed(() => [{ value: '', label: 'All regions' }, ...props.regionOptions]);

// A module or lesson is about lesson quizzes, so final exams drop out.
const lessonLevel = computed(() => !!(f.module_id || f.lesson_id));

watch(() => f.course_id, () => { f.module_id = ''; f.lesson_id = ''; });
watch(() => f.module_id, () => {
    if (f.lesson_id && !lessonOptions.value.some((o) => o.value === f.lesson_id)) f.lesson_id = '';
});

// ---------- apply filters on the server ----------
const query = (page = 1) => {
    const q = {};
    for (const [k, v] of Object.entries(f)) {
        if (k === 'all_attempts') { if (v) q.all_attempts = 1; } else if (v) q[k] = k === 'q' ? v.trim() : v;
    }
    if (page > 1) q.page = page;
    return q;
};
const loading = ref(false);
const load = (page = 1) => {
    router.get('/supervisor/analytics/master-list', query(page), {
        preserveState: true, preserveScroll: true, replace: true,
        onStart: () => { loading.value = true; }, onFinish: () => { loading.value = false; },
    });
};

let searchTimer;
watch(() => f.q, () => { clearTimeout(searchTimer); searchTimer = setTimeout(() => load(), 350); });
watch(() => [f.course_id, f.module_id, f.lesson_id, f.type, f.result, f.region, f.all_attempts], () => load());

const filtersActive = computed(() => !!(f.course_id || f.type || f.result || f.region || f.q || f.all_attempts));
const clearFilters = () => {
    Object.assign(f, { course_id: '', module_id: '', lesson_id: '', type: '', result: '', region: '', q: '', all_attempts: false });
};

const exportQuery = computed(() => {
    const p = new URLSearchParams(query());
    const s = p.toString();
    return s ? `?${s}` : '';
});

const from = computed(() => (props.summary.total === 0 ? 0 : (props.page - 1) * props.perPage + 1));
const to = computed(() => Math.min(props.page * props.perPage, props.summary.total));

const resultClass = (r) => ({ Passed: 'badge-green', Failed: 'badge-red' }[r] ?? 'badge-amber');
const badgeClass = (b) => ({ 'Course reset': 'badge-red', Archived: 'badge-purple' }[b] ?? 'badge-slate');
</script>

<template>
    <Head title="Trainee master list" />
    <SupervisorLayout>
        <PageHeader title="Analytics"
            description="Every trainee's lesson quiz and final exam results in one list. Filter it, then export what you see to Excel or PDF." />

        <AnalyticsTabs active="master-list" />

        <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
            <StatCard label="Trainees" :value="summary.trainees" :icon="Users" tone="blue" :hint="`${summary.total} ${summary.total === 1 ? 'result' : 'results'} in this view`" />
            <StatCard label="Passed" :value="summary.passed" :icon="CircleCheck" tone="green" />
            <StatCard label="Failed" :value="summary.failed" :icon="CircleX" tone="red" />
            <StatCard label="Not taken" :value="summary.notTaken" :icon="Clock" tone="amber" hint="Enrolled, not attempted yet" />
        </div>

        <section class="card" aria-label="Trainee results" :aria-busy="loading">
            <div class="grid grid-cols-1 gap-3 border-b border-slate-200 px-4 py-4 sm:grid-cols-2 sm:px-6 xl:grid-cols-4">
                <SearchField v-model="f.q" label="Search trainees" placeholder="Name, station or email" class="sm:col-span-2 sm:!w-full xl:col-span-1" />
                <SelectMenu v-model="f.course_id" :options="courseOptions" label="Filter by course" />
                <SelectMenu v-model="f.module_id" :options="moduleOptions" :disabled="!f.course_id" label="Filter by module" />
                <SelectMenu v-model="f.lesson_id" :options="lessonOptions" :disabled="!f.course_id" label="Filter by lesson" />
                <SelectMenu v-model="f.type" :options="TYPE_OPTIONS" :disabled="lessonLevel" label="Filter by quiz or final exam" />
                <SelectMenu v-model="f.result" :options="RESULT_OPTIONS" label="Filter by result" />
                <SelectMenu v-model="f.region" :options="regionSelect" label="Filter by region" />
                <label class="flex items-center gap-2.5 text-[15px] text-slate-700" :class="{ 'opacity-50': lessonLevel || f.type === 'quiz' }">
                    <input v-model="f.all_attempts" type="checkbox" :disabled="lessonLevel || f.type === 'quiz'" class="h-4 w-4 rounded border-slate-300" />
                    Show all final exam attempts
                </label>
            </div>

            <div class="flex flex-col gap-3 border-b border-slate-200 bg-slate-50 px-4 py-3 sm:flex-row sm:flex-wrap sm:items-center sm:px-6">
                <p class="text-sm text-slate-600" aria-live="polite">
                    <template v-if="summary.total">{{ from }}–{{ to }} of {{ summary.total }} results</template>
                    <template v-else>No results</template>
                    <span v-if="lessonLevel"> · lesson quizzes only (a module or lesson is selected)</span>
                </p>
                <div class="flex flex-wrap gap-2 sm:ml-auto">
                    <button v-if="filtersActive" type="button" class="btn btn-ghost btn-sm" @click="clearFilters">Clear filters</button>
                    <a :href="`/supervisor/analytics/master-list/export/excel${exportQuery}`" class="btn btn-secondary btn-sm"
                        :class="{ 'pointer-events-none opacity-50': !summary.total }" :aria-disabled="!summary.total">
                        <FileSpreadsheet :size="16" aria-hidden="true" /> Export Excel
                    </a>
                    <a :href="`/supervisor/analytics/master-list/export/pdf${exportQuery}`" class="btn btn-secondary btn-sm"
                        :class="{ 'pointer-events-none opacity-50': !summary.total }" :aria-disabled="!summary.total"
                        :title="summary.total > pdfMaxRows ? `The PDF includes the first ${pdfMaxRows} results; Excel has them all` : undefined">
                        <FileText :size="16" aria-hidden="true" /> Export PDF
                    </a>
                </div>
            </div>

            <EmptyState v-if="summary.total === 0 && !filtersActive" :icon="ListChecks" tone="blue" title="No results yet"
                description="Results appear here once trainees enroll in a course." />
            <EmptyState v-else-if="summary.total === 0" :icon="SearchX" title="No matching results"
                description="Try another name, or change the filters.">
                <button type="button" class="btn btn-secondary" @click="clearFilters">Clear filters</button>
            </EmptyState>

            <div v-else class="overflow-x-auto" :class="{ 'opacity-60': loading }">
                <table class="data-table min-w-[1000px]">
                    <thead>
                        <tr>
                            <th scope="col">Trainee</th>
                            <th scope="col">Unit / region</th>
                            <th scope="col">Course</th>
                            <th scope="col">Quiz or exam</th>
                            <th scope="col" class="text-right">Score</th>
                            <th scope="col">Result</th>
                            <th scope="col">Date</th>
                            <th scope="col">Attempts</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="r in rows" :key="r.key">
                            <td>
                                <Link :href="route('supervisor.trainees.show', r.trainee_id)" class="link">{{ r.name }}</Link>
                                <p class="text-xs text-slate-500">{{ r.rank }}</p>
                            </td>
                            <td>
                                <p class="text-slate-800">{{ r.unit_office || 'Not recorded' }}</p>
                                <p class="text-xs text-slate-500">{{ r.region }}</p>
                            </td>
                            <td class="text-slate-800">{{ r.course_title }}</td>
                            <td>
                                <p v-if="r.type === 'exam'" class="font-semibold text-navy-900">Final exam</p>
                                <template v-else>
                                    <p class="text-slate-800">{{ r.lesson_title }}</p>
                                    <p class="text-xs text-slate-500">{{ r.module_title }}</p>
                                </template>
                                <span v-if="r.badge" :class="badgeClass(r.badge)" class="badge mt-1">{{ r.badge }}</span>
                            </td>
                            <td class="whitespace-nowrap text-right tabular-nums">
                                <template v-if="r.total">{{ r.score }} of {{ r.total }} <span class="text-slate-500">({{ r.percent }}%)</span></template>
                                <template v-else>&mdash;</template>
                            </td>
                            <td><span :class="resultClass(r.result)" class="badge">{{ r.result }}</span></td>
                            <td class="whitespace-nowrap tabular-nums">{{ r.date || '' }}</td>
                            <td class="whitespace-nowrap tabular-nums text-slate-600">{{ r.attempts_label || '' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <nav v-if="lastPage > 1" aria-label="Pages" class="flex items-center justify-between gap-3 border-t border-slate-200 px-4 py-3 sm:px-6">
                <button type="button" class="btn btn-secondary btn-sm" :disabled="page <= 1 || loading" @click="load(page - 1)">
                    <ChevronLeft :size="16" aria-hidden="true" /> Previous
                </button>
                <p class="text-sm tabular-nums text-slate-600">Page {{ page }} of {{ lastPage }}</p>
                <button type="button" class="btn btn-secondary btn-sm" :disabled="page >= lastPage || loading" @click="load(page + 1)">
                    Next <ChevronRight :size="16" aria-hidden="true" />
                </button>
            </nav>
        </section>
    </SupervisorLayout>
</template>
