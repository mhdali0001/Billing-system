<script setup>
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import Amount from '@/components/Amount.vue';
import EmptyState from '@/components/EmptyState.vue';
import Icon from '@/components/Icon.vue';
import Money from '@/components/Money.vue';
import PageHeader from '@/components/PageHeader.vue';
import { cents, number, percent, slashDate } from '@/lib/format';

const props = defineProps({
    sellers: { type: Array, required: true },
});

// المجاميع بالسنت؛ الرصيد المستحق يجمع الأرصدة الموجبة وحدها
const sum = (key) => props.sellers.reduce((total, seller) => total + Math.max(0, cents(seller[key])), 0) / 100;
const totals = computed(() => ({
    salaries: sum('salaries'),
    salariesSyp: sum('salaries_syp'),
    due: sum('balance'),
    dueSyp: sum('balance_syp'),
    paid: sum('paid'),
    paidSyp: sum('paid_syp'),
    commissions: sum('commissions'),
}));

const canWithdraw = (seller) => seller.balance > 0 || seller.balance_syp > 0;
const initial = (name) => Array.from(name.trim())[0] ?? '';

const page = usePage();

// «بعد ٣ أيام» بصيغة العدد العربية
function dueIn(date) {
    const days = Math.round((Date.parse(date) - Date.parse(page.props.today)) / 86400000);
    if (days <= 0) return 'اليوم';
    if (days === 1) return 'غداً';
    if (days === 2) return 'بعد يومين';
    return `بعد ${number(days)} ${days <= 10 ? 'أيام' : 'يوماً'}`;
}

// كم سُحب من المستحق بالدولار (رواتب + عمولات)
const earned = (seller) => cents(seller.salaries) + cents(seller.commissions);
const paidShare = (seller) => (earned(seller) > 0 ? Math.min(100, (cents(seller.paid) / earned(seller)) * 100) : 0);
</script>

