<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import Icon from '@/components/Icon.vue';
import PageHeader from '@/components/PageHeader.vue';
import { number, rate } from '@/lib/format';

defineProps({
    users: { type: Array, required: true },
});

function destroy(user) {
    if (confirm('هل تريد حذف هذا الحساب نهائياً؟')) {
        router.delete(route('users.destroy', user.id), { preserveScroll: true });
    }
}

// أول حرف من الاسم، بدون «ال» التعريف إن تبعها حرفان على الأقل (كما في القائمة الجانبية)
function initialOf(name) {
    const trimmed = (name ?? '').trim();
    const rest = trimmed.startsWith('ال') ? trimmed.slice(2) : null;
    const base = rest !== null && Array.from(rest).length >= 2 ? rest : trimmed;
    return Array.from(base)[0] ?? '';
}

function toggle(user) {
    router.patch(route('users.toggle', user.id), {}, { preserveScroll: true });
}
</script>

<template>
    <Head title="المستخدمون" />

    <PageHeader title="المستخدمون" subtitle="حسابات المدراء والبائعين. البائع يرى فواتيره فقط ويصدر فواتير للمحلات المربوط بها.">
        <Link :href="route('users.create')" class="btn btn-primary"><Icon name="plus" class="h-4 w-4" /> مستخدم جديد</Link>
    </PageHeader>

    <div class="card overflow-hidden">
        <div class="card-header">
            <h2 class="card-title"><Icon name="users" /> الحسابات</h2>
            <span class="badge badge-gray">{{ users.length }} حساب</span>
        </div>
        <!-- على الجوال: بطاقة لكل حساب بدل الجدول -->
        <ul class="divide-y divide-aubergine-100 sm:hidden">
            <li v-for="user in users" :key="user.id" class="p-4" :class="{ 'bg-kils': !user.is_active }">
                <div class="flex items-center gap-3">
                    <span
                        class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-base font-semibold"
                        :class="user.is_admin ? 'bg-aubergine-700 text-white' : 'bg-aubergine-100 text-aubergine-700'"
                        aria-hidden="true"
                        >{{ initialOf(user.name) }}</span
                    >
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-1.5">
                            <span class="truncate font-semibold text-aubergine-800">{{ user.name }}</span>
                            <span v-if="user.is_self" class="badge badge-apricot">أنت</span>
                        </div>
                        <div class="truncate text-xs text-aubergine-500">{{ user.role_label }} · <bdi dir="ltr">{{ user.username }}</bdi></div>
                    </div>
                    <span class="badge" :class="user.is_active ? 'badge-green' : 'badge-gray'">
                        <span class="badge-dot" aria-hidden="true"></span> {{ user.is_active ? 'فعّال' : 'معطّل' }}
                    </span>
                </div>

                <dl class="mt-3 grid grid-cols-[minmax(0,1fr)_auto_auto] gap-x-5 rounded-xl bg-kils px-3.5 py-2.5 text-sm ring-1 ring-aubergine-100/70 ring-inset">
                    <div class="min-w-0">
                        <dt class="text-[11px] text-aubergine-500">المحلات</dt>
                        <dd class="mt-0.5">
                            <span v-if="user.is_admin">كل المحلات</span>
                            <span v-else-if="user.shops.length">{{ user.shops.join('، ') }}</span>
                            <span v-else class="text-apricot-700">غير مربوط بمحل</span>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-[11px] text-aubergine-500">العمولة</dt>
                        <dd class="mt-0.5 font-semibold tabular-nums">{{ user.commission_rate === null ? '—' : rate(user.commission_rate) }}</dd>
                    </div>
                    <div>
                        <dt class="text-[11px] text-aubergine-500">الفواتير</dt>
                        <dd class="mt-0.5 font-semibold tabular-nums">{{ number(user.invoices_count) }}</dd>
                    </div>
                </dl>

                <div class="mt-3 flex gap-2">
                    <Link :href="route('users.edit', user.id)" class="btn btn-secondary flex-1"><Icon name="pencil" class="h-4 w-4" /> تعديل</Link>
                    <template v-if="!user.is_self">
                        <button type="button" class="btn btn-secondary flex-1" @click="toggle(user)">
                            <Icon name="power" class="h-4 w-4" /> {{ user.is_active ? 'تعطيل' : 'تفعيل' }}
                        </button>
                        <button v-if="user.invoices_count === 0" type="button" class="btn btn-danger px-3" :aria-label="`حذف ${user.name}`" @click="destroy(user)">
                            <Icon name="trash" class="h-4 w-4" />
                        </button>
                    </template>
                </div>
            </li>
        </ul>

        <div class="overflow-x-auto max-sm:hidden">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>الاسم</th>
                        <th class="hidden sm:table-cell">اسم المستخدم</th>
                        <th>النوع</th>
                        <th>المحلات</th>
                        <th class="num">العمولة</th>
                        <th class="num">الفواتير</th>
                        <th class="hidden sm:table-cell">الحالة</th>
                        <th><span class="sr-only">إجراءات</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="user in users" :key="user.id" :class="{ 'opacity-60': !user.is_active }">
                        <td class="whitespace-nowrap">
                            <div class="flex items-center gap-3">
                                <span
                                    class="hidden h-9 w-9 shrink-0 items-center justify-center rounded-full text-sm font-semibold sm:flex"
                                    :class="user.is_admin ? 'bg-aubergine-700 text-white' : 'bg-aubergine-100 text-aubergine-700'"
                                    aria-hidden="true"
                                    >{{ initialOf(user.name) }}</span
                                >
                                <div>
                                    <Link :href="route('users.edit', user.id)" class="font-semibold text-aubergine-800 hover:underline">{{ user.name }}</Link>
                                    <span v-if="user.is_self" class="badge badge-apricot ms-1">أنت</span>
                                    <!-- على الجوال: اسم المستخدم والحالة تحت الاسم بدل عمودين منفصلين -->
                                    <div class="mt-0.5 flex items-center gap-1.5 text-xs font-normal text-aubergine-500 sm:hidden">
                                        <span dir="ltr">{{ user.username }}</span>
                                        <span v-if="!user.is_active" class="badge badge-gray">معطّل</span>
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td class="hidden text-aubergine-600 sm:table-cell" dir="ltr" style="text-align: right">{{ user.username }}</td>
                        <td>
                            <span class="badge" :class="user.is_admin ? 'badge-plum' : 'badge-gray'">{{ user.role_label }}</span>
                        </td>
                        <td>
                            <span v-if="user.is_admin" class="text-xs whitespace-nowrap text-aubergine-500">كل المحلات</span>
                            <div v-else class="flex flex-wrap gap-1">
                                <span v-for="shop in user.shops" :key="shop" class="badge badge-gray">{{ shop }}</span>
                                <span v-if="!user.shops.length" class="text-xs whitespace-nowrap text-apricot-700">غير مربوط بمحل</span>
                            </div>
                        </td>
                        <td class="num">
                            <span v-if="user.commission_rate === null" class="text-aubergine-400">—</span>
                            <span v-else :class="user.commission_rate > 0 ? '' : 'text-aubergine-400'">{{ rate(user.commission_rate) }}</span>
                        </td>
                        <td class="num">{{ number(user.invoices_count) }}</td>
                        <td class="hidden sm:table-cell">
                            <span v-if="user.is_active" class="badge badge-green"><span class="badge-dot" aria-hidden="true"></span> فعّال</span>
                            <span v-else class="badge badge-gray"><span class="badge-dot" aria-hidden="true"></span> معطّل</span>
                        </td>
                        <td>
                            <!-- "تعديل" آخر عنصر حتى يبقى في نفس المكان بكل الصفوف (الأزرار الاختيارية قبله) -->
                            <div class="flex justify-end gap-1">
                                <template v-if="!user.is_self">
                                    <button
                                        v-if="user.invoices_count === 0"
                                        type="button"
                                        class="btn-icon btn-icon-danger"
                                        :aria-label="`حذف ${user.name}`"
                                        title="حذف"
                                        @click="destroy(user)"
                                    >
                                        <Icon name="trash" class="h-4 w-4" />
                                    </button>
                                    <button type="button" class="btn btn-ghost btn-sm" @click="toggle(user)">
                                        <Icon name="power" class="h-4 w-4" />
                                        <span class="max-sm:sr-only">{{ user.is_active ? 'تعطيل' : 'تفعيل' }}</span>
                                    </button>
                                </template>
                                <Link :href="route('users.edit', user.id)" class="btn btn-ghost btn-sm">
                                    <Icon name="pencil" class="h-4 w-4" /> <span class="max-sm:sr-only">تعديل</span>
                                </Link>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
    <p class="mt-3 flex items-center gap-1.5 px-1 text-xs text-aubergine-500">
        <Icon name="info" class="h-3.5 w-3.5" />
        المستخدم الذي له فواتير لا يُحذف حتى تبقى السجلات صحيحة؛ يمكن تعطيله فقط.
    </p>
</template>
