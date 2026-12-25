<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import EmptyState from '@/components/EmptyState.vue';
import Icon from '@/components/Icon.vue';
import MiniStat from '@/components/MiniStat.vue';
import Money from '@/components/Money.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { cents, number, percent, slashDate } from '@/lib/format';

const props = defineProps({
    invoices: { type: Object, required: true },
    filters: { type: Object, required: true },
    receivables: { type: Object, required: true },
});

const page = usePage();
const isAdmin = computed(() => !!page.props.auth.user?.is_admin);
const q = ref(props.filters.q);

const tabs = { open: 'قيد التحصيل', overdue: 'متأخرة', paid: 'مسددة' };

// نسبة المحصّل من إجمالي الفاتورة، لشريط التقدم في بطاقة الجوال
const paidShare = (invoice) => (cents(invoice.total) > 0 ? Math.min(100, (cents(invoice.paid) / cents(invoice.total)) * 100) : 0);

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
        <input v-model="q" type="search" class="input ms-auto w-56 py-2 max-sm:w-full" placeholder="زبون، هاتف، رقم…" aria-label="بحث" />
    </form>

    <div class="card overflow-hidden">
        <EmptyState v-if="!invoices.data.length" title="لا توجد فواتير هنا" icon="calendar" />
        <template v-else>
            <!-- على الجوال: بطاقة لكل فاتورة تقسيط -->
            <ul class="divide-y divide-aubergine-100 sm:hidden">
                <li v-for="invoice in invoices.data" :key="invoice.id" class="p-4">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="font-semibold text-aubergine-800"><bdi>{{ invoice.customer_name || 'زبون غير مسمى' }}</bdi></div>
                            <div class="mt-0.5 text-xs text-aubergine-500">
                                <bdi dir="ltr" class="tabular-nums">{{ invoice.number }}</bdi> · {{ invoice.shop }}<template v-if="isAdmin"> · {{ invoice.seller }}</template>
                            </div>
                        </div>
                        <div class="shrink-0 text-end">
                            <div class="text-[11px] text-aubergine-500">المتبقي</div>
                            <Money :value="invoice.remaining" class="text-lg font-semibold text-aubergine-800" />
                        </div>
                    </div>

                    <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-aubergine-50" aria-hidden="true">
                        <div class="h-full rounded-full bg-chart" :style="{ width: `${paidShare(invoice)}%` }"></div>
                    </div>
                    <div class="mt-1.5 flex justify-between gap-2 text-xs text-aubergine-500">
                        <span>مدفوع <Money :value="invoice.paid" /> من <Money :value="invoice.total" /></span>
                        <span class="tabular-nums">{{ percent(paidShare(invoice)) }}</span>
                    </div>

                    <div class="mt-3 flex items-center gap-2 rounded-xl px-3 py-2 text-xs" :class="invoice.overdue ? 'bg-loss-50 text-loss-700' : 'bg-kils text-aubergine-600'">
                        <Icon name="calendar" class="h-4 w-4 shrink-0" />
                        <template v-if="invoice.next_due">
                            <span>{{ invoice.overdue ? 'متأخر منذ' : 'الاستحقاق القادم' }}</span>
                            <bdi dir="ltr" class="ms-auto font-semibold tabular-nums">{{ slashDate(invoice.next_due) }}</bdi>
                        </template>
                        <span v-else class="badge badge-green">مسددة</span>
                    </div>

                    <div class="mt-3 flex gap-2">
                        <Link :href="route('invoices.show', invoice.id)" class="btn flex-1" :class="invoice.next_due ? 'btn-primary' : 'btn-secondary'">
                            <Icon :name="invoice.next_due ? 'cash' : 'invoice'" class="h-4 w-4" /> {{ invoice.next_due ? 'تسجيل دفعة' : 'عرض الفاتورة' }}
                        </Link>
                        <a v-if="invoice.customer_phone" :href="`tel:${invoice.customer_phone}`" class="btn btn-secondary flex-1">اتصال بالزبون</a>
                    </div>
                </li>
            </ul>

            <div class="overflow-x-auto max-sm:hidden">
                <table class="data-table">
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
                            <td>
                                <Link :href="route('invoices.show', invoice.id)" class="font-semibold whitespace-nowrap tabular-nums text-aubergine-700 hover:underline">{{ invoice.number }}</Link>
                                <div class="text-xs text-aubergine-500">{{ invoice.shop }}<template v-if="isAdmin"> · {{ invoice.seller }}</template></div>
                            </td>
                            <td class="num hidden md:table-cell"><Money :value="invoice.total" /></td>
                            <td class="num hidden md:table-cell"><Money :value="invoice.paid" /></td>
                            <td class="num font-semibold"><Money :value="invoice.remaining" /></td>
                            <td class="whitespace-nowrap">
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
