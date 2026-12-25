<script setup>
/**
 * فلاتر قائمة الفواتير: بحث فوري في كل شيء، أزرار للفترة، فلاتر متقدمة، وشارات لما هو مفعّل.
 * كل تغيير يُطبَّق مباشرة (الكتابة بعد توقف قصير).
 */
import { computed, onBeforeUnmount, reactive, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import Icon from './Icon.vue';
import { number, slashDate } from '@/lib/format';

const props = defineProps({
    filters: { type: Object, required: true },
    range: { type: Object, required: true },
    periodChosen: { type: Boolean, default: false },
    shops: { type: Array, default: () => [] },
    sellers: { type: Array, default: () => [] },
    products: { type: Array, default: () => [] },
    installmentCount: { type: Number, default: 0 },
});

const page = usePage();
const isAdmin = computed(() => !!page.props.auth.user?.is_admin);

const PAYMENTS = { '': 'كل الفواتير', cash: 'نقدي', installment: 'تقسيط' };
const STATUSES = { '': 'كل الحالات', active: 'فعّالة', cancelled: 'ملغاة' };
const COLLECTIONS = { '': 'الكل', open: 'عليها متبقٍّ', overdue: 'متأخرة', settled: 'مسددة' };
const SORTS = { '': 'الأحدث أولاً', oldest: 'الأقدم أولاً', total_desc: 'الأعلى مبلغاً', total_asc: 'الأقل مبلغاً', profit_desc: 'الأعلى ربحاً' };
const ADVANCED = ['shop_id', 'user_id', 'status', 'collection', 'product', 'min_total', 'max_total', 'sort'];

// period الفارغ = لم يختره المستخدم: الخادم يختار (هذا الشهر، وكل الفترات عند البحث أو التقسيط)
const state = reactive({
    ...props.filters,
    period: props.periodChosen ? props.range.period : '',
    from: props.range.from,
    to: props.range.to,
});

const advancedCount = computed(() => ADVANCED.filter((key) => state[key]).length);
const open = ref(advancedCount.value > 0);
const currentPeriod = computed(() => state.period || props.range.period);

// الحقل ضيق على الجوال: تلميح أقصر
const narrow = window.matchMedia('(width < 40rem)').matches;

let timer = null;
onBeforeUnmount(() => clearTimeout(timer));

function submit() {
    clearTimeout(timer);
    const params = {};
    for (const [key, value] of Object.entries(state)) {
        if (value === '' || value === null || value === undefined) continue;
        if ((key === 'from' || key === 'to') && state.period !== 'custom') continue;
        params[key] = value;
    }
    router.get(route('invoices.index'), params, { preserveState: true, preserveScroll: true, replace: true });
}

function later() {
    clearTimeout(timer);
    timer = setTimeout(submit, 400);
}

function setPeriod(period) {
    state.period = period;
    if (period === 'custom') {
        state.from = props.range.period === 'all' ? page.props.today : props.range.from;
        state.to = page.props.today;
    }
    submit();
}

function setPayment(payment) {
    state.payment = payment;
    if (payment !== 'installment') state.collection = '';
    // الأقساط القديمة ما زالت تُحصَّل: تبويب التقسيط يبدأ بكل الفترات
    if (payment === 'installment') state.period = '';
    submit();
}

function setCollection() {
    if (state.collection) state.payment = 'installment';
    submit();
}

function clear(...keys) {
    for (const key of keys) state[key] = '';
    submit();
}

function clearAll() {
    for (const key of ['q', 'payment', 'period', ...ADVANCED]) state[key] = '';
    submit();
}

const nameOf = (list, id) => list.find((item) => String(item.id) === id)?.name ?? id;

// تُبنى من قيم الخادم (المطبَّقة فعلاً) لا مما يُكتب الآن
const active = computed(() => {
    const f = props.filters;
    const chips = [];
    const add = (show, label, ...keys) => show && chips.push({ label, keys });

    add(f.q, `بحث: ${f.q}`, 'q');
    add(props.periodChosen, `الفترة: ${page.props.periods[props.range.period]}`, 'period');
    add(f.payment, `الدفع: ${PAYMENTS[f.payment]}`, 'payment', 'collection');
    add(f.shop_id, `المحل: ${nameOf(props.shops, f.shop_id)}`, 'shop_id');
    add(f.user_id, `البائع: ${nameOf(props.sellers, f.user_id)}`, 'user_id');
    add(f.status, `الحالة: ${STATUSES[f.status]}`, 'status');
    add(f.collection, `التحصيل: ${COLLECTIONS[f.collection]}`, 'collection');
    add(f.product, `المنتج: ${f.product}`, 'product');
    add(f.min_total, `المبلغ من $${f.min_total}`, 'min_total');
    add(f.max_total, `المبلغ حتى $${f.max_total}`, 'max_total');
    add(f.sort, `الترتيب: ${SORTS[f.sort]}`, 'sort');

    return chips;
});
</script>

<template>
    <div class="no-print mb-6 space-y-3">
        <div class="flex flex-wrap gap-2 max-sm:grid max-sm:grid-cols-3 max-sm:gap-1 max-sm:rounded-2xl max-sm:bg-aubergine-100/60 max-sm:p-1" role="group" aria-label="طريقة الدفع">
            <button v-for="(label, value) in PAYMENTS" :key="value" type="button" class="chip px-5 max-sm:justify-center max-sm:rounded-xl max-sm:border-0 max-sm:px-2" :class="state.payment === value ? 'chip-on max-sm:bg-white max-sm:font-semibold max-sm:shadow-control' : 'max-sm:bg-transparent'" :aria-pressed="state.payment === value" @click="setPayment(value)">
                {{ label }}
                <span v-if="value === 'installment' && installmentCount" class="badge badge-apricot ms-1 max-sm:ms-0">{{ number(installmentCount) }}</span>
            </button>
        </div>

        <form class="card flex flex-col gap-4 p-3 sm:p-4" role="search" @submit.prevent="submit">
            <div class="flex gap-2">
                <div class="relative min-w-0 flex-1">
                    <Icon name="search" class="pointer-events-none absolute start-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-aubergine-400" />
                    <input
                        v-model="state.q"
                        type="search"
                        class="input py-3 ps-10"
                        aria-label="بحث في الفواتير"
                        :placeholder="narrow ? 'ابحث: رقم، زبون، منتج…' : 'ابحث برقم الفاتورة، رمز التحقق، الزبون، الهاتف، المنتج، البائع، المحل، المبلغ…'"
                        @input="later"
                    />
                </div>
                <button type="button" class="btn btn-secondary" :class="{ 'chip-on': open }" :aria-expanded="open" aria-controls="invoice-advanced" @click="open = !open">
                    <Icon name="filter" class="h-4 w-4" />
                    <span class="max-sm:sr-only">فلاتر متقدمة</span>
                    <span v-if="advancedCount" class="badge badge-apricot">{{ number(advancedCount) }}</span>
                    <Icon name="chevron-down" class="h-4 w-4 transition-transform max-sm:hidden" :class="{ 'rotate-180': open }" />
                </button>
            </div>

            <div class="relative sm:hidden">
                <Icon name="calendar" class="pointer-events-none absolute start-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-aubergine-400" />
                <select class="input py-2.5 ps-10 font-medium" aria-label="الفترة" :value="currentPeriod" @change="setPeriod($event.target.value)">
                    <option v-for="(label, key) in page.props.periods" :key="key" :value="key">{{ label }}</option>
                </select>
            </div>

            <div class="flex gap-2 overflow-x-auto pb-1 max-sm:hidden" role="group" aria-label="الفترة">
                <button
                    v-for="(label, key) in page.props.periods"
                    :key="key"
                    type="button"
                    class="chip"
                    :class="{ 'chip-on': currentPeriod === key }"
                    :aria-pressed="currentPeriod === key"
                    @click="setPeriod(key)"
                >
                    {{ label }}
                </button>
            </div>

            <div v-if="currentPeriod === 'custom'" class="flex flex-wrap items-end gap-3">
                <div class="max-sm:flex-1">
                    <label for="from" class="label text-xs">من</label>
                    <input id="from" v-model="state.from" type="date" class="input py-2" @change="submit" />
                </div>
                <div class="max-sm:flex-1">
                    <label for="to" class="label text-xs">إلى</label>
                    <input id="to" v-model="state.to" type="date" class="input py-2" @change="submit" />
                </div>
            </div>

            <div v-show="open" id="invoice-advanced" class="grid grid-cols-2 gap-3 border-t border-aubergine-100/70 pt-4 md:grid-cols-4">
                <div v-if="shops.length > 1">
                    <label for="shop_id" class="label text-xs">المحل</label>
                    <select id="shop_id" v-model="state.shop_id" class="input py-2" @change="submit">
                        <option value="">كل المحلات</option>
                        <option v-for="shop in shops" :key="shop.id" :value="String(shop.id)">{{ shop.name }}{{ shop.is_active === false ? ' (معطّل)' : '' }}</option>
                    </select>
                </div>
                <div v-if="isAdmin">
                    <label for="user_id" class="label text-xs">البائع</label>
                    <select id="user_id" v-model="state.user_id" class="input py-2" @change="submit">
                        <option value="">كل البائعين</option>
                        <option v-for="seller in sellers" :key="seller.id" :value="String(seller.id)">{{ seller.name }}</option>
                    </select>
                </div>
                <div>
                    <label for="status" class="label text-xs">الحالة</label>
                    <select id="status" v-model="state.status" class="input py-2" @change="submit">
                        <option v-for="(label, value) in STATUSES" :key="value" :value="value">{{ label }}</option>
                    </select>
                </div>
                <div>
                    <label for="collection" class="label text-xs">تحصيل الأقساط</label>
                    <select id="collection" v-model="state.collection" class="input py-2" @change="setCollection">
                        <option v-for="(label, value) in COLLECTIONS" :key="value" :value="value">{{ label }}</option>
                    </select>
                </div>
                <div>
                    <label for="product" class="label text-xs">المنتج</label>
                    <input id="product" v-model="state.product" type="text" list="filter-products" class="input py-2" placeholder="اسم المنتج" autocomplete="off" @input="later" />
                    <datalist id="filter-products">
                        <option v-for="name in products" :key="name" :value="name" />
                    </datalist>
                </div>
                <div>
                    <label for="min_total" class="label text-xs">المبلغ من ($)</label>
                    <input id="min_total" v-model="state.min_total" type="text" inputmode="decimal" dir="ltr" class="input py-2" @input="later" />
                </div>
                <div>
                    <label for="max_total" class="label text-xs">المبلغ إلى ($)</label>
                    <input id="max_total" v-model="state.max_total" type="text" inputmode="decimal" dir="ltr" class="input py-2" @input="later" />
                </div>
                <div>
                    <label for="sort" class="label text-xs">الترتيب</label>
                    <select id="sort" v-model="state.sort" class="input py-2" @change="submit">
                        <option v-for="(label, value) in SORTS" :key="value" :value="value">{{ label }}</option>
                    </select>
                </div>
            </div>
        </form>

        <div v-if="active.length" class="flex flex-wrap items-center gap-2">
            <button v-for="chip in active" :key="chip.keys[0]" type="button" class="badge badge-plum cursor-pointer py-1 hover:bg-aubergine-200/70" :aria-label="`إزالة الفلتر ${chip.label}`" @click="clear(...chip.keys)">
                <bdi>{{ chip.label }}</bdi>
                <Icon name="x" class="h-3 w-3" />
            </button>
            <button type="button" class="btn btn-ghost btn-sm" @click="clearAll">مسح الكل</button>
            <span v-if="range.period === 'custom'" class="ms-auto text-xs text-aubergine-500">
                <bdi dir="ltr">{{ slashDate(range.from) }}</bdi> – <bdi dir="ltr">{{ slashDate(range.to) }}</bdi>
            </span>
        </div>
    </div>
</template>
