<script setup>
// بطاقة الأقساط في صفحة الفاتورة: الجدول، الدفعات، وتسجيل دفعة.
import { computed } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import Icon from './Icon.vue';
import Money from './Money.vue';
import { share, slashDate } from '@/lib/format';

const props = defineProps({
    invoice: { type: Object, required: true },
    plan: { type: Object, required: true },
});

const page = usePage();
const isAdmin = computed(() => !!page.props.auth?.user?.is_admin);
const canPay = computed(() => !props.invoice.cancelled && props.plan.remaining > 0);
const progress = computed(() => Math.min(100, share(props.plan.paid, Number(props.invoice.total)) ?? 0));
const nextInstallment = computed(() => props.plan.installments.find((row) => row.status !== 'paid'));

const STATUS = {
    paid: ['مسدد', 'badge-green'],
    partial: ['جزئي', 'badge-apricot'],
    overdue: ['متأخر', 'badge-red'],
    upcoming: ['قادم', 'badge-gray'],
};

const form = useForm({ amount: '', note: '', ...(isAdmin.value ? { paid_on: page.props.today } : {}) });

function fillNext() {
    const row = nextInstallment.value;
    if (row) form.amount = (Math.round((row.amount - row.paid) * 100) / 100).toFixed(2);
}

function pay() {
    if (!confirm(`تأكيد استلام ${form.amount} دولار من الزبون؟`)) return;
    form.post(route('invoices.payments.store', props.invoice.id), { preserveScroll: true, onSuccess: () => form.reset() });
}

function destroy(payment) {
    if (confirm('حذف هذه الدفعة؟')) router.delete(route('invoice-payments.destroy', payment.id), { preserveScroll: true });
}
</script>

<template>
    <section class="card overflow-hidden">
        <div class="card-header">
            <h2 class="card-title"><Icon name="calendar" /> الأقساط ({{ plan.frequency }})</h2>
            <span class="badge" :class="plan.remaining > 0 ? 'badge-apricot' : 'badge-green'">{{ plan.remaining > 0 ? 'قيد التحصيل' : 'مسددة بالكامل' }}</span>
        </div>
        <div class="card-body space-y-4">
            <div class="flex justify-between text-sm font-semibold">
                <span>المدفوع <Money :value="plan.paid" /></span>
                <span>المتبقي <Money :value="plan.remaining" /></span>
            </div>
            <div class="h-1.5 overflow-hidden rounded-full bg-aubergine-100" aria-hidden="true">
                <div class="h-full rounded-full bg-chart" :style="{ width: `${progress}%` }"></div>
            </div>

            <form v-if="canPay" class="flex flex-wrap items-end gap-3 rounded-xl bg-kils p-4" @submit.prevent="pay">
                <div class="w-36">
                    <label for="payment_amount" class="label">دفعة جديدة $</label>
                    <input id="payment_amount" v-model="form.amount" type="text" inputmode="decimal" dir="ltr" required class="input tabular-nums" :class="{ 'input-error': form.errors.amount }" />
                </div>
                <div v-if="isAdmin" class="w-40">
                    <label for="paid_on" class="label">التاريخ</label>
                    <input id="paid_on" v-model="form.paid_on" type="date" :max="page.props.today" class="input" :class="{ 'input-error': form.errors.paid_on }" />
                </div>
                <div class="min-w-40 flex-1">
                    <label for="payment_note" class="label">ملاحظة</label>
                    <input id="payment_note" v-model="form.note" type="text" maxlength="255" class="input" />
                </div>
                <button type="button" class="btn btn-ghost" @click="fillNext">قيمة القسط القادم</button>
                <button type="submit" class="btn btn-primary" :disabled="form.processing"><Icon name="check" class="h-4 w-4" /> تسجيل الدفعة</button>
                <p v-if="form.errors.amount || form.errors.paid_on" class="field-error mt-0 w-full">{{ form.errors.amount || form.errors.paid_on }}</p>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>القسط</th>
                        <th>الاستحقاق</th>
                        <th class="num">المبلغ</th>
                        <th class="num">المسدد</th>
                        <th>الحالة</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in plan.installments" :key="row.sequence">
                        <td>{{ row.sequence }}</td>
                        <td class="tabular-nums whitespace-nowrap">{{ row.due_date }}</td>
                        <td class="num"><Money :value="row.amount" /></td>
                        <td class="num"><Money :value="row.paid" /></td>
                        <td><span class="badge" :class="STATUS[row.status][1]">{{ STATUS[row.status][0] }}</span></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-if="plan.payments.length" class="border-t border-aubergine-100">
            <h3 class="px-5 pt-4 text-sm font-semibold text-aubergine-800 sm:px-6">الدفعات المستلمة</h3>
            <ul class="divide-y divide-aubergine-100/60">
                <li v-for="payment in plan.payments" :key="payment.id" class="flex items-center gap-3 px-5 py-3 text-sm sm:px-6">
                    <div class="min-w-0 flex-1">
                        <bdi dir="ltr" class="tabular-nums">{{ slashDate(payment.paid_on) }}</bdi>
                        <span v-if="payment.down" class="badge badge-plum ms-2">دفعة أولى</span>
                        <div class="text-xs text-aubergine-500">استلمها {{ payment.by }}<template v-if="payment.note"> · {{ payment.note }}</template></div>
                    </div>
                    <Money :value="payment.amount" class="font-semibold" />
                    <button v-if="isAdmin && !payment.down" type="button" class="btn-icon btn-icon-danger" aria-label="حذف الدفعة" title="حذف" @click="destroy(payment)">
                        <Icon name="trash" class="h-4 w-4" />
                    </button>
                </li>
            </ul>
        </div>
    </section>
</template>
