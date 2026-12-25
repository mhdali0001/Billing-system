<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import BarChart from '@/components/BarChart.vue';
import EmptyState from '@/components/EmptyState.vue';
import Icon from '@/components/Icon.vue';
import Money from '@/components/Money.vue';
import PeriodFilter from '@/components/PeriodFilter.vue';
import ProfitFlow from '@/components/ProfitFlow.vue';
import ShopsTable from '@/components/ShopsTable.vue';
import Stat from '@/components/Stat.vue';
import { cents, money, number, percent, share } from '@/lib/format';

const props = defineProps({
    range: { type: Object, required: true },
    shopId: { type: Number, default: null },
    shops: { type: Array, required: true },
    summary: { type: Object, required: true },
    receivables: { type: Object, required: true },
    today: { type: Object, required: true },
    // الخادم يحذف الأيام/الأشهر التي لم تأتِ بعد
    timeline: { type: Object, required: true },
    byShop: { type: Object, default: null },
    latest: { type: Array, required: true },
});

const subtitle = computed(() =>
    props.shopId ? (props.shops.find((shop) => shop.id === props.shopId)?.name ?? '') : 'كل المحلات',
);

const filters = computed(() => ({ shop_id: props.shopId ? String(props.shopId) : '' }));

const margin = computed(() => share(props.summary.gross_profit, props.summary.sales));
const netMargin = computed(() => share(props.summary.net_profit, props.summary.sales));
const expenseShare = computed(() => share(props.summary.expenses, props.summary.gross_profit));
const withdrawalShare = computed(() => share(props.summary.withdrawals, props.summary.net_profit));

const salesHint = computed(() => {
    const count = props.summary.invoices_count;
    return `${number(count)} فاتورة` + (count > 0 ? ` · متوسط الفاتورة ${money(props.summary.sales / count)}` : '');
});
const grossHint = computed(() =>
    margin.value !== null ? `هامش الربح ${percent(margin.value)} من المبيعات` : 'بعد خصم تكلفة البضاعة',
);
const expensesHint = computed(
    () =>
        (expenseShare.value !== null ? `${percent(expenseShare.value)} من الربح الإجمالي · ` : '') +
        (props.shopId ? 'مع حصة المحل من العامة' : 'تشمل العامة'),
);
const withdrawalsHint = computed(() =>
    withdrawalShare.value !== null ? `${percent(withdrawalShare.value)} من صافي الربح` : 'لا تُحسب من المصاريف',
);

const points = computed(() => props.timeline.points ?? []);
const hasSales = computed(() => points.value.some((point) => Number(point.sales) > 0));
const unitLabel = computed(() => (props.timeline.unit === 'month' ? 'الشهرية' : 'اليومية'));

// "2026-12-22" → "12/22"
const monthDay = (ymd) => ymd.slice(5).replace('-', '/');

// أفضل يوم/شهر ومتوسط المبيعات خلال ما مضى من الفترة (الحساب بالسنت)
const chartStats = computed(() => {
    if (!hasSales.value) return [];
    const best = points.value.reduce((top, point) => (cents(point.sales) > cents(top.sales) ? point : top));
    const total = points.value.reduce((sum, point) => sum + cents(point.sales), 0);
    const monthly = props.timeline.unit === 'month';
    return [
        { label: monthly ? 'أفضل شهر' : 'أفضل يوم', value: best.sales, note: best.label },
        { label: monthly ? 'المتوسط الشهري' : 'المتوسط اليومي', value: Math.round(total / points.value.length) / 100, note: null },
    ];
});

</script>

