/**
 * عامل الخدمة: يجعل صفحة الفاتورة الجديدة تفتح بدون إنترنت، حتى بعد إعادة تحميل الصفحة أو فتح المتصفح من جديد.
 * يُسجَّل من resources/js/lib/offline.js (نسخة الإنتاج فقط، ويحتاج HTTPS أو localhost).
 *
 * - ملفات التطبيق (/build/assets، مختومة بأرقام إصدار) والشعار: تُحفظ عند التثبيت وتُقرأ من الذاكرة أولاً.
 * - صفحات التطبيق: من الشبكة دائماً. آخر نسخة من /invoices/create تُحفظ، وتُعرض إن لم يتوفر اتصال
 *   (وكذلك لـ /). غيرها بدون اتصال تعرض /offline.html.
 * - طلبات Inertia وحفظ الفواتير ومزامنتها (POST) لا تمر من هنا أبداً: تذهب للشبكة كما هي.
 *
 * ?v= رقم إصدار البناء (Inertia version): يتغير مع كل npm run build فيُثبَّت عامل جديد ويحذف ملفات الإصدار القديم.
 */
const VERSION = new URL(self.location.href).searchParams.get('v') || 'dev';
const ASSETS = `damas-assets-${VERSION}`;
const PAGES = 'damas-pages'; // يمسحه التطبيق عند الخروج (فيه اسم المستخدم ومحلاته)
const CREATE_PAGE = '/invoices/create';

const STATIC = [
    '/offline.html',
    '/favicon.svg',
    '/manifest.webmanifest',
    '/icons/icon-192.png',
    '/icons/icon-512.png',
    '/brand/mark.svg',
    '/brand/mark-light.svg',
    '/brand/pattern.png',
    '/brand/wordmark-ar-dark.png',
    '/brand/wordmark-ar-light.png',
    '/brand/wordmark-en-dark.png',
    '/brand/wordmark-en-light.png',
];

// كل ملفات البناء، عدا نسخ الخطوط القديمة (woff؛ woff2 يكفي) وحروف لا تستعملها الواجهة
const wanted = (file) => !/\.woff$/.test(file) && !/(cyrillic|vietnamese)/.test(file);

self.addEventListener('install', (event) => {
    event.waitUntil(
        (async () => {
            const cache = await caches.open(ASSETS);
            await cache.addAll(STATIC);
            try {
                const manifest = await (await fetch('/build/manifest.json', { cache: 'no-store' })).json();
                const files = new Set();
                for (const chunk of Object.values(manifest)) {
                    for (const file of [chunk.file, ...(chunk.css ?? []), ...(chunk.assets ?? [])]) {
                        if (file && wanted(file)) files.add(`/build/${file}`);
                    }
                }
                await cache.addAll([...files]);
            } catch {
                // تُحفظ الملفات أثناء الاستخدام بدلاً من ذلك
            }
            await self.skipWaiting();
        })(),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        (async () => {
            const keys = await caches.keys();
            const old = keys.filter((key) => key.startsWith('damas-assets-') && key !== ASSETS);
            await Promise.all(old.map((key) => caches.delete(key)));
            // الصفحة المحفوظة تشير لملفات الإصدار القديم المحذوفة: نحدّثها الآن (الاتصال متاح، فالعامل نُزّل للتو)
            if (old.length) await refreshCreatePage();
            await self.clients.claim();
        })(),
    );
});

async function refreshCreatePage() {
    const cache = await caches.open(PAGES);
    if (!(await cache.match(CREATE_PAGE))) return;
    try {
        const response = await fetch(CREATE_PAGE, { credentials: 'same-origin', cache: 'no-store' });
        if (cacheable(response)) await cache.put(CREATE_PAGE, response);
        else await cache.delete(CREATE_PAGE);
    } catch {
        await cache.delete(CREATE_PAGE);
    }
}

// صفحة التطبيق نفسها، لا تحويل لصفحة الدخول ولا صفحة خطأ
const cacheable = (response) =>
    response.ok && response.type === 'basic' && !response.redirected && (response.headers.get('content-type') || '').includes('text/html');

self.addEventListener('fetch', (event) => {
    const { request } = event;
    if (request.method !== 'GET') return;

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;

    if (request.mode === 'navigate') {
        event.respondWith(navigate(request, url));
        return;
    }

    if (url.pathname.startsWith('/build/assets/') || STATIC.includes(url.pathname)) {
        event.respondWith(cacheFirst(request));
    }
});

async function cacheFirst(request) {
    const cache = await caches.open(ASSETS);
    const hit = await cache.match(request);
    if (hit) return hit;
    const response = await fetch(request);
    if (response.ok && response.type === 'basic') await cache.put(request, response.clone());
    return response;
}

async function navigate(request, url) {
    const path = url.pathname.replace(/\/+$/, '') || '/';

    try {
        const response = await fetch(request);
        if (path === CREATE_PAGE && cacheable(response)) {
            const cache = await caches.open(PAGES);
            await cache.put(CREATE_PAGE, response.clone());
        }
        return response;
    } catch {
        if (path === CREATE_PAGE || path === '/') {
            const page = await caches.match(CREATE_PAGE, { cacheName: PAGES });
            if (page) return page;
        }
        return (await caches.match('/offline.html', { cacheName: ASSETS })) || Response.error();
    }
}
