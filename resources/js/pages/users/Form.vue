<script setup>
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import Icon from '@/components/Icon.vue';
import PageHeader from '@/components/PageHeader.vue';

const props = defineProps({
    user: { type: Object, default: null },
    shops: { type: Array, required: true },
    linked: { type: Array, default: () => [] },
    roles: { type: Object, required: true },
});

const editing = computed(() => props.user !== null);

const form = useForm({
    name: props.user?.name ?? '',
    phone: props.user?.phone ?? '',
    username: props.user?.username ?? '',
    password: '',
    role: props.user?.role ?? 'seller',
    commission_rate: props.user?.commission_rate ?? '',
    is_active: props.user?.is_active ?? true,
    shop_ids: props.linked.map(Number),
});

const roleDescriptions = {
    admin: 'كل الصلاحيات: المحلات، المستخدمون، المصاريف، الأرباح.',
    seller: 'ينشئ فواتير لمحلاته ويسجّل مصاريفها، ويرى فواتيره وعمولته فقط.',
};

function submit() {
    if (editing.value) {
        form.put(route('users.update', props.user.id), { preserveScroll: true });
    } else {
        form.post(route('users.store'), { preserveScroll: true });
    }
}
</script>

<template>
    <Head :title="editing ? 'تعديل المستخدم' : 'مستخدم جديد'" />

    <PageHeader :title="editing ? `تعديل: ${user.name}` : 'مستخدم جديد'" :back="route('users.index')" />

    <form class="grid gap-6 lg:grid-cols-3" @submit.prevent="submit">
        <section class="card lg:col-span-2">
            <div class="card-header">
                <h2 class="card-title"><Icon name="user" /> بيانات الحساب</h2>
            </div>
            <div class="card-body space-y-5">
                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="name" class="label">الاسم</label>
                        <input id="name" v-model="form.name" type="text" required maxlength="120" class="input" :class="{ 'input-error': form.errors.name }" />
                        <p v-if="form.errors.name" class="field-error">{{ form.errors.name }}</p>
                    </div>
                    <div>
                        <label for="phone" class="label">الهاتف <span class="label-optional">(اختياري)</span></label>
                        <input id="phone" v-model="form.phone" type="tel" maxlength="40" dir="ltr" class="input text-right" :class="{ 'input-error': form.errors.phone }" />
                        <p v-if="form.errors.phone" class="field-error">{{ form.errors.phone }}</p>
                    </div>
                    <div>
                        <label for="username" class="label">اسم المستخدم <span class="label-optional">(للدخول)</span></label>
                        <input
                            id="username"
                            v-model="form.username"
                            type="text"
                            required
                            maxlength="60"
                            dir="ltr"
                            autocapitalize="none"
                            spellcheck="false"
                            autocomplete="off"
                            class="input text-right"
                            :class="{ 'input-error': form.errors.username }"
                        />
                        <p v-if="form.errors.username" class="field-error">{{ form.errors.username }}</p>
                        <p v-else class="hint">حروف إنجليزية وأرقام، مثال: samer</p>
                    </div>
                    <div>
                        <label for="password" class="label">كلمة المرور</label>
                        <input
                            id="password"
                            v-model="form.password"
                            type="text"
                            :required="!editing"
                            minlength="6"
                            maxlength="100"
                            dir="ltr"
                            autocomplete="new-password"
                            class="input text-right"
                            :class="{ 'input-error': form.errors.password }"
                        />
                        <p v-if="form.errors.password" class="field-error">{{ form.errors.password }}</p>
                        <p v-else class="hint">{{ editing ? 'اتركها فارغة للإبقاء على كلمة المرور الحالية.' : '6 أحرف على الأقل. أعطها للبائع ليدخل بها.' }}</p>
                    </div>
                </div>

                <fieldset>
                    <legend class="label">نوع الحساب</legend>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label
                            v-for="(label, value) in roles"
                            :key="value"
                            class="flex cursor-pointer items-start gap-3 rounded-xl border p-3.5 transition"
                            :class="
                                form.role === value
                                    ? 'border-aubergine-500 bg-aubergine-50 ring-2 ring-aubergine-100'
                                    : 'border-aubergine-100 hover:border-aubergine-200 hover:bg-kils'
                            "
                        >
                            <input v-model="form.role" type="radio" name="role" :value="value" class="mt-1 accent-aubergine-700" />
                            <span>
                                <span class="flex items-center gap-1.5 text-sm font-semibold text-aubergine-800">
                                    <Icon :name="value === 'admin' ? 'key' : 'user'" class="h-4 w-4 text-aubergine-400" />
                                    {{ label }}
                                </span>
                                <span class="mt-0.5 block text-xs leading-5 text-aubergine-500">{{ roleDescriptions[value] }}</span>
                            </span>
                        </label>
                    </div>
                    <p v-if="form.errors.role" class="field-error">{{ form.errors.role }}</p>
                </fieldset>

                <div v-if="form.role === 'seller'">
                    <label for="commission_rate" class="label">نسبة العمولة <span class="label-optional">(اختياري)</span></label>
                    <div class="relative max-w-40">
                        <input
                            id="commission_rate"
                            v-model="form.commission_rate"
                            type="text"
                            inputmode="decimal"
                            dir="ltr"
                            maxlength="6"
                            placeholder="0"
                            class="input pe-8 text-left tabular-nums"
                            :class="{ 'input-error': form.errors.commission_rate }"
                            aria-describedby="commission_rate_hint"
                        />
                        <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm text-aubergine-400">%</span>
                    </div>
                    <p v-if="form.errors.commission_rate" class="field-error">{{ form.errors.commission_rate }}</p>
                    <p id="commission_rate_hint" class="hint leading-5">
                        من ربح فواتيره (المبيعات بعد خصم التكلفة)، ويراها البائع في ملخصه. تُخصم من صافي الربح كبند مستقل.
                        <template v-if="editing"> تغيير النسبة يسري على الفواتير الجديدة فقط.</template>
                    </p>
                </div>

                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-aubergine-100 bg-kils/60 p-3.5 text-sm transition-colors hover:bg-kils">
                    <input v-model="form.is_active" type="checkbox" class="checkbox mt-0.5" />
                    <span>
                        <span class="block font-semibold text-aubergine-800">الحساب فعّال</span>
                        <span class="block text-xs text-aubergine-500">الحساب المعطّل لا يستطيع تسجيل الدخول.</span>
                    </span>
                </label>
            </div>
            <div class="card-footer">
                <button type="submit" class="btn btn-primary" :disabled="form.processing">
                    <Icon name="check" class="h-4 w-4" /> {{ editing ? 'حفظ التعديلات' : 'إنشاء الحساب' }}
                </button>
                <Link :href="route('users.index')" class="btn btn-ghost">إلغاء</Link>
            </div>
        </section>

        <section class="card self-start">
            <div class="card-header">
                <h2 class="card-title"><Icon name="shop" /> المحلات</h2>
                <span v-if="form.role === 'seller'" class="badge badge-plum">{{ form.shop_ids.length }} محدد</span>
            </div>
            <div class="card-body">
                <div v-if="form.role === 'seller'" class="space-y-1">
                    <p class="mb-3 text-sm text-aubergine-500">اختر المحلات التي يبيع فيها هذا البائع.</p>
                    <label v-for="shop in shops" :key="shop.id" class="choice">
                        <input v-model="form.shop_ids" type="checkbox" :value="shop.id" class="checkbox" />
                        <span class="flex-1 text-sm font-medium text-aubergine-800">{{ shop.name }}</span>
                        <span v-if="!shop.is_active" class="badge badge-gray">معطّل</span>
                    </label>
                    <p v-if="!shops.length" class="rounded-xl bg-kils px-3 py-3 text-sm text-aubergine-500">
                        لا توجد محلات بعد. <Link :href="route('shops.create')" class="font-semibold underline">أنشئ محلاً</Link>
                    </p>
                    <p v-if="form.errors.shop_ids" class="field-error">{{ form.errors.shop_ids }}</p>
                </div>
                <div v-else class="flex items-start gap-3 rounded-xl bg-kils p-3.5 text-sm text-aubergine-600">
                    <Icon name="info" class="mt-0.5 h-4 w-4 text-aubergine-400" />
                    المدير يصل إلى كل المحلات تلقائياً.
                </div>
            </div>
        </section>
    </form>
</template>
