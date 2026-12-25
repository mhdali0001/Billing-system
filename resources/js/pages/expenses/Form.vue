<script setup>
import { computed } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import Icon from '@/components/Icon.vue';
import PageHeader from '@/components/PageHeader.vue';
import { slashDate } from '@/lib/format';

const props = defineProps({
    expense: { type: Object, default: null },
    defaults: { type: Object, default: null },
    shops: { type: Array, required: true },
    categories: { type: Array, required: true },
    // البائع (canManage = false): محلاته فقط، بلا مصروف عام، والتاريخ دائماً اليوم
    canManage: { type: Boolean, default: false },
});

const page = usePage();
const noShops = computed(() => !props.canManage && props.shops.length === 0);

const editing = computed(() => props.expense !== null);
const title = computed(() => (editing.value ? 'تعديل مصروف' : 'مصروف جديد'));

const form = useForm({
    shop_id: props.expense?.shop_id ?? props.defaults?.shop_id ?? '',
    expense_category_id: props.expense?.expense_category_id ?? '',
    amount: props.expense?.amount ?? '',
    expense_date: props.expense?.expense_date ?? props.defaults?.expense_date ?? '',
    description: props.expense?.description ?? '',
});

function submit() {
    if (editing.value) {
        form.put(route('expenses.update', props.expense.id), { preserveScroll: true });
    } else {
        form.post(route('expenses.store'), { preserveScroll: true });
    }
}
</script>

<template>
    <Head :title="title" />

    <PageHeader :title="title" :back="route('expenses.index')" />

    <div v-if="noShops" class="alert alert-info max-w-2xl">
        <Icon name="info" />
        <div>حسابك غير مربوط بأي محل فعّال، فلا يمكنك تسجيل مصاريف بعد. تواصل مع المدير.</div>
    </div>

    <form v-else class="card max-w-2xl" @submit.prevent="submit">
        <div class="card-header">
            <h2 class="card-title"><Icon name="cash" /> بيانات المصروف</h2>
        </div>
        <div class="card-body space-y-5">
        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <label for="shop_id" class="label">المحل</label>
                <select id="shop_id" v-model="form.shop_id" :required="!canManage" class="input" :class="{ 'input-error': form.errors.shop_id }">
                    <option v-if="canManage" value="">مصروف عام (غير مرتبط بمحل)</option>
                    <option v-else value="" disabled>اختر المحل…</option>
                    <option v-for="shop in shops" :key="shop.id" :value="shop.id">{{ shop.name }}</option>
                </select>
                <p v-if="form.errors.shop_id" class="field-error">{{ form.errors.shop_id }}</p>
                <p v-else-if="canManage" class="hint">المصروف العام يظهر في التقرير العام فقط.</p>
            </div>
            <div>
                <label for="expense_category_id" class="label">نوع المصروف</label>
                <select
                    id="expense_category_id"
                    v-model="form.expense_category_id"
                    required
                    class="input"
                    :class="{ 'input-error': form.errors.expense_category_id }"
                >
                    <option value="">اختر النوع…</option>
                    <option v-for="category in categories" :key="category.id" :value="category.id">{{ category.name }}</option>
                </select>
                <p v-if="form.errors.expense_category_id" class="field-error">{{ form.errors.expense_category_id }}</p>
                <p v-else-if="canManage" class="hint"><Link :href="route('expense-categories.index')" class="underline">إدارة الأنواع</Link></p>
            </div>
            <div>
                <label for="amount" class="label">المبلغ بالدولار</label>
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm text-aubergine-400">$</span>
                    <input
                        id="amount"
                        v-model="form.amount"
                        type="text"
                        inputmode="decimal"
                        dir="ltr"
                        required
                        placeholder="0.00"
                        class="input ps-7 text-left tabular-nums"
                        :class="{ 'input-error': form.errors.amount }"
                    />
                </div>
                <p v-if="form.errors.amount" class="field-error">{{ form.errors.amount }}</p>
            </div>
            <div v-if="canManage">
                <label for="expense_date" class="label">التاريخ</label>
                <input id="expense_date" v-model="form.expense_date" type="date" required class="input" :class="{ 'input-error': form.errors.expense_date }" />
                <p v-if="form.errors.expense_date" class="field-error">{{ form.errors.expense_date }}</p>
            </div>
            <div v-else>
                <span class="label">التاريخ</span>
                <div class="input flex items-center gap-1.5 bg-kils text-aubergine-600">
                    اليوم <bdi dir="ltr" class="tabular-nums">{{ slashDate(page.props.today) }}</bdi>
                </div>
                <p class="hint">يُسجَّل المصروف بتاريخ اليوم.</p>
            </div>
        </div>
        <div>
            <label for="description" class="label">الوصف <span class="label-optional">(اختياري)</span></label>
            <input id="description" v-model="form.description" type="text" maxlength="255" class="input" :class="{ 'input-error': form.errors.description }" />
            <p v-if="form.errors.description" class="field-error">{{ form.errors.description }}</p>
        </div>

        <p v-if="!canManage" class="alert alert-warning py-3 text-xs">
            <Icon name="alert" class="h-4 w-4" />
            تأكد من المبلغ قبل الحفظ: تعديل المصروف أو حذفه بعد حفظه من صلاحية المدير فقط.
        </p>
        </div>

        <div class="card-footer">
            <button type="submit" class="btn btn-primary" :disabled="form.processing">
                <Icon name="check" class="h-4 w-4" /> {{ editing ? 'حفظ التعديلات' : 'حفظ المصروف' }}
            </button>
            <Link :href="route('expenses.index')" class="btn btn-ghost">إلغاء</Link>
        </div>
    </form>
</template>
