<!-- Tabs at the top of Supervisor > Analytics: Overview and Trainee master list.
     Each tab is its own page, so they're links. -->
<script setup>
import { Link } from '@inertiajs/vue3';
import { BarChart3, ListChecks } from 'lucide-vue-next';

defineProps({ active: { type: String, required: true } }); // 'overview' | 'master-list'

const tabs = [
    { key: 'overview', label: 'Overview', href: '/supervisor/analytics', icon: BarChart3 },
    { key: 'master-list', label: 'Trainee master list', href: '/supervisor/analytics/master-list', icon: ListChecks },
];
</script>

<template>
    <nav aria-label="Analytics views" class="border-b border-slate-200">
        <ul class="-mb-px flex gap-1 overflow-x-auto">
            <li v-for="t in tabs" :key="t.key">
                <Link :href="t.href" :aria-current="active === t.key ? 'page' : undefined"
                    :class="active === t.key ? 'border-blue-800 text-blue-800' : 'border-transparent text-slate-600 hover:border-slate-300 hover:text-navy-900'"
                    class="inline-flex items-center gap-2 whitespace-nowrap border-b-2 px-3 py-2.5 text-[15px] font-semibold">
                    <component :is="t.icon" :size="18" aria-hidden="true" /> {{ t.label }}
                </Link>
            </li>
        </ul>
    </nav>
</template>
