<script setup>
// التنقل بين الصفحات لنتيجة paginate() من Laravel
import { Link } from '@inertiajs/vue3';
import { number } from '@/lib/format';
import Icon from './Icon.vue';

defineProps({ paginator: { type: Object, required: true } });
</script>

<template>
    <nav
        v-if="paginator.last_page > 1"
        class="flex flex-wrap items-center justify-between gap-3 border-t border-aubergine-100/70 px-5 py-3 text-sm sm:px-6"
        aria-label="التنقل بين الصفحات"
    >
        <div class="text-aubergine-500">
            صفحة <span class="font-semibold text-aubergine-800 tabular-nums">{{ paginator.current_page }}</span> من
            <span class="tabular-nums">{{ paginator.last_page }}</span>
            <span class="text-aubergine-400">· {{ number(paginator.total) }} سجل</span>
        </div>
        <div class="flex gap-2">
            <Link v-if="paginator.prev_page_url" :href="paginator.prev_page_url" class="btn btn-secondary btn-sm" rel="prev" preserve-scroll>
                <Icon name="chevron-right" class="h-3.5 w-3.5" /> السابق
            </Link>
            <span v-else class="btn btn-secondary btn-sm pointer-events-none opacity-50"><Icon name="chevron-right" class="h-3.5 w-3.5" /> السابق</span>
            <Link v-if="paginator.next_page_url" :href="paginator.next_page_url" class="btn btn-secondary btn-sm" rel="next" preserve-scroll>
                التالي <Icon name="chevron-left" class="h-3.5 w-3.5" />
            </Link>
            <span v-else class="btn btn-secondary btn-sm pointer-events-none opacity-50">التالي <Icon name="chevron-left" class="h-3.5 w-3.5" /></span>
        </div>
    </nav>
</template>
