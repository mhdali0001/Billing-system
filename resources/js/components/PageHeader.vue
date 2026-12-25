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
    <div class="mb-6 flex flex-wrap items-end justify-between gap-x-6 gap-y-4 sm:mb-8">
        <div class="min-w-0">
            <Link
                v-if="back"
                :href="back"
                class="no-print mb-3 inline-flex items-center gap-1.5 rounded-lg text-sm font-medium text-aubergine-500 transition-colors hover:text-aubergine-800"
            >
                <Icon name="arrow" class="h-4 w-4" />
                {{ backLabel }}
            </Link>
            <h1 class="text-2xl leading-tight font-bold sm:text-[1.875rem]">{{ title }}</h1>
            <p v-if="subtitle || $slots.subtitle" class="mt-1.5 max-w-3xl text-sm leading-6 text-aubergine-500">
                <slot name="subtitle">{{ subtitle }}</slot>
            </p>
        </div>
        <div v-if="$slots.default" class="no-print flex flex-wrap items-center gap-2">
            <slot />
        </div>
    </div>
</template>
