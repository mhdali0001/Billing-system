<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import Amount from '@/components/Amount.vue';
import EmptyState from '@/components/EmptyState.vue';
import Icon from '@/components/Icon.vue';
import MiniStat from '@/components/MiniStat.vue';
import Money from '@/components/Money.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import PeriodFilter from '@/components/PeriodFilter.vue';
import { slashDate } from '@/lib/format';

defineProps({
    payouts: { type: Object, required: true },
    total: { type: Number, default: 0 },
    sellers: { type: Array, default: () => [] },
    due: { type: Number, default: 0 },
    pending: { type: Number, default: 0 },
    dueSyp: { type: Number, default: 0 },
    range: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
});

function destroy(payout) {
    if (confirm('حذف هذا السحب وإعادة المبلغ إلى رصيد البائع؟')) {
        router.delete(route('salary-payouts.destroy', payout.id), { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="سحوبات الرواتب" />

    <PageHeader title="سحوبات الرواتب" subtitle="ما دُفع للبائعين من رواتبهم وعمولاتهم، ومن له رصيد الآن.">
        <Link :href="route('salaries.index')" class="btn btn-secondary"><Icon name="wallet" class="h-4 w-4" /> إعداد الرواتب</Link>
        <Link :href="route('withdrawals.create')" class="btn btn-primary"><Icon name="plus" class="h-4 w-4" /> سحب راتب</Link>
    </PageHeader>

    <div class="mb-6 grid grid-cols-3 gap-3 sm:gap-4">
        <MiniStat label="مستحق الآن للبائعين" icon="wallet" chip="apricot">
            <Money :value="due" />
            <Amount v-if="dueSyp > 0" :value="dueSyp" currency="SYP" class="block text-sm" />
        </MiniStat>
        <MiniStat label="المسحوب في الفترة" :value="total" icon="withdraw" />
        <MiniStat label="عمولات بانتظار التحصيل" :value="pending" icon="calendar" />
    </div>

    <section class="card mb-6 overflow-hidden">
        <div class="card-header"><h2 class="card-title"><Icon name="users" /> أرصدة البائعين</h2></div>
        <EmptyState v-if="!sellers.length" title="لا يوجد بائعون بعد" icon="users" />
        <div v-else class="overflow-x-auto">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>البائع</th>
                        <th class="num hidden sm:table-cell">رواتب</th>
                        <th class="num hidden sm:table-cell">عمولات</th>
                        <th class="num hidden sm:table-cell">المسحوب</th>
                        <th class="num">الرصيد</th>
                        <th class="hidden md:table-cell">الراتب القادم</th>
                        <th><span class="sr-only">إجراءات</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="seller in sellers" :key="seller.id">
                        <td class="whitespace-nowrap">
                            <Link :href="route('salaries.show', seller.id)" class="font-semibold text-aubergine-800 hover:underline">{{ seller.name }}</Link>
                        </td>
                        <td class="num hidden sm:table-cell">
                            <Money :value="seller.salaries" />
                            <Amount v-if="seller.salaries_syp > 0" :value="seller.salaries_syp" currency="SYP" class="block" />
                        </td>
                        <td class="num hidden sm:table-cell"><Money :value="seller.commissions" /></td>
                        <td class="num hidden sm:table-cell">
                            <Money :value="seller.paid" />
                            <Amount v-if="seller.paid_syp > 0" :value="seller.paid_syp" currency="SYP" class="block" />
                        </td>
                        <td class="num font-semibold">
                            <Money :value="seller.balance" tone />
                            <Amount v-if="seller.balance_syp !== 0" :value="seller.balance_syp" currency="SYP" class="block" />
                        </td>
                        <td class="hidden tabular-nums md:table-cell">{{ seller.next_due ? slashDate(seller.next_due) : '—' }}</td>
                        <td class="text-end">
                            <Link v-if="seller.balance > 0 || seller.balance_syp > 0" :href="route('withdrawals.create', { user_id: seller.id })" class="btn btn-secondary btn-sm">سحب</Link>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

    <PeriodFilter :range="range" :filters="filters" v-slot="{ filters: f, submit }">
        <div>
            <label for="user_id" class="label text-xs">البائع</label>
            <select id="user_id" v-model="f.user_id" class="input w-44 py-2" @change="submit">
                <option value="">كل البائعين</option>
                <option v-for="seller in sellers" :key="seller.id" :value="String(seller.id)">{{ seller.name }}</option>
            </select>
        </div>
    </PeriodFilter>

    <section class="card overflow-hidden">
        <div class="card-header">
            <h2 class="card-title"><Icon name="withdraw" /> سجل السحب</h2>
            <span class="card-meta">{{ range.label }}</span>
        </div>
        <EmptyState v-if="!payouts.data.length" title="لا توجد سحوبات رواتب في هذه الفترة" icon="withdraw" />
        <template v-else>
            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>التاريخ</th>
                            <th>البائع</th>
                            <th class="hidden md:table-cell">ملاحظة</th>
                            <th class="num">المبلغ</th>
                            <th><span class="sr-only">إجراءات</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="payout in payouts.data" :key="payout.id">
                            <td class="tabular-nums whitespace-nowrap text-aubergine-600">{{ payout.paid_on }}</td>
                            <td>
                                <div class="font-medium text-aubergine-800">{{ payout.seller }}</div>
                                <div class="text-xs text-aubergine-500">سجّله {{ payout.by }}</div>
                            </td>
                            <td class="hidden text-aubergine-600 md:table-cell">{{ payout.note || '—' }}</td>
                            <td class="num font-semibold">
                                <template v-if="payout.currency === 'SYP'">
                                    <Amount :value="payout.syp_amount" currency="SYP" />
                                    <div class="text-xs font-normal text-aubergine-500"><Money :value="payout.amount" /> · سعر <bdi dir="ltr">{{ payout.exchange_rate }}</bdi></div>
                                </template>
                                <Money v-else :value="payout.amount" />
                            </td>
                            <td class="text-end">
                                <button type="button" class="btn-icon btn-icon-danger" aria-label="حذف" title="حذف" @click="destroy(payout)"><Icon name="trash" class="h-4 w-4" /></button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Pagination :paginator="payouts" />
        </template>
    </section>
</template>
