<script setup>
import { computed } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import Amount from '@/components/Amount.vue';
import EmptyState from '@/components/EmptyState.vue';
import Icon from '@/components/Icon.vue';
import Money from '@/components/Money.vue';
import PageHeader from '@/components/PageHeader.vue';
import Stat from '@/components/Stat.vue';
import { normalize, rate, slashDate } from '@/lib/format';

const props = defineProps({
    canManage: { type: Boolean, default: false },
    seller: { type: Object, required: true },
    totals: { type: Object, required: true },
    types: { type: Object, required: true },
    currencies: { type: Object, required: true },
    lastRate: { type: Number, default: null },
    entries: { type: Array, default: () => [] },
    payouts: { type: Array, default: () => [] },
});

const page = usePage();

const terms = useForm({
    salary_amount: props.seller.salary_amount > 0 ? String(props.seller.salary_amount) : '',
    salary_type: props.seller.salary_type,
    salary_currency: props.seller.salary_currency,
    salary_starts_on: props.seller.salary_starts_on ?? page.props.today,
});

const payout = useForm({
    currency: props.totals.balance_syp > 0 && props.totals.balance <= 0 ? 'SYP' : 'USD',
    amount: '',
    exchange_rate: props.lastRate ? String(props.lastRate) : '',
    note: '',
});

const hasSyp = computed(() => props.totals.salaries_syp > 0);
const available = computed(() => (payout.currency === 'SYP' ? props.totals.balance_syp : props.totals.balance));
const canWithdraw = computed(() => available.value > 0);
const dollars = computed(() => {
    const rateValue = Number(normalize(payout.exchange_rate));
    return rateValue > 0 ? (Number(normalize(payout.amount)) || 0) / rateValue : null;
});

function saveTerms() {
    terms.put(route('salaries.update', props.seller.id), { preserveScroll: true });
}

function withdraw() {
    const url = props.canManage ? route('salaries.pay', props.seller.id) : route('salary.withdraw');
    if (!confirm(`تأكيد سحب ${payout.amount} ${payout.currency === 'SYP' ? 'ليرة' : 'دولار'}؟`)) return;
    payout.post(url, { preserveScroll: true, onSuccess: () => payout.reset('amount', 'note') });
}

function destroy(row) {
    if (confirm('حذف هذا السحب وإعادة المبلغ إلى رصيد البائع؟')) {
        router.delete(route('salary-payouts.destroy', row.id), { preserveScroll: true });
    }
}
</script>

