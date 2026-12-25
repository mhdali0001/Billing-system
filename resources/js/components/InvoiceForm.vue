<script setup>
/**
 * نموذج الفاتورة (إنشاء وتعديل): أسطر منتجات تُضاف وتُحذف، والمجاميع تُحسب أثناء الكتابة.
 * مصمم للإدخال السريع: المنتجات أولاً، أزرار «الأكثر بيعاً»، تعبئة آخر سعر وتكلفة، وEnter ينتقل للحقل الناقص التالي.
 * الحساب هنا للعرض فقط؛ الخادم يعيد الحساب عند الحفظ بنفس الطريقة (بالسنت).
 *
 * props: invoice (InvoicePresenter::form أو null) · shops · sellers · productNames · lastPrices · defaults
 *
 * بدون إنترنت (فاتورة جديدة فقط): إن لم يصل طلب الحفظ للخادم تُحفظ الفاتورة على الجهاز (lib/offline.js)
 * وتُرسل وحدها عند عودة الاتصال. كل فاتورة جديدة تحمل client_uuid فلا تتكرر إن وصلت مرتين.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import Icon from './Icon.vue';
import { cents, moneyFromCents, normalize, slashDate } from '@/lib/format';
import { FREQUENCIES, MAX_INSTALLMENTS, addPeriods, schedule } from '@/lib/installments';
import {
    SUBMIT_TIMEOUT,
    entryTotal,
    findEntry,
    localToday,
    offline,
    openPrint,
    removeEntry,
    saveToDevice,
    tempRef,
    uuid,
    validateForDevice,
} from '@/lib/offline';

const props = defineProps({
    invoice: { type: Object, default: null },
    shops: { type: Array, required: true },
    sellers: { type: Array, default: () => [] },
    productNames: { type: Array, default: () => [] },
    /** { 'اسم المنتج': { unit_price, unit_cost } } من آخر فاتورة */
    lastPrices: { type: Object, default: () => ({}) },
    defaults: { type: Object, default: null },
});

const page = usePage();
const isAdmin = !!page.props.auth?.user?.is_admin;

// البائع المربوط بمحل واحد لا يختار المحل: يظهر اسمه فقط
const singleShop = computed(() => (props.shops.length === 1 && !props.invoice ? props.shops[0] : null));

// text-base على الجوال: خط أصغر من 16px يجعل iPhone يكبّر الصفحة عند لمس كل حقل
const field = 'input text-base sm:text-sm';

const PRICE_FIELDS = [
    { name: 'unit_price', label: 'السعر' },
    { name: 'unit_cost', label: 'التكلفة' },
];

let keySeq = 0;

const blankItem = () => ({
    key: ++keySeq,
    product_name: '',
    quantity: '1',
    unit_price: '',
    unit_cost: '',
    // ما عُبّئ تلقائياً من آخر فاتورة { unit_price?, unit_cost? }، للعرض فقط
    auto: {},
});

const toItem = (item) => ({
    ...blankItem(),
    product_name: item.product_name ?? '',
    quantity: item.quantity !== undefined && item.quantity !== null ? String(item.quantity) : '1',
    unit_price: item.unit_price ?? '',
    unit_cost: item.unit_cost ?? '',
});

// المحل الذي اختاره المستخدم اليوم على هذا الجهاز. لليوم نفسه فقط: قد يعمل غداً في فرع آخر
const shopKey = `damas.invoice.shop.v1.${page.props.auth?.user?.id}`;

function shopOfToday() {
    try {
        const saved = JSON.parse(localStorage.getItem(shopKey));
        if (saved?.date === localToday() && props.shops.some((shop) => shop.id === saved.id)) return saved.id;
    } catch {
        // لا شيء محفوظ
    }
    return '';
}

const data = {
    shop_id: props.invoice?.shop_id ?? (singleShop.value?.id || props.defaults?.shop_id || shopOfToday()),
    customer_name: props.invoice?.customer_name ?? '',
    customer_phone: props.invoice?.customer_phone ?? '',
    discount: props.invoice?.discount ?? '',
    notes: props.invoice?.notes ?? '',
    payment_type: props.invoice?.payment_type ?? 'cash',
    down_payment: props.invoice?.down_payment ?? '',
    installments_count: props.invoice?.installments_count ?? '',
    installment_frequency: props.invoice?.installment_frequency ?? 'monthly',
    first_due_date: props.invoice?.first_due_date ?? '',
    items: (props.invoice?.items?.length ? props.invoice.items : [{}]).map(toItem),
};
if (isAdmin) {
    data.user_id = props.invoice?.user_id ?? props.defaults?.user_id ?? '';
    data.invoice_date = props.invoice?.invoice_date ?? props.defaults?.invoice_date ?? page.props.today;
}

const form = useForm(data);

const isNew = !props.invoice;

// رمز الفاتورة الجديدة: يبقى نفسه إن أُعيد إرسالها (من الطابور على الجهاز)، فلا تتكرر على الخادم
const clientUuid = ref(uuid());

// مفتاح السطر وعلامة التعبئة التلقائية للعرض فقط؛ لا يُرسلان للخادم
const withoutKeys = (values) => ({
    ...values,
    items: values.items.map(({ key, auto, ...item }) => item),
});

form.transform((values) => ({
    ...withoutKeys(values),
    ...(isNew ? { client_uuid: clientUuid.value } : {}),
}));

// ---------- المجاميع (بالسنت) ----------

const lineTotal = (item) => Math.round((cents(item.quantity) * cents(item.unit_price)) / 100);
const lineCost = (item) => Math.round((cents(item.quantity) * cents(item.unit_cost)) / 100);
const belowCost = (item) =>
    String(item.unit_price ?? '') !== '' && String(item.unit_cost ?? '') !== '' && cents(item.unit_price) < cents(item.unit_cost);

const subtotal = computed(() => form.items.reduce((sum, item) => sum + lineTotal(item), 0));
const totalCost = computed(() => form.items.reduce((sum, item) => sum + lineCost(item), 0));
const discountCents = computed(() => cents(form.discount));
const discountTooBig = computed(() => discountCents.value > subtotal.value);
const total = computed(() => subtotal.value - Math.min(Math.max(discountCents.value, 0), subtotal.value));
const profit = computed(() => total.value - totalCost.value);

