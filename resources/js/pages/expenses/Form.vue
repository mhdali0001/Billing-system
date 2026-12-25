<script setup>
import { computed, onMounted, ref } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import Icon from '@/components/Icon.vue';
import Money from '@/components/Money.vue';
import PageHeader from '@/components/PageHeader.vue';
import { cents, moneyFromCents, shortDate, slashDate } from '@/lib/format';

const props = defineProps({
    expense: { type: Object, default: null },
    defaults: { type: Object, default: null },
    shops: { type: Array, required: true },
    categories: { type: Array, required: true },
    // البائع (canManage = false): محلاته فقط، بلا مصروف عام، والتاريخ دائماً اليوم
    canManage: { type: Boolean, default: false },
    // لنموذج الإضافة فقط
    recent: { type: Array, default: () => [] },
    monthTotal: { type: Number, default: 0 },
    descriptions: { type: Array, default: () => [] },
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

const amountInput = ref(null);
onMounted(() => {
    if (!editing.value) amountInput.value?.focus();
});

const yesterday = computed(() => {
    const date = new Date(`${page.props.today}T00:00:00Z`);
    date.setUTCDate(date.getUTCDate() - 1);
    return date.toISOString().slice(0, 10);
});
const dateChoices = computed(() => [
    { value: page.props.today, label: 'اليوم' },
    { value: yesterday.value, label: 'أمس' },
]);

// الملخّص الحي بجانب النموذج
const amountCents = computed(() => cents(form.amount));
const categoryName = computed(() => props.categories.find((c) => c.id === form.expense_category_id)?.name);
const shopName = computed(() => {
    if (form.shop_id === '') return props.canManage ? 'مصروف عام' : null;
    return props.shops.find((s) => s.id === form.shop_id)?.name;
});
const dateText = computed(() => slashDate(props.canManage ? form.expense_date : page.props.today));

function submit(event) {
    if (editing.value) {
        form.put(route('expenses.update', props.expense.id), { preserveScroll: true });
        return;
    }

    const another = event.submitter?.value === 'another';
    form.transform((data) => ({ ...data, add_another: another })).post(route('expenses.store'), {
        preserveScroll: !another,
        onSuccess: () => {
            if (!another) return;
            // المحل والنوع والتاريخ تبقى كما هي لتسجيل المصروف التالي بسرعة
            form.amount = '';
            form.description = '';
            amountInput.value?.focus({ preventScroll: true });
        },
    });
}
</script>

<template>
    <Head :title="title" />

    <PageHeader
        :title="title"
        :subtitle="editing ? 'صحّح بيانات المصروف ثم احفظ.' : 'أدخل المبلغ، اختر النوع، ثم احفظ.'"
        :back="route('expenses.index')"
    />

    <div v-if="noShops" class="alert alert-info max-w-2xl">
        <Icon name="info" />
        <div>حسابك غير مربوط بأي محل فعّال، فلا يمكنك تسجيل مصاريف بعد. تواصل مع المدير.</div>
    </div>

    <div v-else class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <form class="card" @submit.prevent="submit">
            <!-- المبلغ: أهم حقل، فيأخذ صدر البطاقة -->
            <div class="rounded-t-2xl border-b border-aubergine-100/70 bg-aubergine-50/50 px-5 py-6 sm:px-6">
                <label for="amount" class="label text-center">المبلغ بالدولار</label>
                <div dir="ltr" class="relative mx-auto max-w-xs">
                    <span class="pointer-events-none absolute inset-y-0 left-4 flex items-center text-2xl font-semibold text-aubergine-400">$</span>
                    <input
                        id="amount"
                        ref="amountInput"
                        v-model="form.amount"
                        type="text"
                        inputmode="decimal"
                        autocomplete="off"
                        required
                        placeholder="0.00"
                        class="input rounded-2xl px-10 py-3.5 text-center text-3xl font-bold tabular-nums"
                        :class="{ 'input-error': form.errors.amount }"
                    />
                </div>
                <p v-if="form.errors.amount" class="field-error text-center">{{ form.errors.amount }}</p>
            </div>

            <div class="card-body space-y-6">
                <fieldset>
                    <legend class="label">نوع المصروف</legend>
                    <div class="flex flex-wrap gap-2">
                        <label v-for="category in categories" :key="category.id" class="chip">
                            <input v-model="form.expense_category_id" type="radio" name="expense_category_id" :value="category.id" required class="sr-only" />
                            {{ category.name }}
                        </label>
                        <Link v-if="canManage" :href="route('expense-categories.index')" class="chip border-dashed text-aubergine-500">
                            <Icon name="pencil" class="h-4 w-4" /> إدارة الأنواع
                        </Link>
                    </div>
                    <p v-if="!categories.length" class="hint">لا توجد أنواع مصاريف بعد.</p>
                    <p v-if="form.errors.expense_category_id" class="field-error">{{ form.errors.expense_category_id }}</p>
                </fieldset>

                <fieldset>
                    <legend class="label">المحل</legend>
                    <div class="flex flex-wrap gap-2">
                        <label v-if="canManage" class="chip">
                            <input v-model="form.shop_id" type="radio" name="shop_id" value="" class="sr-only" />
                            مصروف عام
                        </label>
                        <label v-for="shop in shops" :key="shop.id" class="chip">
                            <input v-model="form.shop_id" type="radio" name="shop_id" :value="shop.id" :required="!canManage" class="sr-only" />
                            <Icon name="shop" class="h-4 w-4" /> {{ shop.name }}
                        </label>
                    </div>
                    <p v-if="form.errors.shop_id" class="field-error">{{ form.errors.shop_id }}</p>
                    <p v-else-if="canManage && form.shop_id === ''" class="hint">المصروف العام غير مرتبط بمحل محدد، ويتوزع على المحلات في التقارير.</p>
                </fieldset>

                <div v-if="canManage">
                    <label for="expense_date" class="label">التاريخ</label>
                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            v-for="choice in dateChoices"
                            :key="choice.label"
                            type="button"
                            class="chip"
                            :class="{ 'chip-on': form.expense_date === choice.value }"
                            :aria-pressed="form.expense_date === choice.value"
                            @click="form.expense_date = choice.value"
                        >
                            {{ choice.label }}
                        </button>
                        <input id="expense_date" v-model="form.expense_date" type="date" required class="input w-auto min-w-44" :class="{ 'input-error': form.errors.expense_date }" />
                    </div>
                    <p v-if="form.errors.expense_date" class="field-error">{{ form.errors.expense_date }}</p>
                </div>

                <div>
                    <label for="description" class="label">الوصف <span class="label-optional">(اختياري)</span></label>
                    <input
                        id="description"
                        v-model="form.description"
                        type="text"
                        maxlength="255"
                        list="expense-descriptions"
                        placeholder="مثال: فاتورة كهرباء الشهر"
                        class="input"
                        :class="{ 'input-error': form.errors.description }"
                    />
                    <datalist id="expense-descriptions">
                        <option v-for="description in descriptions" :key="description" :value="description" />
                    </datalist>
                    <p v-if="form.errors.description" class="field-error">{{ form.errors.description }}</p>
                </div>

                <p v-if="!canManage" class="alert alert-warning py-3 text-xs">
                    <Icon name="alert" class="h-4 w-4" />
                    تأكد من المبلغ قبل الحفظ: تعديل المصروف أو حذفه بعد حفظه من صلاحية المدير فقط.
                </p>
            </div>

            <div class="card-footer">
                <button type="submit" class="btn btn-primary btn-lg max-sm:w-full" :disabled="form.processing">
                    <Icon name="check" class="h-4 w-4" /> {{ editing ? 'حفظ التعديلات' : 'حفظ المصروف' }}
                </button>
                <button v-if="!editing" type="submit" value="another" class="btn btn-secondary btn-lg max-sm:w-full" :disabled="form.processing">
                    <Icon name="plus" class="h-4 w-4" /> حفظ وإضافة آخر
                </button>
                <Link :href="route('expenses.index')" class="btn btn-ghost ms-auto max-sm:w-full">إلغاء</Link>
            </div>
        </form>

        <aside class="space-y-6">
            <section class="card">
                <div class="card-header">
                    <h2 class="card-title"><Icon name="eye" /> ملخّص المصروف</h2>
                </div>
                <div class="card-body space-y-3 text-sm">
                    <p dir="ltr" class="text-center text-3xl font-bold tabular-nums" :class="amountCents > 0 ? 'text-aubergine-800' : 'text-aubergine-300'">
                        {{ moneyFromCents(amountCents) }}
                    </p>
                    <div class="kv"><span>النوع</span><span>{{ categoryName ?? '—' }}</span></div>
                    <div class="kv"><span>المحل</span><span>{{ shopName ?? '—' }}</span></div>
                    <div class="kv">
                        <span>التاريخ</span>
                        <bdi dir="ltr">{{ dateText || '—' }}</bdi>
                    </div>
                    <p v-if="form.description" class="rounded-xl bg-kils px-3 py-2 text-xs break-words text-aubergine-600">{{ form.description }}</p>
                </div>
            </section>

            <section v-if="!editing" class="card">
                <div class="card-header">
                    <h2 class="card-title"><Icon name="cash" /> آخر المصاريف</h2>
                    <span class="card-meta">هذا الشهر: <Money :value="monthTotal" /></span>
                </div>
                <ul v-if="recent.length" class="divide-y divide-aubergine-100/60">
                    <li v-for="item in recent" :key="item.id" class="flex items-center justify-between gap-3 px-5 py-3 text-sm sm:px-6">
                        <div class="min-w-0">
                            <p class="truncate font-medium">{{ item.category }}</p>
                            <p class="truncate text-xs text-aubergine-500">
                                <bdi dir="ltr">{{ shortDate(item.expense_date, page.props.today) }}</bdi>
                                · {{ item.shop ?? 'عام' }}<template v-if="item.description"> · {{ item.description }}</template>
                            </p>
                        </div>
                        <Money :value="item.amount" class="shrink-0 font-semibold" />
                    </li>
                </ul>
                <p v-else class="card-body text-sm text-aubergine-500">لم يُسجَّل أي مصروف بعد.</p>
                <div class="card-footer">
                    <Link :href="route('expenses.index')" class="card-link">عرض كل المصاريف <Icon name="chevron-left" class="h-4 w-4" /></Link>
                </div>
            </section>
        </aside>
    </div>
</template>
