<script setup>
import { nextTick, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import EmptyState from '@/components/EmptyState.vue';
import Icon from '@/components/Icon.vue';
import PageHeader from '@/components/PageHeader.vue';
import { number } from '@/lib/format';

defineProps({
    categories: { type: Array, required: true },
});

// نموذجان منفصلان حتى لا تختلط أخطاء الإضافة بأخطاء إعادة التسمية
const addForm = useForm({ name: '' });
const renameForm = useForm({ name: '' });
const editingId = ref(null);
const renameInput = ref(null);

function add() {
    addForm.post(route('expense-categories.store'), {
        preserveScroll: true,
        onSuccess: () => addForm.reset(),
    });
}

function startEdit(category) {
    editingId.value = category.id;
    renameForm.clearErrors();
    renameForm.name = category.name;
    nextTick(() => renameInput.value?.[0]?.focus());
}

function cancelEdit() {
    editingId.value = null;
    renameForm.clearErrors();
}

function rename(category) {
    renameForm.put(route('expense-categories.update', category.id), {
        preserveScroll: true,
        onSuccess: () => {
            editingId.value = null;
        },
    });
}

function destroy(category) {
    if (confirm('حذف هذا النوع؟')) {
        router.delete(route('expense-categories.destroy', category.id), { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="أنواع المصاريف" />

    <PageHeader title="أنواع المصاريف" subtitle="مثل: إيجار، رواتب، كهرباء. تُستخدم لتصنيف المصاريف في التقارير." :back="route('expenses.index')" />

    <div class="grid gap-6 lg:grid-cols-3">
        <form class="card h-fit" @submit.prevent="add">
            <div class="card-header">
                <h2 class="card-title"><Icon name="plus" /> إضافة نوع</h2>
            </div>
            <div class="card-body space-y-4">
                <div>
                    <label for="name" class="label">اسم النوع</label>
                    <input id="name" v-model="addForm.name" type="text" required maxlength="100" placeholder="مثال: إيجار" class="input" :class="{ 'input-error': addForm.errors.name }" />
                    <p v-if="addForm.errors.name" class="field-error">{{ addForm.errors.name }}</p>
                </div>
                <button type="submit" class="btn btn-primary w-full" :disabled="addForm.processing"><Icon name="plus" class="h-4 w-4" /> إضافة</button>
            </div>
        </form>

        <div class="card overflow-hidden lg:col-span-2">
            <div class="card-header">
                <h2 class="card-title"><Icon name="tag" /> الأنواع الحالية</h2>
                <span class="badge badge-gray">{{ categories.length }}</span>
            </div>
            <EmptyState v-if="!categories.length" title="لا توجد أنواع بعد" icon="tag" />
            <table v-else class="data-table">
                <thead>
                    <tr>
                        <th>النوع</th>
                        <th class="num">عدد المصاريف</th>
                        <th><span class="sr-only">إجراءات</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="category in categories" :key="category.id">
                        <td>
                            <span v-if="editingId !== category.id" class="font-medium">{{ category.name }}</span>
                            <form v-else @submit.prevent="rename(category)">
                                <div class="flex gap-2">
                                    <input
                                        ref="renameInput"
                                        v-model="renameForm.name"
                                        type="text"
                                        required
                                        maxlength="100"
                                        class="input py-1.5"
                                        :class="{ 'input-error': renameForm.errors.name }"
                                        aria-label="الاسم الجديد"
                                        @keydown.escape.prevent="cancelEdit"
                                    />
                                    <button type="submit" class="btn btn-primary btn-sm" :disabled="renameForm.processing">حفظ</button>
                                    <button type="button" class="btn btn-ghost btn-sm" @click="cancelEdit">إلغاء</button>
                                </div>
                                <p v-if="renameForm.errors.name" class="field-error">{{ renameForm.errors.name }}</p>
                            </form>
                        </td>
                        <td class="num">{{ number(category.expenses_count) }}</td>
                        <td>
                            <div v-if="editingId !== category.id" class="flex justify-end gap-1">
                                <button
                                    v-if="category.expenses_count === 0"
                                    type="button"
                                    class="btn-icon btn-icon-danger"
                                    aria-label="حذف"
                                    title="حذف"
                                    @click="destroy(category)"
                                >
                                    <Icon name="trash" class="h-4 w-4" />
                                </button>
                                <button type="button" class="btn-icon" aria-label="إعادة تسمية" title="إعادة تسمية" @click="startEdit(category)">
                                    <Icon name="pencil" class="h-4 w-4" />
                                </button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
