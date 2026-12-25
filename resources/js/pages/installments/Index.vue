<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import EmptyState from '@/components/EmptyState.vue';
import MiniStat from '@/components/MiniStat.vue';
import Money from '@/components/Money.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { number, slashDate } from '@/lib/format';

const props = defineProps({
    invoices: { type: Object, required: true },
    filters: { type: Object, required: true },
    receivables: { type: Object, required: true },
});

const page = usePage();
const isAdmin = computed(() => !!page.props.auth.user?.is_admin);
const q = ref(props.filters.q);

const tabs = { open: 'قيد التحصيل', overdue: 'متأخرة', paid: 'مسددة' };

function search(status = props.filters.status) {
    router.get(route('installments.index'), { status, ...(q.value ? { q: q.value } : {}) }, { preserveState: true, preserveScroll: true });
}
</script>

<template>
    <Head title="الأقساط" />

    <PageHeader title="الأقساط" subtitle="فواتير التقسيط، مرتبة حسب أقرب استحقاق." />

    <div class="mb-6 grid grid-cols-3 gap-3 sm:gap-4">
        <MiniStat label="غير محصّل" :value="receivables.outstanding" icon="wallet" />
        <MiniStat label="متأخر" :value="receivables.overdue" icon="alert" chip="loss" />
        <MiniStat label="فواتير متأخرة" icon="invoice">{{ number(receivables.overdue_count) }}</MiniStat>
    </div>

    <form class="mb-4 flex flex-wrap items-center gap-2" @submit.prevent="search()">
        <button v-for="(label, value) in tabs" :key="value" type="button" class="chip" :class="{ 'chip-on': filters.status === value }" @click="search(value)">{{ label }}</button>
        <input v-model="q" type="search" class="input ms-auto w-56 py-2" placeholder="زبون، هاتف، رقم…" aria-label="بحث" />
    </form>

    <div class="card overflow-hidden">
        <EmptyState v-if="!invoices.data.length" title="لا توجد فواتير هنا" icon="calendar" />
        <template v-else>
            <div class="overflow-x-auto">
                <table class="data-table stack">
                    <thead>
                        <tr>
                            <th>الزبون</th>
                            <th>الفاتورة</th>
                            <th class="num hidden md:table-cell">الإجمالي</th>
                            <th class="num hidden md:table-cell">المدفوع</th>
                            <th class="num">المتبقي</th>
                            <th>الاستحقاق</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="invoice in invoices.data" :key="invoice.id">
                            <td>
                                <div class="font-semibold text-aubergine-800"><bdi>{{ invoice.customer_name || 'زبون غير مسمى' }}</bdi></div>
                                <a v-if="invoice.customer_phone" :href="`tel:${invoice.customer_phone}`" class="text-xs text-aubergine-500 hover:underline" dir="ltr">{{ invoice.customer_phone }}</a>
                            </td>
                            <td class="max-sm:col-span-full">
                                <Link :href="route('invoices.show', invoice.id)" class="font-semibold whitespace-nowrap tabular-nums text-aubergine-700 hover:underline">{{ invoice.number }}</Link>
                                <div class="text-xs text-aubergine-500">{{ invoice.shop }}<template v-if="isAdmin"> · {{ invoice.seller }}</template></div>
                            </td>
                            <td class="num hidden md:table-cell"><Money :value="invoice.total" /></td>
                            <td class="num hidden md:table-cell"><Money :value="invoice.paid" /></td>
                            <td data-label="المتبقي" class="num font-semibold"><Money :value="invoice.remaining" /></td>
                            <td data-label="الاستحقاق" class="whitespace-nowrap">
                                <template v-if="invoice.next_due">
                                    <bdi dir="ltr" class="tabular-nums">{{ slashDate(invoice.next_due) }}</bdi>
                                    <span v-if="invoice.overdue" class="badge badge-red ms-1">متأخر</span>
                                </template>
                                <span v-else class="badge badge-green">مسددة</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Pagination :paginator="invoices" />
        </template>
    </div>
</template>