// ---------- التقسيط ----------

const installment = computed(() => form.payment_type === 'installment');
const saleDate = () => (isAdmin && form.invoice_date) || page.props.today || localToday();
const remaining = computed(() => total.value - cents(form.down_payment));
const preview = computed(() =>
    installment.value ? schedule(remaining.value, Number(normalize(form.installments_count)), form.installment_frequency, form.first_due_date) : [],
);

function choosePayment(type) {
    form.payment_type = type;
    form.clearErrors('payment_type', 'down_payment', 'installments_count', 'first_due_date', 'customer_name', 'customer_phone');
    if (type === 'installment' && !form.first_due_date) form.first_due_date = addPeriods(saleDate(), 1, form.installment_frequency);
}

// تغيير الدورية يقترح أول قسط بعد أسبوع أو شهر
function chooseFrequency() {
    form.first_due_date = addPeriods(saleDate(), 1, form.installment_frequency);
}

function chooseShop() {
    form.clearErrors('shop_id');
    if (!isNew || !form.shop_id) return;
    try {
        localStorage.setItem(shopKey, JSON.stringify({ id: form.shop_id, date: localToday() }));
    } catch {
        // المتصفح يمنع التخزين: يختار المحل في كل فاتورة
    }
}

// ---------- الإدخال السريع ----------

const blank = (value) => String(value ?? '').trim() === '';
const cleanName = (name) => String(name ?? '').trim().replace(/\s+/g, ' ');

/** الحقل ما زال كما عُبّئ تلقائياً (لم يغيّره المستخدم) */
const isAuto = (item, name) => item.auto?.[name] !== undefined && item[name] === item.auto[name];

function autoNote(item) {
    const filled = PRICE_FIELDS.filter(({ name }) => isAuto(item, name));
    const listed = props.lastPrices[cleanName(item.product_name)]?.listed ?? [];
    const note = (fields, source) => (fields.length ? `${fields.map(({ label }) => label).join(' و')} ${source}` : '');
    return [
        note(filled.filter(({ name }) => listed.includes(name)), 'من قائمة المنتجات'),
        note(filled.filter(({ name }) => !listed.includes(name)), 'من آخر فاتورة'),
    ].filter(Boolean).join(' · ');
}

/**
 * يعبّئ آخر سعر وتكلفة للمنتج. كل حقل وحده: ما كتبه المستخدم بنفسه يبقى،
 * وما عُبّئ لمنتج سابق في السطر نفسه يُمسح حتى لا تبقى تكلفة منتج آخر.
 */
function applyLastPrice(item) {
    const last = props.lastPrices[cleanName(item.product_name)];
    const auto = {};
    for (const { name } of PRICE_FIELDS) {
        if (isAuto(item, name)) item[name] = '';
        if (last?.[name] === undefined || !blank(item[name])) continue;
        item[name] = String(last[name]);
        auto[name] = item[name];
        clearError(form.items.indexOf(item), name);
    }
    item.auto = auto;
}

function step(item, change) {
    const value = Math.round(((parseFloat(normalize(item.quantity)) || 0) + change) * 100) / 100;
    if (value <= 0) return;
    item.quantity = String(value);
    clearError(form.items.indexOf(item), 'quantity');
}

const quickNames = computed(() => (isNew ? props.productNames.slice(0, 8) : []));
const inInvoice = (name) => form.items.find((item) => cleanName(item.product_name) === name);

/** زر «الأكثر بيعاً»: سطر جديد جاهز، أو زيادة كمية المنتج إن كان في الفاتورة */
function addQuick(name) {
    if (form.processing) return;
    const existing = inInvoice(name);
    if (existing) {
        step(existing, 1);
        return;
    }
    if (!isBlank(form.items.at(-1))) form.items.push(blankItem());
    const item = form.items.at(-1);
    item.product_name = name;
    applyLastPrice(item);
    form.clearErrors('items');
    // لا سعر سابق: ننتقل إليه. وإلا فلا نفتح لوحة مفاتيح الجوال بلا داعٍ
    if (blank(item.unit_price)) nextTick(() => focusField(form.items.length - 1, 'unit_price'));
}

// ---------- التركيز والتنقل بـ Enter ----------

const formElement = ref(null);
const phoneInput = ref(null);

const fieldId = (item, name) => `${name}-${item.key}`;

function focusField(index, name = 'product_name') {
    const item = form.items[index];
    if (item) document.getElementById(fieldId(item, name))?.focus();
}

/** زر الحفظ الظاهر: في الملخص على الشاشات العريضة، وفي الشريط الثابت على غيرها */
function focusSave() {
    [...formElement.value.querySelectorAll('[type=submit]')].find((button) => button.offsetParent !== null)?.focus();
}

// ---------- «نسيت شيئاً»: رسالة بالنواقص، والانتقال إلى أولها ----------

/** ترتيب الحقول كما تظهر في الصفحة، لنبدأ بأولها */
const FIELD_ORDER = ['shop_id', 'user_id', 'invoice_date', 'items', 'payment_type', 'down_payment', 'installments_count', 'installment_frequency', 'first_due_date', 'customer_name', 'customer_phone', 'notes', 'discount'];
const ITEM_ORDER = ['product_name', 'quantity', 'unit_price', 'unit_cost'];

const showMissing = ref(false);

function rank(key) {
    const item = key.match(/^items\.(\d+)\.(.+)$/);
    if (item) return FIELD_ORDER.indexOf('items') + (Number(item[1]) * 10 + ITEM_ORDER.indexOf(item[2]) + 1) / 10000;
    const index = FIELD_ORDER.indexOf(key);
    return index === -1 ? FIELD_ORDER.length : index;
}

const missing = computed(() =>
    Object.keys(form.errors)
        .sort((a, b) => rank(a) - rank(b))
        .map((key) => {
            const item = key.match(/^items\.(\d+)\./);
            return { key, text: item ? `السطر ${Number(item[1]) + 1}: ${form.errors[key]}` : form.errors[key] };
        }),
);