<template>
    <Head title="الرواتب" />

    <PageHeader title="الرواتب" subtitle="راتب كل بائع وعمولته وما سحبه. الراتب يُستحق تلقائياً بعد اكتمال الأسبوع أو الشهر.">
        <Link v-if="sellers.length" :href="route('withdrawals.create')" class="btn btn-primary"><Icon name="plus" class="h-4 w-4" /> سحب جديد</Link>
    </PageHeader>

    <div v-if="!sellers.length" class="card">
        <EmptyState title="لا يوجد بائعون بعد" icon="users">
            <Link :href="route('users.create')" class="btn btn-primary mt-3">إضافة بائع</Link>
        </EmptyState>
    </div>

    <template v-else>
        <section class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4" aria-label="الملخص">
            <div class="col-span-2 rounded-2xl bg-linear-to-bl from-aubergine-700 to-aubergine-950 p-5 text-white shadow-raised xl:col-span-1">
                <div class="flex items-center gap-2 text-sm text-aubergine-200"><Icon name="wallet" class="h-4 w-4 text-apricot-300" /> مستحق للبائعين الآن</div>
                <div class="mt-2 text-3xl font-semibold"><Money :value="totals.due" /></div>
                <div v-if="totals.dueSyp > 0" class="mt-1 text-lg font-semibold text-apricot-300">+ <Amount :value="totals.dueSyp" currency="SYP" /></div>
            </div>
            <div class="card p-4 max-xl:col-span-2 sm:p-5">
                <div class="flex items-center gap-2 text-xs text-aubergine-500 sm:text-sm"><Icon name="wallet" class="h-4 w-4" /> رواتب استُحقت</div>
                <div class="mt-2 text-xl font-semibold text-aubergine-800 sm:text-2xl"><Money :value="totals.salaries" /></div>
                <div v-if="totals.salariesSyp > 0" class="text-sm font-semibold text-aubergine-600"><Amount :value="totals.salariesSyp" currency="SYP" /></div>
            </div>
            <div class="card p-4 sm:p-5">
                <div class="flex items-center gap-2 text-xs text-aubergine-500 sm:text-sm"><Icon name="withdraw" class="h-4 w-4" /> المسحوب</div>
                <div class="mt-2 text-xl font-semibold text-aubergine-800 sm:text-2xl"><Money :value="totals.paid" /></div>
                <div v-if="totals.paidSyp > 0" class="text-sm font-semibold text-aubergine-600"><Amount :value="totals.paidSyp" currency="SYP" /></div>
            </div>
            <div class="card p-4 sm:p-5">
                <div class="flex items-center gap-2 text-xs text-aubergine-500 sm:text-sm"><Icon name="percent" class="h-4 w-4" /> العمولات</div>
                <div class="mt-2 text-xl font-semibold text-aubergine-800 sm:text-2xl"><Money :value="totals.commissions" /></div>
            </div>
        </section>

        <section class="card overflow-hidden">
            <div class="card-header">
                <h2 class="card-title"><Icon name="users" /> البائعون</h2>
                <span class="card-meta">عددهم {{ number(sellers.length) }}</span>
            </div>
            <ul class="divide-y divide-aubergine-100">
                <li v-for="seller in sellers" :key="seller.id" class="grid gap-x-6 gap-y-4 p-4 transition-colors hover:bg-aubergine-50/40 sm:px-6 sm:py-5 xl:grid-cols-[minmax(0,1.3fr)_minmax(0,1.5fr)_9rem_15rem] xl:items-center" :class="{ 'opacity-60': !seller.is_active }">
                    <div class="flex items-center gap-3">
                        <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-aubergine-100 text-lg font-semibold text-aubergine-700" aria-hidden="true">{{ initial(seller.name) }}</span>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <Link :href="route('salaries.show', seller.id)" class="font-semibold text-aubergine-900 hover:underline"><bdi>{{ seller.name }}</bdi></Link>
                                <span v-if="!seller.is_active" class="badge badge-gray">معطّل</span>
                            </div>
                            <div class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-aubergine-500">
                                <span v-if="seller.salary_amount > 0" class="badge badge-plum">{{ seller.salary_type_label }} <Amount :value="seller.salary_amount" :currency="seller.salary_currency" /></span>
                                <span v-else class="badge badge-gray">بلا راتب</span>
                                <span v-if="seller.next_due">القادم <bdi dir="ltr" class="tabular-nums">{{ slashDate(seller.next_due) }}</bdi> · {{ dueIn(seller.next_due) }}</span>
                            </div>
                        </div>
                    </div>

                    <div>
                        <dl class="grid grid-cols-3 gap-2 text-sm">
                            <div>
                                <dt class="text-xs text-aubergine-500">رواتب</dt>
                                <dd class="mt-0.5 font-semibold text-aubergine-800"><Money :value="seller.salaries" /><Amount v-if="seller.salaries_syp > 0" :value="seller.salaries_syp" currency="SYP" class="block text-xs" /></dd>
                            </div>
                            <div>
                                <dt class="text-xs text-aubergine-500">عمولات</dt>
                                <dd class="mt-0.5 font-semibold text-aubergine-800"><Money :value="seller.commissions" /></dd>
                            </div>
                            <div>
                                <dt class="text-xs text-aubergine-500">المسحوب</dt>
                                <dd class="mt-0.5 font-semibold text-aubergine-800"><Money :value="seller.paid" /><Amount v-if="seller.paid_syp > 0" :value="seller.paid_syp" currency="SYP" class="block text-xs" /></dd>
                            </div>
                        </dl>
                        <template v-if="earned(seller) > 0">
                            <div class="mt-2.5 h-1.5 overflow-hidden rounded-full bg-aubergine-100" aria-hidden="true">
                                <div class="h-full rounded-full bg-chart" :style="{ width: `${paidShare(seller)}%` }"></div>
                            </div>
                            <div class="mt-1 text-xs text-aubergine-500">سُحب <bdi dir="ltr">{{ percent(paidShare(seller)) }}</bdi> من المستحق بالدولار</div>
                        </template>
                    </div>

                    <div class="flex items-center justify-between gap-3 rounded-xl bg-kils px-4 py-3 xl:block xl:bg-transparent xl:p-0 xl:text-end">
                        <div class="text-xs text-aubergine-500">الرصيد المتاح</div>
                        <div class="text-end">
                            <div class="text-2xl leading-8 font-semibold"><Money :value="seller.balance" tone /></div>
                            <Amount v-if="seller.balance_syp !== 0" :value="seller.balance_syp" currency="SYP" class="block text-sm font-semibold" />
                        </div>
                    </div>

                    <div class="flex gap-2 xl:justify-end">
                        <Link v-if="canWithdraw(seller)" :href="route('withdrawals.create', { user_id: seller.id })" class="btn btn-primary flex-1"><Icon name="withdraw" class="h-4 w-4" /> سحب</Link>
                        <Link :href="route('salaries.show', seller.id)" class="btn btn-secondary flex-1"><Icon name="pencil" class="h-4 w-4" /> {{ seller.salary_amount > 0 ? 'التفاصيل' : 'تحديد الراتب' }}</Link>
                    </div>
                </li>
            </ul>
        </section>
    </template>
</template>
