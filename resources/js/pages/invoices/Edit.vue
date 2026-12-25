<script setup>
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import Icon from '@/components/Icon.vue';
import PageHeader from '@/components/PageHeader.vue';
import InvoiceForm from '@/components/InvoiceForm.vue';
import { isolate } from '@/lib/format';

const props = defineProps({
    invoice: { type: Object, required: true },
    shops: { type: Array, required: true },
    sellers: { type: Array, default: () => [] },
    productNames: { type: Array, default: () => [] },
    defaults: { type: Object, default: null },
});

// عزل رقم الفاتورة حتى لا ينقلب بعد النص العربي
const title = computed(() => `تعديل الفاتورة ${isolate(props.invoice.number)}`);
</script>

<template>
    <Head :title="title" />

    <PageHeader :title="title" :back="route('invoices.show', invoice.id)" subtitle="سيُعاد حساب المجاميع والربح عند الحفظ." />

    <div v-if="invoice.cancelled" class="alert alert-warning mb-6">
        <Icon name="alert" />
        <div>هذه الفاتورة ملغاة. التعديل لن يُدخلها في الحسابات إلا بعد استعادتها.</div>
    </div>

    <InvoiceForm :invoice="invoice" :shops="shops" :sellers="sellers" :product-names="productNames" />
</template>
