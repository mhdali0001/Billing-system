<script setup>
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import Icon from '@/components/Icon.vue';
import PageHeader from '@/components/PageHeader.vue';

const props = defineProps({
    withdrawal: { type: Object, default: null },
    defaults: { type: Object, default: null },
    shops: { type: Array, required: true },
    recipients: { type: Array, default: () => [] },
});

const editing = computed(() => props.withdrawal !== null);
const title = computed(() => (editing.value ? 'تعديل سحب' : 'سحب جديد'));

const form = useForm({
    shop_id: props.withdrawal?.shop_id ?? props.defaults?.shop_id ?? '',
    recipient: props.withdrawal?.recipient ?? '',
    amount: props.withdrawal?.amount ?? '',
    withdrawal_date: props.withdrawal?.withdrawal_date ?? props.defaults?.withdrawal_date ?? '',
    reason: props.withdrawal?.reason ?? '',
});

function submit() {
    if (editing.value) {
        form.put(route('owner-withdrawals.update', props.withdrawal.id), { preserveScroll: true });
    } else {
        form.post(route('owner-withdrawals.store'), { preserveScroll: true });
    }
}
</script>

<template>
    <Head :title="title" />

    <PageHeader :title="title" :back="route('owner-withdrawals.index')" />

    <form class="card max-w-2xl" @submit.prevent="submit">
        <div class="card-header">
            <h2 class="card-title"><Icon name="withdraw" /> بيانات السحب</h2>
        </div>
        <div class="card-body space-y-5">
        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <label for="shop_id" class="label">المحل</label>
                <select id="shop_id" v-model="form.shop_id" required class="input" :class="{ 'input-error': form.errors.shop_id }">
                    <option value="">اختر المحل…</option>
                    <option v-for="shop in shops" :key="shop.id" :value="shop.id">{{ shop.name }}</option>
                </select>
                <p v-if="form.errors.shop_id" class="field-error">{{ form.errors.shop_id }}</p>
            </div>
            <div>
                <label for="recipient" class="label">اسم الساحب</label>
                <input
                    id="recipient"
                    v-model="form.recipient"
                    type="text"
                    required
                    maxlength="120"
                    list="recipients"
                    placeholder="مثال: المالك"
                    class="input"
                    :class="{ 'input-error': form.errors.recipient }"
                />
                <datalist id="recipients">
                    <option v-for="name in recipients" :key="name" :value="name"></option>
                </datalist>
                <p v-if="form.errors.recipient" class="field-error">{{ form.errors.recipient }}</p>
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
            <div>
                <label for="withdrawal_date" class="label">التاريخ</label>
                <input
                    id="withdrawal_date"
                    v-model="form.withdrawal_date"
                    type="date"
                    required
                    class="input"
                    :class="{ 'input-error': form.errors.withdrawal_date }"
                />
                <p v-if="form.errors.withdrawal_date" class="field-error">{{ form.errors.withdrawal_date }}</p>
            </div>
        </div>
        <div>
            <label for="reason" class="label">السبب <span class="label-optional">(اختياري)</span></label>
            <input id="reason" v-model="form.reason" type="text" maxlength="255" class="input" :class="{ 'input-error': form.errors.reason }" />
            <p v-if="form.errors.reason" class="field-error">{{ form.errors.reason }}</p>
        </div>
        </div>

        <div class="card-footer">
            <button type="submit" class="btn btn-primary max-sm:w-full max-sm:py-3" :disabled="form.processing">
                <Icon name="check" class="h-4 w-4" /> {{ editing ? 'حفظ التعديلات' : 'حفظ السحب' }}
            </button>
            <Link :href="route('owner-withdrawals.index')" class="btn btn-ghost max-sm:w-full">إلغاء</Link>
        </div>
    </form>
</template>
