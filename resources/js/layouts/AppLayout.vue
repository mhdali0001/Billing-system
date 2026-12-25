<script setup>
/**
 * التخطيط العام: قائمة جانبية ثابتة على الشاشات الكبيرة، ودرج منزلق على الجوال
 * مع شريط سفلي للوصول السريع إلى أهم الصفحات.
 * على الشاشات الكبيرة شريط علوي فيه القسم الحالي وتاريخ اليوم وقائمة الحساب.
 * تخطيط دائم (app.js) فلا يُعاد بناؤه عند التنقل بين الصفحات.
 */
import { computed, onBeforeUnmount, onMounted, ref, watch, watchEffect } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import Icon from '@/components/Icon.vue';
import OfflinePanel from '@/components/OfflinePanel.vue';
import { canInstall, install } from '@/lib/install';
import {
    disconnected,
    failedCount,
    forgetPagesOnLogout,
    invoicesCount,
    offline,
    pendingCount,
    setUser,
    startOffline,
} from '@/lib/offline';

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);

// ---------- الفواتير بدون إنترنت ----------

// المستخدم الحالي للطابور: لا يرسل إلا فواتيره (دخول جديد يعيد المحاولة فوراً)
watch(() => user.value?.id ?? null, (id) => setUser(id), { immediate: true });

// مؤشر في الشريط العلوي: لا إنترنت، فواتير بانتظار الإرسال، أو مرفوضة تحتاج تصحيحاً
const syncStatus = computed(() => {
    const pending = pendingCount.value;
    const failed = failedCount.value;
    if (!disconnected.value && !pending && !failed) return null;

    let text = '';
    let icon = 'upload';
    let tone = 'info';
    if (disconnected.value) {
        text = pending ? `بدون إنترنت · ${invoicesCount(pending)} بانتظار الإرسال` : 'بدون إنترنت';
        icon = 'offline';
        tone = 'warning';
    } else if (pending && offline.problem === 'login') {
        text = 'سجّل الدخول لإرسال الفواتير المحفوظة';
        icon = 'alert';
        tone = 'warning';
    } else if (offline.syncing) {
        text = 'جارٍ إرسال الفواتير المحفوظة…';
        icon = 'refresh';
    } else if (pending) {
        text = `${invoicesCount(pending)} بانتظار الإرسال`;
    }
    if (failed) {
        const rejected = `${invoicesCount(failed)} للتصحيح`;
        text = text ? `${text} · ${rejected}` : rejected;
        if (!disconnected.value) icon = 'alert';
        tone = 'error';
    }
    return { text, icon, tone, count: pending + failed, spin: icon === 'refresh' };
});

const chipTone = {
    info: 'border-aubergine-100 bg-white text-aubergine-700',
    warning: 'border-apricot-200 bg-apricot-50 text-apricot-800',
    error: 'border-loss-100 bg-loss-50 text-loss-700',
};

// الخروج: تُمسح نسخة الصفحة المحفوظة للعمل بدون إنترنت، أما الفواتير التي لم تصل فتبقى على الجهاز
async function logout() {
    const waiting = pendingCount.value + failedCount.value;
    if (
        waiting &&
        !window.confirm(
            `على هذا الجهاز فواتير محفوظة بدون إنترنت لم تصل للنظام بعد (${waiting}).\nتبقى محفوظة هنا وتُرسل عندما تدخل مرة أخرى من هذا الجهاز.\n\nهل تريد الخروج؟`,
        )
    ) {
        return;
    }
    await forgetPagesOnLogout(user.value?.id);
    router.post(route('logout'));
}

