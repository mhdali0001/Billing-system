<script setup>
// مبلغ بالدولار باتجاه LTR. tone يلوّن الربح بالأخضر والخسارة بالأحمر.
import { computed } from 'vue';
import { cents, moneyFromCents } from '@/lib/format';

const props = defineProps({
    value: { type: [Number, String], default: 0 },
    tone: { type: Boolean, default: false },
});

const amount = computed(() => cents(props.value));
const toneClass = computed(() => {
    if (!props.tone) return '';
    if (amount.value < 0) return 'text-loss-700';
    if (amount.value > 0) return 'text-kashani-700';
    return '';
});
</script>

<template>
    <span dir="ltr" class="whitespace-nowrap" :class="toneClass">{{ moneyFromCents(amount) }}</span>
</template>
