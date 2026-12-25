<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import Icon from '@/components/Icon.vue';
import Money from '@/components/Money.vue';
import PageHeader from '@/components/PageHeader.vue';
import { readFromCamera, readFromImage } from '@/lib/barcodeReader';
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

// ---------- قراءة الباركود ----------

// البث المباشر يحتاج HTTPS (أو localhost)؛ التقاط صورة يعمل دائماً
const canStream = !!navigator.mediaDevices?.getUserMedia;
const scanning = ref(false);
const reading = ref(false);
const video = ref(null);
const scanError = ref('');
let stopCamera = null;

function stop() {
    stopCamera?.();
    stopCamera = null;
    scanning.value = false;
}

function found(code) {
    navigator.vibrate?.(80);
    value.value = code;
    stop();
    search();
}

async function scan() {
    scanError.value = '';
    scanning.value = true;
    await nextTick();
    try {
        const stopper = await readFromCamera(video.value, found);
        // أُغلقت الكاميرا قبل أن تفتح
        if (scanning.value) stopCamera = stopper;
        else stopper();
    } catch {
        stop();
        scanError.value = 'تعذّر فتح الكاميرا. اسمح للموقع باستعمالها، أو التقط صورة للباركود.';
    }
}

async function photo(event) {
    const [file] = event.target.files;
    event.target.value = '';
    if (!file) return;
    stop();
    scanError.value = '';
    reading.value = true;
    try {
        const code = await readFromImage(file);
        if (code) found(code);
        else scanError.value = 'لم أجد باركود في الصورة. قرّب الكاميرا منه، وتأكد أنه واضح ومستقيم.';
    } catch {
        scanError.value = 'تعذّرت قراءة الصورة. جرّب صورة أخرى أو اكتب الرمز.';
    } finally {
        reading.value = false;
    }
}

const grouped = computed(() => props.code.replace(/(\d{4})(?=\d)/g, '$1 '));