<template>
    <Head :title="canManage ? `راتب ${seller.name}` : 'راتبي'" />

    <PageHeader
        :title="canManage ? `راتب ${seller.name}` : 'راتبي ومستحقاتي'"
        :subtitle="seller.salary_amount > 0 ? `راتب ${seller.salary_type_label}` : 'لم يُحدَّد راتب بعد'"
        :back="canManage ? route('salaries.index') : null"
    />

    <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        <Stat label="الرصيد المتاح للسحب" :value="totals.balance" tone icon="wallet" chip="solid" class="col-span-2 xl:col-span-1">
            <div v-if="hasSyp" class="text-base font-semibold text-aubergine-800">+ <Amount :value="totals.balance_syp" currency="SYP" /></div>
        </Stat>
        <Stat label="رواتب مستحقة" :value="totals.salaries" icon="cash" chip="green">
            <div v-if="hasSyp" class="text-sm font-semibold"><Amount :value="totals.salaries_syp" currency="SYP" /></div>
            <div v-if="seller.next_due" class="text-xs leading-5 text-aubergine-500">
                الراتب القادم <Amount :value="seller.salary_amount" :currency="seller.salary_currency" /> بتاريخ <bdi dir="ltr">{{ slashDate(seller.next_due) }}</bdi>
            </div>
        </Stat>
        <Stat label="عمولات المبيعات" :value="totals.commissions" icon="percent" chip="apricot">
            <div class="text-xs leading-5 text-aubergine-500">النسبة الحالية <bdi dir="ltr">{{ rate(seller.commission_rate) }}</bdi></div>
            <div v-if="totals.pending_commissions > 0" class="text-xs leading-5 text-apricot-700">
                معلّقة حتى تحصيل الأقساط: <Money :value="totals.pending_commissions" />
            </div>
        </Stat>
        <Stat label="المسحوب" :value="totals.paid" icon="withdraw" class="col-span-2 xl:col-span-1">
            <div v-if="totals.paid_syp > 0" class="text-sm font-semibold"><Amount :value="totals.paid_syp" currency="SYP" /></div>
        </Stat>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <form v-if="canManage" class="card self-start" @submit.prevent="saveTerms">
            <div class="card-header"><h2 class="card-title"><Icon name="cash" /> تحديد الراتب</h2></div>
            <div class="card-body space-y-4">
                <div>
                    <label for="salary_currency" class="label">العملة</label>
                    <select id="salary_currency" v-model="terms.salary_currency" class="input mb-4">
                        <option v-for="(label, value) in currencies" :key="value" :value="value">{{ label }}</option>
                    </select>
                    <label for="salary_amount" class="label">مبلغ الراتب</label>
                    <input id="salary_amount" v-model="terms.salary_amount" type="text" inputmode="decimal" dir="ltr" required class="input tabular-nums" :class="{ 'input-error': terms.errors.salary_amount }" />
                    <p v-if="terms.errors.salary_amount" class="field-error">{{ terms.errors.salary_amount }}</p>
                    <p v-else class="hint">ضع 0 لإيقاف الراتب.</p>
                </div>
                <div>
                    <label for="salary_type" class="label">نوع الراتب</label>
                    <select id="salary_type" v-model="terms.salary_type" class="input">
                        <option v-for="(label, value) in types" :key="value" :value="value">{{ label }}</option>
                    </select>
                    <p v-if="terms.errors.salary_type" class="field-error">{{ terms.errors.salary_type }}</p>
                </div>
                <div>
                    <label for="salary_starts_on" class="label">يبدأ احتسابه من</label>
                    <input id="salary_starts_on" v-model="terms.salary_starts_on" type="date" required class="input" :class="{ 'input-error': terms.errors.salary_starts_on }" />
                    <p v-if="terms.errors.salary_starts_on" class="field-error">{{ terms.errors.salary_starts_on }}</p>
                    <p v-else class="hint">يُستحق بعد مرور أسبوع أو شهر كامل من هذا التاريخ.</p>
                </div>
            </div>
            <div class="card-footer">
                <button type="submit" class="btn btn-primary max-sm:w-full max-sm:py-3" :disabled="terms.processing"><Icon name="check" class="h-4 w-4" /> حفظ الراتب</button>
            </div>
        </form>

        <form class="card self-start max-lg:order-first" @submit.prevent="withdraw">
            <div class="card-header"><h2 class="card-title"><Icon name="withdraw" /> {{ canManage ? 'تسجيل دفعة للبائع' : 'سحب من رصيدي' }}</h2></div>
            <div class="card-body space-y-4">
                <div>
                    <template v-if="hasSyp">
                        <label for="payout_currency" class="label">من رصيد</label>
                        <select id="payout_currency" v-model="payout.currency" class="input mb-4" @change="payout.amount = ''">
                            <option v-for="(label, value) in currencies" :key="value" :value="value">{{ label }}</option>
                        </select>
                    </template>
                    <label for="amount" class="label">المبلغ</label>
                    <input id="amount" v-model="payout.amount" type="text" inputmode="decimal" dir="ltr" required class="input tabular-nums" :class="{ 'input-error': payout.errors.amount }" :disabled="!canWithdraw" />
                    <p v-if="payout.errors.amount" class="field-error">{{ payout.errors.amount }}</p>
                    <p v-else class="hint">المتاح: <Amount :value="available" :currency="payout.currency" /></p>
                </div>
                <div v-if="payout.currency === 'SYP'">
                    <label for="exchange_rate" class="label">سعر الصرف (ليرة لكل دولار)</label>
                    <input id="exchange_rate" v-model="payout.exchange_rate" type="text" inputmode="decimal" dir="ltr" required class="input tabular-nums" :class="{ 'input-error': payout.errors.exchange_rate }" />
                    <p v-if="payout.errors.exchange_rate" class="field-error">{{ payout.errors.exchange_rate }}</p>
                    <p v-else-if="dollars !== null" class="hint">يعادل <Money :value="dollars" /></p>
                </div>
                <div>
                    <label for="note" class="label">ملاحظة <span class="label-optional">(اختياري)</span></label>
                    <input id="note" v-model="payout.note" type="text" maxlength="255" class="input" :disabled="!canWithdraw" />
                </div>
            </div>
            <div class="card-footer">
                <button type="submit" class="btn btn-primary max-sm:w-full max-sm:py-3" :disabled="payout.processing || !canWithdraw"><Icon name="check" class="h-4 w-4" /> تأكيد السحب</button>
            </div>
        </form>

        <section class="card self-start overflow-hidden">
            <div class="card-header"><h2 class="card-title"><Icon name="withdraw" /> سجل السحب</h2></div>
            <EmptyState v-if="!payouts.length" title="لا توجد سحوبات بعد" icon="withdraw" />
            <ul v-if="payouts.length" class="divide-y divide-aubergine-100 sm:hidden">
                <li v-for="row in payouts" :key="row.id" class="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                    <div class="min-w-0">
                        <div class="font-medium break-words"><bdi>{{ row.note || 'سحب' }}</bdi></div>
                        <div class="text-xs text-aubergine-500"><bdi dir="ltr" class="tabular-nums">{{ slashDate(row.paid_on) }}</bdi> · سجّله <bdi>{{ row.by }}</bdi></div>
                    </div>
                    <div class="flex shrink-0 items-center gap-2">
                        <div class="text-end font-semibold">
                            <template v-if="row.currency === 'SYP'">
                                <Amount :value="row.syp_amount" currency="SYP" />
                                <div class="text-xs font-normal text-aubergine-500"><Money :value="row.amount" /> · سعر <bdi dir="ltr">{{ row.exchange_rate }}</bdi></div>
                            </template>
                            <Money v-else :value="row.amount" />
                        </div>
                        <button v-if="canManage" type="button" class="btn-icon btn-icon-danger h-10 w-10 bg-aubergine-50" aria-label="حذف" @click="destroy(row)"><Icon name="trash" class="h-4 w-4" /></button>
                    </div>
                </li>
            </ul>
            <div v-if="payouts.length" class="hidden overflow-x-auto sm:block">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>التاريخ</th>
                            <th>ملاحظة</th>
                            <th class="num">المبلغ</th>
                            <th v-if="canManage"><span class="sr-only">إجراءات</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in payouts" :key="row.id">
                            <td class="tabular-nums whitespace-nowrap">{{ row.paid_on }}</td>
                            <td>
                                {{ row.note || '—' }}
                                <div class="text-xs text-aubergine-500">سجّله {{ row.by }}</div>
                            </td>
                            <td class="num font-semibold">
                                <template v-if="row.currency === 'SYP'">
                                    <Amount :value="row.syp_amount" currency="SYP" />
                                    <div class="text-xs font-normal text-aubergine-500"><Money :value="row.amount" /> · سعر <bdi dir="ltr">{{ row.exchange_rate }}</bdi></div>
                                </template>
                                <Money v-else :value="row.amount" />
                            </td>
                            <td v-if="canManage" class="text-end">
                                <button type="button" class="btn-icon btn-icon-danger" aria-label="حذف" title="حذف" @click="destroy(row)"><Icon name="trash" class="h-4 w-4" /></button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card self-start overflow-hidden">
            <div class="card-header"><h2 class="card-title"><Icon name="calendar" /> الرواتب المستحقة</h2></div>
            <EmptyState v-if="!entries.length" title="لم تكتمل أي فترة بعد" icon="calendar" />
            <ul v-if="entries.length" class="divide-y divide-aubergine-100 sm:hidden">
                <li v-for="entry in entries" :key="entry.id" class="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                    <div>
                        <div class="font-medium">راتب {{ entry.type_label }}</div>
                        <div class="text-xs tabular-nums text-aubergine-500"><bdi dir="ltr">{{ slashDate(entry.period_start) }} – {{ slashDate(entry.period_end) }}</bdi></div>
                    </div>
                    <div class="shrink-0 font-semibold"><Amount :value="entry.amount" :currency="entry.currency" /></div>
                </li>
            </ul>
            <div v-if="entries.length" class="hidden overflow-x-auto sm:block">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>الفترة</th>
                            <th>النوع</th>
                            <th class="num">المبلغ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="entry in entries" :key="entry.id">
                            <td class="tabular-nums whitespace-nowrap"><bdi dir="ltr">{{ slashDate(entry.period_start) }} – {{ slashDate(entry.period_end) }}</bdi></td>
                            <td>{{ entry.type_label }}</td>
                            <td class="num"><Amount :value="entry.amount" :currency="entry.currency" /></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
