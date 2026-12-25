<script setup>
/**
 * الفواتير المحفوظة على هذا الجهاز بدون إنترنت (lib/offline.js): بانتظار الإرسال، ومرفوضة تحتاج تصحيحاً،
 * وما وصل للنظام مؤخراً مع رقمه النهائي. نافذة يفتحها مؤشر الحالة في التخطيط العام (AppLayout).
 *
 * الفاتورة المعلّقة لا تُحذف (مثل الفاتورة المحفوظة: الإلغاء للمدير بعد وصولها)؛
 * الحذف متاح فقط لفاتورة رفضها النظام.
 */
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import Icon from './Icon.vue';
import { moneyFromCents } from '@/lib/format';
import {
    deviceTime,
    disconnected,
    editEntry,
    entryTotal,
    failedCount,
    invoicesCount,
    myOutbox,
    mySent,
    offline,
    openPrint,
    othersCount,
    pendingCount,
    removeEntry,
    retryEntry,
    syncNow,
    tempRef,
} from '@/lib/offline';

const emit = defineEmits(['close']);
const dialog = ref(null);

const close = () => emit('close');
const onKeydown = (event) => {
    if (event.key === 'Escape') close();
};

onMounted(() => {
    window.addEventListener('keydown', onKeydown);
    nextTick(() => dialog.value?.focus());
});
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown));

function sendNow() {
    offline.problem = null;
    syncNow();
}

function remove(entry) {
    if (window.confirm(`حذف الفاتورة ${tempRef(entry.id)} من هذا الجهاز نهائياً؟ لن تصل للنظام.`)) removeEntry(entry.id);
}

const status = (entry) => {
    if (entry.status === 'failed') return { label: 'رفضها النظام', badge: 'badge-red' };
    if (offline.sendingId === entry.id) return { label: 'جارٍ الإرسال…', badge: 'badge-plum' };
    return { label: 'بانتظار الإرسال', badge: 'badge-apricot' };
};
</script>

