<script setup>
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import EmptyState from '@/components/EmptyState.vue';
import Icon from '@/components/Icon.vue';
import Money from '@/components/Money.vue';
import PageHeader from '@/components/PageHeader.vue';
import PeriodFilter from '@/components/PeriodFilter.vue';
import ShopsTable from '@/components/ShopsTable.vue';
import Stat from '@/components/Stat.vue';
import { cents, money, number, quantity } from '@/lib/format';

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

const expensesTotal = computed(() => props.categories.reduce((total, row) => total + cents(row.total), 0) / 100);
const categoryRows = computed(() =>
    props.categories.map((row) => {
        const percent = expensesTotal.value > 0 ? (Number(row.total) / expensesTotal.value) * 100 : 0;
        return { ...row, percent, width: `${Math.round(percent * 10) / 10}%`, label: `${percent.toFixed(1)}%` };
    }),
);

const average = (row) => (row.invoices_count ? Number(row.sales) / row.invoices_count : 0);

const print = () => window.print();
</script>

<template>
    <Head title="التقارير" />

    <PageHeader title="التقارير" :subtitle="range.label">
        <button type="button" class="btn btn-secondary" @click="print"><Icon name="printer" class="h-4 w-4" /> طباعة</button>
    </PageHeader>

    <PeriodFilter :range="range" :shops="shops" :filters="filters" />

    <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        <Stat label="المبيعات" :value="summary.sales" :hint="`${number(summary.invoices_count)} فاتورة · خصومات ${money(summary.discounts)}`" icon="bag" />
        <Stat label="الربح الإجمالي" :value="summary.gross_profit" tone :hint="`تكلفة البضاعة ${money(summary.cost)}`" icon="trending" chip="green" />
        <Stat label="صافي الربح" :value="summary.net_profit" tone :hint="`بعد العمولات ${money(summary.commissions)} والرواتب ${money(summary.salaries)} والمصاريف ${money(summary.expenses)}`" icon="wallet" chip="solid" />
        <Stat label="المتبقي بعد السحوبات" :value="summary.balance" tone :hint="`السحوبات ${money(summary.withdrawals)}`" icon="withdraw" chip="apricot" />
    </div>

    <p v-if="receivables.outstanding > 0" class="alert alert-warning mt-6">
        <span>
            أقساط غير محصّلة حتى اليوم: <bdi dir="ltr" class="font-semibold">{{ money(receivables.outstanding) }}</bdi>،
            منها متأخر <bdi dir="ltr" class="font-semibold">{{ money(receivables.overdue) }}</bdi>. الأرباح أعلاه تشمل مبالغ لم تُقبض بعد.
        </span>
    </p>

    <section class="card mt-6 overflow-hidden">
        <div class="card-header"><h2 class="card-title"><Icon name="shop" /> أرباح المحلات</h2></div>
        <ShopsTable :by-shop="byShop" :range="range" />
    </section>

    <div class="mt-6 grid gap-6 xl:grid-cols-2">
        <section class="card overflow-hidden">
            <div class="card-header"><h2 class="card-title"><Icon name="users" /> أداء البائعين</h2></div>
            <EmptyState v-if="sellers.length === 0" title="لا توجد مبيعات في هذه الفترة" icon="users" />
            <div v-else class="overflow-x-auto">
                <table class="data-table">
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
                            <td class="font-medium whitespace-nowrap">{{ row.user?.name ?? '—' }}</td>
                            <td class="num">{{ number(row.invoices_count) }}</td>
                            <td class="num"><Money :value="row.sales" /></td>
                            <td class="num"><Money :value="row.profit" tone /></td>
                            <td class="num text-aubergine-600"><Money :value="row.commission" /></td>
                            <td class="num hidden text-aubergine-600 sm:table-cell"><Money :value="average(row)" /></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card overflow-hidden">
            <div class="card-header"><h2 class="card-title"><Icon name="cash" /> المصاريف حسب النوع</h2></div>
            <EmptyState v-if="categories.length === 0" title="لا توجد مصاريف في هذه الفترة" icon="cash" />
            <div v-else class="overflow-x-auto">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>النوع</th>
                            <th class="num">المبلغ</th>
                            <th class="num">النسبة</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in categoryRows" :key="row.name">
                            <td class="font-medium">{{ row.name }}</td>
                            <td class="num"><Money :value="row.total" /></td>
                            <td class="num text-aubergine-600">
                                <div class="flex items-center justify-end gap-2">
                                    <span class="hidden h-1.5 w-20 overflow-hidden rounded-full bg-aubergine-100 sm:block" aria-hidden="true">
                                        <span class="block h-full rounded-full bg-chart" :style="{ width: row.width }"></span>
                                    </span>
                                    <span dir="ltr" class="w-12 text-end">{{ row.label }}</span>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td>المجموع</td>
                            <td class="num"><Money :value="expensesTotal" /></td>
                            <td class="num">100%</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>
    </div>

    <section class="card mt-6 overflow-hidden">
        <div class="card-header">
            <h2 class="card-title"><Icon name="tag" /> المنتجات الأكثر مبيعاً</h2>
            <span class="card-meta">حسب اسم المنتج المكتوب في الفاتورة · الأرقام قبل خصم الفاتورة</span>
        </div>
        <EmptyState v-if="products.length === 0" title="لا توجد مبيعات في هذه الفترة" icon="tag" />
        <div v-else class="overflow-x-auto">
            <table class="data-table">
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
                        <td class="hidden text-aubergine-400 tabular-nums sm:table-cell">{{ index + 1 }}</td>
                        <td class="min-w-36">
                            <div class="font-medium">{{ row.product_name }}</div>
                            <!-- على الجوال: الكمية تحت اسم المنتج بدل عمود منفصل -->
                            <div class="mt-0.5 text-xs text-aubergine-500 sm:hidden">
                                الكمية <bdi dir="ltr">{{ quantity(row.quantity) }}</bdi>
                            </div>
                        </td>
                        <td class="num hidden sm:table-cell">{{ quantity(row.quantity) }}</td>
                        <td class="num"><Money :value="row.sales" /></td>
                        <td class="num"><Money :value="row.profit" tone /></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</template>
