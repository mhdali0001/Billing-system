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
        <div v-else class="overflow-x-auto">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>البائع</th>
                        <th class="num">الراتب</th>
                        <th class="hidden md:table-cell">الاستحقاق القادم</th>
                        <th class="num hidden sm:table-cell">رواتب مستحقة</th>
                        <th class="num hidden sm:table-cell">العمولات</th>
                        <th class="num hidden sm:table-cell">المسحوب</th>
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
                        <td class="hidden tabular-nums md:table-cell">{{ seller.next_due ? slashDate(seller.next_due) : '—' }}</td>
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
                        <td class="text-end">
                            <Link :href="route('salaries.show', seller.id)" class="btn btn-ghost btn-sm">إدارة</Link>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
