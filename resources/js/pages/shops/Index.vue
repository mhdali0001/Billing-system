<script setup>
import { Head, Link } from '@inertiajs/vue3';
import EmptyState from '@/components/EmptyState.vue';
import Icon from '@/components/Icon.vue';
import Money from '@/components/Money.vue';
import PageHeader from '@/components/PageHeader.vue';

defineProps({
    // [{ id, name, address, is_active, month_sales, month_profit, users: [{ id, name }] }]
    shops: { type: Array, required: true },
});
</script>

<template>
    <Head title="المحلات" />

    <PageHeader title="المحلات" subtitle="أرقام هذا الشهر لكل محل. افتح المحل لرؤية أرباحه ومصاريفه وسحوباته.">
        <Link :href="route('shops.create')" class="btn btn-primary"><Icon name="plus" class="h-4 w-4" /> محل جديد</Link>
    </PageHeader>

    <div v-if="shops.length === 0" class="card">
        <EmptyState title="لا توجد محلات بعد" icon="shop">
            أنشئ أول محل ثم اربط البائعين به.
            <div class="mt-4"><Link :href="route('shops.create')" class="btn btn-primary">إنشاء محل</Link></div>
        </EmptyState>
    </div>

    <div v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        <article
            v-for="shop in shops"
            :key="shop.id"
            class="card group flex flex-col transition-shadow hover:shadow-raised"
            :class="{ 'opacity-70': !shop.is_active }"
        >
            <div class="flex items-start justify-between gap-3 p-5 pb-0">
                <div class="flex min-w-0 items-center gap-3">
                    <span class="icon-chip h-11 w-11" :class="shop.is_active ? 'icon-chip-solid' : ''" aria-hidden="true"><Icon name="shop" /></span>
                    <div class="min-w-0">
                        <h2 class="truncate text-lg font-semibold">
                            <Link :href="route('shops.show', shop.id)" class="hover:text-aubergine-600">{{ shop.name }}</Link>
                        </h2>
                        <p v-if="shop.address" class="mt-0.5 flex items-center gap-1 truncate text-sm text-aubergine-500">
                            <Icon name="map" class="h-3.5 w-3.5" /> {{ shop.address }}
                        </p>
                    </div>
                </div>
                <span v-if="shop.is_active" class="badge badge-green"><span class="badge-dot" aria-hidden="true"></span> فعّال</span>
                <span v-else class="badge badge-gray"><span class="badge-dot" aria-hidden="true"></span> معطّل</span>
            </div>

            <dl class="mx-5 mt-5 grid grid-cols-2 rounded-xl bg-kils py-3 text-sm ring-1 ring-aubergine-100/70 ring-inset">
                <div class="px-4">
                    <dt class="text-xs text-aubergine-500">مبيعات الشهر</dt>
                    <dd class="mt-1 text-base font-semibold text-aubergine-800"><Money :value="shop.month_sales" /></dd>
                </div>
                <div class="border-s border-aubergine-100 px-4">
                    <dt class="text-xs text-aubergine-500">ربح الشهر الإجمالي</dt>
                    <dd class="mt-1 text-base font-semibold"><Money :value="shop.month_profit" tone /></dd>
                </div>
            </dl>

            <div
                v-if="shop.month_net !== null"
                class="mx-5 mt-2 flex items-center justify-between rounded-xl px-4 py-2.5 text-sm font-semibold"
                :class="shop.month_net < 0 ? 'bg-loss-50 text-loss-700' : 'bg-kashani-50 text-kashani-800'"
            >
                <span>{{ shop.month_net < 0 ? 'خاسر هذا الشهر' : shop.month_net > 0 ? 'رابح هذا الشهر' : 'لا ربح ولا خسارة' }}</span>
                <Money :value="shop.month_net" />
            </div>

            <div class="mt-4 flex-1 px-5 text-sm">
                <div class="mb-2 flex items-center gap-1.5 text-xs text-aubergine-500"><Icon name="users" class="h-3.5 w-3.5" /> البائعون ({{ shop.users.length }})</div>
                <div class="flex flex-wrap gap-1.5">
                    <span v-for="seller in shop.users" :key="seller.id" class="badge badge-plum">{{ seller.name }}</span>
                    <span v-if="shop.users.length === 0" class="text-xs text-apricot-700">لا يوجد بائعون مربوطون</span>
                </div>
            </div>

            <div class="card-footer mt-5 gap-2">
                <Link :href="route('shops.show', shop.id)" class="btn btn-secondary btn-sm flex-1">
                    <Icon name="chart" class="h-4 w-4" /> التفاصيل والأرباح
                </Link>
                <Link :href="route('shops.edit', shop.id)" class="btn-icon" :aria-label="`تعديل ${shop.name}`" :title="`تعديل ${shop.name}`">
                    <Icon name="pencil" class="h-4 w-4" />
                </Link>
            </div>
        </article>
    </div>
</template>
