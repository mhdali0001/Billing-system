<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import Icon from '@/components/Icon.vue';
import InstallmentPlan from '@/components/InstallmentPlan.vue';
import InvoiceStatus from '@/components/InvoiceStatus.vue';
import Money from '@/components/Money.vue';
import PageHeader from '@/components/PageHeader.vue';
import { isolate, rate } from '@/lib/format';

const props = defineProps({
    invoice: { type: Object, required: true },
    can: { type: Object, default: () => ({}) },
    plan: { type: Object, default: null },
});

const page = usePage();

// عزل رقم الفاتورة حتى لا ينقلب بعد النص العربي: 2026-0171 وليس 0171-2026
const title = computed(() => `الفاتورة ${isolate(props.invoice.number)}`);

const cancelForm = useForm({ cancel_reason: '' });
const cancelOpen = ref(!!page.props.errors?.cancel_reason);

function submitCancel() {
    cancelForm.post(route('invoices.cancel', props.invoice.id), {
        preserveScroll: true,
        onSuccess: () => {
            cancelForm.reset();
            cancelOpen.value = false;
        },
        onError: () => {
            cancelOpen.value = true;
        },
    });
}

const restoring = ref(false);

function restore() {
    router.post(route('invoices.restore', props.invoice.id), {}, {
        preserveScroll: true,
        onStart: () => (restoring.value = true),
        onFinish: () => (restoring.value = false),
    });
}
</script>

