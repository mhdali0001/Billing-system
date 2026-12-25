<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import Amount from '@/components/Amount.vue';
import EmptyState from '@/components/EmptyState.vue';
import Icon from '@/components/Icon.vue';
import MiniStat from '@/components/MiniStat.vue';
import Money from '@/components/Money.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import PeriodFilter from '@/components/PeriodFilter.vue';
import { shortDate, slashDate } from '@/lib/format';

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

const page = usePage();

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

    <section class="mb-6">
        <h2 class="card-title mb-3"><Icon name="users" /> أرصدة البائعين</h2>
        <div v-if="!sellers.length" class="card">
            <EmptyState title="لا يوجد بائعون بعد" icon="users" />
        </div>
        <ul v-else class="grid gap-3 sm:grid-cols-2 sm:gap-4 xl:grid-cols-3">
            <li v-for="seller in sellers" :key="seller.id" class="card flex flex-col p-4 transition-shadow hover:shadow-raised sm:p-5">
                <div class="flex items-center gap-3">
                    <span class="icon-chip rounded-full text-base font-bold" aria-hidden="true">{{ seller.name.trim().charAt(0) }}</span>
                    <div class="min-w-0">
                        <Link :href="route('salaries.show', seller.id)" class="font-semibold text-aubergine-800 hover:underline">{{ seller.name }}</Link>
                        <div class="text-xs text-aubergine-500">
                            <template v-if="seller.next_due">الراتب القادم <bdi dir="ltr" class="tabular-nums">{{ slashDate(seller.next_due) }}</bdi></template>
                            <template v-else>بلا راتب دوري</template>
                        </div>
                    </div>
                </div>

                <div class="mt-4 rounded-xl bg-kils px-4 py-3">
                    <div class="text-xs text-aubergine-500">الرصيد المتاح للسحب</div>
                    <div class="mt-1 text-2xl leading-tight font-semibold text-aubergine-800 tabular-nums">
                        <Money :value="seller.balance" tone />
                    </div>
                    <Amount v-if="seller.balance_syp !== 0" :value="seller.balance_syp" currency="SYP" class="mt-1 block text-sm font-semibold" />
                </div>

                <dl class="mt-3 mb-4 grid grid-cols-3 divide-x divide-aubergine-100 text-center">
                    <div class="px-1">
                        <dt class="text-[11px] text-aubergine-500">رواتب</dt>
                        <dd class="text-sm font-semibold text-aubergine-800">
                            <Money :value="seller.salaries" />
                            <Amount v-if="seller.salaries_syp > 0" :value="seller.salaries_syp" currency="SYP" class="block text-xs" />
                        </dd>
                    </div>
                    <div class="px-1">
                        <dt class="text-[11px] text-aubergine-500">عمولات</dt>
                        <dd class="text-sm font-semibold text-aubergine-800"><Money :value="seller.commissions" /></dd>
                    </div>
                    <div class="px-1">
                        <dt class="text-[11px] text-aubergine-500">المسحوب</dt>
                        <dd class="text-sm font-semibold text-aubergine-800">
                            <Money :value="seller.paid" />
                            <Amount v-if="seller.paid_syp > 0" :value="seller.paid_syp" currency="SYP" class="block text-xs" />
                        </dd>
                    </div>
                </dl>

                <div class="mt-auto">
                    <Link v-if="seller.balance > 0 || seller.balance_syp > 0" :href="route('withdrawals.create', { user_id: seller.id })" class="btn btn-primary w-full">
                        <Icon name="withdraw" class="h-4 w-4" /> سحب
                    </Link>
                    <div v-else class="rounded-xl border border-dashed border-aubergine-100 py-2.5 text-center text-sm text-aubergine-500">لا يوجد رصيد للسحب</div>
                </div>
            </li>
        </ul>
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
            <!-- على الجوال: بطاقة لكل سحب -->
            <ul class="divide-y divide-aubergine-100 sm:hidden">
                <li v-for="payout in payouts.data" :key="payout.id" class="flex items-start gap-3 p-4">
                    <span class="icon-chip icon-chip-apricot" aria-hidden="true"><Icon name="withdraw" /></span>
                    <div class="min-w-0 flex-1">
                        <div class="font-semibold text-aubergine-800">{{ payout.seller }}</div>
                        <div class="text-xs text-aubergine-500">
                            <bdi dir="ltr" class="tabular-nums">{{ shortDate(payout.paid_on, page.props.today) }}</bdi> · سجّله <bdi>{{ payout.by }}</bdi>
                        </div>
                        <p v-if="payout.note" class="mt-1 text-xs leading-5 text-aubergine-600">{{ payout.note }}</p>
                    </div>
                    <div class="shrink-0 text-end">
                        <template v-if="payout.currency === 'SYP'">
                            <Amount :value="payout.syp_amount" currency="SYP" class="block font-semibold text-aubergine-800" />
                            <div class="text-xs text-aubergine-500"><Money :value="payout.amount" /></div>
                            <div class="text-xs text-aubergine-500">سعر <bdi dir="ltr">{{ payout.exchange_rate }}</bdi></div>
                        </template>
                        <Money v-else :value="payout.amount" class="text-base font-semibold text-aubergine-800" />
                        <button type="button" class="btn-icon btn-icon-danger mt-1" aria-label="حذف" title="حذف" @click="destroy(payout)"><Icon name="trash" class="h-4 w-4" /></button>
                    </div>
                </li>
            </ul>

            <div class="overflow-x-auto max-sm:hidden">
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
