<script setup>
import { onMounted } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import PageHeader from '@/components/PageHeader.vue';
import Icon from '@/components/Icon.vue';
import EmptyState from '@/components/EmptyState.vue';
import InvoiceForm from '@/components/InvoiceForm.vue';
import { rememberCreatePage } from '@/lib/offline';

const props = defineProps({
    invoice: { type: Object, default: null },
    shops: { type: Array, required: true },
    sellers: { type: Array, default: () => [] },
    productNames: { type: Array, default: () => [] },
    lastPrices: { type: Object, default: () => ({}) },
    defaults: { type: Object, default: null },
});

const page = usePage();
const isAdmin = !!page.props.auth?.user?.is_admin;

// نحفظ بيانات الصفحة (المحلات، أسماء المنتجات...) لفتحها لاحقاً إن انقطع الإنترنت
onMounted(() => {
    if (props.shops.length) rememberCreatePage(page.props.auth?.user?.id, props);
});
</script>

<template>
    <Head title="فاتورة جديدة" />

    <PageHeader title="فاتورة جديدة" class="mb-4! items-center! sm:mb-6!">
        <span v-if="shops.length === 1" class="flex items-center gap-1.5 text-sm font-medium text-aubergine-600">
            <Icon name="shop" class="h-4 w-4 text-aubergine-400" /> {{ shops[0].name }}
        </span>
    </PageHeader>

    <div v-if="!shops.length" class="card">
        <EmptyState title="لا يوجد محل متاح لإصدار الفواتير" icon="shop">
            <template v-if="isAdmin">
                أنشئ محلاً أولاً.
                <div class="mt-4"><Link :href="route('shops.create')" class="btn btn-primary">إنشاء محل</Link></div>
            </template>
            <template v-else>حسابك غير مربوط بأي محل فعّال. تواصل مع المدير ليربطك بمحل.</template>
        </EmptyState>
    </div>

    <InvoiceForm v-else :invoice="null" :shops="shops" :sellers="sellers" :product-names="productNames" :last-prices="lastPrices" :defaults="defaults" />
</template>
