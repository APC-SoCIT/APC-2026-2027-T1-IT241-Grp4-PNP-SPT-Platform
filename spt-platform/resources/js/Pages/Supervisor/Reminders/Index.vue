<!-- resources/js/Pages/Supervisor/Reminders/Index.vue
     Trainees who haven't finished a course (enrolled, final exam not passed,
     including course resets). Filter by course, module not done, status or
     name; send a reminder now; or export the filtered list to Excel or PDF,
     e.g. for an email blast. The platform also reminds them weekly. -->
<script setup>
import EmptyState from '@/Components/EmptyState.vue';
import PageHeader from '@/Components/PageHeader.vue';
import SearchField from '@/Components/SearchField.vue';
import SelectMenu from '@/Components/SelectMenu.vue';
import StatCard from '@/Components/StatCard.vue';
import SupervisorLayout from '@/Layouts/SupervisorLayout.vue';
import { askConfirm } from '@/confirm';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { BellOff, BellRing, CheckCircle2, FileSpreadsheet, FileText, RotateCcw, SearchX, Send, Users } from 'lucide-vue-next';

const props = defineProps({
    rows: Array, courses: Array, modules: Array, everyDays: Number, cooldownHours: Number,
});

// ---------- filters ----------
const search = ref('');
const courseId = ref('');
const moduleId = ref('');
const status = ref('');

const courseOptions = computed(() => [{ value: '', label: 'All courses' }, ...props.courses.map((c) => ({ value: c.id, label: c.title }))]);
const moduleOptions = computed(() => [
    { value: '', label: courseId.value ? 'Any module' : 'Choose a course first' },
    ...props.modules.filter((m) => m.course_id === Number(courseId.value)).map((m) => ({ value: m.id, label: m.title })),
]);
const STATUS_OPTIONS = [{ value: '', label: 'All statuses' }, 'In progress', 'Course reset'];

watch(courseId, () => { moduleId.value = ''; });

const filtered = computed(() => props.rows.filter((r) => {
    const q = search.value.trim().toLowerCase();
    return (!q || `${r.name} ${r.unit_office ?? ''} ${r.email}`.toLowerCase().includes(q))
        && (!courseId.value || r.course_id === Number(courseId.value))
        && (!moduleId.value || r.modules_not_done.some((m) => m.id === Number(moduleId.value)))
        && (!status.value || r.status === status.value);
}));

const filtersActive = computed(() => !!(search.value || courseId.value || moduleId.value || status.value));
const clearFilters = () => { search.value = ''; courseId.value = ''; moduleId.value = ''; status.value = ''; };

// The exports use the same filters, applied on the server.
const exportQuery = computed(() => {
    const p = new URLSearchParams();
    if (courseId.value) p.set('course_id', courseId.value);
    if (moduleId.value) p.set('module_id', moduleId.value);
    if (status.value) p.set('status', status.value);
    if (search.value.trim()) p.set('q', search.value.trim());
    const s = p.toString();
    return s ? `?${s}` : '';
});

// ---------- selection and sending ----------
const selected = ref(new Set());
watch(filtered, (rows) => {
    // Drop selections hidden by a filter change.
    const visible = new Set(rows.map((r) => r.enrollment_id));
    selected.value = new Set([...selected.value].filter((id) => visible.has(id)));
});

const selectable = computed(() => filtered.value.filter((r) => !r.reminded_recently));
const allSelected = computed(() => selectable.value.length > 0 && selectable.value.every((r) => selected.value.has(r.enrollment_id)));
const toggleAll = () => {
    selected.value = allSelected.value ? new Set() : new Set(selectable.value.map((r) => r.enrollment_id));
};
const toggle = (id) => {
    const next = new Set(selected.value);
    next.has(id) ? next.delete(id) : next.add(id);
    selected.value = next;
};
const selectedTrainees = computed(() => new Set(filtered.value.filter((r) => selected.value.has(r.enrollment_id)).map((r) => r.trainee_id)).size);

const sending = ref(false);
const send = async () => {
    const n = selectedTrainees.value;
    const ok = await askConfirm({
        title: `Send a reminder to ${n} ${n === 1 ? 'trainee' : 'trainees'}?`,
        message: 'Each trainee gets one reminder (in the app and by email) listing the selected courses they still need to finish.',
        confirmLabel: 'Send reminder',
    });
    if (!ok) return;
    sending.value = true;
    router.post('/supervisor/reminders/send', { enrollment_ids: [...selected.value] }, {
        preserveScroll: true,
        onSuccess: () => { selected.value = new Set(); },
        onFinish: () => { sending.value = false; },
    });
};

const flash = computed(() => {
    const s = usePage().props.flash?.status ?? '';
    if (!s.startsWith('reminders-sent:')) return null;
    const [, sent, skipped] = s.split(':').map(Number);
    return { sent, skipped };
});

const stats = computed(() => ({
    trainees: new Set(props.rows.map((r) => r.trainee_id)).size,
    records: props.rows.length,
    reset: props.rows.filter((r) => r.status === 'Course reset').length,
    neverReminded: props.rows.filter((r) => !r.last_reminded_at).length,
}));

const plural = (n, one, many) => `${n} ${n === 1 ? one : many}`;
</script>

