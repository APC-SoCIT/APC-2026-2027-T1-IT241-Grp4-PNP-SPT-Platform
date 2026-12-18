<!-- resources/js/Components/ModuleNavigator.vue -->
<!--
    OneNote-style course navigation: modules ("sections") and the lessons
    ("pages") of the selected module.
    - Tablet/desktop: modules in a left column, lessons beside it, in a tall panel.
    - Phones: modules become tabs along the top (swipe sideways), lessons below.
    Clicking a module only changes which lessons are listed; clicking a lesson
    opens it. Modules unlock in order, finished ones stay open for review.
-->
<script setup>
import { Link } from '@inertiajs/vue3';
import { Circle, CircleCheck, Lock } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    modules: { type: Array, required: true }, // [{ id, number, title, unlocked, completed, lessonCount, passedCount, lessons: [{ id, title, passed, unlocked }] }]
    currentModuleId: { type: Number, required: true },
    currentLessonId: { type: Number, required: true },
});

const selectedId = ref(props.currentModuleId);
watch(() => props.currentModuleId, (id) => { selectedId.value = id; });

const selected = computed(() => props.modules.find((m) => m.id === selectedId.value) ?? props.modules[0]);

const select = (module) => {
    if (module.unlocked) selectedId.value = module.id;
};

const moduleStatus = (module) => {
    if (!module.unlocked) return 'Locked';
    if (module.lessonCount === 0) return 'No lessons yet';
    return `${module.passedCount} of ${module.lessonCount} passed`;
};
</script>

<template>
    <div class="card flex flex-col overflow-hidden sm:grid sm:min-h-[34rem] sm:grid-cols-[10rem_minmax(0,1fr)] xl:grid-cols-[12rem_minmax(0,1fr)]">
        <!-- Modules: tabs on phones, a column from sm up -->
        <nav class="border-b border-slate-200 bg-slate-50 sm:border-b-0 sm:border-r" aria-label="Modules">
            <ul class="flex overflow-x-auto sm:block sm:overflow-visible">
                <li v-for="module in modules" :key="module.id" class="w-44 shrink-0 sm:w-auto">
                    <button type="button" :aria-current="module.id === selected.id ? 'true' : undefined" :aria-disabled="!module.unlocked || undefined"
                        :title="module.unlocked ? undefined : `Pass every lesson quiz in the earlier modules to unlock Module ${module.number}`"
                        class="flex h-full w-full items-start gap-2 border-b-4 px-4 py-3.5 text-left sm:border-b-0 sm:border-l-4"
                        :class="[
                            module.completed ? 'border-green-500' : module.unlocked ? 'border-blue-600' : 'border-slate-300',
                            module.id === selected.id ? 'bg-white' : module.unlocked ? 'hover:bg-slate-100' : 'cursor-not-allowed',
                        ]"
                        @click="select(module)">
                        <span class="min-w-0 flex-1">
                            <span class="flex items-center gap-1 text-xs font-semibold" :class="module.unlocked ? 'text-slate-600' : 'text-slate-500'">
                                Module {{ module.number }}
                                <CircleCheck v-if="module.completed" :size="14" class="text-green-600" aria-hidden="true" />
                                <Lock v-else-if="!module.unlocked" :size="14" aria-hidden="true" />
                            </span>
                            <span class="mt-0.5 line-clamp-3 block text-[15px] leading-snug" :class="module.unlocked ? 'font-semibold text-navy-900' : 'text-slate-500'">{{ module.title }}</span>
                            <span class="mt-1 block text-xs text-slate-500">{{ moduleStatus(module) }}</span>
                        </span>
                    </button>
                </li>
            </ul>
        </nav>

        <!-- Lessons of the selected module -->
        <nav :aria-label="`Lessons in Module ${selected.number}`" class="min-w-0">
            <p v-if="selected.lessons.length === 0" class="px-5 py-4 text-sm text-slate-500">No lessons in this module yet.</p>
            <ul v-else class="divide-y divide-slate-100">
                <li v-for="item in selected.lessons" :key="item.id">
                    <component :is="item.unlocked ? Link : 'span'" :href="item.unlocked ? `/lessons/${item.id}` : undefined"
                        :aria-current="item.id === currentLessonId ? 'page' : undefined" :aria-disabled="!item.unlocked || undefined"
                        :class="item.id === currentLessonId
                            ? 'bg-blue-50 font-semibold text-blue-800'
                            : item.unlocked ? 'text-slate-700 hover:bg-slate-50' : 'cursor-not-allowed text-slate-500'"
                        class="flex items-start gap-3 px-5 py-3.5 text-base">
                        <CircleCheck v-if="item.passed" :size="20" class="mt-0.5 shrink-0 text-green-600" aria-hidden="true" />
                        <Circle v-else-if="item.unlocked" :size="20" class="mt-0.5 shrink-0 text-slate-400" aria-hidden="true" />
                        <Lock v-else :size="20" class="mt-0.5 shrink-0 text-slate-400" aria-hidden="true" />
                        <span class="min-w-0 break-words">
                            {{ item.title }}
                            <span class="sr-only">{{ item.passed ? '(passed)' : item.unlocked ? '(not passed yet)' : '(locked)' }}</span>
                        </span>
                    </component>
                </li>
            </ul>
        </nav>
    </div>
</template>