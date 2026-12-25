<script setup>
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import EmptyState from '@/components/EmptyState.vue';
import Icon from '@/components/Icon.vue';
import InvoiceFilters from '@/components/InvoiceFilters.vue';
import InvoiceStatus from '@/components/InvoiceStatus.vue';
import MiniStat from '@/components/MiniStat.vue';
import Money from '@/components/Money.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { number, shortDate, slashDate } from '@/lib/format';

const props = defineProps({
    invoices: { type: Object, required: true },
    totals: { type: Object, required: true },
    range: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    shops: { type: Array, default: () => [] },
    sellers: { type: Array, default: () => [] },
    installmentCount: { type: Number, default: 0 },
    periodChosen: { type: Boolean, default: false },
    products: { type: Array, default: () => [] },
});

const page = usePage();
const isAdmin = computed(() => !!page.props.auth.user?.is_admin);
const title = computed(() => (isAdmin.value ? 'الفواتير' : 'فواتيري'));
const filtered = computed(() => ['q', 'status', 'user_id', 'shop_id', 'payment', 'product', 'min_total', 'max_total'].some((key) => !!props.filters?.[key]));
const installmentsView = computed(() => props.filters.payment === 'installment');
</script>

<template>
    <Head :title="title" />

    <PageHeader :title="title">
        <Link :href="route('invoices.create')" class="btn btn-primary"><Icon name="plus" class="h-4 w-4" /> فاتورة جديدة</Link>
    </PageHeader>

    <InvoiceFilters
        :filters="filters"
        :range="range"
        :period-chosen="periodChosen"
        :shops="shops"
        :sellers="sellers"
        :products="products"
        :installment-count="installmentCount"
    />

    <div class="mb-6 grid grid-cols-3 gap-3 sm:gap-4">
        <MiniStat label="عدد الفواتير" icon="invoice">{{ number(totals.invoices_count) }}</MiniStat>
        <MiniStat label="المبيعات" :value="totals.sales" icon="bag" />
        <template v-if="installmentsView">
            <MiniStat label="المحصّل" :value="totals.paid" icon="wallet" chip="green" />
            <MiniStat label="المتبقي" :value="totals.remaining" icon="calendar" chip="apricot" />
        </template>
        <MiniStat v-else label="الربح" :value="totals.profit" tone icon="trending" chip="green" />
    </div>

    <div class="@container card overflow-hidden">
        <div class="card-header">
            <h2 class="card-title"><Icon name="invoice" /> قائمة الفواتير</h2>
            <span class="card-meta">{{ range.label }}</span>
        </div>
        <template v-if="invoices.data.length === 0">
            <EmptyState v-if="filtered" title="لا توجد فواتير مطابقة">جرّب كلمة بحث أخرى أو أزل بعض الفلاتر.</EmptyState>
            <EmptyState v-else title="لا توجد فواتير في هذه الفترة">جرّب تغيير الفترة أو الفلاتر.</EmptyState>
        </template>
        <template v-else>
            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>الرقم</th>
                            <th class="hidden @xl:table-cell">التاريخ</th>
                            <template v-if="isAdmin">
                                <th class="hidden @4xl:table-cell">المحل</th>
                                <th class="hidden @4xl:table-cell">البائع</th>
                            </template>
                            <th class="hidden @xl:table-cell">الزبون</th>
                            <th class="num">الإجمالي</th>
                            <template v-if="installmentsView">
                                <th class="num">المتبقي</th>
                                <th class="hidden @xl:table-cell">القسط القادم</th>
                            </template>
                            <th v-else class="num hidden @xl:table-cell">الربح</th>
                            <th class="hidden @4xl:table-cell">الحالة</th>
                            <th><span class="sr-only">إجراءات</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="invoice in invoices.data" :key="invoice.id" :class="{ 'opacity-60': invoice.cancelled }">
                            <td>
                                <Link :href="route('invoices.show', invoice.id)" class="font-semibold whitespace-nowrap tabular-nums text-aubergine-700 hover:underline">{{ invoice.number }}</Link>
                                <span v-if="invoice.cancelled" class="ms-1 text-xs font-semibold text-loss-700 @4xl:hidden">ملغاة</span>
                                <span v-else-if="invoice.installment" class="badge ms-1" :class="invoice.remaining > 0 ? 'badge-apricot' : 'badge-green'">تقسيط</span>
                                <div v-if="invoice.verify_code" class="mt-0.5 text-xs whitespace-nowrap text-aubergine-500">
                                    رمز التحقق <bdi dir="ltr" class="tabular-nums">{{ invoice.verify_code }}</bdi>
                                </div>
                                <!-- عندما تضيق البطاقة: التاريخ والزبون (والمحل والبائع للمدير) تحت الرقم بدل أعمدة مستقلة -->
                                <div class="mt-1 text-xs text-aubergine-500 @xl:hidden">
                                    <bdi dir="ltr" class="tabular-nums">{{ shortDate(invoice.invoice_date, $page.props.today) }}</bdi>
                                    <template v-if="invoice.customer_name"> · <bdi>{{ invoice.customer_name }}</bdi></template>
                                </div>
                                <div v-if="isAdmin" class="mt-0.5 text-xs whitespace-nowrap text-aubergine-500 @4xl:hidden">
                                    <bdi>{{ invoice.shop }}</bdi> · <bdi>{{ invoice.seller }}</bdi>
                                </div>
                            </td>
                            <td class="hidden whitespace-nowrap tabular-nums text-aubergine-600 @xl:table-cell">{{ invoice.invoice_date }}</td>
                            <template v-if="isAdmin">
                                <td class="hidden whitespace-nowrap @4xl:table-cell">{{ invoice.shop }}</td>
                                <td class="hidden whitespace-nowrap @4xl:table-cell">{{ invoice.seller }}</td>
                            </template>
                            <td class="hidden whitespace-nowrap text-aubergine-600 @xl:table-cell"><bdi>{{ invoice.customer_name || '—' }}</bdi></td>
                            <td class="num font-semibold"><Money :value="invoice.total" /></td>
                            <template v-if="installmentsView">
                                <td class="num font-semibold"><Money :value="invoice.remaining" /></td>
                                <td class="hidden whitespace-nowrap @xl:table-cell">
                                    <span v-if="invoice.cancelled" class="text-aubergine-400">—</span>
                                    <span v-else-if="!invoice.next_due" class="badge badge-green">مسددة</span>
                                    <template v-else>
                                        <bdi dir="ltr" class="tabular-nums">{{ slashDate(invoice.next_due) }}</bdi>
                                        <span v-if="invoice.next_due < $page.props.today" class="badge badge-red ms-1">متأخر</span>
                                    </template>
                                </td>
                            </template>
                            <td v-else class="num hidden @xl:table-cell"><Money :value="invoice.profit" tone /></td>
                            <td class="hidden @4xl:table-cell"><InvoiceStatus :cancelled="invoice.cancelled" /></td>
                            <td class="text-end">
                                <div class="flex justify-end gap-1">
                                    <Link
                                        :href="route('invoices.show', invoice.id)"
                                        class="btn-icon hidden @5xl:inline-flex"
                                        :aria-label="`عرض الفاتورة ${invoice.number}`"
                                        :title="`عرض الفاتورة ${invoice.number}`"
                                    >
                                        <Icon name="eye" class="h-4 w-4" />
                                    </Link>
                                    <a
                                        :href="route('invoices.print', invoice.id)"
                                        target="_blank"
                                        class="btn-icon"
                                        :aria-label="`طباعة الفاتورة ${invoice.number}`"
                                        :title="`طباعة الفاتورة ${invoice.number}`"
                                    >
                                        <Icon name="printer" class="h-4 w-4" />
                                    </a>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Pagination :paginator="invoices" />
        </template>
    </div>
</template>
