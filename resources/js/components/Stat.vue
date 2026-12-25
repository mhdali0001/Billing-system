<script setup>
/**
 * بطاقة رقم: عنوان + قيمة بالدولار، وفي أسفل البطاقة شريط نسبة اختياري (meter: 0–100)
 * وملاحظة اختيارية. فوق 100% يتحوّل الشريط للأحمر (مثلاً مصاريف تتجاوز الربح).
 * icon + chip (plum | green | apricot | loss): أيقونة في مربع ملوّن بجانب العنوان.
 */
import { computed, useSlots } from 'vue';
import Icon from './Icon.vue';
import Money from './Money.vue';

const props = defineProps({
    label: { type: String, required: true },
    value: { type: [Number, String], default: 0 },
    hint: { type: String, default: null },
    tone: { type: Boolean, default: false },
    hero: { type: Boolean, default: false },
    meter: { type: Number, default: null },
    icon: { type: String, default: null },
    chip: { type: String, default: 'plum' },
});

const slots = useSlots();

const chipClass = computed(
    () => ({ green: 'icon-chip-green', apricot: 'icon-chip-apricot', loss: 'icon-chip-loss', solid: 'icon-chip-solid' })[props.chip] ?? '',
);

// الأرقام داخل النص العربي (مبالغ ونسب) تُعزل باتجاه LTR حتى لا تنقلب: "$20.00" لا "20.00$"
const hintParts = computed(() => {
    if (!props.hint) return [];
    const parts = [];
    const pattern = /-?\$?\d[\d,./]*%?/gu;
    let last = 0;
    for (const match of props.hint.matchAll(pattern)) {
        if (match.index > last) parts.push({ text: props.hint.slice(last, match.index), ltr: false });
        parts.push({ text: match[0], ltr: true });
        last = match.index + match[0].length;
    }
    if (last < props.hint.length) parts.push({ text: props.hint.slice(last), ltr: false });
    return parts;
});

const hasFooter = computed(() => hintParts.value.length > 0 || props.meter !== null || !!slots.default);
const meterWidth = computed(() => `${Math.round(Math.max(0, Math.min(100, props.meter ?? 0)) * 10) / 10}%`);
</script>

<template>
    <div class="card flex flex-col" :class="hero ? 'p-6' : 'p-4 sm:p-5'">
        <div class="flex items-start justify-between gap-3">
            <div class="pt-0.5 text-sm font-medium text-aubergine-500">{{ label }}</div>
            <span v-if="icon" class="icon-chip h-9 w-9 max-sm:hidden" :class="chipClass" aria-hidden="true">
                <Icon :name="icon" class="h-[18px] w-[18px]" />
            </span>
        </div>
        <div class="leading-none font-semibold tracking-tight text-aubergine-800" :class="[hero ? 'text-5xl' : 'text-xl sm:text-2xl', icon ? 'mt-2 sm:mt-1' : 'mt-2']">
            <Money :value="value" :tone="tone" />
        </div>
        <div v-if="hasFooter" class="mt-auto space-y-2 pt-4">
            <slot />
            <div v-if="meter !== null" class="h-1.5 overflow-hidden rounded-full bg-aubergine-100" aria-hidden="true">
                <div class="h-full rounded-full transition-[width] duration-500" :class="meter > 100 ? 'bg-loss-600' : 'bg-chart'" :style="{ width: meterWidth }"></div>
            </div>
            <div v-if="hintParts.length" class="text-xs leading-5 text-aubergine-500">
                <template v-for="(part, i) in hintParts" :key="i">
                    <bdi v-if="part.ltr" dir="ltr">{{ part.text }}</bdi>
                    <template v-else>{{ part.text }}</template>
                </template>
            </div>
        </div>
    </div>
</template>
