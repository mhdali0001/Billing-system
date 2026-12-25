<script setup>
import { Link } from '@inertiajs/vue3';
import Icon from './Icon.vue';

defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: null },
    back: { type: String, default: null },
    backLabel: { type: String, default: 'رجوع' },
});
</script>

<template>
    <div class="hero mb-6 flex flex-wrap items-center justify-between gap-x-6 gap-y-3 px-4 py-4 sm:gap-y-4 sm:px-8 sm:py-6">
        <img src="/brand/mark-light.svg" alt="" class="pointer-events-none absolute end-1/4 -top-10 -z-10 h-48 w-48 opacity-[0.05]" />
        <div class="min-w-0">
            <Link
                v-if="back"
                :href="back"
                class="no-print mb-2 inline-flex items-center gap-1.5 rounded-lg text-sm font-medium text-aubergine-200 transition-colors hover:text-white"
            >
                <Icon name="arrow" class="h-4 w-4" />
                {{ backLabel }}
            </Link>
            <h1 class="text-xl leading-tight font-bold text-white! sm:text-[1.75rem]">{{ title }}</h1>
            <p v-if="subtitle || $slots.subtitle" class="mt-1 max-w-3xl text-xs leading-5 text-aubergine-200 sm:mt-1.5 sm:text-sm sm:leading-6">
                <slot name="subtitle">{{ subtitle }}</slot>
            </p>
        </div>
        <div v-if="$slots.default" class="hero-actions no-print flex flex-wrap items-center gap-2">
            <slot />
        </div>
    </div>
</template>
