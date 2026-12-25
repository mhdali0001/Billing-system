<script setup>
import { computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import EmptyState from '@/components/EmptyState.vue';
import Icon from '@/components/Icon.vue';
import Money from '@/components/Money.vue';
import PageHeader from '@/components/PageHeader.vue';
import PeriodFilter from '@/components/PeriodFilter.vue';
import ProfitFlow from '@/components/ProfitFlow.vue';
import Stat from '@/components/Stat.vue';
import { money, number, slashDate } from '@/lib/format';

const props = defineProps({
    // { id, name, address, phone, is_active, users: [{ id, name, is_active }] }
    shop: { type: Object, required: true },
    range: { type: Object, required: true },
    summary: { type: Object, required: true },
    // أداء البائعين في الفترة: [{ user: { id, name } | null, invoices_count, sales, profit }]
    sellers: { type: Array, required: true },
    invoices: { type: Array, required: true },
    expenses: { type: Array, required: true },
    withdrawals: { type: Array, required: true },
    receivables: { type: Object, required: true },
    sypAccrued: { type: Number, default: 0 },
});

const verdict = computed(() => {
    const net = Number(props.summary.net_profit);
    if (net > 0) return { title: 'المحل رابح', box: 'border-kashani-300 bg-kashani-50 text-kashani-800', icon: 'trending' };
    if (net < 0) return { title: 'المحل خاسر', box: 'border-loss-200 bg-loss-50 text-loss-700', icon: 'alert' };
    return { title: 'لا ربح ولا خسارة', box: 'border-aubergine-200 bg-white text-aubergine-700', icon: 'info' };
});

const performance = (userId) => props.sellers.find((row) => row.user?.id === userId);

function toggle() {
    router.patch(route('shops.toggle', props.shop.id), {}, { preserveScroll: true });
}
</script>

<template>
    <Head :title="shop.name" />

    <PageHeader :title="shop.name" :back="route('shops.index')">
        <!-- رقم الهاتف معزول باتجاه LTR حتى لا تنقلب مجموعات أرقامه داخل النص العربي -->
        <template v-if="shop.address || shop.phone" #subtitle>
            <template v-if="shop.address">{{ shop.address }}</template>
            <template v-if="shop.address && shop.phone"> · </template>
            <bdi v-if="shop.phone" dir="ltr">{{ shop.phone }}</bdi>
        </template>

        <Link :href="route('shops.edit', shop.id)" class="btn btn-secondary"><Icon name="pencil" class="h-4 w-4" /> تعديل وربط البائعين</Link>
        <button type="button" class="btn btn-ghost" @click="toggle">
            <Icon name="power" class="h-4 w-4" /> {{ shop.is_active ? 'تعطيل' : 'تفعيل' }}
        </button>
    </PageHeader>

    <div v-if="!shop.is_active" class="alert alert-info mb-6">
        <Icon name="power" />
        <div>هذا المحل معطّل: لا يظهر عند إنشاء فاتورة جديدة، لكن سجلاته باقية.</div>
    </div>

    <PeriodFilter :range="range" />

    <!-- الحكم: رابح أم خاسر خلال الفترة -->
    <section class="mb-6 rounded-2xl border-2 p-5 sm:p-6" :class="verdict.box">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <Icon :name="verdict.icon" class="h-9 w-9" />
                <div>
                    <h2 class="text-xl font-bold text-current!">{{ verdict.title }}</h2>
                    <p class="text-xs">{{ range.label }}</p>
                </div>
            </div>
            <Money :value="summary.net_profit" class="text-3xl font-semibold sm:text-4xl" />
        </div>
        <p v-if="receivables.outstanding > 0" class="mt-3 text-xs">
            الربح يشمل مبيعات تقسيط؛ غير المحصّل من أقساط هذا المحل حتى اليوم <Money :value="receivables.outstanding" class="font-semibold" />.
        </p>
        <p v-if="sypAccrued > 0" class="mt-1 text-xs">
            استحق في الفترة <bdi dir="ltr" class="font-semibold">{{ number(sypAccrued) }}</bdi> ل.س رواتب لبائعي المحل، وهي تُخصم يوم سحبها لا قبله.
        </p>
    </section>

    <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        <Stat label="المبيعات" :value="summary.sales" :hint="`${number(summary.invoices_count)} فاتورة`" icon="bag" />
        <Stat label="الربح الإجمالي" :value="summary.gross_profit" tone :hint="`تكلفة البضاعة ${money(summary.cost)}`" icon="trending" chip="green" />
        <Stat
            label="صافي الربح"
            :value="summary.net_profit"
            tone
            :hint="`بعد العمولات ${money(summary.commissions)} والرواتب ${money(summary.salaries)} والمصاريف ${money(summary.expenses)}`"
            icon="wallet"
            chip="solid"
        />
        <Stat label="المتبقي بعد السحوبات" :value="summary.balance" tone :hint="`السحوبات ${money(summary.withdrawals)}`" icon="withdraw" chip="apricot" />
    </div>

    <div class="mt-6">
        <ProfitFlow :summary="summary" shop />
        <p class="mt-2 text-xs text-aubergine-500">
            راتب البائع يتوزع على المحلات حسب مبيعاته في كل منها (وإن لم يبع فبالتساوي بين محلاته)، والمصاريف العامة بالتساوي بين المحلات.
            الراتب يُحسب عند اكتمال أسبوعه أو شهره، فالحكم أدق على فترة شهر كامل أو أكثر.
        </p>
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <section class="card overflow-hidden xl:col-span-2">
            <div class="card-header">
                <h2 class="card-title"><Icon name="invoice" /> آخر الفواتير</h2>
                <Link :href="route('invoices.index', { shop_id: shop.id, ...range.query })" class="card-link">
                    كل فواتير المحل <Icon name="chevron-left" class="h-3.5 w-3.5" />
                </Link>
            </div>
            <EmptyState v-if="invoices.length === 0" title="لا توجد فواتير في هذه الفترة" />
            <div v-else class="overflow-x-auto">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>الرقم</th>
                            <th class="hidden sm:table-cell">التاريخ</th>
                            <th class="hidden sm:table-cell">البائع</th>
                            <th class="num">الإجمالي</th>
                            <th class="num">الربح</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="invoice in invoices" :key="invoice.id" :class="{ 'opacity-60': invoice.cancelled }">
                            <td class="whitespace-nowrap">
                                <Link :href="route('invoices.show', invoice.id)" class="font-semibold text-aubergine-700 tabular-nums hover:underline">{{ invoice.number }}</Link>
                                <span v-if="invoice.cancelled" class="badge badge-red ms-1">ملغاة</span>
                                <!-- على الجوال: التاريخ والبائع تحت الرقم بدل عمودين -->
                                <div class="mt-0.5 text-xs text-aubergine-500 sm:hidden">
                                    <bdi dir="ltr" class="tabular-nums">{{ slashDate(invoice.invoice_date) }}</bdi> · <bdi>{{ invoice.seller }}</bdi>
                                </div>
                            </td>
                            <td class="hidden text-aubergine-600 tabular-nums whitespace-nowrap sm:table-cell">{{ invoice.invoice_date }}</td>
                            <td class="hidden whitespace-nowrap sm:table-cell">{{ invoice.seller }}</td>
                            <td class="num font-semibold"><Money :value="invoice.total" /></td>
                            <td class="num"><Money :value="invoice.profit" tone /></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card self-start overflow-hidden">
            <div class="card-header">
                <h2 class="card-title"><Icon name="users" /> البائعون</h2>
                <span class="badge badge-gray">{{ shop.users.length }}</span>
            </div>
            <div v-if="shop.users.length" class="divide-y divide-aubergine-100/60">
                <div v-for="seller in shop.users" :key="seller.id" class="flex items-center gap-3 px-5 py-3.5 text-sm sm:px-6">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-aubergine-100 text-sm font-semibold text-aubergine-700" aria-hidden="true">
                        {{ Array.from(seller.name.trim())[0] }}
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-1.5 font-semibold text-aubergine-800">
                            <span class="truncate">{{ seller.name }}</span>
                            <span v-if="!seller.is_active" class="badge badge-gray">معطّل</span>
                        </div>
                        <div class="text-xs text-aubergine-500">
                            {{ performance(seller.id)?.invoices_count ?? 0 }} فاتورة في الفترة<template v-if="performance(seller.id)?.commission > 0"> · عمولة <Money :value="performance(seller.id).commission" /></template>
                        </div>
                    </div>
                    <Money :value="performance(seller.id)?.sales ?? 0" class="font-semibold text-aubergine-800" />
                </div>
            </div>
            <EmptyState v-else title="لا يوجد بائعون مربوطون" icon="users">
                <Link :href="route('shops.edit', shop.id)" class="btn btn-secondary btn-sm mt-3">اربط بائعين</Link>
            </EmptyState>
        </section>
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-2">
        <section class="card overflow-hidden">
            <div class="card-header">
                <h2 class="card-title"><Icon name="cash" /> المصاريف</h2>
                <Link :href="route('expenses.create', { shop_id: shop.id })" class="btn btn-secondary btn-sm">
                    <Icon name="plus" class="h-3.5 w-3.5" /> مصروف
                </Link>
            </div>
            <EmptyState v-if="expenses.length === 0" title="لا توجد مصاريف في هذه الفترة" icon="cash" />
            <div v-else class="overflow-x-auto">
                <table class="data-table">
                    <tbody>
                        <tr v-for="expense in expenses" :key="expense.id">
                            <td class="text-aubergine-600 tabular-nums whitespace-nowrap">{{ expense.expense_date }}</td>
                            <td>
                                <span class="font-medium text-aubergine-800">{{ expense.category }}</span> <span class="text-aubergine-500">{{ expense.description }}</span>
                            </td>
                            <td class="num font-semibold"><Money :value="expense.amount" /></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card overflow-hidden">
            <div class="card-header">
                <h2 class="card-title"><Icon name="withdraw" /> السحوبات</h2>
                <Link :href="route('owner-withdrawals.create', { shop_id: shop.id })" class="btn btn-secondary btn-sm">
                    <Icon name="plus" class="h-3.5 w-3.5" /> سحب
                </Link>
            </div>
            <EmptyState v-if="withdrawals.length === 0" title="لا توجد سحوبات في هذه الفترة" icon="withdraw" />
            <div v-else class="overflow-x-auto">
                <table class="data-table">
                    <tbody>
                        <tr v-for="withdrawal in withdrawals" :key="withdrawal.id">
                            <td class="text-aubergine-600 tabular-nums whitespace-nowrap">{{ withdrawal.withdrawal_date }}</td>
                            <td>
                                <span class="font-medium text-aubergine-800">{{ withdrawal.recipient }}</span> <span class="text-aubergine-500">{{ withdrawal.reason }}</span>
                            </td>
                            <td class="num font-semibold"><Money :value="withdrawal.amount" /></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