function elementFor(key) {
    const root = formElement.value;
    const item = key.match(/^items\.(\d+)\.(.+)$/);
    if (item) return form.items[item[1]] ? document.getElementById(fieldId(form.items[item[1]], item[2])) : null;
    if (key === 'items') return form.items[0] ? document.getElementById(fieldId(form.items[0], 'product_name')) : null;
    if (key === 'shop_id') return root.querySelector('input[name=shop_id], select[aria-label="المحل"]');
    if (key === 'payment_type') return root.querySelector('[aria-pressed]');
    return document.getElementById(key);
}

function goTo(key) {
    if (key === 'notes') notesOpen.value = true;
    nextTick(() => {
        const element = elementFor(key);
        element?.focus({ preventScroll: true });
        // زر الاختيار المخفي (المحل) يُمرَّر إلى شكله الظاهر
        (element?.closest('label') ?? element)?.scrollIntoView({ block: 'center', behavior: 'smooth' });
    });
}

function focusFirstError() {
    showMissing.value = true;
    nextTick(() => missing.value.length && goTo(missing.value[0].key));
}

const deviceRules = () => ({ isAdmin, shops: props.shops, sellers: props.sellers, today: maxDate() });

// بعد محاولة الحفظ: ما يُعبَّأ يختفي من قائمة النواقص فوراً
watch(
    () => JSON.stringify(form.data()),
    () => {
        if (!showMissing.value) return;
        const still = validateForDevice(withoutKeys(form.data()), deviceRules());
        const fixed = Object.keys(form.errors).filter((key) => !still[key]);
        if (fixed.length) form.clearErrors(...fixed);
    },
);

function add() {
    if (!isBlank(form.items.at(-1))) form.items.push(blankItem());
    // نركّز على السطر الجديد فور رسمه حتى لا تضيع أول حروف يكتبها البائع
    nextTick(() => focusField(form.items.length - 1));
}

// Enter: من الاسم إلى الكمية، ثم إلى السعر أو التكلفة إن كان أحدهما فارغاً، ثم إلى سطر جديد.
// Enter في سطر جديد فارغ يعني أن المنتجات انتهت: ينتقل إلى زر الحفظ
function advance(index, name) {
    const item = form.items[index];
    const last = index === form.items.length - 1;

    if (name === 'product_name') {
        if (!isBlank(item)) focusField(index, 'quantity');
        else if (last && index > 0) focusSave();
        return;
    }

    const order = name === 'unit_price' ? ['unit_cost', 'unit_price'] : ['unit_price', 'unit_cost'];
    const missing = order.find((price) => blank(item[price]));
    if (missing) focusField(index, missing);
    else if (last) add();
    else focusField(index + 1);
}

// بالماوس ولوحة المفاتيح يبدأ الإدخال مباشرة؛ على شاشات اللمس لا نغطي الصفحة بلوحة المفاتيح
onMounted(() => {
    if (isNew && !editing.value && window.matchMedia('(pointer: fine)').matches) focusField(0);
});

const notesOpen = ref(!!data.notes);

function openNotes() {
    notesOpen.value = true;
    nextTick(() => document.getElementById('notes')?.focus());
}

// ---------- الأخطاء ----------

const ITEM_FIELDS = ['product_name', 'quantity', 'unit_price', 'unit_cost'];

const error = (index, field) => form.errors[`items.${index}.${field}`] ?? '';
const rowErrors = (index) => ITEM_FIELDS.map((field) => error(index, field)).filter(Boolean);

function clearError(index, field) {
    form.clearErrors(`items.${index}.${field}`, 'items');
}

function clearItemErrors() {
    const keys = Object.keys(form.errors).filter((key) => key.startsWith('items.'));
    if (keys.length) form.clearErrors(...keys);
}

// بعد حذف سطر تتغير أرقام الأسطر التي بعده؛ ننقل أخطاء الخادم معها حتى تبقى على السطر الصحيح
function shiftErrors(removed) {
    const shifted = {};
    for (const [key, message] of Object.entries(form.errors)) {
        const match = key.match(/^items\.(\d+)\.(.+)$/);
        if (!match) {
            shifted[key] = message;
            continue;
        }
        const index = Number(match[1]);
        if (index === removed) continue;
        shifted[index > removed ? `items.${index - 1}.${match[2]}` : key] = message;
    }
    form.clearErrors();
    if (Object.keys(shifted).length) form.setError(shifted);
}

function remove(index) {
    // أثناء الحفظ لا نحذف: أخطاء الخادم القادمة مرقّمة حسب الأسطر المرسلة
    if (form.processing) return;
    if (form.items.length === 1) {
        clearItemErrors();
        form.items = [blankItem()];
        return;
    }
    shiftErrors(index);
    form.items.splice(index, 1);
}

// ---------- الإرسال ----------

// السطر الذي لم يُكتب فيه اسم ولا سعر ولا تكلفة يُعتبر فارغاً حتى لو بقيت كميته الافتراضية 1
const isBlank = (item) => [item.product_name, item.unit_price, item.unit_cost].every(blank);

function submit() {
    if (form.processing) return;

    // نحذف الأسطر الفارغة (مثل سطر أضافه Enter ولم يُستعمل) حتى لا تمنع الحفظ،
    // قبل الإرسال حتى تطابق أرقام أخطاء الخادم ترتيب الأسطر الظاهرة
    const filled = form.items.filter((item) => !isBlank(item));
    if (filled.length && filled.length !== form.items.length) {
        form.items = filled;
        clearItemErrors();
    }

    // نتحقق قبل الإرسال لنقول فوراً ما الناقص ونأخذه إليه
    const values = withoutKeys(form.data());
    const errors = validateForDevice({ ...values, items: filled.length ? values.items : [] }, deviceRules());
    form.clearErrors();
    if (Object.keys(errors).length) {
        form.setError(errors);
        focusFirstError();
        return;
    }
    showMissing.value = false;

    deviceError.value = null;

    if (props.invoice) {
        form.put(route('invoices.update', props.invoice.id), { preserveScroll: 'errors', onError: focusFirstError });
        return;
    }

    // الجهاز يعرف أنه بلا إنترنت: لا ننتظر طلباً سيفشل
    if (!navigator.onLine) {
        saveOnDevice();
        return;
    }

    let timer = null;
    let timedOut = false;
    const savedUuid = clientUuid.value;

    form.post(route('invoices.store'), {
        preserveScroll: 'errors',
        // اتصال بطيء جداً: بعد المهلة نلغي الطلب ونحفظ على الجهاز. إن كان الخادم قد حفظها فعلاً
        // فالإرسال اللاحق يجدها برمزها (client_uuid) ولا يكررها
        onCancelToken: (token) => {
            timer = setTimeout(() => {
                timedOut = true;
                token.cancel();
            }, SUBMIT_TIMEOUT);
        },
        onCancel: () => {
            if (timedOut) saveOnDevice({ afterFailure: true });
        },
        onNetworkError: () => {
            offline.problem = 'network';
            saveOnDevice({ afterFailure: true });
            return false; // لا رسالة الخطأ العامة: عالجناها هنا
        },
        onSuccess: (result) => {
            // فاتورة مرفوضة صُحّحت ووصلت: تُحذف من الجهاز
            if (result.component === 'invoices/Show') removeEntry(savedUuid);
        },
        onError: focusFirstError,
        onFinish: () => clearTimeout(timer),
    });
}

