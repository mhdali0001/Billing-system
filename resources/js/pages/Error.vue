<script setup>
// صفحات الأخطاء (403، 404، 429، 500، 503). تُعرض بدون القائمة الجانبية.
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';

const props = defineProps({ status: { type: Number, required: true } });

const messages = {
    403: { title: 'ليس لديك صلاحية', message: 'هذه الصفحة متاحة للمدير فقط، أو أنها لا تخص حسابك.' },
    404: { title: 'الصفحة غير موجودة', message: 'ربما تم حذف هذا السجل أو أن الرابط غير صحيح.' },
    419: { title: 'انتهت صلاحية الصفحة', message: 'مرّ وقت طويل على فتح الصفحة. ارجع وحدّثها ثم حاول مرة أخرى.' },
    429: { title: 'طلبات كثيرة', message: 'انتظر قليلاً ثم حاول مرة أخرى.' },
    500: { title: 'حدث خطأ غير متوقع', message: 'حاول مرة أخرى. إذا تكرر الخطأ تواصل مع المسؤول عن النظام.' },
    503: { title: 'النظام قيد الصيانة', message: 'سيعود النظام للعمل خلال وقت قصير.' },
};

const content = computed(() => messages[props.status] ?? messages[500]);
</script>

<template>
    <Head :title="String(status)" />

    <div class="flex min-h-screen flex-col">
        <main class="flex flex-1 flex-col items-center justify-center px-6 py-16 text-center">
            <img src="/brand/mark.svg" alt="" class="h-20 w-20" />
            <div class="mt-6 font-display text-6xl font-bold text-aubergine-700">{{ status }}</div>
            <h1 class="mt-3 text-2xl font-semibold">{{ content.title }}</h1>
            <p class="mt-2 max-w-md text-aubergine-500">{{ content.message }}</p>
            <!-- رابط عادي (تحميل كامل) لا Link: صفحة الخطأ قد تُعرض خارج جلسة Inertia -->
            <a href="/" class="btn btn-primary mt-8">العودة للرئيسية</a>
        </main>
        <div class="h-2 bg-apricot-400" aria-hidden="true"></div>
        <div class="pattern h-16" style="background-image: url('/brand/pattern.png'); background-size: 64px 64px" aria-hidden="true"></div>
    </div>
</template>
