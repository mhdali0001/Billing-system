<script setup>
import { computed } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import EmptyState from '@/components/EmptyState.vue';
import Icon from '@/components/Icon.vue';
import MiniStat from '@/components/MiniStat.vue';
import Money from '@/components/Money.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import PeriodFilter from '@/components/PeriodFilter.vue';
import { number, percent, shortDate } from '@/lib/format';

const props = defineProps({
    expenses: { type: Object, required: true },
    total: { type: Number, default: 0 },
    breakdown: { type: Array, default: () => [] },
    range: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    shops: { type: Array, default: () => [] },
    categories: { type: Array, default: () => [] },
    // المدير: كل المصاريف مع التعديل والحذف. البائع: ما سجّله هو فقط، للاطلاع.
    canManage: { type: Boolean, default: false },
});

const page = usePage();
const title = computed(() => (props.canManage ? 'المصاريف' : 'مصاريفي'));
const subtitle = computed(() =>
    props.canManage
        ? 'تُخصم من الربح الإجمالي لحساب صافي الربح.'
        : 'المصاريف التي سجّلتها لمحلاتك. للتعديل أو الحذف تواصل مع المدير.',
);

const allTotal = computed(() => props.breakdown.reduce((sum, row) => sum + row.total, 0));
const largest = computed(() => props.breakdown[0]?.total ?? 0);

/** ضغطة على نوع تعرض مصاريفه، وضغطة ثانية تعيد الكل */
function pickCategory(id) {
    const next = props.filters.category_id === String(id) ? '' : String(id);
    router.get(route('expenses.index'), { ...props.range.query, shop_id: props.filters.shop_id, category_id: next }, { preserveState: true, preserveScroll: true });
}

function destroy(expense) {
    if (confirm('حذف هذا المصروف؟')) {
        router.delete(route('expenses.destroy', expense.id), { preserveScroll: true });
    }
}
</script>