// ---------- الحفظ على الجهاز بدون إنترنت ----------

const user = computed(() => page.props.auth?.user ?? null);
const maxDate = () => [page.props.today, localToday()].filter(Boolean).sort().at(-1);

/** آخر فاتورة حُفظت على الجهاز من هذا النموذج (رسالة مع زر طباعة) */
const savedEntry = ref(null);
/** فاتورة رفضها الخادم مفتوحة هنا للتصحيح */
const editing = ref(null);
const deviceError = ref(null);

function saveOnDevice({ afterFailure = false } = {}) {
    const values = withoutKeys(form.data());
    const errors = validateForDevice(values, deviceRules());

    if (Object.keys(errors).length) {
        form.clearErrors();
        form.setError(errors);
        deviceError.value = afterFailure
            ? 'لا يوجد اتصال بالإنترنت، ولم تُحفظ الفاتورة لأن فيها أخطاء. صحّحها ثم اضغط «حفظ على الجهاز».'
            : 'صحّح الأخطاء ثم اضغط «حفظ على الجهاز».';
        focusFirstError();
        return;
    }

    const shop = props.shops.find((item) => String(item.id) === String(values.shop_id));
    const sellerName = isAdmin
        ? (props.sellers.find((item) => String(item.id) === String(values.user_id))?.name ?? '')
        : (user.value?.name ?? '');

    const entry = saveToDevice(values, { id: clientUuid.value, userId: user.value?.id, shop, sellerName });
    if (!entry) {
        deviceError.value = 'تعذّر حفظ الفاتورة على هذا الجهاز (ذاكرة المتصفح ممتلئة أو محظورة). لا تغلق الصفحة، واضغط حفظ مرة أخرى عند عودة الإنترنت.';
        return;
    }

    if (offline.editingId === entry.id) offline.editingId = null;
    editing.value = null;
    savedEntry.value = entry;
    startNewInvoice();
}

/** نموذج فارغ لفاتورة جديدة؛ المحل والبائع والتاريخ تبقى كما هي */
function startNewInvoice() {
    clientUuid.value = uuid();
    showMissing.value = false;
    form.clearErrors();
    form.customer_name = '';
    form.customer_phone = '';
    form.discount = '';
    form.notes = '';
    notesOpen.value = false;
    form.payment_type = 'cash';
    form.down_payment = '';
    form.installments_count = '';
    form.installment_frequency = 'monthly';
    form.first_due_date = '';
    form.items = [blankItem()];
    nextTick(() => {
        window.scrollTo({ top: 0, behavior: 'smooth' });
        focusField(0);
    });
}

function loadDraft(id) {
    const entry = findEntry(id);
    if (!entry || entry.owner_id !== user.value?.id) {
        offline.editingId = null;
        return;
    }
    if (form.items.some((item) => !isBlank(item)) && !window.confirm('سيُستبدل ما كتبته في النموذج بالفاتورة المحفوظة على الجهاز. متابعة؟')) {
        offline.editingId = null;
        return;
    }

    const { payload } = entry;
    clientUuid.value = entry.id;
    editing.value = entry;
    savedEntry.value = null;
    deviceError.value = null;

    form.shop_id = payload.shop_id ?? '';
    form.customer_name = payload.customer_name ?? '';
    form.customer_phone = payload.customer_phone ?? '';
    form.discount = payload.discount ?? '';
    form.notes = payload.notes ?? '';
    form.payment_type = payload.payment_type ?? 'cash';
    form.down_payment = payload.down_payment ?? '';
    form.installments_count = payload.installments_count ?? '';
    form.installment_frequency = payload.installment_frequency ?? 'monthly';
    form.first_due_date = payload.first_due_date ?? '';
    notesOpen.value = !!form.notes;
    form.items = (payload.items?.length ? payload.items : [{}]).map(toItem);
    if (isAdmin) {
        form.user_id = payload.user_id ?? form.user_id;
        form.invoice_date = payload.invoice_date ?? form.invoice_date;
    }

    form.clearErrors();
    if (entry.field_errors && Object.keys(entry.field_errors).length) form.setError(entry.field_errors);
    nextTick(() => window.scrollTo({ top: 0, behavior: 'smooth' }));
}

function cancelEditing() {
    offline.editingId = null;
    editing.value = null;
    startNewInvoice();
}

if (isNew) {
    watch(
        () => offline.editingId,
        (id) => {
            if (id && id !== editing.value?.id) loadDraft(id);
        },
        { immediate: true },
    );

    // ترك الصفحة أثناء التصحيح: تبقى الفاتورة مرفوضة على الجهاز كما كانت
    onBeforeUnmount(() => {
        if (editing.value && offline.editingId === editing.value.id) offline.editingId = null;
    });
}

const saveLabel = computed(() => {
    if (form.processing) return 'جارٍ الحفظ…';
    if (!isNew) return 'حفظ التعديلات';
    return offline.online ? 'حفظ الفاتورة' : 'حفظ على الجهاز';
});
const saveIcon = computed(() => (isNew && !offline.online ? 'offline' : 'check'));
</script>

