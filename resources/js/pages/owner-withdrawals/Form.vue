<script setup>
import { computed } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import Icon from '@/components/Icon.vue';
import PageHeader from '@/components/PageHeader.vue';

const props = defineProps({
    withdrawal: { type: Object, default: null },
    defaults: { type: Object, default: null },
    recipients: { type: Array, default: () => [] },
});

const page = usePage();
const editing = computed(() => props.withdrawal !== null);
const title = computed(() => (editing.value ? 'تعديل سحب' : 'سحب جديد'));

const form = useForm({
    // المستخدم المعتاد هو نفسه كل مرة
    recipient: props.withdrawal?.recipient ?? (props.recipients.length === 1 ? props.recipients[0] : ''),
    amount: props.withdrawal?.amount ?? '',
    withdrawal_date: props.withdrawal?.withdrawal_date ?? props.defaults?.withdrawal_date ?? '',
    reason: props.withdrawal?.reason ?? '',
});

const yesterday = computed(() => {
    const date = new Date(`${page.props.today}T00:00:00Z`);
    date.setUTCDate(date.getUTCDate() - 1);
    return date.toISOString().slice(0, 10);
});
const dates = computed(() => [
    { label: 'اليوم', value: page.props.today },
    { label: 'أمس', value: yesterday.value },
]);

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

    <form class="mx-auto max-w-xl space-y-4" @submit.prevent="submit">
        <!-- المبلغ أولاً وبخط كبير: هو ما يُكتب في كل مرة -->
        <div class="card p-5 text-center sm:p-7">
            <label for="amount" class="text-sm font-medium text-aubergine-500">المبلغ المسحوب</label>
            <div class="mt-3 flex items-center justify-center gap-2 border-b-2 pb-2 focus-within:border-aubergine-700" :class="form.errors.amount ? 'border-loss-600' : 'border-aubergine-200'" dir="ltr">
                <span class="text-3xl font-semibold text-aubergine-400">$</span>
                <input
                    id="amount"
                    v-model="form.amount"
                    type="text"
                    inputmode="decimal"
                    required
                    autocomplete="off"
                    placeholder="0.00"
                    class="w-full min-w-0 max-w-56 bg-transparent text-center text-4xl font-semibold text-aubergine-900 tabular-nums placeholder:text-aubergine-200 focus:outline-none"
                />
            </div>
            <p v-if="form.errors.amount" class="field-error">{{ form.errors.amount }}</p>
        </div>

        <div class="card space-y-5 p-4 sm:p-6">
            <div>
                <label for="recipient" class="label">اسم الساحب</label>
                <input id="recipient" v-model="form.recipient" type="text" required maxlength="120" placeholder="مثال: المالك" class="input py-3" :class="{ 'input-error': form.errors.recipient }" />
                <div v-if="recipients.length" class="mt-2 flex flex-wrap items-center gap-2">
                    <span class="text-xs text-aubergine-500">أسماء سبق إدخالها:</span>
                    <button v-for="name in recipients" :key="name" type="button" class="chip" :class="{ 'chip-on': form.recipient === name }" :aria-pressed="form.recipient === name" @click="form.recipient = name">
                        {{ name }}
                    </button>
                </div>
                <p v-if="form.errors.recipient" class="field-error">{{ form.errors.recipient }}</p>
            </div>

            <div>
                <label for="withdrawal_date" class="label">التاريخ</label>
                <div class="mb-2 flex gap-2">
                    <button v-for="option in dates" :key="option.value" type="button" class="chip flex-1 justify-center" :class="{ 'chip-on': form.withdrawal_date === option.value }" :aria-pressed="form.withdrawal_date === option.value" @click="form.withdrawal_date = option.value">
                        {{ option.label }}
                    </button>
                </div>
                <input id="withdrawal_date" v-model="form.withdrawal_date" type="date" required class="input py-3" :class="{ 'input-error': form.errors.withdrawal_date }" />
                <p v-if="form.errors.withdrawal_date" class="field-error">{{ form.errors.withdrawal_date }}</p>
            </div>

            <div>
                <label for="reason" class="label">السبب <span class="label-optional">(اختياري)</span></label>
                <input id="reason" v-model="form.reason" type="text" maxlength="255" class="input py-3" :class="{ 'input-error': form.errors.reason }" />
                <p v-if="form.errors.reason" class="field-error">{{ form.errors.reason }}</p>
            </div>
        </div>

        <!-- على الجوال يبقى زر الحفظ ظاهراً فوق الشريط السفلي -->
        <div class="save-bar sticky z-20 flex gap-3 rounded-2xl border border-aubergine-100 bg-white p-2.5 shadow-raised lg:static lg:border-0 lg:bg-transparent lg:p-0 lg:shadow-none">
            <button type="submit" class="btn btn-primary btn-lg flex-1" :disabled="form.processing">
                <Icon name="check" class="h-5 w-5" /> {{ editing ? 'حفظ التعديلات' : 'حفظ السحب' }}
            </button>
            <Link :href="route('owner-withdrawals.index')" class="btn btn-secondary btn-lg">إلغاء</Link>
        </div>
    </form>
</template>