<template>
    <Head :title="title" />

    <PageHeader :title="title" :back="route('invoices.index')">
        <a :href="route('invoices.print', invoice.id)" target="_blank" class="btn btn-primary">
            <Icon name="printer" class="h-4 w-4" /> طباعة
        </a>
        <Link v-if="can.update" :href="route('invoices.edit', invoice.id)" class="btn btn-secondary"><Icon name="pencil" class="h-4 w-4" /> تعديل</Link>
        <button v-if="can.restore" type="button" class="btn btn-secondary" :disabled="restoring" @click="restore">
            <Icon name="restore" class="h-4 w-4" /> استعادة الفاتورة
        </button>
        <Link :href="route('invoices.create')" class="btn btn-ghost"><Icon name="plus" class="h-4 w-4" /> فاتورة جديدة</Link>
    </PageHeader>

    <div v-if="invoice.cancelled" class="alert alert-error mb-6">
        <Icon name="ban" />
        <div>
            <div class="font-semibold">فاتورة ملغاة — لا تدخل في الحسابات.</div>
            <div class="mt-0.5">
                ألغاها <bdi>{{ invoice.cancelled_by ?? '—' }}</bdi> بتاريخ <bdi dir="ltr" class="whitespace-nowrap">{{ invoice.cancelled_at }}</bdi>
                <template v-if="invoice.cancel_reason"> · السبب: <bdi>{{ invoice.cancel_reason }}</bdi></template>
            </div>
        </div>
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <!-- min-w-0: بدونها يتمدد عمود الشبكة بعرض جدول المنتجات فتمرر الصفحة أفقياً على الجوال -->
        <div class="min-w-0 space-y-6 xl:col-span-2">
            <section class="card">
                <div class="card-header">
                    <h2 class="card-title"><Icon name="invoice" /> بيانات الفاتورة</h2>
                    <InvoiceStatus :cancelled="invoice.cancelled" />
                </div>
                <div class="card-body">
                    <dl class="grid gap-x-6 gap-y-5 text-sm sm:grid-cols-3">
                        <div>
                            <dt class="flex items-center gap-1.5 text-xs text-aubergine-500"><Icon name="calendar" class="h-3.5 w-3.5" /> التاريخ</dt>
                            <dd class="mt-1 font-semibold text-aubergine-800 tabular-nums">{{ invoice.invoice_date }}</dd>
                        </div>
                        <div>
                            <dt class="flex items-center gap-1.5 text-xs text-aubergine-500"><Icon name="shop" class="h-3.5 w-3.5" /> المحل</dt>
                            <dd class="mt-1 font-semibold text-aubergine-800"><bdi>{{ invoice.shop }}</bdi></dd>
                        </div>
                        <div>
                            <dt class="flex items-center gap-1.5 text-xs text-aubergine-500"><Icon name="user" class="h-3.5 w-3.5" /> البائع</dt>
                            <dd class="mt-1 font-semibold text-aubergine-800"><bdi>{{ invoice.seller }}</bdi></dd>
                        </div>
                        <div>
                            <dt class="flex items-center gap-1.5 text-xs text-aubergine-500"><Icon name="users" class="h-3.5 w-3.5" /> الزبون</dt>
                            <dd class="mt-1 font-semibold text-aubergine-800"><bdi>{{ invoice.customer_name || '—' }}</bdi></dd>
                        </div>
                        <div>
                            <dt class="flex items-center gap-1.5 text-xs text-aubergine-500"><Icon name="phone" class="h-3.5 w-3.5" /> هاتف الزبون</dt>
                            <dd class="mt-1 text-right font-semibold text-aubergine-800" dir="ltr">{{ invoice.customer_phone || '—' }}</dd>
                        </div>
                    </dl>
                    <div v-if="invoice.notes" class="mt-5 rounded-xl bg-kils px-4 py-3 text-sm ring-1 ring-aubergine-100/70 ring-inset">
                        <span class="text-aubergine-500">ملاحظات:</span> <bdi class="whitespace-pre-line">{{ invoice.notes }}</bdi>
                    </div>
                </div>
            </section>

            <InstallmentPlan v-if="plan" :invoice="invoice" :plan="plan" />

            <section class="card overflow-hidden">
                <div class="card-header">
                    <h2 class="card-title"><Icon name="tag" /> المنتجات</h2>
                    <span class="badge badge-gray">{{ invoice.items.length }} {{ invoice.items.length === 1 ? 'منتج' : 'منتجات' }}</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="data-table stack stack-3">
                        <thead>
                            <tr>
                                <th class="w-10">#</th>
                                <th>المنتج</th>
                                <th class="num">الكمية</th>
                                <th class="num">السعر</th>
                                <th class="num">التكلفة</th>
                                <th class="num">المجموع</th>
                                <th class="num">الربح</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(item, index) in invoice.items" :key="item.id">
                                <td class="text-aubergine-400 tabular-nums max-sm:hidden">{{ index + 1 }}</td>
                                <td class="font-medium text-aubergine-800"><bdi>{{ item.product_name }}</bdi></td>
                                <td data-label="الكمية" class="num">{{ item.quantity }}</td>
                                <td data-label="السعر" class="num"><Money :value="item.unit_price" /></td>
                                <td data-label="التكلفة" class="num text-aubergine-500"><Money :value="item.unit_cost" /></td>
                                <td data-label="المجموع" class="num font-semibold"><Money :value="item.line_total" /></td>
                                <td data-label="الربح" class="num"><Money :value="item.line_profit" tone /></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <aside class="min-w-0 space-y-6">
            <section class="card">
                <div class="card-header">
                    <h2 class="card-title"><Icon name="wallet" /> الملخص</h2>
                </div>
                <div class="card-body space-y-3 text-sm">
                    <div class="kv"><span>المجموع</span><Money :value="invoice.subtotal" /></div>
                    <div class="kv"><span>الخصم</span><Money :value="-Number(invoice.discount)" /></div>
                    <div class="rounded-2xl bg-linear-to-bl from-aubergine-700 to-aubergine-800 px-5 py-4 text-white shadow-[0_8px_20px_-8px_rgb(70_33_63/0.5)]">
                        <div class="text-sm text-aubergine-200">الإجمالي</div>
                        <div class="mt-1 text-3xl font-semibold tracking-tight"><Money :value="invoice.total" /></div>
                    </div>
                    <div class="kv"><span>تكلفة البضاعة</span><Money :value="invoice.total_cost" /></div>
                    <div class="kv font-semibold"><span>ربح الفاتورة</span><Money :value="invoice.profit" tone /></div>
                    <!-- النسبة محفوظة في الفاتورة يوم إصدارها -->
                    <div v-if="invoice.commission_rate > 0" class="kv">
                        <span>
                            {{ page.props.auth.user?.is_admin ? 'عمولة البائع' : 'عمولتك' }}
                            <bdi dir="ltr" class="text-xs">({{ rate(invoice.commission_rate) }})</bdi>
                        </span>
                        <Money :value="invoice.commission" />
                    </div>
                </div>
            </section>

            <section v-if="can.cancel" class="card card-body">
                <button type="button" class="btn btn-danger w-full" :aria-expanded="cancelOpen" aria-controls="cancel-form" @click="cancelOpen = !cancelOpen">
                    <Icon name="ban" class="h-4 w-4" /> إلغاء الفاتورة
                </button>
                <form v-show="cancelOpen" id="cancel-form" class="mt-4 space-y-3" @submit.prevent="submitCancel">
                    <p class="text-xs leading-5 text-aubergine-500">الفاتورة الملغاة تبقى مسجلة للمراجعة لكنها لا تدخل في المبيعات والأرباح. يمكن استعادتها لاحقاً.</p>
                    <p v-if="plan && plan.paid > 0" class="text-xs leading-5 font-semibold text-loss-700">
                        حُصّل من الزبون <Money :value="plan.paid" />. إن كان سيُعاد إليه فأعده يدوياً، فالإلغاء لا يسجّل ردّ المبلغ.
                    </p>
                    <div>
                        <label for="cancel_reason" class="label">سبب الإلغاء <span class="label-optional">(اختياري)</span></label>
                        <input id="cancel_reason" v-model="cancelForm.cancel_reason" type="text" maxlength="255"
                               class="input" :class="{ 'input-error': cancelForm.errors.cancel_reason }" />
                        <p v-if="cancelForm.errors.cancel_reason" class="field-error">{{ cancelForm.errors.cancel_reason }}</p>
                    </div>
                    <button type="submit" class="btn btn-danger-solid w-full" :disabled="cancelForm.processing">تأكيد الإلغاء</button>
                </form>
            </section>

            <p class="flex items-start gap-1.5 px-1 text-xs leading-5 text-aubergine-400">
                <Icon name="info" class="mt-0.5 h-3.5 w-3.5" />
                <span>
                    رمز التحقق <bdi dir="ltr" class="font-semibold tabular-nums">{{ invoice.verify_code }}</bdi> · أُنشئت بواسطة <bdi>{{ invoice.created_by ?? '—' }}</bdi> · <bdi dir="ltr" class="whitespace-nowrap">{{ invoice.created_at }}</bdi>
                    <template v-if="invoice.updated_at"> · آخر تعديل <bdi dir="ltr" class="whitespace-nowrap">{{ invoice.updated_at }}</bdi></template>
                </span>
            </p>
            <p v-if="invoice.offline_created_at" class="flex items-start gap-1.5 px-1 text-xs leading-5 text-aubergine-400">
                <Icon name="offline" class="mt-0.5 h-3.5 w-3.5" />
                <span>
                    أُدخلت بدون إنترنت على جهاز البائع في <bdi dir="ltr" class="whitespace-nowrap">{{ invoice.offline_created_at }}</bdi>،
                    ووصلت للنظام في <bdi dir="ltr" class="whitespace-nowrap">{{ invoice.created_at }}</bdi>.
                </span>
            </p>
        </aside>
    </div>
</template>
