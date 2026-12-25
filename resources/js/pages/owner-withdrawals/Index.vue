<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import EmptyState from '@/components/EmptyState.vue';
import Icon from '@/components/Icon.vue';
import MiniStat from '@/components/MiniStat.vue';
import Money from '@/components/Money.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import PeriodFilter from '@/components/PeriodFilter.vue';
import { number, shortDate } from '@/lib/format';

defineProps({
    withdrawals: { type: Object, required: true },
    total: { type: Number, default: 0 },
    range: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    shops: { type: Array, default: () => [] },
});

const page = usePage();

function destroy(withdrawal) {
    if (confirm('حذف هذا السحب؟')) {
        router.delete(route('owner-withdrawals.destroy', withdrawal.id), { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="سحوبات المالك" />

    <PageHeader title="سحوبات المالك" subtitle="المبالغ المسحوبة من المحل (للمالك أو الشركاء). لا تُحسب من المصاريف، وتُطرح من صافي الربح لمعرفة المتبقي.">
        <Link :href="route('owner-withdrawals.create')" class="btn btn-primary"><Icon name="plus" class="h-4 w-4" /> سحب جديد</Link>
    </PageHeader>

    <PeriodFilter :range="range" :filters="filters" :shops="shops" v-slot="{ filters: f }">
        <div>
            <label for="q" class="label text-xs">اسم الساحب</label>
            <input id="q" v-model="f.q" type="search" class="input w-44 py-2" />
        </div>
    </PeriodFilter>

    <div class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 lg:max-w-xl">
        <MiniStat label="مجموع السحوبات" :value="total" icon="withdraw" />
        <MiniStat label="عدد السجلات" icon="tag">{{ number(withdrawals.total) }}</MiniStat>
    </div>

    <div class="card overflow-hidden">
        <div class="card-header">
            <h2 class="card-title"><Icon name="withdraw" /> سجل السحوبات</h2>
            <span class="card-meta">{{ range.label }}</span>
        </div>
        <EmptyState v-if="!withdrawals.data.length" title="لا توجد سحوبات في هذه الفترة" icon="withdraw">
            <Link :href="route('owner-withdrawals.create')" class="btn btn-primary mt-3">تسجيل سحب</Link>
        </EmptyState>
        <template v-else>
            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>التاريخ</th>
                            <th class="hidden sm:table-cell">المحل</th>
                            <th>الساحب</th>
                            <th class="hidden md:table-cell">السبب</th>
                            <th class="num">المبلغ</th>
                            <th><span class="sr-only">إجراءات</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="withdrawal in withdrawals.data" :key="withdrawal.id">
                            <td class="tabular-nums whitespace-nowrap text-aubergine-600">
                                <!-- على الجوال تاريخ مختصر (السنة فقط إن لم تكن الحالية) لإفساح المكان للسبب -->
                                <span class="sm:hidden">{{ shortDate(withdrawal.withdrawal_date, page.props.today) }}</span>
                                <span class="hidden sm:inline">{{ withdrawal.withdrawal_date }}</span>
                            </td>
                            <td class="hidden whitespace-nowrap sm:table-cell">{{ withdrawal.shop }}</td>
                            <td class="min-w-32">
                                <div class="font-medium whitespace-nowrap text-aubergine-800">{{ withdrawal.recipient }}</div>
                                <!-- على الشاشات الضيقة: المحل والسبب تحت اسم الساحب بدل أعمدة منفصلة -->
                                <div class="mt-1 text-xs text-aubergine-500 sm:hidden">{{ withdrawal.shop }}</div>
                                <div v-if="withdrawal.reason" class="mt-1 max-w-60 text-xs text-aubergine-500 md:hidden">{{ withdrawal.reason }}</div>
                            </td>
                            <td class="hidden min-w-48 text-aubergine-600 md:table-cell">{{ withdrawal.reason || '—' }}</td>
                            <td class="num font-semibold"><Money :value="withdrawal.amount" /></td>
                            <td>
                                <div class="flex justify-end gap-1 max-sm:flex-col max-sm:items-end">
                                    <Link :href="route('owner-withdrawals.edit', withdrawal.id)" class="btn-icon" aria-label="تعديل" title="تعديل"><Icon name="pencil" class="h-4 w-4" /></Link>
                                    <button type="button" class="btn-icon btn-icon-danger" aria-label="حذف" title="حذف" @click="destroy(withdrawal)">
                                        <Icon name="trash" class="h-4 w-4" />
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Pagination :paginator="withdrawals" />
        </template>
    </div>
</template>
