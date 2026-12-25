<script setup>
import { computed, nextTick, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import { cents, quantity as formatQuantity } from '@/lib/format';
import EmptyState from '@/components/EmptyState.vue';
import Icon from '@/components/Icon.vue';
import Money from '@/components/Money.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';

const props = defineProps({
    products: { type: Object, required: true },
    filters: { type: Object, required: true },
    shops: { type: Array, default: () => [] },
});

const EMPTY = { name: '', unit_price: '', unit_cost: '', shop_id: '', quantity: '' };
const form = useForm({ ...EMPTY });

// ---------- المخزن ----------
const MODES = { add: 'إضافة كمية', remove: 'سحب كمية', count: 'جرد (الموجود فعلاً)' };
const stockForm = useForm({ shop_id: '', type: 'add', quantity: '', note: '' });
const stockId = ref(null);
const stockInput = ref(null);
// من القائمة الحالية، فتتحدث الأرصدة بعد كل حفظ
const stockProduct = computed(() => props.products.data.find((product) => product.id === stockId.value) ?? null);
const onHand = computed(() => stockProduct.value?.stock.find((row) => String(row.shop_id) === String(stockForm.shop_id))?.quantity ?? null);
const totalStock = (product) => product.stock.reduce((total, row) => total + Math.round(row.quantity * 100), 0) / 100;

async function openStock(product) {
    close();
    stockId.value = product.id;
    stockForm.clearErrors();
    stockForm.quantity = '';
    stockForm.note = '';
    stockForm.type = 'add';
    if (!stockForm.shop_id && props.shops.length === 1) stockForm.shop_id = String(props.shops[0].id);
    await nextTick();
    stockInput.value?.focus();
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function saveStock() {
    stockForm.post(route('products.stock.store', stockId.value), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            stockForm.quantity = '';
            stockForm.note = '';
        },
    });
}
const nameInput = ref(null);
const editingId = ref(null);
const q = ref(props.filters.q);
// على الجوال يُطوى النموذج حتى تظهر القائمة أولاً
const formOpen = ref(false);

const profit = (product) =>
    product.unit_price === null || product.unit_cost === null ? null : (cents(product.unit_price) - cents(product.unit_cost)) / 100;

async function openForm() {
    formOpen.value = true;
    await nextTick();
    nameInput.value?.focus();
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function close() {
    reset();
    formOpen.value = false;
}

function reset() {
    editingId.value = null;
    form.defaults({ ...EMPTY });
    form.reset();
    form.clearErrors();
}

function edit(product) {
    stockId.value = null;
    reset();
    editingId.value = product.id;
    form.clearErrors();
    form.name = product.name;
    form.unit_price = product.unit_price ?? '';
    form.unit_cost = product.unit_cost ?? '';
    openForm();
}

function submit() {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            reset();
            // لإدخال المنتج التالي مباشرة
            nameInput.value?.focus();
        },
    };
    if (editingId.value) form.put(route('products.update', editingId.value), options);
    else form.post(route('products.store'), options);
}

function destroy(product) {
    if (confirm(`حذف «${product.name}» من قائمة المنتجات؟ يُحذف معه سجل مخزونه.`)) {
        router.delete(route('products.destroy', product.id), { preserveScroll: true, onSuccess: reset });
    }
}

function search() {
    router.get(route('products.index'), q.value ? { q: q.value } : {}, { preserveState: true });
}
</script>

