<script setup>
/**
 * «من المبيعات إلى الربح»: تدرّج من المبيعات إلى المتبقي، وكل خصم يظهر كشريط
 * يكمل من حيث انتهى ما بقي بعده. summary: ناتج FinanceReport::summary().
 */
import { computed } from 'vue';
import { cents } from '@/lib/format';
import Icon from './Icon.vue';
import Money from './Money.vue';

const props = defineProps({
    summary: { type: Object, required: true },
    // صفحة محل واحد: تفصل مصاريفه المباشرة عن حصته من العامة
    shop: { type: Boolean, default: false },
});

const rows = computed(() => {
    const s = props.summary;
    const sales = cents(s.sales);
    const clamp = (value) => (sales > 0 ? Math.max(0, Math.min(100, (value / sales) * 100)) : 0);
    let running = 0;
    const total = (label, value) => {
        running = cents(value);
        return { label, value, total: true, start: 0, width: clamp(running) };
    };
    const minus = (label, value) => {
        const amount = cents(value);
        running -= amount;
        return { label, value: -amount / 100, total: false, start: clamp(running), width: clamp(running + amount) - clamp(running) };
    };

    return [
        total('المبيعات', s.sales),
        minus('تكلفة البضاعة', s.cost),
        total('الربح الإجمالي', s.gross_profit),
        minus('عمولات البائعين', s.commissions),
        minus(props.shop ? 'حصته من رواتب البائعين' : 'رواتب البائعين', s.salaries),
        ...(props.shop
            ? [minus('مصاريف المحل', s.direct_expenses), minus('حصته من المصاريف العامة', s.general_expenses)]
            : [minus('المصاريف', s.expenses)]),
        total('صافي الربح', s.net_profit),
        // المالك لا يسحب من محل معيّن، فصفحة المحل تنتهي عند صافي الربح
        ...(props.shop ? [] : [minus('سحوبات المالك', s.withdrawals), total('المتبقي بعد السحوبات', s.balance)]),
    ];
});
</script>

<template>
    <section class="card">
        <div class="card-header">
            <h2 class="card-title"><Icon name="percent" /> من المبيعات إلى الربح</h2>
        </div>
        <dl class="card-body space-y-3.5">
            <div v-for="row in rows" :key="row.label" :class="row.total ? 'font-semibold text-aubergine-800' : 'text-aubergine-600'">
                <div class="flex items-center justify-between gap-3 text-sm">
                    <dt>{{ row.label }}</dt>
                    <dd class="tabular-nums"><Money :value="row.value" :class="{ 'text-loss-700': row.total && Number(row.value) < 0 }" /></dd>
                </div>
                <div class="relative mt-1.5 h-1.5 rounded-full bg-aubergine-50" aria-hidden="true">
                    <div
                        class="absolute inset-y-0 rounded-full transition-all duration-500"
                        :class="row.total ? 'bg-chart' : 'bg-apricot-400'"
                        :style="{ insetInlineStart: `${row.start}%`, width: `${row.width}%` }"
                    ></div>
                </div>
            </div>
        </dl>
    </section>
</template>
