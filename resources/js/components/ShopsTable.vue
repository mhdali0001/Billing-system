<script setup>
// جدول أرباح المحلات. byShop: { rows, general_expenses, salaries } · range: ناتج DateRange::toArray()
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { cents, number } from '@/lib/format';
import EmptyState from './EmptyState.vue';
import Money from './Money.vue';

const props = defineProps({
    byShop: { type: Object, required: true },
    range: { type: Object, required: true },
});

const rows = computed(() => props.byShop.rows ?? []);
const general = computed(() => Number(props.byShop.general_expenses) || 0);
const salaries = computed(() => Number(props.byShop.salaries) || 0);

// المجاميع بالسنت حتى لا تظهر فروق الفاصلة العائمة
const totals = computed(() => {
    const sum = (key) => rows.value.reduce((total, row) => total + cents(row[key]), 0);
    const grossProfit = sum('gross_profit');
    const commissions = sum('commissions');
    const expenses = sum('expenses') + cents(general.value);
    const withdrawals = sum('withdrawals');
    const allSalaries = sum('salaries') + cents(salaries.value);
    const netProfit = grossProfit - commissions - allSalaries - expenses;

    return {
        invoices_count: rows.value.reduce((total, row) => total + (Number(row.invoices_count) || 0), 0),
        sales: sum('sales') / 100,
        gross_profit: grossProfit / 100,
        commissions: commissions / 100,
        salaries: allSalaries / 100,
        expenses: expenses / 100,
        net_profit: netProfit / 100,
        withdrawals: withdrawals / 100,
        balance: (netProfit - withdrawals) / 100,
    };
});
</script>

<template>
    <EmptyState v-if="rows.length === 0" title="لا توجد محلات بعد" icon="shop">
        <Link :href="route('shops.create')" class="btn btn-primary mt-3">إنشاء محل</Link>
    </EmptyState>
    <div v-else class="overflow-x-auto">
        <table class="data-table stack">
            <thead>
                <tr>
                    <th>المحل</th>
                    <th class="num">الفواتير</th>
                    <th class="num">المبيعات</th>
                    <th class="num">الربح الإجمالي</th>
                    <th class="num">العمولات</th>
                    <th class="num">الرواتب</th>
                    <th class="num">المصاريف</th>
                    <th class="num">صافي الربح</th>
                    <th class="num">سحوبات المالك</th>
                    <th class="num">المتبقي</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in rows" :key="row.shop.id">
                    <td class="whitespace-nowrap">
                        <Link
                            :href="route('shops.show', { shop: row.shop.id, ...range.query })"
                            class="font-semibold text-aubergine-700 hover:underline"
                            >{{ row.shop.name }}</Link
                        >
                        <span v-if="!row.shop.is_active" class="badge badge-gray ms-1">معطّل</span>
                    </td>
                    <td data-label="الفواتير" class="num">{{ number(row.invoices_count) }}</td>
                    <td data-label="المبيعات" class="num"><Money :value="row.sales" /></td>
                    <td data-label="الربح الإجمالي" class="num"><Money :value="row.gross_profit" /></td>
                    <td data-label="العمولات" class="num text-aubergine-600"><Money :value="row.commissions" /></td>
                    <td data-label="الرواتب" class="num text-aubergine-600"><Money :value="row.salaries" /></td>
                    <td data-label="المصاريف" class="num text-aubergine-600"><Money :value="row.expenses" /></td>
                    <td data-label="صافي الربح" class="num font-semibold"><Money :value="row.net_profit" tone /></td>
                    <td data-label="سحوبات المالك" class="num text-aubergine-600"><Money :value="row.withdrawals" /></td>
                    <td data-label="المتبقي" class="num font-semibold"><Money :value="row.balance" tone /></td>
                </tr>
                <tr v-if="general > 0">
                    <td class="whitespace-nowrap text-aubergine-600">
                        مصاريف عامة <span class="hidden text-xs text-aubergine-400 sm:inline">(غير مرتبطة بمحل)</span>
                    </td>
                    <td data-label="الفواتير" class="num text-aubergine-400 max-sm:hidden">—</td>
                    <td data-label="المبيعات" class="num text-aubergine-400 max-sm:hidden">—</td>
                    <td data-label="الربح الإجمالي" class="num text-aubergine-400 max-sm:hidden">—</td>
                    <td data-label="العمولات" class="num text-aubergine-400 max-sm:hidden">—</td>
                    <td class="num text-aubergine-400 max-sm:hidden">—</td>
                    <td data-label="المصاريف" class="num text-aubergine-600"><Money :value="general" /></td>
                    <td data-label="صافي الربح" class="num"><Money :value="-general" tone /></td>
                    <td data-label="سحوبات المالك" class="num text-aubergine-400 max-sm:hidden">—</td>
                    <td data-label="المتبقي" class="num"><Money :value="-general" tone /></td>
                </tr>
                <tr v-if="salaries > 0">
                    <td class="whitespace-nowrap text-aubergine-600">رواتب البائعين</td>
                    <td v-for="n in 6" :key="n" class="num text-aubergine-400 max-sm:hidden">—</td>
                    <td data-label="صافي الربح" class="num"><Money :value="-salaries" tone /></td>
                    <td class="num text-aubergine-400 max-sm:hidden">—</td>
                    <td data-label="المتبقي" class="num"><Money :value="-salaries" tone /></td>
                </tr>
            </tbody>
            <tfoot>
                <tr>
                    <td>المجموع</td>
                    <td data-label="الفواتير" class="num">{{ number(totals.invoices_count) }}</td>
                    <td data-label="المبيعات" class="num"><Money :value="totals.sales" /></td>
                    <td data-label="الربح الإجمالي" class="num"><Money :value="totals.gross_profit" /></td>
                    <td data-label="العمولات" class="num"><Money :value="totals.commissions" /></td>
                    <td data-label="الرواتب" class="num"><Money :value="totals.salaries" /></td>
                    <td data-label="المصاريف" class="num"><Money :value="totals.expenses" /></td>
                    <td data-label="صافي الربح" class="num"><Money :value="totals.net_profit" tone /></td>
                    <td data-label="سحوبات المالك" class="num"><Money :value="totals.withdrawals" /></td>
                    <td data-label="المتبقي" class="num"><Money :value="totals.balance" tone /></td>
                </tr>
            </tfoot>
        </table>
    </div>
</template>
