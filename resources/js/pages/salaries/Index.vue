<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import Amount from '@/components/Amount.vue';
import EmptyState from '@/components/EmptyState.vue';
import Money from '@/components/Money.vue';
import PageHeader from '@/components/PageHeader.vue';
import { slashDate } from '@/lib/format';

defineProps({
    sellers: { type: Array, required: true },
});
</script>

<template>
    <Head title="الرواتب" />

    <PageHeader title="الرواتب" subtitle="راتب كل بائع وعمولته وما سحبه. الراتب يُستحق تلقائياً بعد اكتمال الأسبوع أو الشهر." />

    <div class="card overflow-hidden">
        <EmptyState v-if="!sellers.length" title="لا يوجد بائعون بعد" icon="users">
            <Link :href="route('users.create')" class="btn btn-primary mt-3">إضافة بائع</Link>
        </EmptyState>
        <!-- الموبايل: بطاقة لكل بائع، والضغط عليها يفتح صفحته -->
        <ul v-if="sellers.length" class="divide-y divide-aubergine-100 md:hidden">
            <li v-for="seller in sellers" :key="seller.id" :class="{ 'opacity-60': !seller.is_active }">
                <Link :href="route('salaries.show', seller.id)" class="block p-4 active:bg-aubergine-50">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="font-semibold text-aubergine-800">
                                <bdi>{{ seller.name }}</bdi>
                                <span v-if="!seller.is_active" class="badge badge-gray ms-1">معطّل</span>
                            </div>
                            <div class="mt-0.5 text-xs text-aubergine-500">
                                <template v-if="seller.salary_amount > 0">راتب {{ seller.salary_type_label }} <Amount :value="seller.salary_amount" :currency="seller.salary_currency" /></template>
                                <template v-else>بلا راتب</template>
                            </div>
                            <div v-if="seller.next_due" class="text-xs text-aubergine-500">القادم <bdi dir="ltr" class="tabular-nums">{{ slashDate(seller.next_due) }}</bdi></div>
                        </div>
                        <div class="shrink-0 text-end">
                            <div class="text-xs text-aubergine-500">الرصيد</div>
                            <div class="text-lg font-semibold"><Money :value="seller.balance" tone /></div>
                            <div v-if="seller.balance_syp !== 0" class="text-sm font-semibold"><Amount :value="seller.balance_syp" currency="SYP" /></div>
                        </div>
                    </div>
                    <dl class="mt-3 grid grid-cols-3 gap-2 rounded-xl bg-kils px-3 py-2.5 text-center text-sm">
                        <div>
                            <dt class="text-[11px] text-aubergine-500">رواتب</dt>
                            <dd class="font-medium"><Money :value="seller.salaries" /><Amount v-if="seller.salaries_syp > 0" :value="seller.salaries_syp" currency="SYP" class="block text-xs" /></dd>
                        </div>
                        <div>
                            <dt class="text-[11px] text-aubergine-500">عمولات</dt>
                            <dd class="font-medium"><Money :value="seller.commissions" /></dd>
                        </div>
                        <div>
                            <dt class="text-[11px] text-aubergine-500">المسحوب</dt>
                            <dd class="font-medium"><Money :value="seller.paid" /><Amount v-if="seller.paid_syp > 0" :value="seller.paid_syp" currency="SYP" class="block text-xs" /></dd>
                        </div>
                    </dl>
                </Link>
            </li>
        </ul>
        <div v-if="sellers.length" class="hidden overflow-x-auto md:block">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>البائع</th>
                        <th class="num">الراتب</th>
                        <th class="hidden lg:table-cell">الاستحقاق القادم</th>
                        <th class="num">رواتب مستحقة</th>
                        <th class="num">العمولات</th>
                        <th class="num">المسحوب</th>
                        <th class="num">الرصيد</th>
                        <th><span class="sr-only">إجراءات</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="seller in sellers" :key="seller.id" :class="{ 'opacity-60': !seller.is_active }">
                        <td class="whitespace-nowrap">
                            <Link :href="route('salaries.show', seller.id)" class="font-semibold text-aubergine-800 hover:underline">{{ seller.name }}</Link>
                            <span v-if="!seller.is_active" class="badge badge-gray ms-1">معطّل</span>
                        </td>
                        <td class="num">
                            <template v-if="seller.salary_amount > 0">
                                <Amount :value="seller.salary_amount" :currency="seller.salary_currency" />
                                <div class="text-xs text-aubergine-500">{{ seller.salary_type_label }}</div>
                            </template>
                            <span v-else class="text-aubergine-400">—</span>
                        </td>
                        <td class="hidden tabular-nums lg:table-cell">{{ seller.next_due ? slashDate(seller.next_due) : '—' }}</td>
                        <td class="num">
                            <Money :value="seller.salaries" />
                            <Amount v-if="seller.salaries_syp > 0" :value="seller.salaries_syp" currency="SYP" class="block" />
                        </td>
                        <td class="num"><Money :value="seller.commissions" /></td>
                        <td class="num">
                            <Money :value="seller.paid" />
                            <Amount v-if="seller.paid_syp > 0" :value="seller.paid_syp" currency="SYP" class="block" />
                        </td>
                        <td class="num font-semibold">
                            <Money :value="seller.balance" tone />
                            <Amount v-if="seller.balance_syp !== 0" :value="seller.balance_syp" currency="SYP" class="block" />
                        </td>
                        <td class="text-end">
                            <Link :href="route('salaries.show', seller.id)" class="btn btn-ghost btn-sm">إدارة</Link>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
