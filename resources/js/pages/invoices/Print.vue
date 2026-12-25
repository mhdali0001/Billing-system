<script setup>
/**
 * نسخة الزبون المطبوعة: لا تظهر فيها التكلفة ولا الربح (والخادم لا يرسلهما لهذه الصفحة أصلاً).
 * صفحة مستقلة بلا القائمة الجانبية.
 *
 * invoice.pending: فاتورة محفوظة على الجهاز بدون إنترنت (lib/offline.js → printable) لم تأخذ رقمها النهائي بعد:
 * تُعرض برقم مؤقت، و«رجوع» يعود للصفحة السابقة بلا طلب للخادم.
 *
 * الطباعة بالليرة السورية حصراً: يُطلب سعر الصرف أولاً (يُعبّأ بآخر سعر استُعمل على هذا الجهاز)،
 * والمبالغ المحفوظة بالدولار تُحوَّل للعرض فقط.
 */
import Barcode from '@/components/Barcode.vue';
import { computed, nextTick, onMounted, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import Icon from '@/components/Icon.vue';
import { cents, isolate, normalize, slashDate } from '@/lib/format';

const props = defineProps({
    invoice: { type: Object, required: true },
    autoPrint: { type: Boolean, default: false },
});

const title = computed(() => `فاتورة ${isolate(props.invoice.number)}`);
const hasDiscount = computed(() => cents(props.invoice.discount) > 0);

// ---------- سعر الصرف ----------

const RATE_KEY = 'damas.print.rate';

function savedRate() {
    try {
        return localStorage.getItem(RATE_KEY) ?? '';
    } catch {
        return '';
    }
}

const rateInput = ref(savedRate());
const rateField = ref(null);
const asked = ref(false);
const rate = computed(() => {
    const value = Number(normalize(rateInput.value));
    return Number.isFinite(value) && value > 0 ? value : null;
});

/** المبلغ بالليرة كما سيُطبع (ليرات صحيحة) */
const pounds = (usd) => Math.round((cents(usd) * (rate.value ?? 0)) / 100);
const lira = (value) => value.toLocaleString('en-US');

const sum = (values) => values.reduce((total, value) => total + value, 0);

// المجموع هو مجموع الأسطر المطبوعة حتى لا تختلف الورقة بليرة بسبب التقريب
const subtotal = computed(() => sum(props.invoice.items.map((item) => pounds(item.line_total))));
const discount = computed(() => pounds(props.invoice.discount));
const total = computed(() => subtotal.value - discount.value);

const plan = computed(() => {
    const source = props.invoice.plan;
    if (!source) return null;
    const downCents = cents(props.invoice.total) - sum(source.installments.map((row) => cents(row.amount)));
    const rows = source.installments.map((row) => ({ ...row, pounds: pounds(row.amount) }));
    // آخر قسط يأخذ فرق التقريب، فمجموع الأقساط والدفعة الأولى يساوي الإجمالي
    if (rows.length) {
        const last = rows[rows.length - 1];
        last.pounds += total.value - pounds(downCents / 100) - sum(rows.map((row) => row.pounds));
    }
    const paid = source.remaining > 0 ? pounds(source.paid) : total.value;
    return { frequency: source.frequency, rows, paid, remaining: total.value - paid };
});

async function print() {
    if (!rate.value) {
        asked.value = true;
        rateField.value?.focus();
        return;
    }
    try {
        localStorage.setItem(RATE_KEY, normalize(rateInput.value));
    } catch {
        // يُطلب السعر من جديد في المرة القادمة
    }
    await nextTick();
    window.print();
}

// فاتورة محفوظة على الجهاز: فُتحت هذه الصفحة بلا خادم (router.push)، فالرجوع من سجل المتصفح
const goBack = () => {
    if (window.history.length > 1) window.history.back();
    else router.visit(route('invoices.create'));
};

// ?auto=1: ننتقل لحقل سعر الصرف مباشرة؛ الطباعة بعد تأكيده
onMounted(() => {
    if (props.autoPrint) rateField.value?.focus();
});
</script>

<template>
    <Head :title="title" />

    <div class="py-8 print:py-0">
        <div class="no-print mx-auto mb-4 flex max-w-[760px] items-center justify-between px-4">
            <button v-if="invoice.pending" type="button" class="btn btn-ghost" @click="goBack"><Icon name="arrow" class="h-4 w-4" /> رجوع</button>
            <Link v-else :href="route('invoices.show', invoice.id)" class="btn btn-ghost"><Icon name="arrow" class="h-4 w-4" /> رجوع للفاتورة</Link>
        </div>

        <form class="no-print card mx-auto mb-4 flex max-w-[760px] flex-wrap items-end gap-3 p-4" @submit.prevent="print">
            <div class="min-w-48 flex-1">
                <label for="rate" class="label">سعر الصرف (ليرة سورية لكل دولار)</label>
                <input id="rate" ref="rateField" v-model="rateInput" type="text" inputmode="decimal" dir="ltr" autocomplete="off" class="input tabular-nums" :class="{ 'input-error': asked && !rate }" />
                <p v-if="asked && !rate" class="field-error">أدخل سعر الصرف قبل الطباعة.</p>
                <p v-else class="hint">تأكد من سعر اليوم. الفاتورة تُطبع بالليرة السورية.</p>
            </div>
            <button type="submit" class="btn btn-primary"><Icon name="printer" class="h-4 w-4" /> طباعة بالليرة</button>
        </form>

        <p v-if="!rate" class="no-print mx-auto max-w-[760px] px-4 text-center text-sm text-aubergine-500">أدخل سعر الصرف لعرض الفاتورة.</p>
        <!-- من قائمة المتصفح (Ctrl+P) قبل إدخال السعر -->
        <p v-if="!rate" class="hidden print:block">أدخل سعر الصرف في صفحة الطباعة أولاً.</p>

        <article v-if="rate" class="sheet mx-auto max-w-[760px] overflow-hidden bg-white shadow-sm ring-1 ring-aubergine-100 sm:rounded-2xl">
            <header class="flex items-start justify-between gap-6 px-8 pt-8 pb-6">
                <div class="flex items-center gap-4">
                    <img src="/brand/mark.svg" alt="" class="h-16 w-16" />
                    <div class="flex flex-col gap-2">
                        <img src="/brand/wordmark-ar-dark.png" alt="البيت الدمشقي" class="h-9 w-auto" />
                        <img src="/brand/wordmark-en-dark.png" alt="" class="h-2 w-auto" />
                    </div>
                </div>
                <div class="text-left text-sm" dir="rtl">
                    <div class="font-display text-2xl font-semibold text-aubergine-700">فاتورة</div>
                    <div class="mt-1 font-semibold tabular-nums text-aubergine-700">{{ invoice.number }}</div>
                    <div v-if="invoice.pending" class="text-xs text-aubergine-500">رقم مؤقت</div>
                    <div class="mt-0.5 tabular-nums text-aubergine-500">{{ invoice.invoice_date }}</div>
                </div>
            </header>

            <div v-if="invoice.cancelled" class="mx-8 mb-4 rounded-xl border-2 border-loss-600 px-4 py-2 text-center font-semibold text-loss-700">فاتورة ملغاة</div>

            <section class="mx-8 grid grid-cols-2 gap-4 rounded-xl bg-kils px-5 py-4 text-sm">
                <div>
                    <div class="text-xs text-aubergine-500">المحل</div>
                    <div class="mt-0.5 font-semibold"><bdi>{{ invoice.shop.name }}</bdi></div>
                    <div v-if="invoice.shop.address" class="text-aubergine-600"><bdi>{{ invoice.shop.address }}</bdi></div>
                    <div v-if="invoice.shop.phone" class="text-right text-aubergine-600" dir="ltr">{{ invoice.shop.phone }}</div>
                </div>
                <div>
                    <div class="text-xs text-aubergine-500">الزبون</div>
                    <div class="mt-0.5 font-semibold"><bdi>{{ invoice.customer_name || '—' }}</bdi></div>
                    <div v-if="invoice.customer_phone" class="text-right text-aubergine-600" dir="ltr">{{ invoice.customer_phone }}</div>
                    <div class="mt-1 text-xs text-aubergine-500">البائع: <bdi>{{ invoice.seller }}</bdi></div>
                </div>
            </section>

            <section class="px-8 pt-6">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b-2 border-aubergine-700 text-xs text-aubergine-600">
                            <th class="py-2 text-start font-semibold">#</th>
                            <th class="py-2 text-start font-semibold">المنتج</th>
                            <th class="py-2 text-end font-semibold">الكمية</th>
                            <th class="py-2 text-end font-semibold">سعر القطعة (ل.س)</th>
                            <th class="py-2 text-end font-semibold">المجموع (ل.س)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(item, index) in invoice.items" :key="item.id" class="border-b border-aubergine-100">
                            <td class="py-2.5 tabular-nums text-aubergine-400">{{ index + 1 }}</td>
                            <td class="py-2.5 font-medium"><bdi>{{ item.product_name }}</bdi></td>
                            <td class="py-2.5 text-end tabular-nums">{{ item.quantity }}</td>
                            <td class="py-2.5 text-end tabular-nums"><bdi dir="ltr">{{ lira(pounds(item.unit_price)) }}</bdi></td>
                            <td class="py-2.5 text-end font-semibold tabular-nums"><bdi dir="ltr">{{ lira(pounds(item.line_total)) }}</bdi></td>
                        </tr>
                    </tbody>
                </table>

                <div class="mt-4 flex justify-end">
                    <dl class="w-64 space-y-2 text-sm">
                        <template v-if="hasDiscount">
                            <div class="flex justify-between"><dt class="text-aubergine-500">المجموع</dt><dd class="tabular-nums"><bdi dir="ltr">{{ lira(subtotal) }}</bdi> ل.س</dd></div>
                            <div class="flex justify-between"><dt class="text-aubergine-500">الخصم</dt><dd class="tabular-nums"><bdi dir="ltr">{{ lira(-discount) }}</bdi> ل.س</dd></div>
                        </template>
                        <div class="pattern flex items-center justify-between rounded-xl bg-aubergine-700 px-4 py-3 text-white">
                            <dt class="font-semibold">الإجمالي</dt>
                            <dd class="text-xl font-semibold tabular-nums"><bdi dir="ltr">{{ lira(total) }}</bdi> ل.س</dd>
                        </div>
                    </dl>
                </div>

                <div v-if="plan" class="mt-6">
                    <div class="flex flex-wrap justify-between gap-2 border-b-2 border-aubergine-700 pb-2 text-sm font-semibold text-aubergine-700">
                        <span>البيع بالتقسيط ({{ plan.frequency }})</span>
                        <span>المدفوع <bdi dir="ltr">{{ lira(plan.paid) }}</bdi> ل.س · المتبقي <bdi dir="ltr">{{ lira(plan.remaining) }}</bdi> ل.س</span>
                    </div>
                    <table class="w-full text-sm">
                        <tbody>
                            <tr v-for="row in plan.rows" :key="row.sequence" class="border-b border-aubergine-100">
                                <td class="py-1.5">قسط {{ row.sequence }}</td>
                                <td class="py-1.5 tabular-nums"><bdi dir="ltr">{{ slashDate(row.due_date) }}</bdi></td>
                                <td class="py-1.5 text-end tabular-nums"><bdi dir="ltr">{{ lira(row.pounds) }}</bdi> ل.س</td>
                                <td class="py-1.5 text-end text-xs text-aubergine-500">{{ row.status === 'paid' ? 'مسدد' : row.paid > 0 ? 'مسدد جزئياً' : '' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <p v-if="invoice.notes" class="mt-4 text-sm text-aubergine-600">ملاحظات: <bdi class="whitespace-pre-line">{{ invoice.notes }}</bdi></p>
            </section>

            <footer class="mt-10">
                <div v-if="invoice.verify_code" class="flex justify-center pb-3"><Barcode :value="invoice.verify_code" /></div>
                <p class="px-8 pb-4 text-center font-display text-lg text-aubergine-700">شكراً لزيارتكم — سفرة تليق بضيوفك</p>
                <div class="pattern h-1.5 bg-apricot-400"></div>
                <div class="pattern h-14" style="background-image: url('/brand/pattern.png'); background-size: 56px 56px"></div>
            </footer>
        </article>
    </div>
</template>

<style>
@page {
    margin: 12mm;
}

@media print {
    .sheet {
        box-shadow: none !important;
        border: 0 !important;
        border-radius: 0 !important;
        margin: 0 !important;
        max-width: none !important;
    }

    /* شريط النقشة في أسفل الورقة لا في منتصفها؛ 270mm أقل قليلاً من ارتفاع A4 المطبوع (273mm) حتى لا تنشأ صفحة فارغة */
    .sheet {
        display: flex;
        flex-direction: column;
        min-height: 270mm;
    }

    .sheet > footer {
        margin-top: auto;
        padding-top: 1rem;
    }

    .sheet dl,
    .sheet > footer {
        break-inside: avoid;
    }
}
</style>
