<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import Icon from '@/components/Icon.vue';
import Money from '@/components/Money.vue';
import PageHeader from '@/components/PageHeader.vue';
import { normalize, slashDate } from '@/lib/format';

const props = defineProps({
    code: { type: String, default: '' },
    invoice: { type: Object, default: null },
});

const value = ref(props.code);
const input = ref(null);

// آخر سعر طُبع به على هذا الجهاز، لمقارنة المبلغ بالورقة (المطبوعة بالليرة)
let saved = '';
try {
    saved = localStorage.getItem('damas.print.rate') ?? '';
} catch {
    // بلا تخزين
}
const rate = ref(saved);
const pounds = (usd) => Math.round(usd * (Number(normalize(rate.value)) || 0)).toLocaleString('en-US');

function search() {
    if (!value.value.trim()) return;
    router.get(route('invoices.verify'), { code: value.value }, {
        preserveState: true,
        // القارئ التالي يكتب فوق الرمز الحالي مباشرة
        onSuccess: () => input.value?.select(),
    });
}

// ---------- كاميرا الجوال (المتصفحات التي تدعم BarcodeDetector، على HTTPS) ----------

const canScan = 'BarcodeDetector' in window && !!navigator.mediaDevices?.getUserMedia;
const scanning = ref(false);
const video = ref(null);
const cameraError = ref('');
let stream = null;
let timer = null;

function stop() {
    clearInterval(timer);
    stream?.getTracks().forEach((track) => track.stop());
    stream = null;
    scanning.value = false;
}

async function scan() {
    cameraError.value = '';
    try {
        stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
        scanning.value = true;
        video.value.srcObject = stream;
        await video.value.play();
        const detector = new window.BarcodeDetector({ formats: ['code_128'] });
        timer = setInterval(async () => {
            const [found] = await detector.detect(video.value).catch(() => []);
            if (!found) return;
            value.value = found.rawValue;
            stop();
            search();
        }, 250);
    } catch {
        stop();
        cameraError.value = 'تعذّر فتح الكاميرا. اسمح للموقع باستعمالها أو اكتب الرمز.';
    }
}

onMounted(() => input.value?.focus());
onBeforeUnmount(stop);
</script>

<template>
    <Head title="التحقق من فاتورة" />

    <PageHeader title="التحقق من فاتورة" subtitle="اقرأ الباركود بقارئ الباركود أو بالكاميرا، أو اكتب الرمز المطبوع تحته." />

    <form class="card mb-6 flex max-w-2xl flex-wrap items-end gap-3 p-4" @submit.prevent="search">
        <div class="min-w-56 flex-1">
            <label for="code" class="label">رمز التحقق</label>
            <input id="code" ref="input" v-model="value" type="text" inputmode="numeric" dir="ltr" autocomplete="off" class="input text-lg tracking-widest tabular-nums" />
        </div>
        <button type="submit" class="btn btn-primary"><Icon name="check" class="h-4 w-4" /> تحقق</button>
        <button v-if="canScan" type="button" class="btn btn-secondary" @click="scanning ? stop() : scan()">{{ scanning ? 'إيقاف الكاميرا' : 'مسح بالكاميرا' }}</button>
        <p v-if="cameraError" class="field-error mt-0 w-full">{{ cameraError }}</p>
        <video v-show="scanning" ref="video" class="w-full rounded-xl" muted playsinline></video>
    </form>

    <template v-if="code">
        <div v-if="!invoice" role="alert" class="alert alert-error max-w-2xl">
            <Icon name="alert" />
            <p class="font-semibold">لا توجد فاتورة بهذا الرمز. الورقة غير صادرة عن النظام أو الرمز خاطئ.</p>
        </div>
        <section v-else class="card max-w-2xl overflow-hidden" aria-live="polite">
            <div class="alert m-4" :class="invoice.cancelled ? 'alert-error' : 'alert-success'">
                <Icon :name="invoice.cancelled ? 'ban' : 'check'" />
                <p class="font-semibold">{{ invoice.cancelled ? 'الفاتورة صادرة عن النظام لكنها ملغاة.' : 'فاتورة صحيحة وصادرة عن النظام.' }}</p>
            </div>
            <dl class="card-body grid gap-3 text-sm sm:grid-cols-2">
                <div class="kv"><span>الرقم</span><bdi dir="ltr" class="font-semibold">{{ invoice.number }}</bdi></div>
                <div class="kv"><span>التاريخ</span><bdi dir="ltr">{{ slashDate(invoice.invoice_date) }}</bdi></div>
                <div class="kv"><span>المحل</span><bdi>{{ invoice.shop }}</bdi></div>
                <div class="kv"><span>البائع</span><bdi>{{ invoice.seller }}</bdi></div>
                <div class="kv"><span>الزبون</span><bdi>{{ invoice.customer_name || '—' }}</bdi></div>
                <div class="kv font-semibold"><span>الإجمالي</span><Money :value="invoice.total" /></div>
            </dl>
            <ul class="divide-y divide-aubergine-100/60 border-t border-aubergine-100">
                <li v-for="item in invoice.items" :key="item.id" class="flex justify-between gap-3 px-5 py-2.5 text-sm">
                    <span><bdi>{{ item.product_name }}</bdi> × <bdi dir="ltr">{{ item.quantity }}</bdi></span>
                    <Money :value="item.line_total" />
                </li>
            </ul>
            <div class="card-footer flex-wrap">
                <label for="verify_rate" class="text-sm">سعر الصرف</label>
                <input id="verify_rate" v-model="rate" type="text" inputmode="decimal" dir="ltr" class="input w-28 py-1.5" />
                <span v-if="Number(normalize(rate)) > 0" class="text-sm">الإجمالي <bdi dir="ltr" class="font-semibold">{{ pounds(invoice.total) }}</bdi> ل.س</span>
                <Link v-if="invoice.can_view" :href="route('invoices.show', invoice.id)" class="btn btn-secondary btn-sm ms-auto">فتح الفاتورة</Link>
            </div>
        </section>
    </template>
</template>