<template>
    <Head :title="title" />

    <PageHeader :title="title" :subtitle="subtitle">
        <Link v-if="canManage" :href="route('expense-categories.index')" class="btn btn-secondary"><Icon name="tag" class="h-4 w-4" /> أنواع المصاريف</Link>
        <Link :href="route('expenses.create')" class="btn btn-primary"><Icon name="plus" class="h-4 w-4" /> مصروف جديد</Link>
    </PageHeader>

    <PeriodFilter :range="range" :filters="filters" v-slot="{ filters: f, submit }">
        <div v-if="canManage || shops.length > 1">
            <label for="shop_id" class="label text-xs">المحل</label>
            <select id="shop_id" v-model="f.shop_id" class="input w-48 py-2" @change="submit">
                <option value="">الكل</option>
                <option v-if="canManage" value="general">مصاريف عامة فقط</option>
                <option v-for="shop in shops" :key="shop.id" :value="String(shop.id)">{{ shop.name }}</option>
            </select>
        </div>
        <div>
            <label for="category_id" class="label text-xs">النوع</label>
            <select id="category_id" v-model="f.category_id" class="input w-40 py-2" @change="submit">
                <option value="">كل الأنواع</option>
                <option v-for="category in categories" :key="category.id" :value="String(category.id)">{{ category.name }}</option>
            </select>
        </div>
    </PeriodFilter>

    <div class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 lg:max-w-xl">
        <MiniStat label="مجموع المصاريف" :value="total" icon="cash" chip="apricot" />
        <MiniStat label="عدد السجلات" icon="tag">{{ number(expenses.total) }}</MiniStat>
    </div>

    <section v-if="breakdown.length" class="card mb-6">
        <div class="card-header">
            <h2 class="card-title"><Icon name="tag" /> حسب النوع</h2>
            <span class="card-meta">اضغط نوعاً لعرض مصاريفه</span>
        </div>
        <ul class="card-body space-y-1 max-sm:p-2">
            <li v-for="row in breakdown" :key="row.id">
                <button type="button" class="w-full rounded-xl px-3 py-2 text-start hover:bg-aubergine-50" :class="{ 'bg-aubergine-50 ring-1 ring-aubergine-200': filters.category_id === String(row.id) }" :aria-pressed="filters.category_id === String(row.id)" @click="pickCategory(row.id)">
                    <span class="flex justify-between gap-3 text-sm">
                        <span class="font-semibold text-aubergine-800">{{ row.name }} <span class="font-normal text-aubergine-500">({{ number(row.records) }})</span></span>
                        <span><Money :value="row.total" /> <bdi dir="ltr" class="text-xs text-aubergine-500">{{ percent((row.total / allTotal) * 100) }}</bdi></span>
                    </span>
                    <span class="mt-1.5 block h-1.5 overflow-hidden rounded-full bg-aubergine-100" aria-hidden="true">
                        <span class="block h-full rounded-full bg-chart" :style="{ width: `${(row.total / largest) * 100}%` }"></span>
                    </span>
                </button>
            </li>
        </ul>
    </section>

    <div class="card overflow-hidden">
        <div class="card-header">
            <h2 class="card-title"><Icon name="cash" /> سجل المصاريف</h2>
            <span class="card-meta">{{ range.label }}</span>
        </div>
        <EmptyState v-if="!expenses.data.length" title="لا توجد مصاريف في هذه الفترة" icon="cash">
            <Link :href="route('expenses.create')" class="btn btn-primary mt-3">تسجيل مصروف</Link>
        </EmptyState>
        <template v-else>
            <!-- على الجوال: بطاقة لكل مصروف بدل الجدول -->
            <ul class="divide-y divide-aubergine-100 sm:hidden">
                <li v-for="expense in expenses.data" :key="expense.id" class="p-4">
                    <div class="flex items-start gap-3">
                        <span class="icon-chip icon-chip-apricot" aria-hidden="true"><Icon name="cash" /></span>
                        <div class="min-w-0 flex-1">
                            <div class="font-semibold text-aubergine-800">{{ expense.category }}</div>
                            <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-aubergine-500">
                                <bdi dir="ltr" class="tabular-nums">{{ shortDate(expense.expense_date, page.props.today) }}</bdi>
                                <span aria-hidden="true">·</span>
                                <span v-if="expense.shop">{{ expense.shop }}</span>
                                <span v-else class="badge badge-apricot">عام</span>
                            </div>
                        </div>
                        <Money :value="expense.amount" class="text-base font-semibold text-aubergine-800" />
                    </div>
                    <p v-if="expense.description" class="mt-2 rounded-lg bg-kils px-3 py-2 text-xs leading-5 text-aubergine-600">{{ expense.description }}</p>
                    <div v-if="expense.by_seller" class="mt-2 text-xs text-apricot-700">سجّله <bdi>{{ expense.recorded_by }}</bdi></div>
                    <div v-if="canManage" class="mt-3 flex gap-2">
                        <Link :href="route('expenses.edit', expense.id)" class="btn btn-secondary flex-1"><Icon name="pencil" class="h-4 w-4" /> تعديل</Link>
                        <button type="button" class="btn btn-danger flex-1" @click="destroy(expense)"><Icon name="trash" class="h-4 w-4" /> حذف</button>
                    </div>
                </li>
            </ul>

            <div class="overflow-x-auto max-sm:hidden">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>التاريخ</th>
                            <th>المحل</th>
                            <th>النوع</th>
                            <th class="hidden md:table-cell">الوصف</th>
                            <th class="num">المبلغ</th>
                            <th v-if="canManage"><span class="sr-only">إجراءات</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="expense in expenses.data" :key="expense.id">
                            <td class="tabular-nums whitespace-nowrap text-aubergine-600">
                                {{ expense.expense_date }}
                            </td>
                            <td class="whitespace-nowrap">
                                <template v-if="expense.shop">{{ expense.shop }}</template>
                                <span v-else class="badge badge-apricot">عام</span>
                            </td>
                            <td class="min-w-32">
                                <div class="font-medium whitespace-nowrap text-aubergine-800">{{ expense.category }}</div>
                                <div v-if="expense.description" class="mt-1 max-w-60 text-xs text-aubergine-500 md:hidden">{{ expense.description }}</div>
                                <div v-if="expense.by_seller" class="mt-1 text-xs text-apricot-700 md:hidden">سجّله <bdi>{{ expense.recorded_by }}</bdi></div>
                            </td>
                            <td class="hidden min-w-48 text-aubergine-600 md:table-cell">
                                {{ expense.description || '—' }}
                                <!-- المصاريف التي سجّلها بائع تُميَّز للمراجعة -->
                                <div v-if="expense.by_seller" class="mt-1 text-xs text-apricot-700">سجّله <bdi>{{ expense.recorded_by }}</bdi></div>
                            </td>
                            <td class="num font-semibold"><Money :value="expense.amount" /></td>
                            <td v-if="canManage">
                                <div class="flex justify-end gap-1">
                                    <Link :href="route('expenses.edit', expense.id)" class="btn-icon" aria-label="تعديل" title="تعديل"><Icon name="pencil" class="h-4 w-4" /></Link>
                                    <button type="button" class="btn-icon btn-icon-danger" aria-label="حذف" title="حذف" @click="destroy(expense)">
                                        <Icon name="trash" class="h-4 w-4" />
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Pagination :paginator="expenses" />
        </template>
    </div>
</template>
