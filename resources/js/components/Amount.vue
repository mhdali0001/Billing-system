<script setup>
// مبلغ بعملته: الدولار كـ Money، والليرة «1,500,000 ل.س».
import Money from './Money.vue';

defineProps({
    value: { type: [Number, String], default: 0 },
    currency: { type: String, default: 'USD' },
});

const format = (value) => (Number(value) || 0).toLocaleString('en-US', { maximumFractionDigits: 2 });
</script>

<template>
    <span v-if="currency === 'SYP'" class="whitespace-nowrap"><bdi dir="ltr" class="tabular-nums">{{ format(value) }}</bdi> ل.س</span>
    <Money v-else :value="value" />
</template>