<template>
    <div class="no-print fixed inset-0 z-[70] flex items-end justify-center bg-aubergine-950/50 backdrop-blur-[2px] sm:items-center sm:p-4" @click.self="close">
        <div
            ref="dialog"
            role="dialog"
            aria-modal="true"
            aria-labelledby="offline-panel-title"
            tabindex="-1"
            class="card flex max-h-[92vh] w-full max-w-2xl animate-pop-in flex-col overflow-hidden rounded-b-none shadow-raised focus:outline-none sm:rounded-2xl"
        >
            <div class="card-header">
                <h2 id="offline-panel-title" class="card-title"><Icon name="upload" /> الفواتير المحفوظة على هذا الجهاز</h2>
                <button type="button" class="btn-icon" aria-label="إغلاق" @click="close"><Icon name="x" class="h-5 w-5" /></button>
            </div>

            <div class="card-body min-h-0 flex-1 space-y-5 overflow-y-auto">
                <!-- حالة الاتصال والإرسال -->
                <div v-if="offline.problem === 'login'" class="alert alert-warning">
                    <Icon name="alert" />
                    <div class="flex-1">
                        <p class="font-semibold">انتهت جلستك، فتوقف الإرسال.</p>
                        <p>الفواتير باقية على الجهاز. ادخل مرة أخرى بنفس الحساب لتُرسل تلقائياً.</p>
                        <a :href="route('login')" class="btn btn-secondary btn-sm mt-2">تسجيل الدخول</a>
                    </div>
                </div>
                <div v-else-if="disconnected" class="alert alert-warning">
                    <Icon name="offline" />
                    <p class="flex-1">لا يوجد اتصال بالإنترنت الآن. الفواتير تبقى محفوظة هنا وتُرسل وحدها عند عودة الاتصال.</p>
                </div>
                <div v-else-if="offline.problem === 'server'" class="alert alert-warning">
                    <Icon name="alert" />
                    <p class="flex-1">تعذّر الإرسال بسبب خطأ مؤقت في النظام. تُعاد المحاولة تلقائياً كل نصف دقيقة.</p>
                </div>
                <div v-else-if="!myOutbox.length" class="alert alert-success">
                    <Icon name="check" />
                    <p class="flex-1">كل الفواتير المحفوظة على هذا الجهاز وصلت للنظام.</p>
                </div>

                <!-- بانتظار الإرسال والمرفوضة -->
                <section v-if="myOutbox.length">
                    <h3 class="mb-2 text-sm font-semibold text-aubergine-700">
                        لم تصل بعد
                        <span class="font-normal text-aubergine-500">
                            · {{ invoicesCount(myOutbox.length) }}<template v-if="failedCount"> ({{ failedCount }} مرفوضة)</template>
                        </span>
                    </h3>
                    <ul class="space-y-2">
                        <li
                            v-for="entry in myOutbox"
                            :key="entry.id"
                            class="rounded-xl border p-3"
                            :class="entry.status === 'failed' ? 'border-loss-100 bg-loss-50/40' : 'border-aubergine-100'"
                        >
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-semibold tabular-nums text-aubergine-800" dir="ltr">{{ tempRef(entry.id) }}</span>
                                        <span class="badge" :class="status(entry).badge"><span class="badge-dot"></span>{{ status(entry).label }}</span>
                                    </div>
                                    <p class="mt-1 text-xs text-aubergine-500">
                                        <bdi dir="ltr" class="whitespace-nowrap">{{ deviceTime(entry.created_at) }}</bdi>
                                        · <bdi>{{ entry.shop?.name }}</bdi>
                                        · <bdi>{{ entry.payload.customer_name || 'بلا اسم زبون' }}</bdi>
                                        · {{ entry.payload.items.length }} منتج
                                    </p>
                                </div>
                                <div class="font-semibold tabular-nums text-aubergine-800" dir="ltr">{{ entryTotal(entry) }}</div>
                            </div>

                            <ul v-if="entry.status === 'failed' && entry.errors?.length" class="mt-2 list-inside list-disc text-xs text-loss-700">
                                <li v-for="message in entry.errors" :key="message">{{ message }}</li>
                            </ul>

                            <div class="mt-2 flex flex-wrap gap-2">
                                <template v-if="entry.status === 'failed'">
                                    <button type="button" class="btn btn-secondary btn-sm" @click="editEntry(entry.id)">
                                        <Icon name="pencil" class="h-4 w-4" /> تصحيح
                                    </button>
                                    <button type="button" class="btn btn-ghost btn-sm" @click="retryEntry(entry.id)">
                                        <Icon name="refresh" class="h-4 w-4" /> إعادة المحاولة
                                    </button>
                                </template>
                                <button type="button" class="btn btn-ghost btn-sm" @click="openPrint(entry)">
                                    <Icon name="printer" class="h-4 w-4" /> طباعة
                                </button>
                                <button v-if="entry.status === 'failed'" type="button" class="btn btn-ghost btn-sm text-loss-700" @click="remove(entry)">
                                    <Icon name="trash" class="h-4 w-4" /> حذف
                                </button>
                            </div>
                        </li>
                    </ul>
                </section>

                <!-- ما وصل مؤخراً: الرقم المؤقت ← الرقم النهائي -->
                <section v-if="mySent.length">
                    <h3 class="mb-2 text-sm font-semibold text-aubergine-700">وصلت للنظام مؤخراً</h3>
                    <ul class="divide-y divide-aubergine-100 rounded-xl border border-aubergine-100">
                        <li v-for="entry in mySent" :key="entry.id" class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-sm">
                            <div class="min-w-0">
                                <Link :href="route('invoices.show', entry.invoice_id)" class="font-semibold tabular-nums text-aubergine-700 hover:underline">{{ entry.number }}</Link>
                                <span class="ms-1 text-xs text-aubergine-500">
                                    (المؤقت <bdi dir="ltr">{{ tempRef(entry.id) }}</bdi>) · <bdi>{{ entry.customer_name || 'بلا اسم زبون' }}</bdi>
                                    · وصلت <bdi dir="ltr" class="whitespace-nowrap">{{ deviceTime(entry.sent_at) }}</bdi>
                                </span>
                            </div>
                            <span class="tabular-nums text-aubergine-700" dir="ltr">{{ moneyFromCents(entry.total_cents ?? 0) }}</span>
                        </li>
                    </ul>
                </section>

                <p v-if="othersCount" class="hint">
                    على هذا الجهاز أيضاً {{ invoicesCount(othersCount) }} لمستخدم آخر، تُرسل عندما يدخل بحسابه.
                </p>
            </div>

            <div class="card-footer flex flex-wrap items-center justify-between gap-3">
                <p class="hint">تُرسل تلقائياً عند عودة الاتصال. لا تحذف بيانات المتصفح قبل وصولها.</p>
                <button type="button" class="btn btn-primary" :disabled="!pendingCount || offline.syncing" @click="sendNow">
                    <Icon name="refresh" class="h-4 w-4" :class="{ 'animate-spin': offline.syncing }" />
                    {{ offline.syncing ? 'جارٍ الإرسال…' : 'إرسال الآن' }}
                </button>
            </div>
        </div>
    </div>
</template>
