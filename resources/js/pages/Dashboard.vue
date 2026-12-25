<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import BarChart from '@/components/BarChart.vue';
import EmptyState from '@/components/EmptyState.vue';
import Icon from '@/components/Icon.vue';
import Money from '@/components/Money.vue';
import PageHeader from '@/components/PageHeader.vue';
import PeriodFilter from '@/components/PeriodFilter.vue';
import ShopsTable from '@/components/ShopsTable.vue';
import Stat from '@/components/Stat.vue';
import { money, number, percent, share } from '@/lib/format';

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
        (props.shopId ? 'مصاريف هذا المحل' : 'تشمل العامة'),
);
const withdrawalsHint = computed(() =>
    withdrawalShare.value !== null ? `${percent(withdrawalShare.value)} من صافي الربح` : 'لا تُحسب من المصاريف',
);

const points = computed(() => props.timeline.points ?? []);
const hasSales = computed(() => points.value.some((point) => Number(point.sales) > 0));
const unitLabel = computed(() => (props.timeline.unit === 'month' ? 'الشهرية' : 'اليومية'));

// "2026-12-22" → "12/22"
const monthDay = (ymd) => ymd.slice(5).replace('-', '/');
</script>

<template>
    <Head title="لوحة التحكم" />

    <PageHeader title="لوحة التحكم" :subtitle="subtitle">
        <Link :href="route('reports', range.query)" class="btn btn-secondary"><Icon name="chart" class="h-4 w-4" /> التقارير</Link>
        <Link :href="route('invoices.create')" class="btn btn-primary"><Icon name="plus" class="h-4 w-4" /> فاتورة جديدة</Link>
    </PageHeader>

    <PeriodFilter :range="range" :shops="shops" :filters="filters" />

    <!-- اليوم -->
    <section class="card mb-6 flex flex-wrap items-center gap-x-8 gap-y-3 px-5 py-4 sm:px-6" aria-label="أرقام اليوم">
        <div class="flex items-center gap-3">
            <span class="icon-chip icon-chip-apricot h-9 w-9" aria-hidden="true"><Icon name="calendar" class="h-[18px] w-[18px]" /></span>
            <div>
                <div class="text-sm font-semibold text-aubergine-800">اليوم</div>
                <div class="text-xs text-aubergine-500">حتى هذه اللحظة</div>
            </div>
        </div>
        <div class="hidden h-9 w-px bg-aubergine-100 sm:block" aria-hidden="true"></div>
        <!-- على الجوال: سطر كامل بثلاثة أعمدة متساوية تحت العنوان، ورابط «فواتير اليوم» بجانب العنوان -->
        <dl class="grid grid-cols-3 gap-3 text-sm max-sm:order-2 max-sm:basis-full sm:flex sm:flex-1 sm:flex-wrap sm:gap-x-10 sm:gap-y-3">
            <div>
                <dt class="text-xs text-aubergine-500">المبيعات</dt>
                <dd class="mt-0.5 text-base font-semibold text-aubergine-800"><Money :value="today.sales" /></dd>
            </div>
            <div>
                <dt class="text-xs text-aubergine-500">الفواتير</dt>
                <dd class="mt-0.5 text-base font-semibold text-aubergine-800 tabular-nums">{{ number(today.invoices_count) }}</dd>
            </div>
            <div>
                <dt class="text-xs text-aubergine-500">الربح الإجمالي</dt>
                <dd class="mt-0.5 text-base font-semibold"><Money :value="today.gross_profit" tone /></dd>
            </div>
        </dl>
        <Link :href="route('invoices.index', { period: 'today', ...(filters.shop_id ? { shop_id: filters.shop_id } : {}) })" class="card-link max-sm:order-1 max-sm:ms-auto">
            فواتير اليوم <Icon name="chevron-left" class="h-3.5 w-3.5" />
        </Link>
    </section>

    <Link v-if="receivables.outstanding > 0" :href="route('installments.index')" class="card mb-6 flex flex-wrap items-center justify-between gap-3 px-5 py-4 text-sm">
        <span class="font-semibold text-aubergine-800">أقساط غير محصّلة: <Money :value="receivables.outstanding" /></span>
        <span v-if="receivables.overdue > 0" class="font-semibold text-loss-700">
            متأخر <Money :value="receivables.overdue" /> · {{ number(receivables.overdue_count) }} فاتورة
        </span>
        <span class="text-xs text-aubergine-500">الأرباح تشمل هذه المبالغ وإن لم تُقبض بعد</span>
    </Link>

    <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        <!-- الرقم الرئيسي: صافي الربح، مع طريقة حسابه -->
        <div class="card col-span-2 flex flex-col p-5 sm:p-6 xl:row-span-2">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <div class="text-sm font-medium text-aubergine-500">صافي الربح</div>
                    <div class="mt-2 text-4xl leading-none font-semibold tracking-tight text-aubergine-800 sm:text-5xl">
                        <Money :value="summary.net_profit" tone />
                    </div>
                </div>
                <span class="icon-chip icon-chip-solid h-11 w-11" aria-hidden="true"><Icon name="wallet" /></span>
            </div>
            <dl class="mt-6 space-y-2.5 border-t border-aubergine-100 pt-5 text-sm">
                <div class="flex justify-between">
                    <dt class="text-aubergine-600">المبيعات</dt>
                    <dd class="tabular-nums"><Money :value="summary.sales" /></dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-aubergine-600">− تكلفة البضاعة</dt>
                    <dd class="text-aubergine-600 tabular-nums"><Money :value="-summary.cost" /></dd>
                </div>
                <div class="flex justify-between border-t border-dashed border-aubergine-100 pt-2.5 font-semibold">
                    <dt>= الربح الإجمالي</dt>
                    <dd class="tabular-nums"><Money :value="summary.gross_profit" /></dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-aubergine-600">− عمولات البائعين</dt>
                    <dd class="text-aubergine-600 tabular-nums"><Money :value="-summary.commissions" /></dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-aubergine-600">− رواتب البائعين</dt>
                    <dd class="text-aubergine-600 tabular-nums"><Money :value="-summary.salaries" /></dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-aubergine-600">− المصاريف</dt>
                    <dd class="text-aubergine-600 tabular-nums"><Money :value="-summary.expenses" /></dd>
                </div>
                <div class="flex justify-between border-t border-dashed border-aubergine-100 pt-2.5 font-semibold">
                    <dt>= صافي الربح</dt>
                    <dd class="tabular-nums"><Money :value="summary.net_profit" tone /></dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-aubergine-600">− السحوبات</dt>
                    <dd class="text-aubergine-600 tabular-nums"><Money :value="-summary.withdrawals" /></dd>
                </div>
            </dl>
            <div class="mt-auto pt-4">
                <div class="flex justify-between rounded-xl bg-kils px-4 py-3 text-sm font-semibold ring-1 ring-aubergine-100/70 ring-inset">
                    <span>= المتبقي بعد السحوبات</span>
                    <span class="tabular-nums"><Money :value="summary.balance" tone /></span>
                </div>
            </div>
        </div>

        <Stat label="المبيعات" :value="summary.sales" :hint="salesHint" icon="bag" />
        <Stat label="الربح الإجمالي" :value="summary.gross_profit" tone :meter="margin" :hint="grossHint" icon="trending" chip="green" />
        <Stat label="المصاريف" :value="summary.expenses" :meter="expenseShare" :hint="expensesHint" icon="cash" chip="apricot" />
        <Stat label="السحوبات" :value="summary.withdrawals" :meter="withdrawalShare" :hint="withdrawalsHint" icon="withdraw" />
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <section class="card xl:col-span-2">
            <div class="card-header">
                <h2 class="card-title"><Icon name="chart" /> المبيعات {{ unitLabel }}</h2>
                <span class="card-meta">{{ range.label }}</span>
            </div>
            <div v-if="hasSales" class="card-body">
                <BarChart :points="points" :unit="timeline.unit" />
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

        <section class="card overflow-hidden">
            <div class="card-header">
                <h2 class="card-title"><Icon name="invoice" /> آخر الفواتير</h2>
                <Link :href="route('invoices.index')" class="card-link">الكل <Icon name="chevron-left" class="h-3.5 w-3.5" /></Link>
            </div>
            <div v-if="latest.length" class="divide-y divide-aubergine-100/60">
                <Link
                    v-for="invoice in latest"
                    :key="invoice.id"
                    :href="route('invoices.show', invoice.id)"
                    class="flex items-center justify-between gap-3 px-5 py-3.5 transition-colors hover:bg-aubergine-50/45 sm:px-6"
                >
                    <div class="min-w-0">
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
    </div>

    <section v-if="byShop" class="card mt-6 overflow-hidden">
        <div class="card-header">
            <h2 class="card-title"><Icon name="shop" /> أرباح المحلات</h2>
            <span class="card-meta">{{ range.label }}</span>
        </div>
        <ShopsTable :by-shop="byShop" :range="range" />
    </section>
</template>
