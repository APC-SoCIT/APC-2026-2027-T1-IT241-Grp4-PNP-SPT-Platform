<script setup>
import AppShell from '@/Components/AppShell.vue';
import { usePage } from '@inertiajs/vue3';
import { Award, BookOpen, Bot, Home, UserCog, Users } from 'lucide-vue-next';

const page = usePage();
const navItems = [
    { label: 'Dashboard', href: '/admin/dashboard', icon: Home, match: 'admin.dashboard' },
    { label: 'Courses', href: '/admin/courses', icon: BookOpen, match: 'admin.courses*|admin.modules*|admin.lessons*|admin.exam-questions*' },
    { label: 'Trainee accounts', href: '/admin/students', icon: Users, match: 'admin.students*' },
    { label: 'Certificates', href: '/admin/certificates', icon: Award, match: 'admin.certificates*' },
    { label: 'AI chatbot', href: '/admin/ai-chatbot', icon: Bot, match: 'admin.ai-chatbot' },
    ...(page.props.chatbotBackend === 'ollama'
        ? [{ label: 'Ollama AI chatbot', href: '/admin/ollama-ai-chatbot', icon: Bot, match: 'ollama_ai_chatbot*' }]
        : []),
    { label: 'Staff', href: '/admin/staff', icon: UserCog, match: 'admin.staff*' },
];
</script>

<template>
    <AppShell view="admin" :nav-items="navItems">
        <slot />
    </AppShell>
</template>