function again() {
    value.value = '';
    input.value?.focus();
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

// على الجوال لا نفتح لوحة المفاتيح تلقائياً؛ على الكمبيوتر يكون الحقل جاهزاً لقارئ الباركود
onMounted(() => {
    if (window.matchMedia('(pointer: fine)').matches) input.value?.focus();
});
onBeforeUnmount(stop);
</script>

<template>
    <Head title="التحقق من فاتورة" />

    <PageHeader title="التحقق من فاتورة" subtitle="تأكد أن الورقة صادرة عن النظام بقراءة الباركود المطبوع أسفلها." />

    <div class="mx-auto max-w-2xl space-y-4">
        <section class="card overflow-hidden">
            <div class="relative isolate bg-linear-to-bl from-aubergine-700 to-aubergine-950 p-5 text-center text-white sm:p-7">
                <div v-show="scanning" class="relative mx-auto overflow-hidden rounded-2xl bg-black">
                    <video ref="video" class="aspect-4/3 w-full object-cover" muted playsinline></video>
                    <div class="pointer-events-none absolute inset-x-6 top-1/2 h-28 -translate-y-1/2 rounded-xl border-2 border-apricot-400 shadow-[0_0_0_100vmax_rgb(0_0_0/0.35)]">
                        <div class="absolute inset-x-3 top-1/2 h-0.5 animate-pulse bg-apricot-400"></div>
                    </div>
                </div>

                <template v-if="!scanning">
                    <!-- رسم زخرفي لباركود داخل إطار القراءة -->
                    <div class="relative mx-auto flex h-24 w-56 items-center justify-center" aria-hidden="true">
                        <span class="absolute start-0 top-0 h-6 w-6 rounded-ss-xl border-s-3 border-t-3 border-apricot-400"></span>
                        <span class="absolute end-0 top-0 h-6 w-6 rounded-se-xl border-e-3 border-t-3 border-apricot-400"></span>
                        <span class="absolute start-0 bottom-0 h-6 w-6 rounded-es-xl border-s-3 border-b-3 border-apricot-400"></span>
                        <span class="absolute end-0 bottom-0 h-6 w-6 rounded-ee-xl border-e-3 border-b-3 border-apricot-400"></span>
                        <div class="h-14 w-44 bg-[repeating-linear-gradient(90deg,white_0_3px,transparent_3px_6px,white_6px_7px,transparent_7px_11px,white_11px_16px,transparent_16px_19px)] opacity-90"></div>
                        <span class="absolute inset-x-3 top-1/2 h-0.5 bg-apricot-400"></span>
                    </div>
                    <p class="mt-3 text-sm text-aubergine-200" aria-live="polite">{{ reading ? 'جارٍ قراءة الصورة…' : 'وجّه الكاميرا إلى الباركود أسفل الفاتورة' }}</p>
                </template>

                <div class="mt-4 flex flex-col gap-2 sm:flex-row sm:justify-center">
                    <button v-if="scanning" type="button" class="btn btn-lg bg-white/15 text-white hover:bg-white/25" @click="stop"><Icon name="x" class="h-5 w-5" /> إيقاف الكاميرا</button>
                    <button v-else-if="canStream" type="button" class="btn btn-accent btn-lg" @click="scan"><Icon name="eye" class="h-5 w-5" /> مسح بالكاميرا</button>

                    <label class="btn btn-lg cursor-pointer" :class="[canStream ? 'bg-white/10 text-white ring-1 ring-white/20 ring-inset hover:bg-white/20' : 'btn-accent', { 'pointer-events-none opacity-60': reading }]">
                        <Icon name="upload" class="h-5 w-5" /> {{ canStream ? 'من صورة' : 'صوّر الباركود' }}
                        <input type="file" accept="image/*" :capture="canStream ? null : 'environment'" class="sr-only" @change="photo" />
                    </label>
                </div>
            </div>

            <p v-if="scanError" role="alert" class="alert alert-warning m-3"><Icon name="alert" /><span>{{ scanError }}</span></p>

            <form class="p-4 sm:p-5" @submit.prevent="search">
                <label for="code" class="label">أو اكتب الرمز <span class="label-optional">(أو استعمل قارئ الباركود)</span></label>
                <div class="flex gap-2">
                    <input id="code" ref="input" v-model="value" type="text" inputmode="numeric" enterkeyhint="search" dir="ltr" autocomplete="off" placeholder="000000000000" class="input min-w-0 flex-1 py-3 text-center text-xl tracking-[0.2em] tabular-nums" />
                    <button type="submit" class="btn btn-primary" :disabled="!value.trim()"><Icon name="check" class="h-4 w-4" /> تحقق</button>
                </div>
            </form>
        </section>

        <section v-if="code && !invoice" role="alert" class="card overflow-hidden text-center">
            <div class="bg-loss-50 p-6">
                <span class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-loss-600 text-white"><Icon name="x" class="h-8 w-8" /></span>
                <h2 class="mt-3 text-xl font-bold text-loss-700!">لا توجد فاتورة بهذا الرمز</h2>
                <p class="mt-1 text-sm text-loss-700">الورقة غير صادرة عن النظام، أو الرمز خاطئ.</p>
                <p class="mt-3 text-sm tracking-widest text-aubergine-500 tabular-nums"><bdi dir="ltr">{{ grouped }}</bdi></p>
            </div>
            <button type="button" class="btn btn-ghost my-2" @click="again">تحقق من رمز آخر</button>
        </section>

        <section v-else-if="invoice" class="card overflow-hidden" aria-live="polite">
            <div class="p-6 text-center" :class="invoice.cancelled ? 'bg-loss-50 text-loss-700' : 'bg-kashani-50 text-kashani-800'">
                <span class="mx-auto flex h-16 w-16 items-center justify-center rounded-full text-white" :class="invoice.cancelled ? 'bg-loss-600' : 'bg-kashani-600'">
                    <Icon :name="invoice.cancelled ? 'ban' : 'check'" class="h-8 w-8" />
                </span>
                <h2 class="mt-3 text-xl font-bold text-current!">{{ invoice.cancelled ? 'فاتورة ملغاة' : 'فاتورة صحيحة' }}</h2>
                <p class="mt-1 text-sm">{{ invoice.cancelled ? 'صادرة عن النظام لكنها أُلغيت.' : 'صادرة عن النظام.' }}</p>
                <p class="mt-2 text-sm tracking-widest tabular-nums opacity-80"><bdi dir="ltr">{{ grouped }}</bdi></p>
            </div>

            <div class="flex items-end justify-between gap-3 px-5 pt-5">
                <div>
                    <div class="text-xs text-aubergine-500">رقم الفاتورة</div>
                    <div class="text-lg font-semibold tabular-nums"><bdi dir="ltr">{{ invoice.number }}</bdi></div>
                    <div class="text-sm text-aubergine-500 tabular-nums"><bdi dir="ltr">{{ slashDate(invoice.invoice_date) }}</bdi></div>
                </div>
                <div class="text-end">
                    <div class="text-xs text-aubergine-500">الإجمالي</div>
                    <div class="text-3xl font-semibold text-aubergine-800"><Money :value="invoice.total" /></div>
                </div>
            </div>

            <dl class="mx-5 mt-4 grid grid-cols-3 divide-x divide-aubergine-100 rounded-xl bg-kils py-3 text-center text-sm">
                <div class="min-w-0 px-2"><dt class="text-xs text-aubergine-500">المحل</dt><dd class="mt-0.5 font-semibold break-words"><bdi>{{ invoice.shop }}</bdi></dd></div>
                <div class="min-w-0 px-2"><dt class="text-xs text-aubergine-500">البائع</dt><dd class="mt-0.5 font-semibold break-words"><bdi>{{ invoice.seller }}</bdi></dd></div>
                <div class="min-w-0 px-2"><dt class="text-xs text-aubergine-500">الزبون</dt><dd class="mt-0.5 font-semibold break-words"><bdi>{{ invoice.customer_name || '—' }}</bdi></dd></div>
            </dl>

            <ul class="mt-4 divide-y divide-aubergine-100/60 border-t border-aubergine-100">
                <li v-for="item in invoice.items" :key="item.id" class="flex items-center justify-between gap-3 px-5 py-3 text-sm">
                    <span class="min-w-0 break-words"><bdi class="font-medium">{{ item.product_name }}</bdi> <span class="text-aubergine-500">× <bdi dir="ltr">{{ item.quantity }}</bdi></span></span>
                    <Money :value="item.line_total" class="shrink-0 font-semibold" />
                </li>
            </ul>

            <div class="border-t border-aubergine-100 bg-aubergine-50/40 px-5 py-4">
                <div class="flex flex-wrap items-center gap-3">
                    <label for="verify_rate" class="text-sm text-aubergine-600">سعر الصرف</label>
                    <input id="verify_rate" v-model="rate" type="text" inputmode="decimal" dir="ltr" class="input w-28 py-2" />
                    <span v-if="Number(normalize(rate)) > 0" class="ms-auto text-sm">بالليرة <bdi dir="ltr" class="text-lg font-semibold">{{ pounds(invoice.total) }}</bdi> ل.س</span>
                </div>
            </div>

            <div class="flex gap-2 p-4">
                <button type="button" class="btn btn-primary flex-1" @click="again">تحقق من فاتورة أخرى</button>
                <Link v-if="invoice.can_view" :href="route('invoices.show', invoice.id)" class="btn btn-secondary">فتح الفاتورة</Link>
            </div>
        </section>
    </div>
</template>