// روابط القائمة مجمّعة في أقسام (title: null = بلا عنوان)
const groups = computed(() =>
    user.value?.is_admin
        ? [
              {
                  title: null,
                  items: [
                      { label: 'لوحة التحكم', short: 'الرئيسية', route: 'dashboard', icon: 'dashboard', patterns: ['dashboard'] },
                      { label: 'التقارير', route: 'reports', icon: 'chart', patterns: ['reports'] },
                  ],
              },
              {
                  title: 'المبيعات',
                  items: [
                      { label: 'الفواتير', route: 'invoices.index', icon: 'invoice', patterns: ['invoices.*'] },
                      { label: 'الأقساط', route: 'installments.index', icon: 'calendar', patterns: ['installments.*'] },
                      { label: 'تحقق من فاتورة', route: 'invoices.verify', icon: 'eye', patterns: ['invoices.verify'] },
                      { label: 'المنتجات', route: 'products.index', icon: 'tag', patterns: ['products.*'] },
                      { label: 'المحلات', route: 'shops.index', icon: 'shop', patterns: ['shops.*'] },
                  ],
              },
              {
                  title: 'المالية',
                  items: [
                      { label: 'المصاريف', route: 'expenses.index', icon: 'cash', patterns: ['expenses.*', 'expense-categories.*'] },
                      { label: 'سحوبات الرواتب', route: 'withdrawals.index', icon: 'withdraw', patterns: ['withdrawals.*'] },
                      { label: 'سحوبات المالك', route: 'owner-withdrawals.index', icon: 'cash', patterns: ['owner-withdrawals.*'] },
                      { label: 'الرواتب', route: 'salaries.index', icon: 'wallet', patterns: ['salaries.*'] },
                  ],
              },
              {
                  title: 'الإدارة',
                  items: [{ label: 'المستخدمون', route: 'users.index', icon: 'users', patterns: ['users.*'] }],
              },
          ]
        : [
              {
                  title: null,
                  items: [
                      { label: 'ملخصي', route: 'seller.summary', icon: 'chart', patterns: ['seller.summary'] },
                      { label: 'فواتيري', route: 'invoices.index', icon: 'invoice', patterns: ['invoices.*'] },
                      { label: 'الأقساط', route: 'installments.index', icon: 'calendar', patterns: ['installments.*'] },
                      { label: 'تحقق من فاتورة', route: 'invoices.verify', icon: 'eye', patterns: ['invoices.verify'] },
                      { label: 'مصاريفي', route: 'expenses.index', icon: 'cash', patterns: ['expenses.*'] },
                      { label: 'راتبي', route: 'salary.mine', icon: 'wallet', patterns: ['salary.*'] },
                  ],
              },
          ],
);

// page.url يجعل الحساب يُعاد بعد كل تنقل (Inertia يحدّث عنوان المتصفح قبل رسم الصفحة الجديدة)
const isActive = (patterns) => {
    void page.url;
    return patterns.some((pattern) => route().current(pattern));
};

// الشريط السفلي على الجوال: أهم صفحتين على كل جانب من زر «فاتورة»، والباقي في «المزيد» (الدرج)
const tabs = computed(() => {
    const items = groups.value.flatMap((group) => group.items);
    const names = [user.value?.is_admin ? 'dashboard' : 'seller.summary', 'invoices.index', 'expenses.index'];
    return names.map((name) => items.find((item) => item.route === name));
});

// صفحة «فاتورة جديدة» لها زرها في الوسط، فلا يُضاء معها تبويب الفواتير
const creating = computed(() => isActive(['invoices.create']));
const isTabActive = (tab) => !creating.value && isActive(tab.patterns);

// نموذج الفاتورة فيه شريط حفظ فوق الشريط السفلي مباشرة، فلا يبرز زر «فاتورة» فوقه
const onInvoiceForm = computed(() => ['invoices/Create', 'invoices/Edit'].includes(page.component));

// الصفحة الحالية ليست في الشريط (المحلات، التقارير، الحساب...) فهي ضمن «المزيد»
const inMore = computed(() => !creating.value && !tabs.value.some(isTabActive));

// القسم الحالي للشريط العلوي
const current = computed(() => {
    void page.url;
    for (const group of groups.value) {
        const item = group.items.find((entry) => isActive(entry.patterns));
        if (item) return { label: item.label, icon: item.icon, group: group.title };
    }
    if (route().current('account.*')) return { label: 'حسابي', icon: 'user', group: null };
    return null;
});

