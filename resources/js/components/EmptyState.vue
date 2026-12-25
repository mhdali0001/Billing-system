<script setup>
import Icon from './Icon.vue';

defineProps({
    title: { type: String, default: 'لا توجد بيانات' },
    icon: { type: String, default: 'invoice' },
});
</script>

<template>
    <div class="flex flex-col items-center justify-center px-6 py-14 text-center">
        <div class="mb-4 flex h-16 w-16 items-center justify-center rounded-full bg-aubergine-50/70">
            <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-white text-aubergine-400 shadow-card ring-1 ring-aubergine-100">
                <Icon :name="icon" class="h-5.5 w-5.5" />
            </div>
        </div>
        <p class="font-semibold text-aubergine-800">{{ title }}</p>
        <div v-if="$slots.default" class="mt-1 max-w-sm text-sm leading-6 text-aubergine-500"><slot /></div>
    </div>
</template>