<template>
    <form
        ref="formElement"
        novalidate
        @submit.prevent="submit"
        @keydown.ctrl.enter.prevent="formElement.requestSubmit()"
        @keydown.meta.enter.prevent="formElement.requestSubmit()"
    >
        <!-- حالة الاتصال والفواتير المحفوظة على الجهاز -->
        <div v-if="savedEntry || editing || deviceError || !offline.online" class="mb-4 space-y-3 sm:mb-6">
            <div v-if="savedEntry" role="status" class="alert alert-success shadow-card">
                <Icon name="check" />
                <div class="min-w-0 flex-1">
                    <p class="font-semibold">
                        حُفظت الفاتورة على هذا الجهاز برقم مؤقت <bdi dir="ltr" class="tabular-nums">{{ tempRef(savedEntry.id) }}</bdi>
                        (الإجمالي <bdi dir="ltr" class="tabular-nums">{{ entryTotal(savedEntry) }}</bdi>).
                    </p>
                    <p class="mt-0.5">تُرسل وحدها عند عودة الإنترنت وتأخذ رقمها النهائي. لا تحذف بيانات المتصفح قبل إرسالها.</p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <button type="button" class="btn btn-secondary btn-sm" @click="openPrint(savedEntry)">
                            <Icon name="printer" class="h-4 w-4" /> طباعة للزبون
                        </button>
                        <button type="button" class="btn btn-ghost btn-sm" @click="offline.panelOpen = true">الفواتير المحفوظة على الجهاز</button>
                    </div>
                </div>
                <button type="button" class="-m-1 rounded-lg p-1 text-kashani-600 hover:bg-kashani-100 hover:text-kashani-800" aria-label="إغلاق" @click="savedEntry = null">
                    <Icon name="x" class="h-4 w-4" />
                </button>
            </div>

            <div v-if="editing" role="status" class="alert alert-warning shadow-card">
                <Icon name="pencil" />
                <div class="min-w-0 flex-1">
                    <p class="font-semibold">
                        تصحيح فاتورة محفوظة على الجهاز (رقم مؤقت <bdi dir="ltr" class="tabular-nums">{{ tempRef(editing.id) }}</bdi>) رفضها النظام
                    </p>
                    <ul v-if="editing.errors?.length" class="mt-1 list-inside list-disc text-loss-700">
                        <li v-for="message in editing.errors" :key="message">{{ message }}</li>
                    </ul>
                    <p class="mt-1">صحّح الأخطاء ثم احفظ. تاريخها يبقى يوم إدخالها.</p>
                </div>
                <button type="button" class="btn btn-ghost btn-sm" @click="cancelEditing">إلغاء التصحيح</button>
            </div>

            <div v-if="deviceError" role="alert" class="alert alert-error shadow-card">
                <Icon name="alert" />
                <p class="flex-1 font-medium">{{ deviceError }}</p>
            </div>

            <div v-if="!offline.online" role="status" class="alert alert-warning">
                <Icon name="offline" />
                <p v-if="isNew" class="flex-1">
                    <span class="font-semibold">لا يوجد اتصال بالإنترنت.</span>
                    تابع البيع كالمعتاد: الفاتورة تُحفظ على هذا الجهاز وتُرسل وحدها عند عودة الاتصال.
                </p>
                <p v-else class="flex-1"><span class="font-semibold">لا يوجد اتصال بالإنترنت.</span> حفظ التعديلات يحتاج اتصالاً.</p>
            </div>
        </div>

        <div class="grid gap-4 sm:gap-6 xl:grid-cols-[minmax(0,1fr)_19rem]">
            <div class="min-w-0 space-y-4 sm:space-y-6">
                <!-- المحل، وللمدير البائع والتاريخ. البائع المربوط بمحل واحد لا يحتاج هذا القسم -->
                <section v-if="!singleShop || isAdmin || form.errors.shop_id" class="card flex flex-wrap gap-x-4 gap-y-3 p-4 sm:px-6">
                    <p v-if="singleShop && form.errors.shop_id" class="field-error mt-0 w-full">{{ form.errors.shop_id }}</p>
                    <fieldset v-if="!singleShop" class="w-full min-w-0 sm:w-auto sm:flex-1">
                        <legend class="label">المحل</legend>
                        <!-- محلات قليلة: ضغطة واحدة بدل فتح قائمة -->
                        <div v-if="shops.length <= 4" class="flex flex-wrap gap-2">
                            <label v-for="shop in shops" :key="shop.id" class="chip h-[42px] flex-1 justify-center px-4 sm:flex-none">
                                <input
                                    v-model="form.shop_id"
                                    type="radio"
                                    name="shop_id"
                                    :value="shop.id"
                                    required
                                    class="sr-only"
                                    @change="chooseShop"
                                    @keydown.enter.exact.prevent="focusField(0)"
                                />
                                {{ shop.name }}
                            </label>
                        </div>
                        <select
                            v-else
                            v-model="form.shop_id"
                            aria-label="المحل"
                            required
                            :class="[field, form.errors.shop_id && 'input-error']"
                            @change="chooseShop"
                        >
                            <option value="">اختر المحل…</option>
                            <option v-for="shop in shops" :key="shop.id" :value="shop.id">{{ shop.name }}</option>
                        </select>
                        <p v-if="form.errors.shop_id" class="field-error">{{ form.errors.shop_id }}</p>
                    </fieldset>

                    <template v-if="isAdmin">
                        <div class="min-w-36 flex-1 sm:max-w-56">
                            <label for="user_id" class="label">البائع</label>
                            <select
                                id="user_id"
                                v-model="form.user_id"
                                required
                                :class="[field, form.errors.user_id && 'input-error']"
                                @change="form.clearErrors('user_id')"
                            >
                                <option v-for="seller in sellers" :key="seller.id" :value="seller.id">
                                    {{ seller.name }} ({{ seller.role_label }})
                                </option>
                            </select>
                            <p v-if="form.errors.user_id" class="field-error">{{ form.errors.user_id }}</p>
                        </div>
                        <div class="min-w-36 flex-1 sm:max-w-44">
                            <label for="invoice_date" class="label">التاريخ</label>
                            <input
                                id="invoice_date"
                                v-model="form.invoice_date"
                                type="date"
                                :max="page.props.today"
                                required
                                :class="[field, form.errors.invoice_date && 'input-error']"
                                @input="form.clearErrors('invoice_date')"
                                @keydown.enter.exact.prevent="focusField(0)"
                            />
                            <p v-if="form.errors.invoice_date" class="field-error">{{ form.errors.invoice_date }}</p>
                        </div>
                    </template>
                </section>

                <!-- المنتجات -->
                <section class="card">
                    <div class="card-header px-4 py-3">
                        <h2 class="card-title"><Icon name="tag" /> المنتجات</h2>
                        <p class="card-meta hidden pointer-fine:block">
                            <kbd class="kbd">Enter</kbd> للحقل التالي ·
                            <bdi dir="ltr"><kbd class="kbd">Ctrl</kbd> + <kbd class="kbd">Enter</kbd></bdi> للحفظ
                        </p>
                    </div>

                    <!-- الأكثر بيعاً: ضغطة تضيف المنتج بآخر سعر وتكلفة، وضغطة ثانية تزيد كميته -->
                    <div v-if="quickNames.length" class="border-b border-aubergine-100/70 py-3">
                        <div class="flex gap-2 overflow-x-auto px-4 py-0.5 [scrollbar-width:none] sm:flex-wrap sm:px-6" role="group" aria-label="إضافة سريعة: الأكثر بيعاً">
                            <button
                                v-for="name in quickNames"
                                :key="name"
                                type="button"
                                class="chip"
                                :class="{ 'chip-on': inInvoice(name) }"
                                @click="addQuick(name)"
                            >
                                <span v-if="inInvoice(name)" class="font-semibold tabular-nums" dir="ltr">×{{ inInvoice(name).quantity }}</span>
                                <Icon v-else name="plus" class="h-3.5 w-3.5 text-aubergine-400" />
                                {{ name }}
                            </button>
                        </div>
                    </div>

                    <div class="@container px-4 pt-1 pb-4 sm:px-6 sm:pb-6">
                        <p v-if="form.errors.items" class="alert alert-error mt-3 py-2.5" role="alert">
                            <Icon name="alert" />
                            {{ form.errors.items }}
                        </p>

                        <div
                            class="hidden grid-cols-[1.5rem_minmax(0,1fr)_4.5rem_6.5rem_6.5rem_6rem_2.25rem] gap-2 border-b border-aubergine-100 pt-3 pb-2 text-xs font-semibold text-aubergine-500 @2xl:grid"
                            aria-hidden="true"
                        >
                            <span class="text-center">#</span>
                            <span>اسم المنتج</span>
                            <span>الكمية</span>
                            <span>سعر القطعة</span>
                            <span>تكلفة القطعة</span>
                            <span class="text-end">المجموع</span>
                            <span></span>
                        </div>

                        <!-- الجوال: الاسم في سطر، ثم الكمية والسعر والتكلفة في سطر. العريض: سطر جدول واحد -->
                        <div
                            v-for="(item, index) in form.items"
                            :key="item.key"
                            class="relative grid grid-cols-[6.5rem_minmax(0,1fr)_minmax(0,1fr)] gap-2 border-b border-aubergine-100/70 py-3.5 @2xl:grid-cols-[1.5rem_minmax(0,1fr)_4.5rem_6.5rem_6.5rem_6rem_2.25rem] @2xl:py-3"
                        >
                            <div class="hidden h-[42px] items-center justify-center text-sm text-aubergine-400 @2xl:flex">{{ index + 1 }}</div>

                            <input
                                :id="fieldId(item, 'product_name')"
                                v-model="item.product_name"
                                type="text"
                                list="product-names"
                                maxlength="150"
                                placeholder="اسم المنتج"
                                :aria-label="`اسم المنتج ${index + 1}`"
                                autocomplete="off"
                                enterkeyhint="next"
                                :class="[field, 'col-span-3 w-[calc(100%-2.75rem)] @2xl:col-span-1 @2xl:w-full', error(index, 'product_name') && 'input-error']"
                                @change="applyLastPrice(item)"
                                @keydown.enter.exact.prevent="advance(index, 'product_name')"
                                @input="clearError(index, 'product_name')"
                            />

                            <div>
                                <label class="mb-1 block text-xs text-aubergine-500 @2xl:sr-only" :for="fieldId(item, 'quantity')">الكمية</label>
                                <!-- اتجاه LTR مقصود: ناقص يساراً وزائد يميناً حول الرقم -->
                                <div class="flex" dir="ltr">
                                    <button type="button" tabindex="-1" class="step rounded-l-xl border-r-0 @2xl:hidden" aria-label="إنقاص الكمية" @click="step(item, -1)">
                                        <Icon name="minus" class="h-4 w-4" />
                                    </button>
                                    <input
                                        :id="fieldId(item, 'quantity')"
                                        v-model="item.quantity"
                                        type="text"
                                        inputmode="decimal"
                                        enterkeyhint="next"
                                        :class="[field, 'min-w-0 rounded-none px-0 text-center tabular-nums @2xl:rounded-xl @2xl:px-2', error(index, 'quantity') && 'input-error']"
                                        @focus="$event.target.select()"
                                        @keydown.enter.exact.prevent="advance(index, 'quantity')"
                                        @keydown.up.prevent="step(item, 1)"
                                        @keydown.down.prevent="step(item, -1)"
                                        @input="clearError(index, 'quantity')"
                                    />
                                    <button type="button" tabindex="-1" class="step rounded-r-xl border-l-0 @2xl:hidden" aria-label="زيادة الكمية" @click="step(item, 1)">
                                        <Icon name="plus" class="h-4 w-4" />
                                    </button>
                                </div>
                            </div>

                            <div v-for="price in PRICE_FIELDS" :key="price.name">
                                <label class="mb-1 block text-xs text-aubergine-500 @2xl:sr-only" :for="fieldId(item, price.name)">{{ price.label }} $</label>
                                <div class="relative">
                                    <span class="pointer-events-none absolute inset-y-0 left-3 hidden items-center text-sm text-aubergine-400 @2xl:flex">$</span>
                                    <input
                                        :id="fieldId(item, price.name)"
                                        v-model="item[price.name]"
                                        type="text"
                                        inputmode="decimal"
                                        dir="ltr"
                                        placeholder="0.00"
                                        enterkeyhint="next"
                                        :class="[field, 'px-2 text-center tabular-nums @2xl:ps-7 @2xl:text-left', error(index, price.name) && 'input-error']"
                                        @focus="$event.target.select()"
                                        @keydown.enter.exact.prevent="advance(index, price.name)"
                                        @input="clearError(index, price.name)"
                                    />
                                </div>
                            </div>

                            <div class="flex items-center gap-1.5 text-sm font-semibold text-aubergine-800 tabular-nums @2xl:h-[42px] @2xl:justify-end">
                                <span class="font-normal text-aubergine-400 @2xl:hidden" aria-hidden="true">=</span>
                                <span dir="ltr">{{ moneyFromCents(lineTotal(item)) }}</span>
                            </div>

                            <button
                                type="button"
                                class="absolute end-0 top-3.5 flex h-[42px] w-9 items-center justify-center rounded-lg text-aubergine-400 hover:bg-loss-50 hover:text-loss-700 @2xl:static"
                                :aria-label="`حذف ${item.product_name.trim() || 'السطر'}`"
                                @click="remove(index)"
                            >
                                <Icon name="trash" class="h-5 w-5" />
                            </button>

                            <p v-if="belowCost(item)" class="col-span-2 text-end text-xs leading-5 text-apricot-700 @2xl:col-span-5 @2xl:col-start-2 @2xl:text-start">
                                السعر أقل من التكلفة
                            </p>
                            <p v-else-if="autoNote(item)" class="col-span-2 text-end text-xs leading-5 text-aubergine-500 @2xl:col-span-5 @2xl:col-start-2 @2xl:text-start">
                                {{ autoNote(item) }}
                            </p>

                            <p v-if="rowErrors(index).length" class="field-error col-span-3 mt-0 @2xl:col-span-5 @2xl:col-start-2">
                                {{ rowErrors(index).join(' · ') }}
                            </p>
                        </div>

                        <button type="button" class="btn btn-secondary mt-4 w-full border-dashed @2xl:w-auto" @click="add()">
                            <Icon name="plus" class="h-4 w-4" />
                            إضافة منتج
                        </button>
                    </div>
                </section>

                <!-- طريقة الدفع -->
                <section class="card p-4 sm:px-6 sm:py-5">
                    <fieldset>
                        <legend class="label">طريقة الدفع</legend>
                        <div class="flex gap-2">
                            <button type="button" class="chip h-[42px] flex-1 justify-center sm:flex-none sm:px-6" :class="{ 'chip-on': !installment }" :aria-pressed="!installment" @click="choosePayment('cash')">نقدي</button>
                            <button type="button" class="chip h-[42px] flex-1 justify-center sm:flex-none sm:px-6" :class="{ 'chip-on': installment }" :aria-pressed="installment" @click="choosePayment('installment')">تقسيط</button>
                        </div>
                        <p v-if="form.errors.payment_type" class="field-error">{{ form.errors.payment_type }}</p>
                    </fieldset>

                    <div v-if="installment" class="mt-4 space-y-4">
                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                            <div>
                                <label for="down_payment" class="label">الدفعة الأولى $</label>
                                <input id="down_payment" v-model="form.down_payment" type="text" inputmode="decimal" dir="ltr" placeholder="0.00" :class="[field, 'text-center tabular-nums', form.errors.down_payment && 'input-error']" @input="form.clearErrors('down_payment')" />
                            </div>
                            <div>
                                <label for="installments_count" class="label">عدد الأقساط</label>
                                <input id="installments_count" v-model="form.installments_count" type="text" inputmode="numeric" dir="ltr" :maxlength="String(MAX_INSTALLMENTS).length" :class="[field, 'text-center tabular-nums', form.errors.installments_count && 'input-error']" @input="form.clearErrors('installments_count')" />
                            </div>
                            <div>
                                <label for="installment_frequency" class="label">الدورية</label>
                                <select id="installment_frequency" v-model="form.installment_frequency" :class="field" @change="chooseFrequency">
                                    <option v-for="(label, value) in FREQUENCIES" :key="value" :value="value">{{ label }}</option>
                                </select>
                            </div>
                            <div>
                                <label for="first_due_date" class="label">أول قسط</label>
                                <input id="first_due_date" v-model="form.first_due_date" type="date" :class="[field, form.errors.first_due_date && 'input-error']" @input="form.clearErrors('first_due_date')" />
                            </div>
                        </div>
                        <p v-for="name in ['down_payment', 'installments_count', 'installment_frequency', 'first_due_date'].filter((key) => form.errors[key])" :key="name" class="field-error mt-0">{{ form.errors[name] }}</p>

                        <div class="rounded-2xl bg-kils px-4 py-3 text-sm ring-1 ring-aubergine-100/70 ring-inset">
                            <div class="flex justify-between font-semibold">
                                <span>المبلغ المقسّط</span>
                                <span dir="ltr" class="tabular-nums">{{ moneyFromCents(Math.max(remaining, 0)) }}</span>
                            </div>
                            <ul v-if="preview.length" class="mt-2 max-h-48 space-y-1 overflow-y-auto text-aubergine-600">
                                <li v-for="row in preview" :key="row.sequence" class="flex justify-between">
                                    <span>قسط {{ row.sequence }} · <bdi dir="ltr">{{ slashDate(row.due_date) }}</bdi></span>
                                    <span dir="ltr" class="tabular-nums">{{ moneyFromCents(row.cents) }}</span>
                                </li>
                            </ul>
                            <p v-else class="hint">أدخل المنتجات وعدد الأقساط لعرض الجدول.</p>
                        </div>
                    </div>
                </section>

                <!-- الزبون والملاحظات -->
                <section class="card grid grid-cols-2 gap-x-3 gap-y-3 p-4 sm:gap-x-4 sm:px-6 sm:py-5">
                    <div>
                        <label for="customer_name" class="label">الزبون <span class="label-optional">(اختياري)</span></label>
                        <input
                            id="customer_name"
                            v-model="form.customer_name"
                            type="text"
                            maxlength="120"
                            autocomplete="off"
                            enterkeyhint="next"
                            :class="[field, form.errors.customer_name && 'input-error']"
                            @keydown.enter.exact.prevent="phoneInput?.focus()"
                        />
                        <p v-if="form.errors.customer_name" class="field-error">{{ form.errors.customer_name }}</p>
                    </div>
                    <div>
                        <label for="customer_phone" class="label">الهاتف <span class="label-optional">(اختياري)</span></label>
                        <input
                            id="customer_phone"
                            ref="phoneInput"
                            v-model="form.customer_phone"
                            type="tel"
                            maxlength="40"
                            autocomplete="off"
                            dir="ltr"
                            :class="[field, 'text-right', form.errors.customer_phone && 'input-error']"
                            @keydown.enter.exact.prevent="focusSave()"
                        />
                        <p v-if="form.errors.customer_phone" class="field-error">{{ form.errors.customer_phone }}</p>
                    </div>
                    <div v-if="notesOpen || form.errors.notes" class="col-span-2">
                        <label for="notes" class="label">ملاحظات <span class="label-optional">(اختياري)</span></label>
                        <textarea id="notes" v-model="form.notes" rows="2" maxlength="1000" :class="[field, form.errors.notes && 'input-error']"></textarea>
                        <p v-if="form.errors.notes" class="field-error">{{ form.errors.notes }}</p>
                    </div>
                    <button v-else type="button" class="card-link col-span-2 w-fit py-1" @click="openNotes">
                        <Icon name="plus" class="h-4 w-4" /> إضافة ملاحظة
                    </button>
                </section>
            </div>

            <!-- الملخص. الإجمالي وزر الحفظ هنا على الشاشات العريضة، وفي الشريط الثابت أسفل النموذج على غيرها -->
            <aside class="min-w-0">
                <!-- top-24: تحت الشريط العلوي الثابت (h-16) -->
                <div class="card space-y-4 p-4 sm:px-6 xl:sticky xl:top-24 xl:p-6">
                    <div class="space-y-3 text-sm">
                        <div class="flex items-center justify-between">
                            <span class="text-aubergine-500">المجموع</span>
                            <span class="font-semibold tabular-nums" dir="ltr">{{ moneyFromCents(subtotal) }}</span>
                        </div>
                        <div>
                            <div class="flex items-center justify-between gap-4">
                                <label for="discount" class="text-aubergine-500">الخصم</label>
                                <div class="relative w-32">
                                    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm text-aubergine-400">$</span>
                                    <input
                                        id="discount"
                                        v-model="form.discount"
                                        type="text"
                                        inputmode="decimal"
                                        dir="ltr"
                                        placeholder="0.00"
                                        :class="[field, 'py-2 ps-7 text-left tabular-nums', (discountTooBig || form.errors.discount) && 'input-error']"
                                        @focus="$event.target.select()"
                                        @input="form.clearErrors('discount')"
                                    />
                                </div>
                            </div>
                            <p v-if="discountTooBig" class="field-error">الخصم أكبر من مجموع الفاتورة.</p>
                            <p v-else-if="form.errors.discount" class="field-error">{{ form.errors.discount }}</p>
                        </div>
                    </div>

                    <div class="hidden space-y-4 xl:block">
                        <div class="rounded-2xl bg-linear-to-bl from-aubergine-700 to-aubergine-800 px-5 py-4 text-white shadow-[0_8px_20px_-8px_rgb(70_33_63/0.5)]">
                            <div class="text-sm text-aubergine-200">الإجمالي المطلوب من الزبون</div>
                            <div class="mt-1 text-3xl font-semibold tracking-tight" dir="ltr">{{ moneyFromCents(total) }}</div>
                        </div>
                        <button type="submit" class="btn btn-primary btn-lg w-full" :disabled="form.processing">
                            <Icon :name="saveIcon" class="h-5 w-5" />
                            {{ saveLabel }}
                        </button>
                    </div>

                    <dl class="space-y-2 rounded-2xl bg-kils px-4 py-3 text-sm ring-1 ring-aubergine-100/70 ring-inset">
                        <div class="flex items-center justify-between">
                            <dt class="text-aubergine-500">تكلفة البضاعة</dt>
                            <dd class="tabular-nums" dir="ltr">{{ moneyFromCents(totalCost) }}</dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-aubergine-500">ربح الفاتورة</dt>
                            <dd
                                class="font-semibold tabular-nums"
                                dir="ltr"
                                :class="profit < 0 ? 'text-loss-700' : profit > 0 ? 'text-kashani-700' : ''"
                            >
                                {{ moneyFromCents(profit) }}
                            </dd>
                        </div>
                    </dl>
                    <p v-if="isNew && !offline.online" class="hint text-center">تُرسل للنظام وحدها عند عودة الإنترنت</p>
                </div>
            </aside>
        </div>

        <!-- شريط الحفظ: يبقى ظاهراً فوق الشريط السفلي مهما طالت الفاتورة.
             خارج الشبكة حتى يلتصق على طول النموذج كله لا داخل صفه فقط -->
        <div class="save-bar sticky z-20 mt-4 flex items-center justify-between gap-3 rounded-2xl border border-aubergine-100 bg-white p-2.5 ps-4 shadow-raised sm:mt-6 xl:hidden">
            <div class="min-w-0">
                <div class="text-xs text-aubergine-500">الإجمالي</div>
                <output class="block w-fit text-xl leading-7 font-semibold text-aubergine-800 tabular-nums" dir="ltr">{{ moneyFromCents(total) }}</output>
            </div>
            <button type="submit" class="btn btn-primary btn-lg" :disabled="form.processing">
                <Icon :name="saveIcon" class="h-5 w-5" />
                {{ saveLabel }}
            </button>
        </div>

        <!-- النواقص بعد محاولة الحفظ: كل سطر ينقلك إلى حقله -->
        <div v-if="showMissing && missing.length" role="alert" class="alert alert-error fixed inset-x-4 top-20 z-40 mx-auto max-w-md shadow-raised">
            <Icon name="alert" />
            <div class="min-w-0 flex-1">
                <p class="font-semibold">لم تُحفظ الفاتورة، ينقصها:</p>
                <ul class="mt-1 max-h-40 overflow-y-auto">
                    <li v-for="entry in missing" :key="entry.key">
                        <button type="button" class="w-full py-0.5 text-start underline underline-offset-4" @click="goTo(entry.key)">{{ entry.text }}</button>
                    </li>
                </ul>
            </div>
            <button type="button" class="-m-1 rounded-lg p-1 hover:bg-loss-100" aria-label="إغلاق" @click="showMissing = false">
                <Icon name="x" class="h-4 w-4" />
            </button>
        </div>

        <datalist id="product-names">
            <option v-for="name in productNames" :key="name" :value="name"></option>
        </datalist>
    </form>
</template>