<template>
    <Head title="لوحة التحكم" />

    <!-- الواجهة: العنوان وصافي الربح وأرقام اليوم -->
    <section class="relative isolate mb-6 overflow-hidden rounded-3xl bg-linear-to-bl from-aubergine-700 to-aubergine-950 text-white shadow-raised">
        <img src="/brand/mark-light.svg" alt="" class="pointer-events-none absolute end-1/3 -bottom-24 -z-10 h-80 w-80 opacity-[0.05]" />

        <div class="flex flex-wrap items-center justify-between gap-4 border-b border-white/10 px-5 py-4 sm:px-8">
            <div>
                <h1 class="text-2xl font-bold text-white!">لوحة التحكم</h1>
                <p class="mt-1 text-sm text-aubergine-200">{{ subtitle }} · {{ range.label }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Link :href="route('reports', range.query)" class="btn bg-white/10 text-white ring-1 ring-white/15 ring-inset hover:bg-white/20">
                    <Icon name="chart" class="h-4 w-4" /> التقارير
                </Link>
                <Link :href="route('invoices.create')" class="btn btn-accent"><Icon name="plus" class="h-4 w-4" /> فاتورة جديدة</Link>
            </div>
        </div>

        <div class="grid gap-6 px-5 py-6 sm:px-8 sm:py-7 lg:grid-cols-[1fr_auto] lg:items-center">
            <div>
                <div class="flex items-center gap-2 text-sm font-medium text-aubergine-200">
                    <Icon name="wallet" class="h-4.5 w-4.5 text-apricot-300" /> صافي الربح
                </div>
                <div class="mt-3 text-4xl leading-none font-semibold tracking-tight sm:text-6xl" :class="summary.net_profit < 0 ? 'text-loss-200' : 'text-white'">
                    <Money :value="summary.net_profit" />
                </div>
                <div class="mt-5 flex flex-wrap gap-2 text-xs">
                    <span v-if="netMargin !== null" class="rounded-full bg-white/10 px-3 py-1.5 text-aubergine-100">
                        <bdi dir="ltr" class="font-semibold text-white">{{ percent(netMargin) }}</bdi> من المبيعات
                    </span>
                    <span v-if="!shopId" class="rounded-full bg-white/10 px-3 py-1.5 text-aubergine-100">
                        المتبقي بعد السحوبات
                        <Money :value="summary.balance" class="ms-1 font-semibold" :class="summary.balance < 0 ? 'text-loss-200' : 'text-white'" />
                    </span>
                </div>
            </div>

            <div class="rounded-2xl bg-white/8 p-4 ring-1 ring-white/10 ring-inset sm:p-5 lg:min-w-md">
                <div class="flex items-center justify-between gap-4">
                    <h2 class="flex items-center gap-2 text-sm font-semibold text-white!">
                        <span class="h-2 w-2 rounded-full bg-apricot-400" aria-hidden="true"></span> اليوم
                    </h2>
                    <Link
                        :href="route('invoices.index', { period: 'today', ...(filters.shop_id ? { shop_id: filters.shop_id } : {}) })"
                        class="inline-flex items-center gap-1 rounded-lg text-xs font-medium text-apricot-300 hover:text-apricot-200"
                    >
                        فواتير اليوم <Icon name="chevron-left" class="h-3.5 w-3.5" />
                    </Link>
                </div>
                <dl class="mt-4 grid grid-cols-3 divide-x divide-white/10">
                    <div class="pe-3">
                        <dt class="text-xs text-aubergine-200">المبيعات</dt>
                        <dd class="mt-1.5 text-base font-semibold sm:text-xl"><Money :value="today.sales" /></dd>
                    </div>
                    <div class="px-3 sm:px-4">
                        <dt class="text-xs text-aubergine-200">الفواتير</dt>
                        <dd class="mt-1.5 text-base font-semibold tabular-nums sm:text-xl">{{ number(today.invoices_count) }}</dd>
                    </div>
                    <div class="ps-3 sm:ps-4">
                        <dt class="text-xs text-aubergine-200">الربح الإجمالي</dt>
                        <dd class="mt-1.5 text-base font-semibold sm:text-xl" :class="today.gross_profit < 0 ? 'text-loss-200' : 'text-kashani-300'">
                            <Money :value="today.gross_profit" />
                        </dd>
                    </div>
                </dl>
            </div>
        </div>
    </section>

    <PeriodFilter :range="range" :shops="shops" :filters="filters" />

    <div class="grid grid-cols-2 gap-3 sm:gap-4" :class="shopId ? 'xl:grid-cols-3' : 'xl:grid-cols-4'">
        <Stat label="المبيعات" :value="summary.sales" :hint="salesHint" icon="bag" />
        <Stat label="الربح الإجمالي" :value="summary.gross_profit" tone :meter="margin" :hint="grossHint" icon="trending" chip="green" />
        <Stat label="المصاريف" :value="summary.expenses" :meter="expenseShare" :hint="expensesHint" icon="cash" chip="apricot" />
        <Stat v-if="!shopId" label="سحوبات المالك" :value="summary.withdrawals" :meter="withdrawalShare" :hint="withdrawalsHint" icon="withdraw" />
    </div>

    <Link
        v-if="receivables.outstanding > 0"
        :href="route('installments.index')"
        class="group mt-4 flex flex-wrap items-center gap-x-8 gap-y-3 rounded-2xl border border-apricot-200 bg-apricot-50 px-4 py-4 text-sm transition-shadow hover:shadow-raised sm:px-5"
    >
        <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-apricot-400 text-aubergine-900" aria-hidden="true"><Icon name="calendar" /></span>
        <div>
            <div class="text-xs text-apricot-800">أقساط غير محصّلة</div>
            <div class="text-lg font-semibold text-aubergine-800"><Money :value="receivables.outstanding" /></div>
        </div>
        <div v-if="receivables.overdue > 0">
            <div class="text-xs text-loss-700">متأخر · {{ number(receivables.overdue_count) }} فاتورة</div>
            <div class="text-lg font-semibold text-loss-700"><Money :value="receivables.overdue" /></div>
        </div>
        <span class="text-xs text-apricot-800 sm:ms-auto">الأرباح تشمل هذه المبالغ وإن لم تُقبض بعد</span>
        <Icon name="chevron-left" class="h-4 w-4 text-apricot-700 transition-transform group-hover:-translate-x-1 max-sm:hidden" />
    </Link>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <section class="card xl:col-span-2">
            <div class="card-header">
                <h2 class="card-title"><Icon name="chart" /> المبيعات {{ unitLabel }}</h2>
                <span class="card-meta">{{ range.label }}</span>
            </div>
            <div v-if="hasSales" class="card-body">
                <dl class="mb-6 flex flex-wrap gap-x-10 gap-y-3">
                    <div v-for="stat in chartStats" :key="stat.label">
                        <dt class="text-xs text-aubergine-500">
                            {{ stat.label }} <bdi v-if="stat.note" dir="ltr" class="tabular-nums">({{ stat.note }})</bdi>
                        </dt>
                        <dd class="mt-1 text-xl font-semibold text-aubergine-800"><Money :value="stat.value" /></dd>
                    </div>
                </dl>
                <BarChart :points="points" :unit="timeline.unit" height-class="h-72" />
                <details class="mt-4 text-sm">
                    <summary class="cursor-pointer text-aubergine-500 hover:text-aubergine-700">عرض الأرقام كجدول</summary>
                    <div class="mt-3 max-h-72 overflow-y-auto rounded-xl border border-aubergine-100">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>{{ timeline.unit === 'month' ? 'الشهر' : 'اليوم' }}</th>
                                    <th class="num">المبيعات</th>
                                    <th class="num">الربح</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="point in [...points].reverse()" :key="point.key">
                                    <td class="tabular-nums">{{ point.key }}</td>
                                    <td class="num"><Money :value="point.sales" /></td>
                                    <td class="num"><Money :value="point.profit" /></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </details>
            </div>
            <EmptyState v-else title="لا توجد مبيعات في هذه الفترة" icon="chart" />
        </section>

        <ProfitFlow :summary="summary" />
    </div>

    <section v-if="byShop" class="card mt-6 overflow-hidden">
        <div class="card-header">
            <h2 class="card-title"><Icon name="shop" /> أرباح المحلات</h2>
            <span class="card-meta">{{ range.label }}</span>
        </div>
        <ShopsTable :by-shop="byShop" :range="range" />
    </section>

    <section class="card mt-6 overflow-hidden">
        <div class="card-header">
            <h2 class="card-title"><Icon name="invoice" /> آخر الفواتير</h2>
            <Link :href="route('invoices.index')" class="card-link">الكل <Icon name="chevron-left" class="h-3.5 w-3.5" /></Link>
        </div>
        <div v-if="latest.length" class="grid gap-3 p-4 sm:grid-cols-2 sm:p-5 xl:grid-cols-3">
            <Link
                v-for="invoice in latest"
                :key="invoice.id"
                :href="route('invoices.show', invoice.id)"
                class="flex items-center gap-3 rounded-xl border border-aubergine-100 px-4 py-3 transition hover:border-aubergine-300 hover:bg-aubergine-50/45"
            >
                <span class="icon-chip h-9 w-9 max-sm:hidden" aria-hidden="true"><Icon name="invoice" class="h-4.5 w-4.5" /></span>
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2 text-sm font-semibold text-aubergine-800 tabular-nums">
                        {{ invoice.number }}
                        <span v-if="invoice.cancelled" class="badge badge-red">ملغاة</span>
                    </div>
                    <div class="mt-0.5 truncate text-xs text-aubergine-500">
                        <bdi>{{ invoice.shop }}</bdi> · <bdi>{{ invoice.seller }}</bdi> ·
                        <bdi dir="ltr" class="tabular-nums">{{ monthDay(invoice.invoice_date) }}</bdi>
                    </div>
                </div>
                <Money
                    :value="invoice.total"
                    class="text-sm font-semibold"
                    :class="invoice.cancelled ? 'text-aubergine-400 line-through' : 'text-aubergine-800'"
                />
            </Link>
        </div>
        <EmptyState v-else title="لا توجد فواتير بعد" />
    </section>
</template>
