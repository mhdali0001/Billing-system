<script setup>
/**
 * رسم أعمدة لسلسلة واحدة (المبيعات). أعمدة لا يتجاوز عرضها 24px، رأس مدوّر 4px وقاعدة مستقيمة،
 * فراغ 2px بين الأعمدة، خطوط شبكة رفيعة، وتلميح عند المرور أو التركيز بلوحة المفاتيح.
 * الزمن يسير من اليمين إلى اليسار مع اتجاه القراءة العربية.
 * التلميح يظهر بجانب العمود (لا فوقه) حتى لا يغطيه، ونصوصه تُدرج كنص لا كـ HTML.
 */
import { computed, ref } from 'vue';
import { money } from '@/lib/format';

const props = defineProps({
    // [{ key, label, sales, profit }]
    points: { type: Array, required: true },
    unit: { type: String, default: 'day' },
    heightClass: { type: String, default: 'h-60' },
});

const TIP_WIDTH = 160; // يطابق w-40
const GAP = 8;

// محور Y: خطوة "مستديرة" (1، 2، 2.5، 5 × 10ⁿ) بحيث لا تزيد الفواصل عن 5، وأعلى المحور أقرب ما يمكن لأكبر قيمة
const axis = computed(() => {
    const max = Math.max(...props.points.map((point) => Number(point.sales) || 0), 1);
    const rawStep = max / 5;
    const magnitude = 10 ** Math.floor(Math.log10(rawStep));
    let step = 10 * magnitude;
    for (const m of [1, 2, 2.5, 5, 10]) {
        if (m * magnitude >= rawStep) {
            step = m * magnitude;
            break;
        }
    }
    step = Math.max(step, 1);
    const intervals = Math.max(1, Math.ceil(Number((max / step).toFixed(6))));
    const top = step * intervals;

    const label = (value) => {
        if (top >= 10000) {
            const thousands = (value / 1000).toLocaleString('en-US', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
            return `$${thousands.replace(/\.?0+$/, '')}K`;
        }
        return `$${Math.round(value).toLocaleString('en-US')}`;
    };

    const ticks = Array.from({ length: intervals + 1 }, (_, i) => ({
        i,
        bottom: `${(i / intervals) * 100}%`,
        label: label(i * step),
    }));

    return { top, intervals, ticks };
});

const bars = computed(() =>
    props.points.map((point) => {
        const sales = Number(point.sales) || 0;
        const height = sales > 0 ? Math.max(1, (sales / axis.value.top) * 100) : 0;
        return {
            ...point,
            height: `${height}%`,
            salesText: money(point.sales),
            profitText: money(point.profit),
        };
    }),
);

// محور X: تسمية كل n عمود؛ على الشاشات الضيقة نصف هذا العدد حتى لا تتداخل التسميات
const labelEvery = computed(() => Math.max(1, Math.ceil(props.points.length / 8)));

const plot = ref(null);
const tip = ref(null);

function show(event, bar) {
    const plotRect = plot.value.getBoundingClientRect();
    const barRect = event.currentTarget.getBoundingClientRect();
    const barLeft = barRect.left - plotRect.left;
    const barRight = barRect.right - plotRect.left;

    let x = barLeft - GAP - TIP_WIDTH;
    if (x < 0) {
        x = barRight + GAP;
    }

    tip.value = {
        label: bar.label,
        sales: bar.salesText,
        profit: bar.profitText,
        x: Math.max(0, Math.min(x, plotRect.width - TIP_WIDTH)),
    };
}

function hide() {
    tip.value = null;
}
</script>

<template>
    <div class="select-none">
        <div class="flex gap-2 sm:gap-3">
            <div class="relative w-11 shrink-0 text-[11px] text-aubergine-500 tabular-nums sm:w-12" :class="heightClass" aria-hidden="true">
                <span
                    v-for="tick in axis.ticks"
                    :key="tick.i"
                    class="absolute end-0 translate-y-1/2"
                    :style="{ bottom: tick.bottom }"
                    dir="ltr"
                    >{{ tick.label }}</span
                >
            </div>

            <div ref="plot" class="relative min-w-0 flex-1">
                <div class="pointer-events-none absolute inset-x-0 top-0" :class="heightClass" aria-hidden="true">
                    <div
                        v-for="tick in axis.ticks"
                        :key="tick.i"
                        class="absolute inset-x-0 border-t"
                        :class="tick.i === 0 ? 'border-aubergine-200' : 'border-aubergine-100'"
                        :style="{ bottom: tick.bottom }"
                    ></div>
                </div>

                <div class="relative flex items-end" :class="heightClass" role="list" :aria-label="`المبيعات ${unit === 'month' ? 'الشهرية' : 'اليومية'}`">
                    <button
                        v-for="bar in bars"
                        :key="bar.key"
                        type="button"
                        role="listitem"
                        class="group flex h-full min-w-0 flex-1 items-end justify-center px-px focus:outline-none"
                        :aria-label="`${bar.label}: المبيعات ${bar.salesText}، الربح ${bar.profitText}`"
                        @mouseenter="show($event, bar)"
                        @mouseleave="hide"
                        @focus="show($event, bar)"
                        @blur="hide"
                    >
                        <span
                            class="block w-full max-w-6 rounded-t bg-chart transition-colors group-hover:bg-chart-hover group-focus-visible:bg-chart-hover group-focus-visible:ring-2 group-focus-visible:ring-apricot-400"
                            :style="{ height: bar.height }"
                        ></span>
                    </button>
                </div>

                <div class="mt-2 flex text-[11px] text-aubergine-500 tabular-nums" aria-hidden="true">
                    <div v-for="(bar, i) in bars" :key="bar.key" class="min-w-0 flex-1 overflow-visible text-center whitespace-nowrap">
                        <template v-if="i % (labelEvery * 2) === 0">{{ bar.label }}</template>
                        <span v-else-if="i % labelEvery === 0" class="hidden sm:inline">{{ bar.label }}</span>
                    </div>
                </div>

                <Transition
                    enter-active-class="transition-opacity duration-100"
                    enter-from-class="opacity-0"
                    leave-active-class="transition-opacity duration-100"
                    leave-to-class="opacity-0"
                >
                    <div
                        v-if="tip"
                        class="pointer-events-none absolute top-0 z-10 w-40 rounded-xl bg-aubergine-900 px-3 py-2 text-xs text-white shadow-lg"
                        :style="{ left: `${tip.x}px` }"
                    >
                        <div class="mb-1 text-aubergine-200" dir="ltr">{{ tip.label }}</div>
                        <div class="flex items-center justify-between gap-3">
                            <span class="flex items-center gap-1.5 text-aubergine-200"
                                ><span class="inline-block h-0.5 w-3 rounded bg-chart-hover"></span>المبيعات</span
                            >
                            <span class="text-sm font-semibold" dir="ltr">{{ tip.sales }}</span>
                        </div>
                        <div class="mt-0.5 flex items-center justify-between gap-3">
                            <span class="text-aubergine-200">الربح</span>
                            <span class="font-semibold" dir="ltr">{{ tip.profit }}</span>
                        </div>
                    </div>
                </Transition>
            </div>
        </div>
    </div>
</template>
