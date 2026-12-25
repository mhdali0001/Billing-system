<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import Amount from '@/components/Amount.vue';
import EmptyState from '@/components/EmptyState.vue';
import Icon from '@/components/Icon.vue';
import Money from '@/components/Money.vue';
import PageHeader from '@/components/PageHeader.vue';
import Stat from '@/components/Stat.vue';
import { rate, slashDate } from '@/lib/format';

const props = defineProps({
    today: { type: Object, required: true },
    month: { type: Object, required: true },
    lastMonth: { type: Object, required: true },
    // نسبة العمولة الحالية (يحددها المدير). عمولة كل فاتورة محسوبة بنسبتك يوم إصدارها.
    commissionRate: { type: Number, default: 0 },
    shops: { type: Array, default: () => [] },
    balance: { type: Number, default: 0 },
    balanceSyp: { type: Number, default: 0 },
    latest: { type: Array, default: () => [] },
});

const showCommission = computed(
    () => props.commissionRate > 0 || [props.today, props.month, props.lastMonth].some((period) => Number(period.commission) > 0),
);

const subtitle = computed(() => (props.shops.length ? `محلاتك: ${props.shops.join('، ')}` : 'حسابك غير مربوط بأي محل بعد'));
</script>

<template>
    <Head title="ملخصي" />

    <PageHeader title="ملخصي" :subtitle="subtitle">
        <Link :href="route('expenses.create')" class="btn btn-secondary no-print"><Icon name="cash" class="h-4 w-4" /> مصروف جديد</Link>
        <Link :href="route('invoices.create')" class="btn btn-primary no-print"><Icon name="plus" class="h-4 w-4" /> فاتورة جديدة</Link>
    </PageHeader>

    <div class="alert alert-warning mb-6">
        <Icon name="percent" />
        <div v-if="commissionRate > 0">
            <span class="font-semibold">نسبة عمولتك <bdi dir="ltr">{{ rate(commissionRate) }}</bdi></span>
            <span class="text-aubergine-600"> — من ربح فواتيرك (المبيعات بعد خصم التكلفة). تُحسب عمولة كل فاتورة بنسبتك يوم إصدارها.</span>
        </div>
        <div v-else class="text-aubergine-600">لم تُحدَّد لك نسبة عمولة حالياً. يحددها المدير.</div>
    </div>

    <Link :href="route('salary.mine')" class="card mb-6 flex items-center justify-between gap-3 px-5 py-4">
        <span class="flex items-center gap-3 text-sm font-semibold text-aubergine-800">
            <span class="icon-chip icon-chip-green h-9 w-9" aria-hidden="true"><Icon name="wallet" /></span>
            رصيدي المتاح للسحب (راتب + عمولة)
        </span>
        <span class="text-end text-xl font-semibold">
            <Money :value="balance" tone class="block" />
            <Amount v-if="balanceSyp !== 0" :value="balanceSyp" currency="SYP" class="block" />
        </span>
    </Link>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <div class="card flex flex-col p-6 sm:col-span-2 lg:col-span-1">
            <div class="flex items-start justify-between gap-3">
                <div class="text-sm font-medium text-aubergine-500">مبيعاتي اليوم</div>
                <span class="icon-chip icon-chip-solid h-10 w-10" aria-hidden="true"><Icon name="calendar" /></span>
            </div>
            <div class="mt-1 text-4xl leading-none font-semibold tracking-tight text-aubergine-800 sm:text-5xl"><Money :value="today.sales" /></div>
            <div class="mt-3 text-sm text-aubergine-500">{{ today.invoices_count }} فاتورة · ربح <Money :value="today.profit" tone /></div>
            <div v-if="showCommission" class="mt-auto pt-4">
                <div class="flex items-center justify-between rounded-xl bg-kashani-50 px-3 py-2 text-sm text-kashani-800 ring-1 ring-kashani-200/70 ring-inset">
                    <span>عمولتي اليوم</span>
                    <Money :value="today.commission" class="font-semibold" />
                </div>
            </div>
        </div>
        <Stat label="مبيعاتي هذا الشهر" :value="month.sales" icon="bag">
            <div class="text-xs leading-5 text-aubergine-500">{{ month.invoices_count }} فاتورة · ربح <Money :value="month.profit" tone /></div>
            <div v-if="showCommission" class="flex items-center justify-between rounded-xl bg-kashani-50 px-3 py-2 text-sm text-kashani-800 ring-1 ring-kashani-200/70 ring-inset">
                <span>عمولتي هذا الشهر</span>
                <Money :value="month.commission" class="font-semibold" />
            </div>
        </Stat>
        <Stat label="مبيعاتي الشهر الماضي" :value="lastMonth.sales" icon="chart">
            <div class="text-xs leading-5 text-aubergine-500">{{ lastMonth.invoices_count }} فاتورة · ربح <Money :value="lastMonth.profit" tone /></div>
            <div v-if="showCommission" class="flex items-center justify-between rounded-xl bg-kashani-50 px-3 py-2 text-sm text-kashani-800 ring-1 ring-kashani-200/70 ring-inset">
                <span>عمولتي الشهر الماضي</span>
                <Money :value="lastMonth.commission" class="font-semibold" />
            </div>
        </Stat>
    </div>

    <section class="card mt-6 overflow-hidden">
        <div class="card-header">
            <h2 class="card-title"><Icon name="invoice" /> آخر فواتيري</h2>
            <Link :href="route('invoices.index')" class="card-link no-print">كل فواتيري <Icon name="chevron-left" class="h-3.5 w-3.5" /></Link>
        </div>
        <div v-if="latest.length" class="divide-y divide-aubergine-100/60">
            <div v-for="invoice in latest" :key="invoice.id" class="flex items-center gap-2 pe-3 transition-colors hover:bg-aubergine-50/45 sm:pe-4">
                <Link :href="route('invoices.show', invoice.id)" class="flex min-w-0 flex-1 items-center justify-between gap-3 py-3.5 ps-5 sm:ps-6">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 text-sm font-semibold tabular-nums text-aubergine-800">
                            <span class="whitespace-nowrap">{{ invoice.number }}</span>
                            <span v-if="invoice.cancelled" class="badge badge-red">ملغاة</span>
                        </div>
                        <div class="truncate text-xs text-aubergine-500">{{ invoice.shop }} · <span class="tabular-nums">{{ slashDate(invoice.invoice_date) }}</span></div>
                    </div>
                    <Money :value="invoice.total" :class="invoice.cancelled ? 'text-sm font-semibold text-aubergine-400 line-through' : 'text-sm font-semibold'" />
                </Link>
                <a :href="route('invoices.print', invoice.id)" target="_blank" class="btn btn-ghost btn-sm no-print shrink-0"
                   :title="`طباعة الفاتورة ${invoice.number}`" :aria-label="`طباعة الفاتورة ${invoice.number}`">
                    <Icon name="printer" class="h-4 w-4" /><span class="hidden sm:inline">طباعة</span>
                </a>
            </div>
        </div>
        <EmptyState v-else title="لم تصدر أي فاتورة بعد">
            <Link :href="route('invoices.create')" class="btn btn-primary mt-3">أنشئ أول فاتورة</Link>
        </EmptyState>
    </section>
</template>
