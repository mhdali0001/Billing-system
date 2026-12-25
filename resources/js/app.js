// خطوط الهوية (مستضافة محلياً، تعمل بدون إنترنت)
import '@fontsource/ibm-plex-sans-arabic/400.css';
import '@fontsource/ibm-plex-sans-arabic/500.css';
import '@fontsource/ibm-plex-sans-arabic/600.css';
import '@fontsource/ibm-plex-sans-arabic/700.css';
import '@fontsource/reem-kufi/500.css';
import '@fontsource/reem-kufi/600.css';
import '@fontsource/reem-kufi/700.css';

import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { ZiggyVue } from 'ziggy-js';
import AppLayout from './layouts/AppLayout.vue';
import { installNavigationFallback, registerServiceWorker } from './lib/offline';

// صفحات بلا القائمة الجانبية: الدخول، نسخة الطباعة، وصفحات الأخطاء
const STANDALONE = ['auth/Login', 'invoices/Print', 'Error'];

const pages = import.meta.glob('./pages/**/*.vue');

createInertiaApp({
    title: (title, page) => {
        const app = page?.props?.appName ?? 'البيت الدمشقي';
        return title ? `${title} — ${app}` : app;
    },
    // كل صفحة في ملف مستقل يُحمَّل عند الحاجة (خطأ في صفحة لا يعطّل بقية الصفحات)
    resolve: async (name) => {
        const loader = pages[`./pages/${name}.vue`];
        if (!loader) {
            throw new Error(`صفحة غير موجودة: ${name}`);
        }
        const page = await loader();
        // تخطيط دائم: القائمة الجانبية لا يُعاد بناؤها عند التنقل بين الصفحات
        if (page.default.layout === undefined && !STANDALONE.includes(name)) {
            page.default.layout = AppLayout;
        }
        return page;
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .mount(el);

        // الفواتير بدون إنترنت (lib/offline.js)
        installNavigationFallback();
        registerServiceWorker(props.initialPage.version);
        if (props.initialPage.props.auth?.user) {
            // صفحتا الفاتورة الجديدة والطباعة تُحمَّلان مسبقاً حتى تفتحا إذا انقطع الإنترنت لاحقاً
            setTimeout(() => {
                pages['./pages/invoices/Create.vue']?.().catch(() => {});
                pages['./pages/invoices/Print.vue']?.().catch(() => {});
            }, 1500);
        }
    },
    progress: {
        color: '#F2A65A',
        delay: 200,
    },
});
