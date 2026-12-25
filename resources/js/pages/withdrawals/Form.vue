<script setup>
import { computed, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import Amount from '@/components/Amount.vue';
import Icon from '@/components/Icon.vue';
import Money from '@/components/Money.vue';
import PageHeader from '@/components/PageHeader.vue';
import { normalize } from '@/lib/format';

const props = defineProps({
    /** البائعون الذين لهم رصيد: { id, name, balance } */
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

const available = computed(() => (form.currency === 'SYP' ? seller.value?.balance_syp : seller.value?.balance) ?? 0);
const dollars = computed(() => {
    const rate = Number(normalize(form.exchange_rate));
    return rate > 0 ? (Number(normalize(form.amount)) || 0) / rate : null;
});

// بائع رصيده بالليرة فقط: تُختار الليرة تلقائياً
watch(seller, (value) => {
    form.currency = value && value.balance <= 0 && value.balance_syp > 0 ? 'SYP' : 'USD';
    form.amount = '';
}, { immediate: true });

function submit() {
    form.post(route('withdrawals.store'), { preserveScroll: true });
}
</script>

<template>
    <Head title="سحب راتب" />

    <PageHeader title="سحب راتب" :back="route('withdrawals.index')" />

    <form class="card max-w-2xl" @submit.prevent="submit">
        <div class="card-header">
            <h2 class="card-title"><Icon name="withdraw" /> بيانات السحب</h2>
        </div>
        <div class="card-body grid gap-5 sm:grid-cols-2">
            <div>
                <label for="user_id" class="label">البائع</label>
                <select id="user_id" v-model="form.user_id" required class="input" :class="{ 'input-error': form.errors.user_id }">
                    <option value="">اختر البائع…</option>
                    <option v-for="item in sellers" :key="item.id" :value="item.id">{{ item.name }}</option>
                </select>
                <p v-if="form.errors.user_id" class="field-error">{{ form.errors.user_id }}</p>
                <p v-else-if="!sellers.length" class="hint">لا يوجد بائع له رصيد حالياً.</p>
            </div>
            <div>
                <label for="currency" class="label">من رصيد</label>
                <select id="currency" v-model="form.currency" class="input" @change="form.amount = ''">
                    <option value="USD">دولار</option>
                    <option value="SYP">ليرة سورية</option>
                </select>
            </div>
            <div>
                <label for="amount" class="label">المبلغ {{ form.currency === 'SYP' ? 'بالليرة' : 'بالدولار' }}</label>
                <input id="amount" v-model="form.amount" type="text" inputmode="decimal" dir="ltr" required placeholder="0.00" class="input tabular-nums" :class="{ 'input-error': form.errors.amount }" />
                <p v-if="form.errors.amount" class="field-error">{{ form.errors.amount }}</p>
                <p v-else-if="seller" class="hint">
                    رصيده <Amount :value="available" :currency="form.currency" />
                    <button type="button" class="card-link ms-2" @click="form.amount = String(Math.max(0, available))">كامل الرصيد</button>
                </p>
            </div>
            <div v-if="form.currency === 'SYP'">
                <label for="exchange_rate" class="label">سعر الصرف (ليرة لكل دولار)</label>
                <input id="exchange_rate" v-model="form.exchange_rate" type="text" inputmode="decimal" dir="ltr" required class="input tabular-nums" :class="{ 'input-error': form.errors.exchange_rate }" />
                <p v-if="form.errors.exchange_rate" class="field-error">{{ form.errors.exchange_rate }}</p>
                <p v-else-if="dollars !== null" class="hint">يعادل <Money :value="dollars" /></p>
            </div>
            <div>
                <label for="paid_on" class="label">التاريخ</label>
                <input id="paid_on" v-model="form.paid_on" type="date" :max="defaults.paid_on" required class="input" :class="{ 'input-error': form.errors.paid_on }" />
                <p v-if="form.errors.paid_on" class="field-error">{{ form.errors.paid_on }}</p>
            </div>
            <div>
                <label for="note" class="label">ملاحظة <span class="label-optional">(اختياري)</span></label>
                <input id="note" v-model="form.note" type="text" maxlength="255" class="input" />
            </div>
        </div>
        <div class="card-footer">
            <button type="submit" class="btn btn-primary" :disabled="form.processing"><Icon name="check" class="h-4 w-4" /> حفظ السحب</button>
            <Link :href="route('withdrawals.index')" class="btn btn-ghost">إلغاء</Link>
        </div>
    </form>
</template>
