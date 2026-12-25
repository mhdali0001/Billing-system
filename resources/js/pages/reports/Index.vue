<script setup>
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import EmptyState from '@/components/EmptyState.vue';
import Icon from '@/components/Icon.vue';
import Money from '@/components/Money.vue';
import PeriodFilter from '@/components/PeriodFilter.vue';
import ProfitFlow from '@/components/ProfitFlow.vue';
import ShopsTable from '@/components/ShopsTable.vue';
import { cents, money, number, percent, quantity, share } from '@/lib/format';

const props = defineProps({
    range: { type: Object, required: true },
    shopId: { type: Number, default: null },
    shops: { type: Array, required: true },
    summary: { type: Object, required: true },
    receivables: { type: Object, required: true },
    byShop: { type: Object, required: true },
    sellers: { type: Array, required: true },
    products: { type: Array, required: true },
    categories: { type: Array, required: true },
});

const filters = computed(() => ({ shop_id: props.shopId ? String(props.shopId) : '' }));

const shopName = computed(() => props.shops.find((shop) => shop.id === props.shopId)?.name ?? 'كل المحلات');

const expensesTotal = computed(() => props.categories.reduce((total, row) => total + cents(row.total), 0) / 100);
const categoryRows = computed(() =>
    props.categories.map((row) => {
        const part = share(Number(row.total), expensesTotal.value) ?? 0;
        return { ...row, width: `${part}%`, label: percent(part) };
    }),
);

const average = (row) => (row.invoices_count ? Number(row.sales) / row.invoices_count : 0);

// عرض شريط كل بائع/منتج نسبةً إلى الأعلى مبيعاً
const bar = (rows, row) => `${share(Number(row.sales), Math.max(...rows.map((r) => Number(r.sales)))) ?? 0}%`;

// أرقام الواجهة العلوية، ولكل رقم سطر توضيح
const headline = computed(() => {
    const s = props.summary;
    const margin = (value) => {
        const part = share(value, s.sales);
        return part === null ? null : { text: 'من المبيعات', value: percent(part) };
    };
    return [
        { label: 'المبيعات', value: s.sales, note: { text: 'فاتورة', value: number(s.invoices_count) } },
        { label: 'الربح الإجمالي', value: s.gross_profit, note: margin(s.gross_profit) },
        { label: 'صافي الربح', value: s.net_profit, note: margin(s.net_profit) },
        ...(props.shopId ? [] : [{ label: 'المتبقي بعد السحوبات', value: s.balance, note: { text: 'سحوبات المالك', value: money(s.withdrawals), after: true } }]),
    ];
});

const print = () => window.print();
</script>

