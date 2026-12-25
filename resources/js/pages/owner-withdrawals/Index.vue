<script setup>
import { computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import EmptyState from '@/components/EmptyState.vue';
import Icon from '@/components/Icon.vue';
import MiniStat from '@/components/MiniStat.vue';
import Money from '@/components/Money.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import PeriodFilter from '@/components/PeriodFilter.vue';
import { number, percent, slashDate } from '@/lib/format';

const props = defineProps({
    byRecipient: { type: Array, default: () => [] },
    withdrawals: { type: Object, required: true },
    total: { type: Number, default: 0 },
    range: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
});

const allTotal = computed(() => props.byRecipient.reduce((sum, row) => sum + row.total, 0));
const largest = computed(() => props.byRecipient[0]?.total ?? 0);
const initial = (name) => name.trim().charAt(0);

/** ضغطة على اسم تعرض سحوباته، وضغطة ثانية تعيد الكل */
function pickRecipient(name) {
    const q = props.filters.q === name ? {} : { q: name };
    router.get(route('owner-withdrawals.index'), { ...props.range.query, ...q }, { preserveState: true, preserveScroll: true });
}

function destroy(withdrawal) {
    if (confirm('حذف هذا السحب؟')) {
        router.delete(route('owner-withdrawals.destroy', withdrawal.id), { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="سحوبات المالك" />

    <PageHeader title="سحوبات المالك" subtitle="المبالغ التي يسحبها المالك أو الشركاء. لا تُحسب من المصاريف، وتُطرح من صافي الربح لمعرفة المتبقي.">
        <Link :href="route('owner-withdrawals.create')" class="btn btn-primary"><Icon name="plus" class="h-4 w-4" /> سحب جديد</Link>
    </PageHeader>

    <PeriodFilter :key="filters.q" :range="range" :filters="filters" v-slot="{ filters: f }">
        <div>
            <label for="q" class="label text-xs">اسم الساحب</label>
            <input id="q" v-model="f.q" type="search" class="input w-44 py-2" />
        </div>
    </PeriodFilter>

    <div class="mb-6 grid grid-cols-3 gap-3 sm:gap-4">
        <MiniStat label="مجموع السحوبات" :value="total" icon="withdraw" chip="apricot" />
        <MiniStat label="عدد السجلات" icon="tag">{{ number(withdrawals.total) }}</MiniStat>
        <MiniStat label="عدد الساحبين" icon="users">{{ number(byRecipient.length) }}</MiniStat>
    </div>

    <section v-if="byRecipient.length" class="card mb-6">
        <div class="card-header">
            <h2 class="card-title"><Icon name="users" /> حسب الساحب</h2>
            <span class="card-meta">اضغط اسماً لعرض سحوباته</span>
        </div>
        <ul class="card-body grid gap-2 max-sm:p-2 lg:grid-cols-2">
            <li v-for="row in byRecipient" :key="row.name">
                <button type="button" class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-start hover:bg-aubergine-50" :class="{ 'bg-aubergine-50 ring-1 ring-aubergine-200': filters.q === row.name }" :aria-pressed="filters.q === row.name" @click="pickRecipient(row.name)">
                    <span class="icon-chip rounded-full text-base font-bold" aria-hidden="true">{{ initial(row.name) }}</span>
                    <span class="min-w-0 flex-1">
                        <span class="flex flex-wrap items-baseline justify-between gap-x-3">
                            <span class="font-semibold break-words text-aubergine-800"><bdi>{{ row.name }}</bdi> <span class="text-xs font-normal text-aubergine-500">({{ number(row.records) }})</span></span>
                            <span class="text-sm font-semibold"><Money :value="row.total" /> <bdi dir="ltr" class="text-xs font-normal text-aubergine-500">{{ percent((row.total / allTotal) * 100) }}</bdi></span>
                        </span>
                        <span class="mt-1.5 block h-1.5 overflow-hidden rounded-full bg-aubergine-100" aria-hidden="true">
                            <span class="block h-full rounded-full bg-chart" :style="{ width: `${(row.total / largest) * 100}%` }"></span>
                        </span>
                    </span>
                </button>
            </li>
        </ul>
    </section>

    <div class="card overflow-hidden">
        <div class="card-header">
            <h2 class="card-title"><Icon name="withdraw" /> سجل السحوبات</h2>
            <span class="card-meta">{{ range.label }}</span>
        </div>
        <EmptyState v-if="!withdrawals.data.length" title="لا توجد سحوبات في هذه الفترة" icon="withdraw">
            <Link :href="route('owner-withdrawals.create')" class="btn btn-primary mt-3">تسجيل سحب</Link>
        </EmptyState>
        <template v-else>
            <ul class="divide-y divide-aubergine-100 sm:hidden">
                <li v-for="withdrawal in withdrawals.data" :key="withdrawal.id" class="p-4">
                    <div class="flex items-start gap-3">
                        <span class="icon-chip icon-chip-apricot" aria-hidden="true"><Icon name="withdraw" /></span>
                        <div class="min-w-0 flex-1">
                            <div class="font-semibold break-words text-aubergine-800"><bdi>{{ withdrawal.recipient }}</bdi></div>
                            <div class="mt-0.5 text-xs text-aubergine-500">
                                <bdi dir="ltr" class="tabular-nums">{{ slashDate(withdrawal.withdrawal_date) }}</bdi>
                            </div>
                        </div>
                        <div class="shrink-0 text-lg font-semibold"><Money :value="withdrawal.amount" /></div>
                    </div>
                    <p v-if="withdrawal.reason" class="mt-2 rounded-lg bg-kils px-3 py-2 text-sm break-words text-aubergine-600"><bdi>{{ withdrawal.reason }}</bdi></p>
                    <div class="mt-3 flex gap-2">
                        <Link :href="route('owner-withdrawals.edit', withdrawal.id)" class="btn btn-secondary flex-1"><Icon name="pencil" class="h-4 w-4" /> تعديل</Link>
                        <button type="button" class="btn btn-danger flex-1" @click="destroy(withdrawal)"><Icon name="trash" class="h-4 w-4" /> حذف</button>
                    </div>
                </li>
            </ul>
            <div class="hidden overflow-x-auto sm:block">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>التاريخ</th>
                            <th>الساحب</th>
                            <th class="hidden md:table-cell">السبب</th>
                            <th class="num">المبلغ</th>
                            <th><span class="sr-only">إجراءات</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="withdrawal in withdrawals.data" :key="withdrawal.id">
                            <td class="tabular-nums whitespace-nowrap text-aubergine-600">{{ withdrawal.withdrawal_date }}</td>
                            <td class="min-w-32">
                                <div class="flex items-center gap-3">
                                    <span class="icon-chip h-9 w-9 rounded-full text-sm font-bold" aria-hidden="true">{{ initial(withdrawal.recipient) }}</span>
                                    <span class="font-semibold whitespace-nowrap text-aubergine-800"><bdi>{{ withdrawal.recipient }}</bdi></span>
                                </div>
                                <div v-if="withdrawal.reason" class="mt-1 max-w-60 text-xs text-aubergine-500 md:hidden">{{ withdrawal.reason }}</div>
                            </td>
                            <td class="hidden min-w-48 text-aubergine-600 md:table-cell">{{ withdrawal.reason || '—' }}</td>
                            <td class="num font-semibold"><Money :value="withdrawal.amount" /></td>
                            <td>
                                <div class="flex justify-end gap-1">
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
