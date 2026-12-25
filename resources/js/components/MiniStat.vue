<script setup>
/**
 * رقم ملخص مختصر فوق الجداول (عدد الفواتير، مجموع المصاريف…).
 * القيمة مبلغ بالدولار افتراضياً؛ لعرض عدد أو نص مرّر القيمة في الـ slot.
 */
import { computed } from 'vue';
import Icon from './Icon.vue';
import Money from './Money.vue';

const props = defineProps({
    label: { type: String, required: true },
    value: { type: [Number, String], default: 0 },
    tone: { type: Boolean, default: false },
    icon: { type: String, default: null },
    chip: { type: String, default: 'plum' },
});

const chipClass = computed(() => ({ green: 'icon-chip-green', apricot: 'icon-chip-apricot', loss: 'icon-chip-loss' })[props.chip] ?? '');
</script>

<template>
    <div class="card flex items-center gap-3 px-3 py-3 transition-shadow sm:py-4 hover:shadow-raised sm:gap-4 sm:px-5">
        <span v-if="icon" class="icon-chip h-12 w-12 rounded-2xl max-sm:hidden" :class="chipClass" aria-hidden="true"><Icon :name="icon" /></span>
        <div class="min-w-0">
            <div class="text-[11px] leading-4 font-medium sm:text-xs text-aubergine-500">{{ label }}</div>
            <div class="mt-1 text-base leading-tight sm:text-2xl font-semibold text-aubergine-800 tabular-nums">
                <slot><Money :value="value" :tone="tone" /></slot>
            </div>
        </div>
    </div>
</template>
