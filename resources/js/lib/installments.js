// جدول الأقساط في المتصفح (معاينة النموذج، وطباعة فاتورة محفوظة على الجهاز). يطابق InstallmentService::schedule.

export const MAX_INSTALLMENTS = 60;
export const FREQUENCIES = { weekly: 'أسبوعي', monthly: 'شهري' };

const pad = (n) => String(n).padStart(2, '0');

/** يضيف أسابيع أو أشهراً لتاريخ Y-m-d؛ 31 كانون الثاني + شهر = آخر شباط */
export function addPeriods(ymd, count, frequency) {
    const [y, m, d] = ymd.split('-').map(Number);
    let date;
    if (frequency === 'weekly') {
        date = new Date(Date.UTC(y, m - 1, d + count * 7));
    } else {
        const lastDay = new Date(Date.UTC(y, m - 1 + count + 1, 0)).getUTCDate();
        date = new Date(Date.UTC(y, m - 1 + count, Math.min(d, lastDay)));
    }
    return `${date.getUTCFullYear()}-${pad(date.getUTCMonth() + 1)}-${pad(date.getUTCDate())}`;
}

/** @returns {{sequence: number, due_date: string, cents: number}[]} فارغ إن كانت المعطيات ناقصة */
export function schedule(remainingCents, count, frequency, firstDue) {
    const n = Number(count);
    if (!Number.isInteger(n) || n < 1 || n > MAX_INSTALLMENTS || remainingCents < n) return [];
    if (!/^\d{4}-\d{2}-\d{2}$/.test(firstDue ?? '')) return [];
    const each = Math.floor(remainingCents / n);
    return Array.from({ length: n }, (_, k) => ({
        sequence: k + 1,
        due_date: addPeriods(firstDue, k, frequency),
        cents: k === n - 1 ? remainingCents - each * (n - 1) : each,
    }));
}
