<script setup>
// باركود Code 128 يقرؤه أي قارئ باركود.
import { onMounted, ref, watch } from 'vue';
import JsBarcode from 'jsbarcode';

const props = defineProps({ value: { type: String, required: true } });
const svg = ref(null);

function draw() {
    JsBarcode(svg.value, props.value, { format: 'CODE128', height: 44, width: 1.6, margin: 8, fontSize: 13 });
}

onMounted(draw);
watch(() => props.value, draw);
</script>

<template>
    <svg ref="svg" role="img" :aria-label="`رمز التحقق ${value}`" dir="ltr"></svg>
</template>