// أول حرف من الاسم، بدون «ال» التعريف إن تبعها حرفان على الأقل (العلي ← ع، لا ا)
const initial = computed(() => {
    const name = (user.value?.name ?? '').trim();
    const rest = name.startsWith('ال') ? name.slice(2) : null;
    const base = rest !== null && Array.from(rest).length >= 2 ? rest : name;
    return Array.from(base)[0] ?? '';
});

// تاريخ اليوم بأسماء الأشهر الشامية وأرقام لاتينية: الأربعاء، 23 كانون الأول 2026.
// المصدر تاريخ الخادم المشترك (Y-m-d)؛ بعض الصفحات (لوحة التحكم، ملخصي) لها خاصية today خاصة
// بأرقام اليوم تحجبه، فنحتفظ بآخر تاريخ نصّي وصلنا، وإلا فتاريخ الجهاز.
const serverToday = ref(null);
watch(
    () => page.props.today,
    (value) => {
        if (typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)) serverToday.value = value;
    },
    { immediate: true },
);
const todayLabel = computed(() => {
    const options = { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' };
    const date = serverToday.value ? new Date(`${serverToday.value}T12:00:00Z`) : new Date();
    if (serverToday.value) options.timeZone = 'UTC';
    try {
        return new Intl.DateTimeFormat('ar-SY-u-nu-latn', options).format(date);
    } catch {
        return serverToday.value ? serverToday.value.replaceAll('-', '/') : '';
    }
});

// الدرج على الجوال
const open = ref(false);
const media = window.matchMedia('(min-width: 1024px)');
const wide = ref(media.matches);

// قائمة الحساب في الشريط العلوي
const menuOpen = ref(false);
const menu = ref(null);

// رسائل النجاح والخطأ: تظهر من جديد مع كل زيارة تحمل رسالة، ويمكن إغلاقها.
// رسالة النجاح تختفي وحدها بعد ثوانٍ؛ رسالة الخطأ تبقى حتى تُغلق.
const success = ref(null);
const error = ref(null);
let successTimer = null;

const onMediaChange = (event) => {
    wide.value = event.matches;
    if (event.matches) open.value = false;
};
const onKeydown = (event) => {
    if (event.key === 'Escape') {
        open.value = false;
        menuOpen.value = false;
    }
};
const onDocumentClick = (event) => {
    if (menuOpen.value && menu.value && !menu.value.contains(event.target)) menuOpen.value = false;
};

onMounted(() => {
    media.addEventListener('change', onMediaChange);
    window.addEventListener('keydown', onKeydown);
    document.addEventListener('click', onDocumentClick);
    startOffline();
});
onBeforeUnmount(() => {
    media.removeEventListener('change', onMediaChange);
    window.removeEventListener('keydown', onKeydown);
    document.removeEventListener('click', onDocumentClick);
    document.body.classList.remove('overflow-hidden');
    clearTimeout(successTimer);
});

// قفل تمرير الصفحة خلف الدرج المفتوح على الجوال، أو خلف نافذة الفواتير المحفوظة
watchEffect(() => {
    document.body.classList.toggle('overflow-hidden', (open.value && !wide.value) || offline.panelOpen);
});

function openOfflinePanel() {
    open.value = false;
    menuOpen.value = false;
    offline.panelOpen = true;
}

// الدرج والقائمة والنافذة تُغلق بعد كل تنقل
watch(
    () => page.url,
    () => {
        open.value = false;
        menuOpen.value = false;
        offline.panelOpen = false;
    },
);

watch(
    () => page.props.flash,
    (flash) => {
        success.value = flash?.success ?? null;
        error.value = flash?.error ?? null;
        clearTimeout(successTimer);
        if (success.value) successTimer = setTimeout(() => (success.value = null), 7000);
    },
    { immediate: true },
);

// رسائل الإرسال في الخلفية (وصلت الفواتير المحفوظة، رُفضت فاتورة، صفحة تحتاج اتصالاً).
// immediate: رسالة وصلت وصفحة الطباعة مفتوحة (بلا هذا التخطيط) تظهر عند العودة. تُمسح بعد عرضها مرة واحدة.
watch(
    () => offline.notice,
    (notice) => {
        if (!notice) return;
        if (notice.success) {
            success.value = notice.success;
            clearTimeout(successTimer);
            successTimer = setTimeout(() => (success.value = null), 7000);
        }
        if (notice.error) error.value = notice.error;
        offline.notice = null;
    },
    { immediate: true },
);
</script>

<template>
    <a
        href="#content"
        class="no-print sr-only rounded-xl bg-apricot-400 px-4 py-2 text-sm font-semibold text-aubergine-900 focus:not-sr-only focus:fixed focus:start-4 focus:top-4 focus:z-[60] focus:px-4 focus:py-2 focus:shadow-lg"
    >
        تخطي إلى المحتوى
    </a>

    <!-- شريط علوي للجوال -->
    <header class="no-print sticky top-0 z-30 flex items-center justify-between bg-aubergine-700 px-4 py-3 shadow-[0_1px_0_rgb(255_255_255/0.06)] lg:hidden">
        <Link :href="route('home')" class="flex items-center gap-2.5">
            <img src="/brand/mark-light.svg" alt="" class="h-8 w-8" />
            <img src="/brand/wordmark-ar-light.png" alt="البيت الدمشقي" class="h-6 w-auto" />
        </Link>
        <div class="flex items-center gap-1">
            <button
                v-if="syncStatus"
                type="button"
                class="relative rounded-lg p-2 hover:bg-white/10"
                :class="syncStatus.tone === 'info' ? 'text-white' : 'text-apricot-300'"
                :aria-label="syncStatus.text"
                :title="syncStatus.text"
                @click="openOfflinePanel"
            >
                <Icon :name="syncStatus.icon" class="h-6 w-6" :class="{ 'animate-spin': syncStatus.spin }" />
                <span
                    v-if="syncStatus.count"
                    class="absolute -end-0.5 -top-0.5 flex h-4.5 min-w-4.5 items-center justify-center rounded-full px-1 text-[10px] font-bold tabular-nums"
                    :class="syncStatus.tone === 'error' ? 'bg-loss-600 text-white' : 'bg-apricot-400 text-aubergine-900'"
                >
                    {{ syncStatus.count }}
                </span>
            </button>
            <Link :href="route('invoices.create')" class="rounded-lg p-2 text-apricot-300 hover:bg-white/10" aria-label="فاتورة جديدة">
                <Icon name="plus" class="h-6 w-6" />
            </Link>
            <button
                type="button"
                class="rounded-lg p-2 text-white hover:bg-white/10"
                aria-label="فتح القائمة"
                aria-controls="sidebar"
                :aria-expanded="open ? 'true' : 'false'"
                @click="open = true"
            >
                <Icon name="menu" class="h-6 w-6" />
            </button>
        </div>
    </header>

    <Transition
        enter-active-class="transition-opacity duration-150"
        enter-from-class="opacity-0"
        leave-active-class="transition-opacity duration-150"
        leave-to-class="opacity-0"
    >
        <div v-if="open" class="no-print fixed inset-0 z-40 bg-aubergine-950/50 backdrop-blur-[2px] lg:hidden" @click="open = false"></div>
    </Transition>

    <!-- القائمة الجانبية: ثابتة على الشاشات الكبيرة، ودرج منزلق على الجوال -->
    <aside
        id="sidebar"
        aria-label="القائمة الجانبية"
        :inert="!open && !wide"
        :class="{ 'translate-x-0!': open }"
        class="no-print fixed inset-y-0 right-0 z-50 flex w-72 translate-x-full flex-col overflow-hidden bg-linear-to-b from-aubergine-700 to-aubergine-800 text-white shadow-2xl transition-transform duration-200 lg:translate-x-0 lg:shadow-none"
    >
        <div class="flex items-start justify-between px-6 pt-5 pb-4 tall:pt-6 tall:pb-5">
            <Link :href="route('home')" class="flex items-center gap-3">
                <img src="/brand/mark-light.svg" alt="" class="h-10 w-10 tall:h-12 tall:w-12" />
                <span class="flex flex-col gap-1.5">
                    <img src="/brand/wordmark-ar-light.png" alt="البيت الدمشقي" class="h-7 w-auto" />
                    <img src="/brand/wordmark-en-light.png" alt="" class="h-[7px] w-auto opacity-80" />
                </span>
            </Link>
            <button type="button" class="-me-2 rounded-lg p-2 text-aubergine-200 hover:bg-white/10 lg:hidden" aria-label="إغلاق القائمة" @click="open = false">
                <Icon name="x" class="h-5 w-5" />
            </button>
        </div>

        <div class="px-4">
            <Link :href="route('invoices.create')" class="btn btn-accent btn-lg w-full">
                <Icon name="plus" class="h-5 w-5" />
                فاتورة جديدة
            </Link>
        </div>

        <nav class="scrollbar-dark mt-2 min-h-0 flex-1 overflow-y-auto px-4 pb-3" aria-label="القائمة الرئيسية">
            <div v-for="(group, g) in groups" :key="g" :class="group.title ? '' : 'pt-3'">
                <div v-if="group.title" class="nav-section">{{ group.title }}</div>
                <div class="space-y-0.5">
                    <Link
                        v-for="item in group.items"
                        :key="item.route"
                        :href="route(item.route)"
                        class="nav-link"
                        :class="{ 'nav-link-active': isActive(item.patterns) }"
                        :aria-current="isActive(item.patterns) ? 'page' : undefined"
                    >
                        <Icon :name="item.icon" :class="isActive(item.patterns) ? 'h-5 w-5 text-apricot-300' : 'h-5 w-5 text-aubergine-300'" />
                        {{ item.label }}
                    </Link>
                </div>
            </div>
        </nav>

        <!-- الحساب داخل الدرج على الجوال فقط؛ على الشاشات الكبيرة في الشريط العلوي -->
        <div class="shrink-0 border-t border-white/10 px-4 py-3 lg:hidden">
            <div class="flex items-center gap-3 px-2">
                <div class="flex h-9 w-9 items-center justify-center rounded-full bg-white/10 text-sm font-semibold ring-1 ring-white/15" aria-hidden="true">
                    {{ initial }}
                </div>
                <div class="min-w-0 flex-1">
                    <div class="truncate text-sm font-semibold">{{ user?.name }}</div>
                    <div class="text-xs text-aubergine-200">{{ user?.role_label }}</div>
                </div>
            </div>
            <button v-if="canInstall" type="button" class="nav-link mt-3 w-full justify-center px-2 py-2 text-xs" @click="install">
                <Icon name="upload" class="h-4 w-4" /> تثبيت التطبيق على الجهاز
            </button>
            <div class="mt-3 grid grid-cols-2 gap-2">
                <Link :href="route('account.password')" class="nav-link justify-center px-2 py-2 text-xs">
                    <Icon name="key" class="h-4 w-4" /> كلمة المرور
                </Link>
                <button type="button" class="nav-link w-full justify-center px-2 py-2 text-xs" @click="logout">
                    <Icon name="logout" class="h-4 w-4" /> خروج
                </button>
            </div>
        </div>

        <!-- شريط النقش الدمشقي (يُخفى على الشاشات القصيرة لإفساح المجال للقائمة) -->
        <div class="hidden shrink-0 tall:block" aria-hidden="true">
            <div class="h-2 bg-apricot-400"></div>
            <div class="pattern h-14" style="background-image: url('/brand/pattern.png'); background-size: 56px 56px"></div>
        </div>
        <div class="h-1.5 shrink-0 bg-apricot-400 tall:hidden" aria-hidden="true"></div>
    </aside>

    <div class="lg:ps-72 print:ps-0">
        <!-- شريط علوي للشاشات الكبيرة -->
        <header class="no-print sticky top-0 z-20 hidden h-16 items-center border-b border-aubergine-100/80 bg-kils/85 backdrop-blur-md lg:flex">
            <div class="mx-auto flex w-full max-w-7xl items-center justify-between gap-6 px-10">
                <div class="flex min-w-0 items-center gap-2 text-sm">
                    <template v-if="current">
                        <span v-if="current.group" class="text-aubergine-400">{{ current.group }}</span>
                        <Icon v-if="current.group" name="chevron-left" class="h-3.5 w-3.5 text-aubergine-300" />
                        <span class="flex items-center gap-2 font-semibold text-aubergine-800">
                            <Icon :name="current.icon" class="h-4.5 w-4.5 text-aubergine-400" />
                            {{ current.label }}
                        </span>
                    </template>
                </div>

                <div class="flex items-center gap-3">
                    <button
                        v-if="syncStatus"
                        type="button"
                        class="flex items-center gap-2 rounded-full border px-3.5 py-1.5 text-xs font-medium shadow-control transition-colors hover:brightness-95"
                        :class="chipTone[syncStatus.tone]"
                        @click="openOfflinePanel"
                    >
                        <Icon :name="syncStatus.icon" class="h-4 w-4" :class="{ 'animate-spin': syncStatus.spin }" />
                        {{ syncStatus.text }}
                    </button>
                    <div class="flex items-center gap-2 rounded-full border border-aubergine-100 bg-white px-3.5 py-1.5 text-xs text-aubergine-600 shadow-control">
                        <Icon name="calendar" class="h-4 w-4 text-aubergine-400" />
                        {{ todayLabel }}
                    </div>

                    <div ref="menu" class="relative">
                        <button
                            type="button"
                            class="flex items-center gap-2.5 rounded-full py-1 ps-1 pe-2.5 transition-colors hover:bg-white hover:shadow-control"
                            :class="{ 'bg-white shadow-control': menuOpen }"
                            aria-haspopup="menu"
                            :aria-expanded="menuOpen ? 'true' : 'false'"
                            aria-controls="account-menu"
                            @click="menuOpen = !menuOpen"
                        >
                            <span class="flex h-9 w-9 items-center justify-center rounded-full bg-aubergine-700 text-sm font-semibold text-white" aria-hidden="true">
                                {{ initial }}
                            </span>
                            <span class="text-start leading-tight">
                                <span class="block text-sm font-semibold text-aubergine-800">{{ user?.name }}</span>
                                <span class="block text-xs text-aubergine-500">{{ user?.role_label }}</span>
                            </span>
                            <Icon name="chevron-down" class="h-4 w-4 text-aubergine-400 transition-transform" :class="{ 'rotate-180': menuOpen }" />
                        </button>

                        <div
                            v-if="menuOpen"
                            id="account-menu"
                            role="menu"
                            class="absolute end-0 top-full z-30 mt-2 w-60 origin-top-left animate-pop-in overflow-hidden rounded-2xl border border-aubergine-100 bg-white p-1.5 shadow-raised"
                        >
                            <div class="px-3 pt-2 pb-3">
                                <div class="truncate text-sm font-semibold text-aubergine-800">{{ user?.name }}</div>
                                <div class="text-xs text-aubergine-500" dir="ltr" style="text-align: right">@{{ user?.username }}</div>
                            </div>
                            <div class="border-t border-aubergine-100 pt-1.5">
                                <Link
                                    :href="route('account.password')"
                                    role="menuitem"
                                    class="flex items-center gap-2.5 rounded-xl px-3 py-2 text-sm text-aubergine-700 hover:bg-aubergine-50"
                                >
                                    <Icon name="key" class="h-4 w-4 text-aubergine-400" /> تغيير كلمة المرور
                                </Link>
                                <button
                                    v-if="canInstall"
                                    type="button"
                                    role="menuitem"
                                    class="flex w-full items-center gap-2.5 rounded-xl px-3 py-2 text-sm text-aubergine-700 hover:bg-aubergine-50"
                                    @click="install"
                                >
                                    <Icon name="upload" class="h-4 w-4 text-aubergine-400" /> تثبيت التطبيق
                                </button>
                                <button
                                    type="button"
                                    role="menuitem"
                                    class="flex w-full items-center gap-2.5 rounded-xl px-3 py-2 text-sm text-loss-700 hover:bg-loss-50"
                                    @click="logout"
                                >
                                    <Icon name="logout" class="h-4 w-4" /> تسجيل الخروج
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <main id="content" tabindex="-1" class="mx-auto max-w-7xl px-4 pt-6 pb-bottom-nav focus:outline-none sm:px-6 lg:px-10 lg:pt-8 lg:pb-12 print:pb-0">
            <Transition
                enter-active-class="transition duration-200"
                enter-from-class="opacity-0 -translate-y-1"
                leave-active-class="transition duration-150"
                leave-to-class="opacity-0"
            >
                <div v-if="success" role="status" class="alert alert-success no-print mb-6 shadow-card">
                    <Icon name="check" />
                    <div class="flex-1 font-medium">{{ success }}</div>
                    <button type="button" class="-m-1 rounded-lg p-1 text-kashani-600 hover:bg-kashani-100 hover:text-kashani-800" aria-label="إغلاق" @click="success = null">
                        <Icon name="x" class="h-4 w-4" />
                    </button>
                </div>
            </Transition>
            <div v-if="error" role="alert" class="alert alert-error no-print mb-6 shadow-card">
                <Icon name="alert" />
                <div class="flex-1 font-medium">{{ error }}</div>
                <button type="button" class="-m-1 rounded-lg p-1 hover:bg-loss-100" aria-label="إغلاق" @click="error = null">
                    <Icon name="x" class="h-4 w-4" />
                </button>
            </div>

            <!-- حركة دخول خفيفة عند الانتقال لصفحة أخرى (لا عند تغيير الفلاتر في الصفحة نفسها) -->
            <div :key="page.component" class="animate-page-in">
                <slot />
            </div>
        </main>
    </div>

    <!-- شريط سفلي للجوال: وصول سريع إلى أهم الصفحات -->
    <nav class="bottom-nav no-print lg:hidden" aria-label="القائمة السريعة">
        <div class="mx-auto grid h-16 max-w-md grid-cols-5">
            <template v-for="(tab, index) in tabs" :key="tab.route">
                <Link
                    v-if="index === 2"
                    :href="route('invoices.create')"
                    class="bottom-tab"
                    :class="{ 'bottom-tab-active': creating }"
                    :aria-current="creating ? 'page' : undefined"
                    aria-label="فاتورة جديدة"
                >
                    <span class="bottom-tab-create" :class="{ 'bottom-tab-create-flat': onInvoiceForm }">
                        <Icon name="plus" :class="onInvoiceForm ? 'h-5 w-5' : 'h-7 w-7'" />
                    </span>
                    فاتورة
                </Link>
                <Link
                    :href="route(tab.route)"
                    class="bottom-tab"
                    :class="{ 'bottom-tab-active': isTabActive(tab) }"
                    :aria-current="isTabActive(tab) ? 'page' : undefined"
                >
                    <Icon :name="tab.icon" class="h-6 w-6" />
                    {{ tab.short ?? tab.label }}
                </Link>
            </template>
            <button
                type="button"
                class="bottom-tab"
                :class="{ 'bottom-tab-active': inMore }"
                aria-controls="sidebar"
                :aria-expanded="open ? 'true' : 'false'"
                @click="open = true"
            >
                <Icon name="menu" class="h-6 w-6" />
                المزيد
            </button>
        </div>
    </nav>

    <OfflinePanel v-if="offline.panelOpen" @close="offline.panelOpen = false" />
</template>
