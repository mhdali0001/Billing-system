/**
 * الفواتير بدون إنترنت: طابور على الجهاز (localStorage) يُرسل للخادم عند عودة الاتصال.
 *
 * - InvoiceForm يحفظ الفاتورة الجديدة هنا إذا لم يصل طلب الحفظ للخادم: الجهاز بلا إنترنت،
 *   أو انقطع الطلب، أو تأخر الرد أكثر من SUBMIT_TIMEOUT.
 * - لكل فاتورة رمز (client_uuid) يولّده المتصفح. الخادم لا يكررها إن وصلت مرتين (يعيد الموجودة)،
 *   فإعادة الإرسال بعد أي انقطاع آمنة دائماً.
 * - الإرسال: عند عودة الاتصال (حدث online)، كل 30 ثانية ما دام في الطابور شيء، عند العودة للتبويب،
 *   أو بزر «إرسال الآن». POST /offline/invoices (OfflineInvoiceController) يرد بـ JSON.
 * - كل فاتورة مربوطة بمن أدخلها (owner_id) ولا يرسلها إلا هو، حتى لو دخل غيره من نفس الجهاز.
 * - الطابور لا يُمسح عند الخروج: هذه مبيعات حقيقية لم تصل للخادم بعد.
 * - public/sw.js (عامل الخدمة، يحتاج HTTPS) يجعل صفحة الفاتورة الجديدة تفتح بدون إنترنت حتى بعد إعادة التحميل.
 */
