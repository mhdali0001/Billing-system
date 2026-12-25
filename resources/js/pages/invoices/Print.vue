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

    <div class="min-h-screen px-3 pt-3 pb-28 sm:px-4 sm:py-8 print:min-h-0 print:p-0">
        <div class="no-print mx-auto mb-3 flex max-w-[760px] items-center justify-between">
            <button v-if="invoice.pending" type="button" class="btn btn-ghost" @click="goBack"><Icon name="arrow" class="h-4 w-4" /> رجوع</button>
            <Link v-else :href="route('invoices.show', invoice.id)" class="btn btn-ghost"><Icon name="arrow" class="h-4 w-4" /> رجوع للفاتورة</Link>
        </div>

        <form id="print-form" class="no-print card mx-auto mb-4 max-w-[760px] p-4" @submit.prevent="print">
            <label for="rate" class="label">سعر الصرف (ليرة سورية لكل دولار)</label>
            <div class="flex gap-3">
                <input id="rate" ref="rateField" v-model="rateInput" type="text" inputmode="decimal" enterkeyhint="done" dir="ltr" autocomplete="off" class="input min-w-0 flex-1 text-lg font-semibold tabular-nums" :class="{ 'input-error': asked && !rate }" />
                <button type="submit" class="btn btn-primary max-sm:hidden"><Icon name="printer" class="h-4 w-4" /> طباعة بالليرة</button>
            </div>
            <p v-if="asked && !rate" class="field-error">أدخل سعر الصرف قبل الطباعة.</p>
            <p v-else class="hint">تأكد من سعر اليوم. الفاتورة تُطبع بالليرة السورية.</p>
        </form>

        <p v-if="!rate" class="no-print mx-auto max-w-[760px] text-center text-sm text-aubergine-500">أدخل سعر الصرف لعرض الفاتورة.</p>
        <!-- من قائمة المتصفح (Ctrl+P) قبل إدخال السعر -->
        <p v-if="!rate" class="hidden print:block">أدخل سعر الصرف في صفحة الطباعة أولاً.</p>

        <article v-if="rate" class="sheet mx-auto max-w-[760px] overflow-hidden rounded-2xl bg-white shadow-raised ring-1 ring-aubergine-100">
            <div class="pattern h-1.5 bg-aubergine-700"></div>

            <header class="flex flex-col items-center gap-4 px-5 pt-6 pb-5 sm:flex-row sm:items-center sm:justify-between sm:px-8 print:flex-row print:justify-between print:px-0">
                <div class="flex items-center gap-3">
                    <img src="/brand/mark.svg" alt="" class="h-14 w-14 sm:h-16 sm:w-16" />
                    <div class="flex flex-col gap-2">
                        <img src="/brand/wordmark-ar-dark.png" alt="البيت الدمشقي" class="h-8 w-auto sm:h-9" />
                        <img src="/brand/wordmark-en-dark.png" alt="" class="h-2 w-auto" />
                    </div>
                </div>
                <div class="flex w-full items-end justify-between gap-4 border-t border-aubergine-100 pt-4 sm:w-auto sm:flex-col sm:items-end sm:gap-1 sm:border-0 sm:pt-0 print:w-auto print:flex-col print:items-end print:gap-1 print:border-0 print:pt-0">
                    <div>
                        <div class="font-display text-2xl leading-tight font-semibold text-aubergine-700">فاتورة</div>
                        <div class="font-semibold tabular-nums text-aubergine-700"><bdi dir="ltr">{{ invoice.number }}</bdi></div>
                        <div v-if="invoice.pending" class="text-xs text-aubergine-500">رقم مؤقت</div>
                    </div>
                    <div class="text-sm tabular-nums text-aubergine-500">
                        <span class="block text-xs">التاريخ</span>
                        <bdi dir="ltr">{{ slashDate(invoice.invoice_date) }}</bdi>
                    </div>
                </div>
            </header>

            <div v-if="invoice.cancelled" class="mx-5 mb-4 rounded-xl border-2 border-loss-600 px-4 py-2 text-center font-semibold text-loss-700 sm:mx-8 print:mx-0">فاتورة ملغاة</div>

            <section class="mx-5 grid grid-cols-1 divide-y divide-aubergine-100 rounded-xl bg-kils text-sm min-[420px]:grid-cols-2 min-[420px]:divide-x min-[420px]:divide-y-0 sm:mx-8 print:mx-0 print:grid-cols-2 print:divide-x print:divide-y-0">
                <div class="px-4 py-3.5">
                    <div class="text-xs text-aubergine-500">المحل</div>
                    <div class="mt-0.5 font-semibold"><bdi>{{ invoice.shop.name }}</bdi></div>
                    <div v-if="invoice.shop.address" class="text-aubergine-600"><bdi>{{ invoice.shop.address }}</bdi></div>
                    <div v-if="invoice.shop.phone" class="text-aubergine-600"><bdi dir="ltr">{{ invoice.shop.phone }}</bdi></div>
                </div>
                <div class="px-4 py-3.5">
                    <div class="text-xs text-aubergine-500">الزبون</div>
                    <div class="mt-0.5 font-semibold"><bdi>{{ invoice.customer_name || '—' }}</bdi></div>
                    <div v-if="invoice.customer_phone" class="text-aubergine-600"><bdi dir="ltr">{{ invoice.customer_phone }}</bdi></div>
                    <div class="mt-1 text-xs text-aubergine-500">البائع: <bdi>{{ invoice.seller }}</bdi></div>
                </div>
            </section>

            <section class="px-5 pt-5 sm:px-8 print:px-0">
                <!-- الشاشة الضيقة: كل صنف سطران -->
                <ul class="divide-y divide-aubergine-100 border-t-2 border-aubergine-700 sm:hidden print:hidden">
                    <li v-for="item in invoice.items" :key="item.id" class="flex items-start justify-between gap-3 py-3">
                        <div class="min-w-0">
                            <div class="font-semibold break-words"><bdi>{{ item.product_name }}</bdi></div>
                            <div class="mt-0.5 text-xs tabular-nums text-aubergine-500">
                                الكمية <bdi dir="ltr">{{ item.quantity }}</bdi> × <bdi dir="ltr">{{ lira(pounds(item.unit_price)) }}</bdi> ل.س
                            </div>
                        </div>
                        <div class="shrink-0 font-semibold tabular-nums"><bdi dir="ltr">{{ lira(pounds(item.line_total)) }}</bdi> <span class="text-xs font-normal text-aubergine-500">ل.س</span></div>
                    </li>
                </ul>

                <table class="hidden w-full text-sm sm:table print:table">
                    <thead>
                        <tr class="bg-aubergine-50 text-xs text-aubergine-700">
                            <th class="w-10 rounded-s-lg px-3 py-2.5 text-start font-semibold">#</th>
                            <th class="px-3 py-2.5 text-start font-semibold">المنتج</th>
                            <th class="px-3 py-2.5 text-center font-semibold">الكمية</th>
                            <th class="px-3 py-2.5 text-end font-semibold">سعر القطعة (ل.س)</th>
                            <th class="rounded-e-lg px-3 py-2.5 text-end font-semibold">المجموع (ل.س)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(item, index) in invoice.items" :key="item.id" class="border-b border-aubergine-100">
                            <td class="px-3 py-3 tabular-nums text-aubergine-400">{{ index + 1 }}</td>
                            <td class="px-3 py-3 font-medium"><bdi>{{ item.product_name }}</bdi></td>
                            <td class="px-3 py-3 text-center tabular-nums">{{ item.quantity }}</td>
                            <td class="px-3 py-3 text-end tabular-nums"><bdi dir="ltr">{{ lira(pounds(item.unit_price)) }}</bdi></td>
                            <td class="px-3 py-3 text-end font-semibold tabular-nums"><bdi dir="ltr">{{ lira(pounds(item.line_total)) }}</bdi></td>
                        </tr>
                    </tbody>
                </table>

                <div class="mt-4 flex justify-end">
                    <dl class="totals w-full space-y-2 text-sm sm:w-72 print:w-72">
                        <template v-if="hasDiscount">
                            <div class="flex justify-between px-4"><dt class="text-aubergine-500">المجموع</dt><dd class="tabular-nums"><bdi dir="ltr">{{ lira(subtotal) }}</bdi> ل.س</dd></div>
                            <div class="flex justify-between px-4"><dt class="text-aubergine-500">الخصم</dt><dd class="tabular-nums"><bdi dir="ltr">{{ lira(-discount) }}</bdi> ل.س</dd></div>
                        </template>
                        <div class="pattern flex items-center justify-between gap-3 rounded-xl bg-aubergine-700 px-4 py-3.5 text-white">
                            <dt class="font-semibold">الإجمالي</dt>
                            <dd class="text-2xl font-semibold tabular-nums"><bdi dir="ltr">{{ lira(total) }}</bdi> <span class="text-sm">ل.س</span></dd>
                        </div>
                    </dl>
                </div>

                <div v-if="plan" class="mt-6 overflow-hidden rounded-xl border border-aubergine-100 text-sm">
                    <div class="bg-aubergine-50 px-4 py-2.5 font-semibold text-aubergine-700">البيع بالتقسيط ({{ plan.frequency }})</div>
                    <div class="grid grid-cols-2 divide-x divide-aubergine-100 border-b border-aubergine-100 text-center">
                        <div class="px-3 py-2"><div class="text-xs text-aubergine-500">المدفوع</div><div class="font-semibold tabular-nums"><bdi dir="ltr">{{ lira(plan.paid) }}</bdi> ل.س</div></div>
                        <div class="px-3 py-2"><div class="text-xs text-aubergine-500">المتبقي</div><div class="font-semibold tabular-nums"><bdi dir="ltr">{{ lira(plan.remaining) }}</bdi> ل.س</div></div>
                    </div>
                    <ul class="divide-y divide-aubergine-100">
                        <li v-for="row in plan.rows" :key="row.sequence" class="flex items-center justify-between gap-3 px-4 py-2">
                            <div>
                                قسط {{ row.sequence }}
                                <span class="ms-2 tabular-nums text-aubergine-500"><bdi dir="ltr">{{ slashDate(row.due_date) }}</bdi></span>
                            </div>
                            <div class="text-end tabular-nums">
                                <span v-if="row.status === 'paid' || row.paid > 0" class="me-2 text-xs text-aubergine-500">{{ row.status === 'paid' ? 'مسدد' : 'مسدد جزئياً' }}</span>
                                <bdi dir="ltr" class="font-semibold">{{ lira(row.pounds) }}</bdi> ل.س
                            </div>
                        </li>
                    </ul>
                </div>

                <p v-if="invoice.notes" class="mt-4 rounded-xl bg-kils px-4 py-3 text-sm text-aubergine-600">ملاحظات: <bdi class="whitespace-pre-line">{{ invoice.notes }}</bdi></p>
            </section>

            <footer class="mt-8">
                <div class="mx-5 border-t border-dashed border-aubergine-200 pt-4 sm:mx-8 print:mx-0">
                    <div v-if="invoice.verify_code" class="flex justify-center"><Barcode :value="invoice.verify_code" class="h-auto max-w-full" /></div>
                    <p class="pt-2 pb-4 text-center font-display text-lg text-aubergine-700">شكراً لزيارتكم — سفرة تليق بضيوفك</p>
                </div>
                <div class="pattern h-1.5 bg-apricot-400"></div>
                <div class="pattern h-10 sm:h-14 print:h-14" style="background-image: url('/brand/pattern.png'); background-size: 56px 56px"></div>
            </footer>
        </article>

        <!-- على الموبايل: زر الطباعة ثابت في أسفل الشاشة -->
        <div class="no-print fixed inset-x-0 bottom-0 z-10 border-t border-aubergine-100 bg-white p-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))] sm:hidden">
            <button type="submit" form="print-form" class="btn btn-primary btn-lg w-full"><Icon name="printer" class="h-5 w-5" /> طباعة بالليرة</button>
        </div>
    </div>
</template>

<style>
@page {
    margin: 12mm;
}

@media print {
    .sheet {
        print-color-adjust: exact;
        -webkit-print-color-adjust: exact;
        box-shadow: none !important;
        border: 0 !important;
        border-radius: 0 !important;
        margin: 0 !important;
        max-width: none !important;
    }

    /* شريط النقشة في أسفل الورقة لا في منتصفها. 100vh عند الطباعة = ارتفاع مساحة الورقة أياً كان حجمها (A4، Letter) */
    .sheet {
        display: flex;
        flex-direction: column;
        min-height: calc(100vh - 2mm);
    }

    .sheet > footer {
        margin-top: auto;
        padding-top: 1rem;
    }

    .sheet .totals,
    .sheet li,
    .sheet tr,
    .sheet > footer {
        break-inside: avoid;
    }
}
</style>
