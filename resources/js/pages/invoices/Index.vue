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
import { cents, number, shortDate, slashDate } from '@/lib/format';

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

// الجوال: بطاقات مجمّعة حسب اليوم (بلا عناوين عند الترتيب بالمبلغ أو الربح)
const byDate = computed(() => ['', 'oldest', undefined].includes(props.filters.sort));
const groups = computed(() => {
    const result = [];
    for (const invoice of props.invoices.data) {
        const date = byDate.value ? invoice.invoice_date : '';
        if (!result.length || result[result.length - 1].date !== date) result.push({ date, items: [] });
        result[result.length - 1].items.push(invoice);
    }
    return result;
});

function dayLabel(date) {
    const days = Math.round((Date.parse(page.props.today) - Date.parse(date)) / 86400000);
    return days === 0 ? 'اليوم' : days === 1 ? 'أمس' : slashDate(date);
}
</script>

<template>
    <Head :title="title" />

    <PageHeader :title="title">
        <Link :href="route('invoices.create')" class="btn btn-primary max-sm:hidden"><Icon name="plus" class="h-4 w-4" /> فاتورة جديدة</Link>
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

    <!-- الجوال: ملخص واحد بدل ثلاث بطاقات ضيقة -->
    <section class="mb-4 rounded-2xl bg-linear-to-bl from-aubergine-700 to-aubergine-950 p-4 text-white shadow-raised sm:hidden" aria-label="الملخص">
        <div class="flex items-end justify-between gap-3">
            <div>
                <div class="text-xs text-aubergine-200">المبيعات</div>
                <div class="mt-1 text-3xl leading-none font-semibold"><Money :value="totals.sales" /></div>
            </div>
            <div class="rounded-full bg-white/10 px-3 py-1 text-xs text-aubergine-100">{{ number(totals.invoices_count) }} فاتورة</div>
        </div>
        <dl class="mt-3 flex justify-between gap-3 border-t border-white/10 pt-3 text-sm">
            <template v-if="installmentsView">
                <div class="flex gap-2"><dt class="text-aubergine-200">المحصّل</dt><dd class="font-semibold"><Money :value="totals.paid" /></dd></div>
                <div class="flex gap-2"><dt class="text-aubergine-200">المتبقي</dt><dd class="font-semibold text-apricot-300"><Money :value="totals.remaining" /></dd></div>
            </template>
            <template v-else>
                <div class="flex gap-2"><dt class="text-aubergine-200">الربح</dt><dd class="font-semibold" :class="totals.profit < 0 ? 'text-loss-200' : 'text-kashani-300'"><Money :value="totals.profit" /></dd></div>
                <div class="text-xs text-aubergine-200">{{ range.label }}</div>
            </template>
        </dl>
    </section>

    <div class="mb-6 grid grid-cols-3 gap-3 max-sm:hidden sm:gap-4">
        <MiniStat label="عدد الفواتير" icon="invoice">{{ number(totals.invoices_count) }}</MiniStat>
        <MiniStat label="المبيعات" :value="totals.sales" icon="bag" />
        <template v-if="installmentsView">
            <MiniStat label="المحصّل" :value="totals.paid" icon="wallet" chip="green" />
            <MiniStat label="المتبقي" :value="totals.remaining" icon="calendar" chip="apricot" />
        </template>
        <MiniStat v-else label="الربح" :value="totals.profit" tone icon="trending" chip="green" />
    </div>

    <!-- الجوال: بطاقة لكل فاتورة؛ الضغط عليها يفتحها -->
    <div class="sm:hidden">
        <div v-if="invoices.data.length === 0" class="card">
            <EmptyState v-if="filtered" title="لا توجد فواتير مطابقة">جرّب كلمة بحث أخرى أو أزل بعض الفلاتر.</EmptyState>
            <EmptyState v-else title="لا توجد فواتير في هذه الفترة">جرّب تغيير الفترة أو الفلاتر.</EmptyState>
        </div>
        <template v-else>
            <section v-for="group in groups" :key="group.date || 'all'" class="mb-4">
                <h2 v-if="group.date" class="mb-2 px-1 text-xs font-semibold text-aubergine-500"><bdi>{{ dayLabel(group.date) }}</bdi></h2>
                <ul class="space-y-2.5">
                    <li v-for="invoice in group.items" :key="invoice.id" class="card relative p-4 transition-colors active:bg-aubergine-50" :class="{ 'opacity-60': invoice.cancelled }">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="truncate font-semibold text-aubergine-900"><bdi>{{ invoice.customer_name || 'زبون بلا اسم' }}</bdi></div>
                                <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-aubergine-500">
                                    <!-- الرابط يمتد على البطاقة كلها -->
                                    <Link :href="route('invoices.show', invoice.id)" class="font-semibold tabular-nums text-aubergine-700 after:absolute after:inset-0 after:rounded-2xl" :aria-label="`عرض الفاتورة ${invoice.number}`"><bdi dir="ltr">{{ invoice.number }}</bdi></Link>
                                    <template v-if="!group.date"><span>·</span><bdi dir="ltr" class="tabular-nums">{{ shortDate(invoice.invoice_date, $page.props.today) }}</bdi></template>
                                    <span v-if="invoice.cancelled" class="badge badge-red">ملغاة</span>
                                    <span v-else-if="invoice.installment" class="badge" :class="invoice.remaining > 0 ? 'badge-apricot' : 'badge-green'">{{ invoice.remaining > 0 ? 'تقسيط' : 'مسددة' }}</span>
                                </div>
                            </div>
                            <div class="shrink-0 text-end">
                                <div class="text-lg leading-6 font-semibold text-aubergine-900"><Money :value="invoice.total" /></div>
                                <div v-if="!installmentsView && !invoice.cancelled" class="text-xs text-aubergine-500">ربح <Money :value="invoice.profit" tone /></div>
                            </div>
                        </div>

                        <div v-if="invoice.installment && !invoice.cancelled && invoice.remaining > 0" class="mt-3">
                            <div class="h-1.5 overflow-hidden rounded-full bg-aubergine-50" aria-hidden="true">
                                <div class="h-full rounded-full bg-kashani-400" :style="{ width: `${Math.round((cents(invoice.paid) / cents(invoice.total)) * 100)}%` }"></div>
                            </div>
                            <div class="mt-1.5 flex justify-between gap-2 text-xs text-aubergine-500">
                                <span>المتبقي <Money :value="invoice.remaining" class="font-semibold text-aubergine-800" /></span>
                                <span v-if="invoice.next_due" :class="{ 'font-semibold text-loss-700': invoice.next_due < $page.props.today }">
                                    {{ invoice.next_due < $page.props.today ? 'متأخر منذ' : 'القادم' }} <bdi dir="ltr">{{ slashDate(invoice.next_due) }}</bdi>
                                </span>
                            </div>
                        </div>

                        <div class="mt-3 flex items-center justify-between gap-3 border-t border-aubergine-100/70 pt-2.5">
                            <div class="min-w-0 text-xs text-aubergine-500">
                                <div v-if="isAdmin" class="truncate"><bdi>{{ invoice.shop }}</bdi> · <bdi>{{ invoice.seller }}</bdi></div>
                                <div v-if="invoice.verify_code">رمز التحقق <bdi dir="ltr" class="tabular-nums">{{ invoice.verify_code }}</bdi></div>
                            </div>
                            <a :href="route('invoices.print', invoice.id)" target="_blank" class="btn-icon relative z-10 h-10 w-10 shrink-0 bg-aubergine-50" :aria-label="`طباعة الفاتورة ${invoice.number}`">
                                <Icon name="printer" class="h-4.5 w-4.5" />
                            </a>
                        </div>
                    </li>
                </ul>
            </section>
            <div class="card overflow-hidden"><Pagination :paginator="invoices" /></div>
        </template>
    </div>

    <div class="@container card overflow-hidden max-sm:hidden">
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
