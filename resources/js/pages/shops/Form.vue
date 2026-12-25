<script setup>
import { computed } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import Icon from '@/components/Icon.vue';
import PageHeader from '@/components/PageHeader.vue';

const props = defineProps({
    // null عند الإنشاء، أو { id, name, address, phone, notes, is_active }
    shop: { type: Object, default: null },
    // [{ id, name, username, is_active }]
    sellers: { type: Array, required: true },
    linked: { type: Array, default: () => [] },
});

const editing = computed(() => props.shop !== null);

const form = useForm({
    name: props.shop?.name ?? '',
    address: props.shop?.address ?? '',
    phone: props.shop?.phone ?? '',
    notes: props.shop?.notes ?? '',
    is_active: props.shop?.is_active ?? true,
    user_ids: props.linked.map(Number),
});

const backUrl = computed(() => (editing.value ? route('shops.show', props.shop.id) : route('shops.index')));

function submit() {
    if (editing.value) {
        form.put(route('shops.update', props.shop.id), { preserveScroll: true });
    } else {
        form.post(route('shops.store'), { preserveScroll: true });
    }
}

function destroy() {
    if (confirm('هل تريد حذف المحل نهائياً؟')) {
        router.delete(route('shops.destroy', props.shop.id), { preserveScroll: true });
    }
}
</script>

<template>
    <Head :title="editing ? 'تعديل المحل' : 'محل جديد'" />

    <PageHeader :title="editing ? `تعديل المحل: ${shop.name}` : 'محل جديد'" :back="backUrl" />

    <form class="grid gap-6 lg:grid-cols-3" @submit.prevent="submit">
        <section class="card lg:col-span-2">
            <div class="card-header">
                <h2 class="card-title"><Icon name="shop" /> بيانات المحل</h2>
            </div>
            <div class="card-body space-y-5">
                <div>
                    <label for="name" class="label">اسم المحل</label>
                    <input
                        id="name"
                        v-model="form.name"
                        type="text"
                        required
                        maxlength="120"
                        autofocus
                        class="input"
                        :class="{ 'input-error': form.errors.name }"
                    />
                    <p v-if="form.errors.name" class="field-error">{{ form.errors.name }}</p>
                </div>
                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="address" class="label">العنوان <span class="label-optional">(اختياري)</span></label>
                        <input id="address" v-model="form.address" type="text" maxlength="255" class="input" :class="{ 'input-error': form.errors.address }" />
                        <p v-if="form.errors.address" class="field-error">{{ form.errors.address }}</p>
                    </div>
                    <div>
                        <label for="phone" class="label">الهاتف <span class="label-optional">(اختياري)</span></label>
                        <input
                            id="phone"
                            v-model="form.phone"
                            type="tel"
                            maxlength="40"
                            dir="ltr"
                            class="input text-right"
                            :class="{ 'input-error': form.errors.phone }"
                        />
                        <p v-if="form.errors.phone" class="field-error">{{ form.errors.phone }}</p>
                    </div>
                </div>
                <div>
                    <label for="notes" class="label">ملاحظات <span class="label-optional">(اختياري)</span></label>
                    <textarea id="notes" v-model="form.notes" rows="3" maxlength="1000" class="input" :class="{ 'input-error': form.errors.notes }"></textarea>
                    <p v-if="form.errors.notes" class="field-error">{{ form.errors.notes }}</p>
                </div>
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-aubergine-100 bg-kils/60 p-3.5 text-sm transition-colors hover:bg-kils">
                    <input v-model="form.is_active" type="checkbox" class="checkbox mt-0.5" />
                    <span>
                        <span class="block font-semibold text-aubergine-800">المحل فعّال</span>
                        <span class="block text-xs text-aubergine-500">المحل المعطّل لا يظهر عند إنشاء فاتورة جديدة، وتبقى سجلاته محفوظة.</span>
                    </span>
                </label>
            </div>
            <div class="card-footer">
                <button type="submit" class="btn btn-primary" :disabled="form.processing">
                    <Icon name="check" class="h-4 w-4" /> {{ editing ? 'حفظ التعديلات' : 'إنشاء المحل' }}
                </button>
                <Link :href="backUrl" class="btn btn-ghost">إلغاء</Link>
            </div>
        </section>

        <section class="card self-start">
            <div class="card-header">
                <h2 class="card-title"><Icon name="users" /> البائعون في هذا المحل</h2>
                <span class="badge badge-plum">{{ form.user_ids.length }} محدد</span>
            </div>
            <div class="card-body space-y-1">
                <p class="mb-3 text-sm leading-6 text-aubergine-500">البائع المربوط يستطيع إصدار فواتير لهذا المحل، وتدخل مبيعاته في أرباحه.</p>
                <label v-for="seller in sellers" :key="seller.id" class="choice">
                    <input v-model="form.user_ids" type="checkbox" :value="seller.id" class="checkbox" />
                    <span class="flex-1 text-sm">
                        <span class="font-medium text-aubergine-800">{{ seller.name }}</span>
                        <!-- mr لا ms: العنصر باتجاه LTR فبدايته يساره، والفراغ المطلوب بينه وبين الاسم على يمينه -->
                        <span class="mr-1.5 text-xs text-aubergine-400" dir="ltr">@{{ seller.username }}</span>
                    </span>
                    <span v-if="!seller.is_active" class="badge badge-gray">معطّل</span>
                </label>
                <p v-if="sellers.length === 0" class="rounded-xl bg-kils px-3 py-3 text-sm text-aubergine-500">
                    لا يوجد بائعون بعد. <Link :href="route('users.create')" class="font-semibold text-aubergine-700 underline">أضف بائعاً</Link>
                </p>
                <p v-if="form.errors.user_ids" class="field-error">{{ form.errors.user_ids }}</p>
            </div>
        </section>
    </form>

    <section v-if="editing" class="card mt-8 flex flex-wrap items-center gap-4 border-loss-100 p-5 sm:p-6">
        <span class="icon-chip icon-chip-loss" aria-hidden="true"><Icon name="trash" /></span>
        <div class="min-w-0 flex-1">
            <h2 class="text-base font-semibold text-loss-700">حذف المحل</h2>
            <p class="mt-0.5 text-sm text-aubergine-500">يمكن حذف المحل فقط إذا لم تكن له فواتير أو مصاريف أو سحوبات. غير ذلك، عطّله ليبقى في السجلات.</p>
        </div>
        <button type="button" class="btn btn-danger" @click="destroy"><Icon name="trash" class="h-4 w-4" /> حذف المحل</button>
    </section>
</template>