import { computed, reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import { cents, moneyFromCents, normalize, quantity as formatQuantity } from './format';
import { FREQUENCIES, MAX_INSTALLMENTS, schedule } from './installments';

const KEYS = {
    outbox: 'damas.offline.outbox.v1',
    sent: 'damas.offline.sent.v1',
    createPage: (userId) => `damas.offline.create.v1.${userId}`,
};

/** ذاكرة عامل الخدمة التي تحفظ آخر نسخة من صفحة الفاتورة الجديدة (تُمسح عند الخروج) */
export const PAGES_CACHE = 'damas-pages';

/** مهلة حفظ الفاتورة بالإنترنت قبل حفظها على الجهاز */
export const SUBMIT_TIMEOUT = 15_000;
const REQUEST_TIMEOUT = 20_000;
const RETRY_EVERY = 30_000;
const SENT_KEEP = 30;
const SENT_MAX_AGE = 7 * 24 * 60 * 60 * 1000;

// ---------- التخزين ----------

function read(key, fallback = []) {
    try {
        const raw = localStorage.getItem(key);
        if (!raw) return fallback;
        const value = JSON.parse(raw);
        return Array.isArray(fallback) && !Array.isArray(value) ? fallback : (value ?? fallback);
    } catch {
        return fallback;
    }
}

function write(key, value) {
    try {
        localStorage.setItem(key, JSON.stringify(value));
        return true;
    } catch {
        return false; // الذاكرة ممتلئة أو التخزين محظور (تصفح خاص في بعض المتصفحات)
    }
}

const byCreated = (a, b) => String(a.created_at).localeCompare(String(b.created_at));

function pruneSent(list) {
    const cutoff = Date.now() - SENT_MAX_AGE;
    return list.filter((entry) => Date.parse(entry.sent_at) >= cutoff).slice(0, SENT_KEEP);
}

// ---------- الحالة ----------

export const offline = reactive({
    online: typeof navigator === 'undefined' ? true : navigator.onLine,
    userId: null,
    outbox: read(KEYS.outbox),
    sent: pruneSent(read(KEYS.sent)),
    syncing: false,
    sendingId: null,
    lastAttemptAt: null,
    /** سبب توقف الإرسال: 'network' (لا اتصال بالخادم) · 'login' (الجلسة انتهت) · 'server' (خطأ مؤقت) · null */
    problem: null,
    /** رسالة للتخطيط العام: { id, success?, error? } */
    notice: null,
    /** فاتورة مرفوضة مفتوحة في النموذج للتصحيح */
    editingId: null,
    panelOpen: false,
});

export const myOutbox = computed(() => offline.outbox.filter((entry) => entry.owner_id === offline.userId).sort(byCreated));
export const pendingCount = computed(() => myOutbox.value.filter((entry) => entry.status === 'pending').length);
export const failedCount = computed(() => myOutbox.value.filter((entry) => entry.status === 'failed').length);
export const othersCount = computed(() => offline.outbox.filter((entry) => entry.owner_id !== offline.userId).length);
export const mySent = computed(() => offline.sent.filter((entry) => entry.owner_id === offline.userId));

/** لا إنترنت على الجهاز، أو آخر محاولة لم تصل للخادم */
export const disconnected = computed(() => !offline.online || offline.problem === 'network');

function mutateOutbox(change) {
    const next = change(read(KEYS.outbox));
    if (!write(KEYS.outbox, next)) return false;
    offline.outbox = next;
    return true;
}

let noticeSeq = 0;
export function notify({ success = null, error = null }) {
    offline.notice = { id: ++noticeSeq, success, error };
}

// ---------- أدوات ----------

/** UUID v4. crypto.randomUUID غير متاحة على http (بلا HTTPS)، فنولّده من getRandomValues */
export function uuid() {
    if (typeof crypto.randomUUID === 'function') {
        try {
            return crypto.randomUUID();
        } catch {
            // نكمل بالطريقة اليدوية
        }
    }
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

/** رقم مؤقت قصير للفاتورة المحفوظة على الجهاز (حتى تأخذ رقمها النهائي من الخادم): 3F9A2C */
export const tempRef = (id) => String(id).replace(/-/g, '').slice(0, 6).toUpperCase();

const pad = (n) => String(n).padStart(2, '0');

/** تاريخ اليوم على الجهاز: 2026-12-23 */
export function localToday(date = new Date()) {
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/** وقت الإدخال على الجهاز للعرض: 2026/12/23 14:05 */
export function deviceTime(iso) {
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) return '';
    return `${localToday(date).replaceAll('-', '/')} ${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

/** «فاتورة واحدة»، «فاتورتان»، «3 فواتير»، «11 فاتورة» */
export function invoicesCount(n) {
    if (n === 1) return 'فاتورة واحدة';
    if (n === 2) return 'فاتورتان';
    if (n >= 3 && n <= 10) return `${n} فواتير`;
    return `${n} فاتورة`;
}

let persistRequested = false;
function requestPersistence() {
    if (persistRequested) return;
    persistRequested = true;
    // يطلب من المتصفح ألا يمسح بيانات الموقع عند امتلاء الذاكرة (HTTPS فقط)
    navigator.storage?.persist?.().catch(() => {});
}

// ---------- التحقق قبل الحفظ على الجهاز (نفس قواعد InvoiceRequest) ----------

const AMOUNT = /^(\d+(\.\d{0,2})?|\.\d{1,2})$/;
const MAX_TOTAL_CENTS = 999_999_999_999;

function amountError(value, label, { max, positive = false }) {
    const text = normalize(value);
    if (text === '') return `حقل ${label} مطلوب.`;
    if (!AMOUNT.test(text)) return `حقل ${label} يجب أن يكون رقماً بخانتين عشريتين على الأكثر.`;
    if (positive && cents(text) <= 0) return `حقل ${label} يجب أن يكون أكبر من 0.`;
    if (cents(text) > max * 100) return `حقل ${label} يجب ألا يتجاوز ${max}.`;
    return null;
}

/**
 * الأخطاء بنفس مفاتيح الخادم (items.0.quantity ...) حتى تظهر تحت حقولها في النموذج.
 * @returns {Record<string, string>}
 */
export function validateForDevice(values, { isAdmin, shops, sellers, today }) {
    const errors = {};

    if (!shops.some((shop) => String(shop.id) === String(values.shop_id))) {
        errors.shop_id = 'اختر محلاً من المحلات المتاحة لك.';
    }
    if (isAdmin) {
        if (!sellers.some((seller) => String(seller.id) === String(values.user_id))) {
            errors.user_id = 'حقل البائع مطلوب.';
        }
        if (!/^\d{4}-\d{2}-\d{2}$/.test(values.invoice_date ?? '')) {
            errors.invoice_date = 'قيمة تاريخ الفاتورة ليست تاريخاً صحيحاً.';
        } else if (today && values.invoice_date > today) {
            errors.invoice_date = 'حقل تاريخ الفاتورة يجب أن يكون اليوم أو قبله.';
        }
    }
    if ((values.customer_name ?? '').length > 120) errors.customer_name = 'حقل اسم الزبون يجب ألا يتجاوز 120 حرفاً.';
    if ((values.customer_phone ?? '').length > 40) errors.customer_phone = 'حقل هاتف الزبون يجب ألا يتجاوز 40 حرفاً.';
    if ((values.notes ?? '').length > 1000) errors.notes = 'حقل الملاحظات يجب ألا يتجاوز 1000 حرفاً.';

    const items = values.items ?? [];
    if (items.length === 0) errors.items = 'أضف منتجاً واحداً على الأقل.';
    if (items.length > 100) errors.items = 'حقل المنتجات يجب ألا يحتوي على أكثر من 100 عنصر.';

    let subtotal = 0;
    let totalCost = 0;
    items.forEach((item, index) => {
        const name = String(item.product_name ?? '').trim();
        if (name === '') errors[`items.${index}.product_name`] = 'حقل اسم المنتج مطلوب.';
        else if (name.length > 150) errors[`items.${index}.product_name`] = 'حقل اسم المنتج يجب ألا يتجاوز 150 حرفاً.';

        const checks = {
            quantity: amountError(item.quantity, 'الكمية', { max: 1_000_000, positive: true }),
            unit_price: amountError(item.unit_price, 'السعر', { max: 99_999_999 }),
            unit_cost: amountError(item.unit_cost, 'التكلفة', { max: 99_999_999 }),
        };
        for (const [field, message] of Object.entries(checks)) {
            if (message) errors[`items.${index}.${field}`] = message;
        }

        subtotal += Math.round((cents(item.quantity) * cents(item.unit_price)) / 100);
        totalCost += Math.round((cents(item.quantity) * cents(item.unit_cost)) / 100);
    });

    const discount = normalize(values.discount);
    if (discount !== '' && !AMOUNT.test(discount)) {
        errors.discount = 'حقل الخصم يجب أن يكون رقماً بخانتين عشريتين على الأكثر.';
    } else if (subtotal > MAX_TOTAL_CENTS || totalCost > MAX_TOTAL_CENTS) {
        errors.items = 'مجموع الفاتورة أو تكلفتها أكبر من الحد المسموح. تأكد من الكميات والأسعار.';
    } else if (cents(discount) > subtotal) {
        errors.discount = 'الخصم لا يمكن أن يكون أكبر من مجموع الفاتورة.';
    }

    if (values.payment_type === 'installment') {
        if (!String(values.customer_name ?? '').trim()) errors.customer_name = 'اسم الزبون مطلوب في البيع بالتقسيط.';
        if (!String(values.customer_phone ?? '').trim()) errors.customer_phone = 'هاتف الزبون مطلوب في البيع بالتقسيط.';

        const total = subtotal - cents(discount);
        const down = normalize(values.down_payment);
        const count = Number(normalize(values.installments_count));
        if (down !== '' && !AMOUNT.test(down)) errors.down_payment = 'حقل الدفعة الأولى يجب أن يكون رقماً بخانتين عشريتين على الأكثر.';
        else if (cents(down) >= total) errors.down_payment = 'الدفعة الأولى يجب أن تكون أقل من الإجمالي. للدفع الكامل اختر «نقدي».';
        if (!Number.isInteger(count) || count < 1 || count > MAX_INSTALLMENTS) {
            errors.installments_count = `عدد الأقساط من 1 إلى ${MAX_INSTALLMENTS}.`;
        } else if (total - cents(down) < count) {
            errors.installments_count = 'عدد الأقساط أكبر من أن يُقسَّم عليه المبلغ.';
        }
        const saleDate = isAdmin ? values.invoice_date : localToday();
        if (!/^\d{4}-\d{2}-\d{2}$/.test(values.first_due_date ?? '')) errors.first_due_date = 'حقل تاريخ أول قسط مطلوب.';
        else if (values.first_due_date < saleDate) errors.first_due_date = 'تاريخ أول قسط لا يسبق تاريخ الفاتورة.';
    }

    return errors;
}

function totalsOf(items, discount) {
    let subtotal = 0;
    let cost = 0;
    for (const item of items) {
        const qty = cents(item.quantity);
        subtotal += Math.round((qty * cents(item.unit_price)) / 100);
        cost += Math.round((qty * cents(item.unit_cost)) / 100);
    }
    const discountCents = Math.min(Math.max(cents(discount), 0), subtotal);
    return { subtotal_cents: subtotal, discount_cents: discountCents, total_cents: subtotal - discountCents, cost_cents: cost };
}

// ---------- الطابور ----------

/**
 * يحفظ فاتورة على الجهاز (أو يستبدل فاتورة مرفوضة صُحّحت، بنفس الرمز ووقت الإدخال الأصلي).
 * values: بيانات النموذج بلا مفاتيح العرض. يعيد null إن تعذّر الحفظ.
 */
export function saveToDevice(values, { id, userId, shop, sellerName }) {
    const items = values.items.map((item) => ({
        product_name: String(item.product_name ?? '').trim(),
        quantity: normalize(item.quantity),
        unit_price: normalize(item.unit_price),
        unit_cost: normalize(item.unit_cost),
    }));
    const payload = {
        ...values,
        discount: normalize(values.discount),
        down_payment: normalize(values.down_payment),
        installments_count: normalize(values.installments_count),
        items,
    };
    const previous = read(KEYS.outbox).find((entry) => entry.id === id);

    const entry = {
        id,
        owner_id: userId,
        // وقت البيعة الحقيقي: منه يأخذ الخادم تاريخ فاتورة البائع
        created_at: previous?.created_at ?? new Date().toISOString(),
        status: 'pending',
        errors: [],
        field_errors: {},
        payload,
        shop: shop ? { id: shop.id, name: shop.name, address: shop.address ?? null, phone: shop.phone ?? null } : null,
        seller_name: sellerName ?? '',
        ...totalsOf(items, payload.discount),
    };

    if (!mutateOutbox((list) => [...list.filter((item) => item.id !== id), entry])) return null;
    requestPersistence();
    return entry;
}

export function removeEntry(id) {
    mutateOutbox((list) => list.filter((entry) => entry.id !== id));
    if (offline.editingId === id) offline.editingId = null;
}

export const findEntry = (id) => read(KEYS.outbox).find((entry) => entry.id === id) ?? null;

/** فاتورة رفضها الخادم لسبب قد يكون زال (محل أُعيد تفعيله مثلاً): تعود للطابور كما هي */
export function retryEntry(id) {
    mutateOutbox((list) => list.map((entry) => (entry.id === id ? { ...entry, status: 'pending', errors: [], field_errors: {} } : entry)));
    offline.problem = null;
    return syncNow();
}

/** يفتح فاتورة مرفوضة في نموذج الفاتورة الجديدة للتصحيح */
export function editEntry(id) {
    offline.editingId = id;
    offline.panelOpen = false;
    if (isCreateUrl(window.location.href)) return; // النموذج مفتوح ويراقب editingId
    if (!navigator.onLine && openCreateOffline()) return;
    router.visit(route('invoices.create'));
}

// ---------- الإرسال ----------

function xsrfToken() {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);
    return match ? decodeURIComponent(match[1]) : '';
}

async function request(url, options = {}) {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), REQUEST_TIMEOUT);
    try {
        return await fetch(url, {
            credentials: 'same-origin',
            // تحويل (انتهت الجلسة أو عُطّل الحساب) يبقى تحويلاً ولا يُتبع إلى صفحة الدخول
            redirect: 'manual',
            cache: 'no-store',
            signal: controller.signal,
            ...options,
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...(options.headers ?? {}) },
        });
    } finally {
        clearTimeout(timer);
    }
}

const json = (response) => response.json().catch(() => null);

/** يجدّد رمز الحماية في الكوكيز ويتأكد أن الجلسة ما زالت قائمة */
async function refreshSession() {
    try {
        return (await request(route('offline.ping'))).status === 204;
    } catch {
        return false;
    }
}

async function send(entry, retried = false) {
    let response;
    try {
        response = await request(route('offline.invoices.store'), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrfToken() },
            body: JSON.stringify({ ...entry.payload, client_uuid: entry.id, offline_created_at: entry.created_at }),
        });
    } catch {
        return { problem: 'network' };
    }

    if (response.status === 200 || response.status === 201) {
        const data = await json(response);
        return data?.invoice?.number ? { ok: true, invoice: data.invoice } : { problem: 'server' };
    }

    if (response.status === 422) {
        const data = await json(response);
        const fieldErrors = Object.fromEntries(
            Object.entries(data?.errors ?? {}).map(([key, messages]) => [key, Array.isArray(messages) ? messages[0] : String(messages)]),
        );
        const messages = [...new Set(Object.values(fieldErrors))];
        return { invalid: true, fieldErrors, messages: messages.length ? messages : [data?.message || 'رفض الخادم هذه الفاتورة.'] };
    }

    if (response.status === 409) {
        const data = await json(response);
        return { invalid: true, fieldErrors: {}, messages: [data?.message || 'رفض الخادم هذه الفاتورة.'] };
    }

    // الجلسة انتهت، أو رمز الحماية قديم، أو تحويل لصفحة الدخول: نجدّد ونعيد المحاولة مرة واحدة
    if (response.type === 'opaqueredirect' || response.status === 401 || response.status === 419) {
        if (!retried && (await refreshSession())) return send(entry, true);
        return { problem: 'login' };
    }

    return { problem: 'server' }; // 429 أو 5xx: نعيد المحاولة لاحقاً
}

function markSent(entry, invoice) {
    mutateOutbox((list) => list.filter((item) => item.id !== entry.id));
    const record = {
        id: entry.id,
        owner_id: entry.owner_id,
        number: invoice.number,
        invoice_id: invoice.id,
        created_at: entry.created_at,
        sent_at: new Date().toISOString(),
        total_cents: entry.total_cents,
        customer_name: entry.payload.customer_name || '',
        shop_name: entry.shop?.name ?? '',
    };
    const next = pruneSent([record, ...read(KEYS.sent).filter((item) => item.id !== entry.id)]);
    write(KEYS.sent, next);
    offline.sent = next;
}

function markFailed(entry, result) {
    mutateOutbox((list) =>
        list.map((item) => (item.id === entry.id ? { ...item, status: 'failed', errors: result.messages, field_errors: result.fieldErrors } : item)),
    );
}

async function drain() {
    const userId = offline.userId;
    offline.outbox = read(KEYS.outbox);
    const queue = offline.outbox.filter((entry) => entry.owner_id === userId && entry.status === 'pending').sort(byCreated);
    if (!queue.length) {
        if (offline.problem === 'network' || offline.problem === 'server') offline.problem = null;
        return;
    }

    offline.syncing = true;
    const sent = [];
    let rejected = 0;
    let problem = null;

    try {
        for (const queued of queue) {
            // تغيّرت منذ بدء الدفعة؟ (أُرسلت من تبويب آخر، أو فُتحت للتصحيح، أو تغيّر المستخدم)
            const entry = findEntry(queued.id);
            if (!entry || entry.status !== 'pending' || offline.editingId === entry.id || offline.userId !== userId) continue;

            offline.sendingId = entry.id;
            const result = await send(entry);
            if (result.ok) {
                markSent(entry, result.invoice);
                sent.push(result.invoice);
            } else if (result.invalid) {
                markFailed(entry, result);
                rejected++;
            } else {
                problem = result.problem;
                break;
            }
        }
    } finally {
        offline.sendingId = null;
        offline.syncing = false;
        offline.lastAttemptAt = Date.now();
    }

    offline.problem = problem;

    if (sent.length || rejected) {
        notify({
            success: sent.length
                ? sent.length === 1
                    ? `وصلت الفاتورة المحفوظة على الجهاز إلى النظام، ورقمها \u2066${sent[0].number}\u2069.`
                    : `وصل إلى النظام ${sent.length} من الفواتير المحفوظة على الجهاز.`
                : null,
            error: rejected
                ? rejected === 1
                    ? 'فاتورة محفوظة على الجهاز رفضها النظام وتحتاج تصحيحاً. افتح «الفواتير المحفوظة على الجهاز» لتصحيحها.'
                    : `رفض النظام ${rejected} من الفواتير المحفوظة على الجهاز، وتحتاج تصحيحاً. افتح «الفواتير المحفوظة على الجهاز» لتصحيحها.`
                : null,
        });
    }
}

let running = null;

/** يرسل الفواتير المعلّقة الآن (مرة واحدة في كل التبويبات المفتوحة) */
export function syncNow() {
    if (!offline.userId) return Promise.resolve();
    if (running) return running;

    const job = navigator.locks?.request
        ? navigator.locks.request('damas-offline-sync', { ifAvailable: true }, (lock) => (lock ? drain() : null))
        : drain();

    running = Promise.resolve(job)
        .catch(() => {})
        .finally(() => {
            running = null;
        });
    return running;
}

function syncIfPending() {
    if (pendingCount.value > 0 && !offline.syncing && offline.problem !== 'login') syncNow();
}

let started = false;

/** يبدأ مراقبة الاتصال والإرسال التلقائي (مرة واحدة، من التخطيط العام) */
export function startOffline() {
    if (started) return;
    started = true;

    window.addEventListener('online', () => {
        offline.online = true;
        if (offline.problem !== 'login') offline.problem = null;
        syncNow();
    });
    window.addEventListener('offline', () => {
        offline.online = false;
    });
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') syncIfPending();
    });
    // تبويب آخر غيّر الطابور
    window.addEventListener('storage', (event) => {
        if (event.key === KEYS.outbox) offline.outbox = read(KEYS.outbox);
        if (event.key === KEYS.sent) offline.sent = read(KEYS.sent);
    });
    setInterval(syncIfPending, RETRY_EVERY);
}

/** المستخدم الحالي (من بيانات الصفحة). دخول جديد يعيد المحاولة فوراً حتى لو كانت الجلسة قد انتهت */
export function setUser(userId) {
    const changed = offline.userId !== (userId ?? null);
    offline.userId = userId ?? null;
    if (changed) {
        offline.problem = null;
        if (offline.userId) syncNow();
    }
}

// ---------- صفحة الفاتورة الجديدة والطباعة بدون إنترنت ----------

function isCreateUrl(url) {
    try {
        return new URL(url, window.location.origin).pathname === new URL(route('invoices.create'), window.location.origin).pathname;
    } catch {
        return false;
    }
}

const sharedProps = (current) => ({
    appName: current.appName,
    auth: current.auth,
    periods: current.periods,
    today: [current.today, localToday()].filter(Boolean).sort().at(-1),
    flash: { success: null, error: null },
    errors: {},
});

/** يحفظ بيانات صفحة الفاتورة الجديدة (المحلات، أسماء المنتجات...) لفتحها لاحقاً بدون إنترنت */
export function rememberCreatePage(userId, props) {
    if (!userId) return;
    write(KEYS.createPage(userId), {
        shops: props.shops,
        sellers: props.sellers,
        productNames: props.productNames,
        lastPrices: props.lastPrices,
        defaults: props.defaults,
    });
}

/** يفتح صفحة الفاتورة الجديدة من البيانات المحفوظة، بلا طلب للخادم */
export function openCreateOffline() {
    const saved = read(KEYS.createPage(offline.userId), null);
    if (!saved?.shops) return false;

    router.push({
        component: 'invoices/Create',
        url: route('invoices.create'),
        props: (current) => ({
            ...sharedProps(current),
            invoice: null,
            shops: saved.shops,
            sellers: saved.sellers ?? [],
            productNames: saved.productNames ?? [],
            lastPrices: saved.lastPrices ?? {},
            defaults: { ...(saved.defaults ?? {}), invoice_date: localToday() },
        }),
    });
    return true;
}

const decimal = (centsValue) => (centsValue / 100).toFixed(2);

/** خطة أقساط فاتورة محفوظة على الجهاز، بشكل InvoicePresenter::plan */
function devicePlan({ payload, total_cents: total }) {
    if (payload.payment_type !== 'installment') return null;
    const down = cents(payload.down_payment);
    return {
        frequency: FREQUENCIES[payload.installment_frequency] ?? '',
        paid: down / 100,
        remaining: (total - down) / 100,
        installments: schedule(total - down, Number(payload.installments_count), payload.installment_frequency, payload.first_due_date).map((row) => ({
            sequence: row.sequence,
            due_date: row.due_date,
            amount: row.cents / 100,
            paid: 0,
            status: 'upcoming',
        })),
        payments: [],
    };
}

/** نسخة الزبون من فاتورة محفوظة على الجهاز (بلا تكلفة ولا ربح، مثل InvoicePresenter::printable) */
export function printable(entry) {
    const { payload } = entry;
    return {
        id: null,
        pending: true,
        number: tempRef(entry.id),
        invoice_date: payload.invoice_date || localToday(new Date(entry.created_at)),
        cancelled: false,
        shop: entry.shop ?? { name: '', address: null, phone: null },
        seller: entry.seller_name,
        customer_name: payload.customer_name || null,
        customer_phone: payload.customer_phone || null,
        notes: payload.notes || null,
        subtotal: decimal(entry.subtotal_cents),
        discount: decimal(entry.discount_cents),
        total: decimal(entry.total_cents),
        plan: devicePlan(entry),
        items: payload.items.map((item, index) => ({
            id: index,
            product_name: item.product_name,
            quantity: formatQuantity(normalize(item.quantity)),
            unit_price: decimal(cents(item.unit_price)),
            line_total: decimal(Math.round((cents(item.quantity) * cents(item.unit_price)) / 100)),
        })),
    };
}

/**
 * صفحة الطباعة لفاتورة محفوظة على الجهاز (بلا خادم). «رجوع» يعيد للصفحة السابقة.
 * عنوان مختلف عن الصفحة الحالية (?print=) وإلا استبدل Inertia سجلها بدل إضافة سجل جديد؛
 * وإعادة تحميله تفتح صفحة الفاتورة الجديدة.
 */
export function openPrint(entry) {
    offline.panelOpen = false;
    router.push({
        component: 'invoices/Print',
        url: `${route('invoices.create')}?print=${tempRef(entry.id)}`,
        props: (current) => ({ ...sharedProps(current), invoice: printable(entry), autoPrint: true }),
    });
}

export const entryTotal = (entry) => moneyFromCents(entry.total_cents ?? 0);

/**
 * زيارة لصفحة لم تصل للخادم: الفاتورة الجديدة تُفتح من البيانات المحفوظة،
 * وغيرها تظهر رسالة بدل خطأ صامت.
 */
export function installNavigationFallback() {
    router.on('before', (event) => {
        const visit = event.detail.visit;
        if (navigator.onLine || visit.method !== 'get' || !isCreateUrl(visit.url)) return;
        if (openCreateOffline()) event.preventDefault();
    });

    // زيارة وصلت للخادم (لا تشمل الصفحات المفتوحة من البيانات المحفوظة): الاتصال عاد
    router.on('success', () => {
        if (offline.problem === 'network') offline.problem = null;
    });

    router.on('networkError', (event) => {
        event.preventDefault();
        offline.problem = offline.problem ?? 'network';
        const url = event.detail.error?.url;
        if (url && isCreateUrl(url) && openCreateOffline()) return;
        notify({ error: 'لا يوجد اتصال بالإنترنت، وهذه الصفحة تحتاج اتصالاً. يمكنك إنشاء فاتورة جديدة: تُحفظ على الجهاز وتُرسل وحدها عند عودة الاتصال.' });
    });
}

/** عند الخروج: تُمسح نسخة الصفحة المحفوظة (فيها اسم المستخدم ومحلاته). الفواتير المعلّقة تبقى */
export async function forgetPagesOnLogout(userId) {
    try {
        if (userId) localStorage.removeItem(KEYS.createPage(userId));
    } catch {
        // لا شيء
    }
    try {
        await window.caches?.delete(PAGES_CACHE);
    } catch {
        // لا شيء
    }
}

/**
 * عامل الخدمة (public/sw.js): يحفظ ملفات التطبيق وآخر نسخة من صفحة الفاتورة الجديدة
 * فتفتح بدون إنترنت. يعمل على HTTPS (أو localhost) فقط، وفي نسخة الإنتاج فقط.
 * رقم الإصدار يتغير مع كل بناء، فيُثبَّت عامل جديد يحفظ الملفات الجديدة.
 */
export function registerServiceWorker(version) {
    if (!import.meta.env.PROD || !('serviceWorker' in navigator)) return;
    const register = () => navigator.serviceWorker.register(`/sw.js?v=${encodeURIComponent(version || '1')}`, { scope: '/' }).catch(() => {});
    if (document.readyState === 'complete') register();
    else window.addEventListener('load', register, { once: true });
}