<template>
    <Head title="التقارير" />

    <!-- print-color-adjust موروثة: تحفظ خلفية الواجهة والأشرطة عند الطباعة -->
    <div class="[-webkit-print-color-adjust:exact] [print-color-adjust:exact]">
    <section class="mb-6 overflow-hidden rounded-3xl bg-linear-to-bl from-aubergine-700 to-aubergine-950 text-white shadow-raised">
        <div class="flex flex-wrap items-center justify-between gap-4 border-b border-white/10 px-5 py-4 sm:px-8">
            <div>
                <h1 class="text-2xl font-bold text-white!">التقارير</h1>
                <p class="mt-1 text-sm text-aubergine-200">{{ shopName }} · {{ range.label }}</p>
            </div>
            <button type="button" class="no-print btn btn-accent" @click="print"><Icon name="printer" class="h-4 w-4" /> طباعة</button>
        </div>
        <dl class="grid gap-px bg-white/10" :class="shopId ? 'grid-cols-1 sm:grid-cols-3' : 'grid-cols-2 xl:grid-cols-4'">
            <div v-for="item in headline" :key="item.label" class="bg-aubergine-800 px-5 py-5 sm:px-8">
                <dt class="text-xs font-medium text-aubergine-200 sm:text-sm">{{ item.label }}</dt>
                <dd class="mt-2 text-xl font-semibold tracking-tight sm:text-3xl" :class="item.value < 0 ? 'text-loss-200' : 'text-white'">
                    <Money :value="item.value" />
                </dd>
                <dd v-if="item.note" class="mt-2 text-xs text-aubergine-200">
                    <template v-if="item.note.after">{{ item.note.text }} <bdi dir="ltr">{{ item.note.value }}</bdi></template>
                    <template v-else><bdi dir="ltr">{{ item.note.value }}</bdi> {{ item.note.text }}</template>
                </dd>
            </div>
        </dl>
    </section>

    <PeriodFilter :range="range" :shops="shops" :filters="filters" />

    <p v-if="receivables.outstanding > 0" class="alert alert-warning mb-6">
        <Icon name="info" />
        <span>
            أقساط غير محصّلة حتى اليوم: <bdi dir="ltr" class="font-semibold">{{ money(receivables.outstanding) }}</bdi>،
            منها متأخر <bdi dir="ltr" class="font-semibold">{{ money(receivables.overdue) }}</bdi>. الأرباح تشمل مبالغ لم تُقبض بعد.
        </span>
    </p>

    <div class="grid items-start gap-6 xl:grid-cols-2">
        <ProfitFlow :summary="summary" :shop="!!shopId" />

        <section class="card overflow-hidden">
            <div class="card-header">
                <h2 class="card-title"><Icon name="cash" /> المصاريف حسب النوع<span v-if="shopId" class="text-xs font-normal text-aubergine-500">(المباشرة فقط)</span></h2>
                <span v-if="categories.length" class="text-base font-semibold text-aubergine-800"><Money :value="expensesTotal" /></span>
            </div>
            <EmptyState v-if="categories.length === 0" title="لا توجد مصاريف في هذه الفترة" icon="cash" />
            <ul v-else class="card-body space-y-5">
                <li v-for="row in categoryRows" :key="row.name">
                    <div class="flex items-baseline justify-between gap-3 text-sm">
                        <span class="font-medium text-aubergine-800">{{ row.name }}</span>
                        <span class="flex items-baseline gap-3">
                            <bdi dir="ltr" class="text-xs text-aubergine-500 tabular-nums">{{ row.label }}</bdi>
                            <Money :value="row.total" class="font-semibold text-aubergine-800" />
                        </span>
                    </div>
                    <div class="mt-2 h-2 overflow-hidden rounded-full bg-aubergine-50" aria-hidden="true">
                        <div class="h-full rounded-full bg-chart" :style="{ width: row.width }"></div>
                    </div>
                </li>
            </ul>
        </section>
    </div>

    <section class="card mt-6 overflow-hidden">
        <div class="card-header"><h2 class="card-title"><Icon name="shop" /> أرباح المحلات</h2></div>
        <ShopsTable :by-shop="byShop" :range="range" />
    </section>

    <section class="card mt-6 overflow-hidden">
            <div class="card-header"><h2 class="card-title"><Icon name="users" /> أداء البائعين</h2></div>
            <EmptyState v-if="sellers.length === 0" title="لا توجد مبيعات في هذه الفترة" icon="users" />
            <div v-else class="overflow-x-auto">
                <table class="data-table stack">
                    <thead>
                        <tr>
                            <th>البائع</th>
                            <th class="num">الفواتير</th>
                            <th class="num">المبيعات</th>
                            <th class="num">الربح</th>
                            <th class="num">العمولة</th>
                            <th class="num hidden sm:table-cell">متوسط الفاتورة</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(row, index) in sellers" :key="row.user?.id ?? `none-${index}`">
                            <td class="min-w-36 whitespace-nowrap">
                                <div class="font-medium">{{ row.user?.name ?? '—' }}</div>
                                <div class="mt-1.5 h-1.5 max-w-56 rounded-full bg-aubergine-50" aria-hidden="true">
                                    <div class="h-full rounded-full bg-chart" :style="{ width: bar(sellers, row) }"></div>
                                </div>
                            </td>
                            <td data-label="الفواتير" class="num">{{ number(row.invoices_count) }}</td>
                            <td data-label="المبيعات" class="num"><Money :value="row.sales" /></td>
                            <td data-label="الربح" class="num"><Money :value="row.profit" tone /></td>
                            <td data-label="العمولة" class="num text-aubergine-600"><Money :value="row.commission" /></td>
                            <td class="num hidden text-aubergine-600 sm:table-cell"><Money :value="average(row)" /></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

    <section class="card mt-6 overflow-hidden">
        <div class="card-header">
            <h2 class="card-title"><Icon name="tag" /> المنتجات الأكثر مبيعاً</h2>
            <span class="card-meta">حسب اسم المنتج المكتوب في الفاتورة · الأرقام قبل خصم الفاتورة</span>
        </div>
        <EmptyState v-if="products.length === 0" title="لا توجد مبيعات في هذه الفترة" icon="tag" />
        <div v-else class="overflow-x-auto">
            <table class="data-table stack">
                <thead>
                    <tr>
                        <th class="hidden w-10 sm:table-cell">#</th>
                        <th>المنتج</th>
                        <th class="num hidden sm:table-cell">الكمية</th>
                        <th class="num">المبيعات</th>
                        <th class="num">الربح</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(row, index) in products" :key="row.product_name">
                        <td class="hidden sm:table-cell">
                            <span
                                class="flex h-6 w-6 items-center justify-center rounded-full text-xs font-semibold tabular-nums"
                                :class="index < 3 ? 'bg-apricot-400 text-aubergine-900' : 'bg-aubergine-50 text-aubergine-500'"
                                >{{ index + 1 }}</span
                            >
                        </td>
                        <td class="min-w-36">
                            <div class="font-medium">{{ row.product_name }}</div>
                            <div class="mt-1.5 h-1.5 max-w-56 rounded-full bg-aubergine-50" aria-hidden="true">
                                <div class="h-full rounded-full bg-chart" :style="{ width: bar(products, row) }"></div>
                            </div>
                            <!-- على الجوال: الكمية تحت اسم المنتج بدل عمود منفصل -->
                            <div class="mt-0.5 text-xs text-aubergine-500 sm:hidden">
                                الكمية <bdi dir="ltr">{{ quantity(row.quantity) }}</bdi>
                            </div>
                        </td>
                        <td class="num hidden sm:table-cell">{{ quantity(row.quantity) }}</td>
                        <td data-label="المبيعات" class="num"><Money :value="row.sales" /></td>
                        <td data-label="الربح" class="num"><Money :value="row.profit" tone /></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
    </div>
</template>