<template>
    <Head title="Reminders" />
    <SupervisorLayout>
        <PageHeader title="Reminders"
            :description="`Trainees who haven't finished a course. The platform reminds them every ${everyDays} days in the app and by email. You can also send one now, or export the list.`" />

        <div v-if="flash" role="status" class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-[15px] text-green-800">
            Reminder sent to {{ plural(flash.sent, 'trainee', 'trainees') }}.
            <template v-if="flash.skipped">Skipped {{ plural(flash.skipped, 'trainee', 'trainees') }} already reminded in the last {{ cooldownHours }} hours.</template>
        </div>

        <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
            <StatCard label="Trainees" :value="stats.trainees" :icon="Users" tone="blue" hint="With an unfinished course" />
            <StatCard label="Unfinished courses" :value="stats.records" :icon="BellRing" tone="amber" hint="Enrolled, final exam not passed" />
            <StatCard label="Course reset" :value="stats.reset" :icon="RotateCcw" tone="red" hint="Failed the final exam 3 times" />
            <StatCard label="Never reminded" :value="stats.neverReminded" :icon="BellOff" tone="slate" hint="Enrolled less than a week ago, or no reminder yet" />
        </div>

        <section class="card" aria-label="Trainees with unfinished courses">
            <div class="flex flex-col gap-3 border-b border-slate-200 px-4 py-4 sm:flex-row sm:flex-wrap sm:items-center sm:px-6">
                <SearchField v-model="search" label="Search trainees" placeholder="Search name, station or email" />
                <SelectMenu v-model="courseId" :options="courseOptions" label="Filter by course" class="w-full sm:w-64" />
                <SelectMenu v-model="moduleId" :options="moduleOptions" :disabled="!courseId" label="Filter by module not done" class="w-full sm:w-56" />
                <SelectMenu v-model="status" :options="STATUS_OPTIONS" label="Filter by status" class="w-full sm:w-44" />
                <button v-if="filtersActive" type="button" class="btn btn-ghost btn-sm self-start sm:self-auto" @click="clearFilters">Clear filters</button>
            </div>

            <div class="flex flex-col gap-3 border-b border-slate-200 bg-slate-50 px-4 py-3 sm:flex-row sm:flex-wrap sm:items-center sm:px-6">
                <p class="text-sm text-slate-600" aria-live="polite">
                    {{ filtered.length }} of {{ rows.length }} records
                    <template v-if="selected.size"> · <strong class="text-navy-900">{{ plural(selectedTrainees, 'trainee', 'trainees') }} selected</strong></template>
                </p>
                <div class="flex flex-wrap gap-2 sm:ml-auto">
                    <a :href="`/supervisor/reminders/export/excel${exportQuery}`" class="btn btn-secondary btn-sm" :class="{ 'pointer-events-none opacity-50': !filtered.length }" :aria-disabled="!filtered.length">
                        <FileSpreadsheet :size="16" aria-hidden="true" /> Export Excel
                    </a>
                    <a :href="`/supervisor/reminders/export/pdf${exportQuery}`" class="btn btn-secondary btn-sm" :class="{ 'pointer-events-none opacity-50': !filtered.length }" :aria-disabled="!filtered.length">
                        <FileText :size="16" aria-hidden="true" /> Export PDF
                    </a>
                    <button type="button" class="btn btn-primary btn-sm" :disabled="!selected.size || sending" @click="send">
                        <Send :size="16" aria-hidden="true" /> Send reminder
                    </button>
                </div>
            </div>

            <EmptyState v-if="rows.length === 0" :icon="CheckCircle2" tone="green" title="Everyone is up to date"
                description="No enrolled trainee has an unfinished course." />
            <EmptyState v-else-if="filtered.length === 0" :icon="SearchX" title="No matching trainees"
                description="Try another name, or change the course, module and status filters.">
                <button type="button" class="btn btn-secondary" @click="clearFilters">Clear filters</button>
            </EmptyState>

            <div v-else class="overflow-x-auto">
                <table class="data-table min-w-[900px]">
                    <thead>
                        <tr>
                            <th scope="col" class="w-10">
                                <input type="checkbox" :checked="allSelected" :disabled="!selectable.length" @change="toggleAll"
                                    aria-label="Select all trainees shown" class="h-4 w-4 rounded border-slate-300" />
                            </th>
                            <th scope="col">Trainee</th>
                            <th scope="col">Unit / region</th>
                            <th scope="col">Course</th>
                            <th scope="col">Modules not done</th>
                            <th scope="col">Last reminder</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="r in filtered" :key="r.enrollment_id">
                            <td>
                                <input type="checkbox" :checked="selected.has(r.enrollment_id)" :disabled="r.reminded_recently" @change="toggle(r.enrollment_id)"
                                    :aria-label="`Select ${r.name}, ${r.course_title}`" class="h-4 w-4 rounded border-slate-300" />
                            </td>
                            <td>
                                <Link :href="route('supervisor.trainees.show', r.trainee_id)" class="link">{{ r.name }}</Link>
                                <p class="text-xs text-slate-500">{{ r.rank }}</p>
                                <p class="break-all text-xs text-slate-500">{{ r.email }}</p>
                            </td>
                            <td>
                                <p class="text-slate-800">{{ r.unit_office || 'Not recorded' }}</p>
                                <p class="text-xs text-slate-500">{{ r.region }}</p>
                            </td>
                            <td>
                                <p class="text-slate-800">{{ r.course_title }}</p>
                                <span v-if="r.status === 'Course reset'" class="badge badge-red mt-1">Course reset</span>
                            </td>
                            <td>
                                <template v-if="r.modules_not_done.length">
                                    <p class="text-slate-800">{{ r.modules_not_done.map((m) => m.title).join(', ') }}</p>
                                    <p class="text-xs text-slate-500">{{ r.modules_done }} of {{ r.modules_total }} done</p>
                                </template>
                                <p v-else-if="r.modules_total" class="text-slate-600">All done · final exam not passed</p>
                                <p v-else class="text-slate-500">No modules</p>
                            </td>
                            <td class="whitespace-nowrap tabular-nums">
                                {{ r.last_reminded_at || 'Never' }}
                                <p v-if="r.reminded_recently" class="text-xs text-slate-500">Sent today</p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </SupervisorLayout>
</template>
