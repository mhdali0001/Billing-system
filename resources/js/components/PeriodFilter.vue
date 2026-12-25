<script setup>
/**
 * شريط الفلترة: صف واحد فوق المحتوى، الفترة أولاً.
 *
 * الاستعمال:
 *   <PeriodFilter :range="range" :filters="filters" :shops="shops" v-slot="{ filters: f, submit }">
 *       <div><label for="status" class="label text-xs">الحالة</label>
 *            <select id="status" v-model="f.status" class="input w-32 py-2" @change="submit">…</select></div>
 *   </PeriodFilter>
 *
 * - range: ناتج DateRange::toArray() من الخادم.
 * - filters: قيم الفلاتر الإضافية الحالية (shop_id، q، status…) كنصوص؛ الفارغ لا يُرسل.
 * - shops: إن مُرِّر يظهر حقل المحل (مربوط بـ filters.shop_id).
 * عناصر الـ slot تكون أبناء مباشرين للنموذج (div لكل حقل) حتى تأخذ نصف السطر على الجوال.
 */
import { reactive, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import Icon from './Icon.vue';

const props = defineProps({
    range: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    shops: { type: Array, default: null },
    allShopsLabel: { type: String, default: 'كل المحلات' },
});

const page = usePage();

// على الجوال تُطوى الحقول خلف زر حتى لا تأخذ نصف الشاشة
const open = ref(false);

const state = reactive({
    period: props.range.period,
    from: props.range.from,
    to: props.range.to,
    ...(props.shops ? { shop_id: '' } : {}),
    ...props.filters,
});

function submit() {
    const params = {};
    for (const [key, value] of Object.entries(state)) {
        if (value === '' || value === null || value === undefined) continue;
        if ((key === 'from' || key === 'to') && state.period !== 'custom') continue;
        params[key] = value;
    }
    router.get(window.location.pathname, params, { preserveState: true, preserveScroll: true, replace: true });
}

function onPeriodChange() {
    if (state.period !== 'custom') submit();
}
</script>

<template>
    <form
        class="card no-print mb-6 flex flex-wrap items-end gap-3 p-3 sm:p-4 max-sm:[&_.input]:w-full max-sm:[&>div]:min-w-[calc(50%-0.375rem)] max-sm:[&>div]:flex-1"
        :class="{ 'max-sm:[&>:not(.filter-toggle)]:hidden': !open }"
        @submit.prevent="submit"
    >
        <button type="button" class="filter-toggle flex w-full items-center gap-2 text-sm font-semibold text-aubergine-800 sm:hidden" :aria-expanded="open ? 'true' : 'false'" @click="open = !open">
            <Icon name="filter" class="h-4 w-4 text-aubergine-500" /> الفلاتر
            <span class="ms-auto text-xs font-normal text-aubergine-500">{{ range.label }}</span>
            <Icon name="chevron-down" class="h-4 w-4 text-aubergine-400 transition-transform" :class="{ 'rotate-180': open }" />
        </button>

        <div>
            <label for="period" class="label text-xs">الفترة</label>
            <select id="period" v-model="state.period" class="input w-40 py-2" @change="onPeriodChange">
                <option v-for="(label, key) in page.props.periods" :key="key" :value="key">{{ label }}</option>
            </select>
        </div>

        <div v-if="state.period === 'custom'" class="flex flex-wrap items-end gap-3 max-sm:basis-full!">
            <div class="max-sm:flex-1">
                <label for="from" class="label text-xs">من</label>
                <input id="from" v-model="state.from" type="date" class="input py-2" />
            </div>
            <div class="max-sm:flex-1">
                <label for="to" class="label text-xs">إلى</label>
                <input id="to" v-model="state.to" type="date" class="input py-2" />
            </div>
        </div>

        <div v-if="shops">
            <label for="filter_shop_id" class="label text-xs">المحل</label>
            <select id="filter_shop_id" v-model="state.shop_id" class="input w-48 py-2" @change="submit">
                <option value="">{{ allShopsLabel }}</option>
                <option v-for="shop in shops" :key="shop.id" :value="String(shop.id)">
                    {{ shop.name }}{{ shop.is_active === false ? ' (معطّل)' : '' }}
                </option>
            </select>
        </div>

        <slot :filters="state" :submit="submit" />

        <button type="submit" class="btn btn-primary py-2 max-sm:min-w-[calc(50%-0.375rem)] max-sm:flex-1">
            <Icon name="filter" class="h-4 w-4" /> عرض
        </button>

        <p
            class="inline-flex items-center gap-1.5 self-center rounded-full bg-aubergine-50 px-3 py-1.5 text-xs text-aubergine-600 ring-1 ring-aubergine-100 ring-inset max-sm:hidden sm:ms-auto"
        >
            <Icon name="calendar" class="h-3.5 w-3.5 text-aubergine-400" />
            {{ range.label }}
        </p>
    </form>
</template>
