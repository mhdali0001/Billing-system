<script setup>
import { computed, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import Amount from '@/components/Amount.vue';
import EmptyState from '@/components/EmptyState.vue';
import Icon from '@/components/Icon.vue';
import Money from '@/components/Money.vue';
import PageHeader from '@/components/PageHeader.vue';
import { cents, normalize } from '@/lib/format';

const props = defineProps({
    /** البائعون الذين لهم رصيد: { id, name, balance, balance_syp } */
    sellers: { type: Array, required: true },
    defaults: { type: Object, required: true },
});

const form = useForm({
    user_id: props.defaults.user_id,
    currency: 'USD',
    amount: '',
    exchange_rate: props.defaults.exchange_rate ? String(props.defaults.exchange_rate) : '',
    paid_on: props.defaults.paid_on,
    note: '',
});

const seller = computed(() => props.sellers.find((item) => item.id === form.user_id));
const syp = computed(() => form.currency === 'SYP');

const available = computed(() => (syp.value ? seller.value?.balance_syp : seller.value?.balance) ?? 0);
const typed = computed(() => cents(form.amount || 0));
const remaining = computed(() => (cents(available.value) - typed.value) / 100);
const over = computed(() => !!seller.value && typed.value > Math.max(0, cents(available.value)));
const dollars = computed(() => {
    const rate = Number(normalize(form.exchange_rate));
    return rate > 0 ? (Number(normalize(form.amount)) || 0) / rate : null;
});

const PARTS = [
    { label: 'ربع الرصيد', part: 0.25 },
    { label: 'نصفه', part: 0.5 },
    { label: 'كامل الرصيد', part: 1 },
];
const fill = (part) => {
    form.amount = String(Math.floor(Math.max(0, cents(available.value)) * part) / 100);
};

const initial = (name) => Array.from(name.trim())[0] ?? '';

// بائع رصيده بالليرة فقط: تُختار الليرة تلقائياً
watch(seller, (value) => {
    form.currency = value && value.balance <= 0 && value.balance_syp > 0 ? 'SYP' : 'USD';
    form.amount = '';
    form.clearErrors();
}, { immediate: true });

function setCurrency(currency) {
    form.currency = currency;
    form.amount = '';
    form.clearErrors('amount', 'exchange_rate');
}

function submit() {
    form.post(route('withdrawals.store'), { preserveScroll: true });
}
</script>

<template>
    <Head title="سحب راتب" />

    <PageHeader title="سحب راتب" subtitle="دفعة من رصيد البائع: رواتبه المستحقة وعمولاته." :back="route('withdrawals.index')" />

    <div v-if="!sellers.length" class="card mx-auto max-w-xl">
        <EmptyState title="لا يوجد بائع له رصيد حالياً" icon="wallet">
            <Link :href="route('salaries.index')" class="btn btn-primary mt-3">صفحة الرواتب</Link>
        </EmptyState>
    </div>

    <form v-else class="mx-auto max-w-xl space-y-4" @submit.prevent="submit">
        <fieldset class="card p-3 sm:p-4">
            <legend class="sr-only">البائع</legend>
            <div class="mb-2 px-1 text-sm font-semibold text-aubergine-700">لمن الدفعة؟</div>
            <div class="grid gap-2 sm:grid-cols-2">
                <label v-for="item in sellers" :key="item.id" class="flex cursor-pointer items-center gap-3 rounded-xl border border-aubergine-100 p-3 transition-colors hover:bg-aubergine-50/60 has-checked:border-aubergine-700 has-checked:bg-aubergine-50 has-checked:ring-1 has-checked:ring-aubergine-700 has-focus-visible:outline-2 has-focus-visible:outline-apricot-400">
                    <input v-model="form.user_id" type="radio" name="user_id" :value="item.id" required class="sr-only" />
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-aubergine-100 font-semibold text-aubergine-700" aria-hidden="true">{{ initial(item.name) }}</span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate font-semibold text-aubergine-900"><bdi>{{ item.name }}</bdi></span>
                        <span class="block text-xs text-aubergine-500">
                            <Money v-if="item.balance > 0 || !(item.balance_syp > 0)" :value="item.balance" />
                            <template v-if="item.balance > 0 && item.balance_syp > 0"> · </template>
                            <Amount v-if="item.balance_syp > 0" :value="item.balance_syp" currency="SYP" />
                        </span>
                    </span>
                    <Icon v-if="form.user_id === item.id" name="check" class="h-5 w-5 shrink-0 text-aubergine-700" />
                </label>
            </div>
            <p v-if="form.errors.user_id" class="field-error">{{ form.errors.user_id }}</p>
        </fieldset>

        <div class="card p-4 text-center sm:p-6">
            <div class="mx-auto grid max-w-64 grid-cols-2 gap-1 rounded-2xl bg-aubergine-100/60 p-1" role="group" aria-label="من رصيد">
                <button v-for="(label, value) in { USD: 'دولار', SYP: 'ليرة سورية' }" :key="value" type="button" class="rounded-xl py-2 text-sm font-medium transition-colors" :class="form.currency === value ? 'bg-white font-semibold text-aubergine-800 shadow-control' : 'text-aubergine-600'" :aria-pressed="form.currency === value" @click="setCurrency(value)">
                    {{ label }}
                </button>
            </div>

            <label for="amount" class="mt-4 block text-sm font-medium text-aubergine-500">المبلغ</label>
            <div class="mt-2 flex items-center justify-center gap-2 border-b-2 pb-2 focus-within:border-aubergine-700" :class="form.errors.amount || over ? 'border-loss-600' : 'border-aubergine-200'" dir="ltr">
                <span class="shrink-0 text-2xl font-semibold text-aubergine-400">{{ syp ? 'ل.س' : '$' }}</span>
                <input id="amount" v-model="form.amount" type="text" inputmode="decimal" required autocomplete="off" placeholder="0" class="w-full max-w-60 min-w-0 bg-transparent text-center text-4xl font-semibold text-aubergine-900 tabular-nums placeholder:text-aubergine-200 focus:outline-none" />
            </div>
            <p v-if="form.errors.amount" class="field-error">{{ form.errors.amount }}</p>
            <p v-else-if="over" class="field-error">المبلغ أكبر من الرصيد المتاح.</p>

            <div v-if="seller" class="mt-3 flex flex-wrap justify-center gap-2">
                <button v-for="option in PARTS" :key="option.part" type="button" class="chip" :disabled="available <= 0" @click="fill(option.part)">{{ option.label }}</button>
            </div>

            <dl v-if="seller" class="mt-4 grid grid-cols-2 divide-x divide-aubergine-100 rounded-xl bg-kils py-3 text-sm">
                <div>
                    <dt class="text-xs text-aubergine-500">الرصيد الحالي</dt>
                    <dd class="mt-1 font-semibold text-aubergine-800"><Amount :value="available" :currency="form.currency" /></dd>
                </div>
                <div>
                    <dt class="text-xs text-aubergine-500">يبقى بعد السحب</dt>
                    <dd class="mt-1 font-semibold" :class="remaining < 0 ? 'text-loss-700' : 'text-kashani-700'"><Amount :value="remaining" :currency="form.currency" /></dd>
                </div>
            </dl>

            <div v-if="syp" class="mt-4 text-start">
                <label for="exchange_rate" class="label">سعر الصرف (ليرة لكل دولار)</label>
                <input id="exchange_rate" v-model="form.exchange_rate" type="text" inputmode="decimal" dir="ltr" required class="input py-3 tabular-nums" :class="{ 'input-error': form.errors.exchange_rate }" />
                <p v-if="form.errors.exchange_rate" class="field-error">{{ form.errors.exchange_rate }}</p>
                <p v-else-if="dollars !== null" class="hint">يعادل <Money :value="dollars" /></p>
            </div>
        </div>

        <div class="card space-y-4 p-4 sm:p-6">
            <div>
                <label for="paid_on" class="label">التاريخ</label>
                <input id="paid_on" v-model="form.paid_on" type="date" :max="defaults.paid_on" required class="input py-3" :class="{ 'input-error': form.errors.paid_on }" />
                <p v-if="form.errors.paid_on" class="field-error">{{ form.errors.paid_on }}</p>
            </div>
            <div>
                <label for="note" class="label">ملاحظة <span class="label-optional">(اختياري)</span></label>
                <input id="note" v-model="form.note" type="text" maxlength="255" class="input py-3" />
            </div>
        </div>

        <div class="save-bar sticky z-20 flex gap-3 rounded-2xl border border-aubergine-100 bg-white p-2.5 shadow-raised lg:static lg:border-0 lg:bg-transparent lg:p-0 lg:shadow-none">
            <button type="submit" class="btn btn-primary btn-lg flex-1" :disabled="form.processing || over"><Icon name="check" class="h-5 w-5" /> حفظ السحب</button>
            <Link :href="route('withdrawals.index')" class="btn btn-secondary btn-lg">إلغاء</Link>
        </div>
    </form>
</template>