<template>
    <Head title="المنتجات" />

    <PageHeader title="المنتجات" subtitle="تُقترح أسماؤها وأسعارها في الفاتورة. الإضافة هنا اختيارية، ويمكن كتابة أي منتج في الفاتورة مباشرة.">
        <button type="button" class="btn btn-primary sm:hidden" @click="reset(); openForm()"><Icon name="plus" class="h-4 w-4" /> منتج جديد</button>
    </PageHeader>

    <form class="card mb-6" :class="{ 'max-sm:hidden': !formOpen }" @submit.prevent="submit">
        <div class="card-header"><h2 class="card-title"><Icon name="tag" /> {{ editingId ? 'تعديل منتج' : 'منتج جديد' }}</h2></div>
        <div class="card-body grid grid-cols-2 gap-4 sm:grid-cols-[minmax(0,1fr)_9rem_9rem]">
            <div class="max-sm:col-span-2">
                <label for="name" class="label">اسم المنتج</label>
                <input id="name" ref="nameInput" v-model="form.name" type="text" required maxlength="150" class="input" :class="{ 'input-error': form.errors.name }" />
                <p v-if="form.errors.name" class="field-error">{{ form.errors.name }}</p>
            </div>
            <div>
                <label for="unit_price" class="label">سعر البيع $</label>
                <input id="unit_price" v-model="form.unit_price" type="text" inputmode="decimal" dir="ltr" class="input tabular-nums" :class="{ 'input-error': form.errors.unit_price }" />
                <p v-if="form.errors.unit_price" class="field-error">{{ form.errors.unit_price }}</p>
            </div>
            <div>
                <label for="unit_cost" class="label">التكلفة $</label>
                <input id="unit_cost" v-model="form.unit_cost" type="text" inputmode="decimal" dir="ltr" class="input tabular-nums" :class="{ 'input-error': form.errors.unit_cost }" />
                <p v-if="form.errors.unit_cost" class="field-error">{{ form.errors.unit_cost }}</p>
            </div>
            <template v-if="!editingId">
                <div class="col-span-2 grid grid-cols-2 gap-4 border-t border-aubergine-100/70 pt-4 sm:col-span-3 sm:grid-cols-[minmax(0,1fr)_9rem_9rem]">
                    <div>
                        <label for="new_shop" class="label">المحل <span class="label-optional">(اختياري)</span></label>
                        <select id="new_shop" v-model="form.shop_id" class="input" :class="{ 'input-error': form.errors.shop_id }">
                            <option value="">بلا مخزون</option>
                            <option v-for="shop in shops" :key="shop.id" :value="String(shop.id)">{{ shop.name }}</option>
                        </select>
                        <p v-if="form.errors.shop_id" class="field-error">{{ form.errors.shop_id }}</p>
                    </div>
                    <div>
                        <label for="new_quantity" class="label">العدد</label>
                        <input id="new_quantity" v-model="form.quantity" type="text" inputmode="decimal" dir="ltr" class="input tabular-nums" :class="{ 'input-error': form.errors.quantity }" />
                        <p v-if="form.errors.quantity" class="field-error">{{ form.errors.quantity }}</p>
                    </div>
                </div>
            </template>
        </div>
        <div class="card-footer">
            <button type="submit" class="btn btn-primary max-sm:flex-1" :disabled="form.processing"><Icon name="check" class="h-4 w-4" /> {{ editingId ? 'حفظ' : 'إضافة' }}</button>
            <button type="button" class="btn btn-ghost" :class="{ 'sm:hidden': !editingId }" @click="close">إلغاء</button>
        </div>
    </form>

    <section v-if="stockProduct" class="card mb-6">
        <div class="card-header">
            <h2 class="card-title"><Icon name="shop" /> مخزن «<bdi>{{ stockProduct.name }}</bdi>»</h2>
            <button type="button" class="btn-icon" aria-label="إغلاق" @click="stockId = null"><Icon name="x" class="h-4 w-4" /></button>
        </div>
        <form @submit.prevent="saveStock">
            <div class="card-body grid grid-cols-2 gap-4 lg:grid-cols-4">
                <div class="max-lg:col-span-2">
                    <label for="stock_shop" class="label">المحل</label>
                    <select id="stock_shop" v-model="stockForm.shop_id" required class="input" :class="{ 'input-error': stockForm.errors.shop_id }">
                        <option value="" disabled>اختر المحل</option>
                        <option v-for="shop in shops" :key="shop.id" :value="String(shop.id)">{{ shop.name }}</option>
                    </select>
                    <p v-if="stockForm.errors.shop_id" class="field-error">{{ stockForm.errors.shop_id }}</p>
                    <p v-else-if="stockForm.shop_id" class="hint">
                        <template v-if="onHand === null">لا مخزون مسجل في هذا المحل بعد.</template>
                        <template v-else>الموجود الآن: <bdi dir="ltr" class="font-semibold tabular-nums">{{ formatQuantity(onHand) }}</bdi></template>
                    </p>
                </div>
                <div>
                    <label for="stock_type" class="label">العملية</label>
                    <select id="stock_type" v-model="stockForm.type" class="input">
                        <option v-for="(label, value) in MODES" :key="value" :value="value">{{ label }}</option>
                    </select>
                </div>
                <div>
                    <label for="stock_quantity" class="label">العدد</label>
                    <input id="stock_quantity" ref="stockInput" v-model="stockForm.quantity" type="text" inputmode="decimal" dir="ltr" required class="input tabular-nums" :class="{ 'input-error': stockForm.errors.quantity }" />
                    <p v-if="stockForm.errors.quantity" class="field-error">{{ stockForm.errors.quantity }}</p>
                </div>
                <div class="max-lg:col-span-2">
                    <label for="stock_note" class="label">ملاحظة <span class="label-optional">(اختياري)</span></label>
                    <input id="stock_note" v-model="stockForm.note" type="text" maxlength="255" class="input" />
                </div>
            </div>
            <div class="card-footer">
                <button type="submit" class="btn btn-primary max-sm:flex-1" :disabled="stockForm.processing"><Icon name="check" class="h-4 w-4" /> حفظ في المخزن</button>
            </div>
        </form>
        <ul v-if="stockProduct.movements.length" class="divide-y divide-aubergine-100/60 border-t border-aubergine-100/70 px-5 text-sm sm:px-6">
            <li v-for="movement in stockProduct.movements" :key="movement.id" class="flex flex-wrap items-center justify-between gap-2 py-2.5">
                <span>
                    <bdi dir="ltr" class="tabular-nums text-aubergine-500">{{ movement.date }}</bdi> · {{ movement.type }} · <bdi>{{ movement.shop }}</bdi>
                    <span v-if="movement.note" class="text-aubergine-500"> · <bdi>{{ movement.note }}</bdi></span>
                </span>
                <bdi dir="ltr" class="font-semibold tabular-nums" :class="{ 'text-loss-700': movement.quantity < 0 }">{{ movement.quantity > 0 ? '+' : '' }}{{ formatQuantity(movement.quantity) }}</bdi>
            </li>
        </ul>
    </section>

    <form class="mb-4" @submit.prevent="search">
        <input v-model="q" type="search" class="input w-full max-sm:py-3 sm:w-72 sm:py-2" placeholder="بحث باسم المنتج…" aria-label="بحث" />
    </form>

    <div class="card overflow-hidden">
        <EmptyState v-if="!products.data.length" :title="filters.q ? 'لا توجد منتجات مطابقة' : 'لم تُضف أي منتج بعد'" icon="tag" />
        <template v-else>
            <div class="overflow-x-auto">
                <table class="data-table stack stack-3 [&_td[data-label=المخزن]]:max-sm:col-span-3">
                    <thead>
                        <tr>
                            <th>المنتج</th>
                            <th class="num">السعر</th>
                            <th class="num">التكلفة</th>
                            <th class="num">الربح</th>
                            <th>المخزن</th>
                            <th><span class="sr-only">إجراءات</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="product in products.data" :key="product.id">
                            <td class="font-medium text-aubergine-800">
                                <div class="flex items-center justify-between gap-3">
                                    <bdi class="max-sm:font-semibold">{{ product.name }}</bdi>
                                    <div class="flex shrink-0 gap-1 sm:hidden">
                                        <button type="button" class="btn-icon h-10 w-10 bg-aubergine-50" :aria-label="`تعديل ${product.name}`" @click="edit(product)"><Icon name="pencil" class="h-4 w-4" /></button>
                                        <button type="button" class="btn-icon btn-icon-danger h-10 w-10 bg-aubergine-50" :aria-label="`حذف ${product.name}`" @click="destroy(product)"><Icon name="trash" class="h-4 w-4" /></button>
                                    </div>
                                </div>
                            </td>
                            <td data-label="السعر" class="num font-semibold"><Money v-if="product.unit_price !== null" :value="product.unit_price" /><span v-else>—</span></td>
                            <td data-label="التكلفة" class="num"><Money v-if="product.unit_cost !== null" :value="product.unit_cost" /><span v-else>—</span></td>
                            <td data-label="الربح" class="num"><Money v-if="profit(product) !== null" :value="profit(product)" tone /><span v-else>—</span></td>
                            <td data-label="المخزن">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span v-if="product.stock.length > 1" class="badge badge-plum">الكل <bdi dir="ltr">{{ formatQuantity(totalStock(product)) }}</bdi></span>
                                    <span v-for="row in product.stock" :key="row.shop_id" class="badge" :class="row.quantity > 0 ? 'badge-green' : 'badge-red'">
                                        <bdi>{{ row.shop }}</bdi>: <bdi dir="ltr">{{ formatQuantity(row.quantity) }}</bdi>
                                    </span>
                                    <button type="button" class="btn btn-secondary btn-sm" @click="openStock(product)">{{ product.stock.length ? 'ضبط' : 'إضافة مخزون' }}</button>
                                </div>
                            </td>
                            <td class="max-sm:hidden">
                                <div class="flex justify-end gap-1">
                                    <button type="button" class="btn-icon" aria-label="تعديل" title="تعديل" @click="edit(product)"><Icon name="pencil" class="h-4 w-4" /></button>
                                    <button type="button" class="btn-icon btn-icon-danger" aria-label="حذف" title="حذف" @click="destroy(product)"><Icon name="trash" class="h-4 w-4" /></button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Pagination :paginator="products" />
        </template>
    </div>
</template>
