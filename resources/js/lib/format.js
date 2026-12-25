/**
 * تنسيق الأرقام والتواريخ في الواجهة. يطابق App\Support\Money و App\Support\Digits في PHP.
 * الحساب بالسنت (أعداد صحيحة) حتى لا تظهر أخطاء الفاصلة العائمة.
 */

// يقبل الأرقام العربية الهندية (٠١٢٣) والفارسية والفاصلة العشرية العربية (٫)
export const normalize = (value) =>
    String(value ?? '')
        .replace(/[٠-٩]/g, (d) => String(d.charCodeAt(0) - 0x0660))
        .replace(/[۰-۹]/g, (d) => String(d.charCodeAt(0) - 0x06f0))
        .replace(/٫/g, '.')
        .replace(/[٬,$\s]/g, '');

export const cents = (value) => {
    const n = parseFloat(normalize(value));
    return Number.isFinite(n) ? Math.round(n * 100) : 0;
};

const grouped = (n, digits) =>
    n.toLocaleString('en-US', { minimumFractionDigits: digits, maximumFractionDigits: digits });

/** مبلغ بالدولار من سنتات: -$1,234.50 */
export const moneyFromCents = (value) => (value < 0 ? '-' : '') + '$' + grouped(Math.abs(value) / 100, 2);

/** مبلغ بالدولار من قيمة عشرية (رقم أو نص "12.50"): $12.50 */
export const money = (value) => moneyFromCents(cents(value));

/** كمية بلا أصفار زائدة: 1.5 لا 1.50، و 2 لا 2.00 */
export const quantity = (value) => {
    const n = Number(value) || 0;
    return grouped(n, 2).replace(/\.?0+$/, '');
};

/** عدد صحيح بفواصل الآلاف: 1,234 */
export const number = (value) => (Number(value) || 0).toLocaleString('en-US');

/** نسبة بخانة عشرية: 48.8% */
export const percent = (value) => `${(Number(value) || 0).toFixed(1)}%`;

/** نسبة العمولة كما أدخلها المدير: 10 → "10%"، 12.5 → "12.5%" (بلا أصفار زائدة) */
export const rate = (value) => `${Number((Number(value) || 0).toFixed(2))}%`;

/** نسبة جزء من كل (أو null إن كان الكل صفراً) */
export const share = (part, whole) => (whole > 0 ? (part / whole) * 100 : null);

/**
 * عزل نص باتجاه LTR (رقم فاتورة، تاريخ) داخل جملة عربية في العناوين حيث لا يمكن استخدام <bdi>.
 * بدونه يظهر 2026-0171 بعد النص العربي هكذا: 0171-2026
 */
export const isolate = (text) => `\u2066${text}\u2069`;

/** "2026-12-22" → "2026/12/22" (الشرطة المائلة لا تنقلب داخل النص العربي) */
export const slashDate = (ymd) => (ymd ? ymd.replaceAll('-', '/') : '');

/** تاريخ مختصر: 12/22 للسنة الحالية، و 2025/12/22 لغيرها */
export const shortDate = (ymd, today) => {
    if (!ymd) return '';
    const [year, month, day] = ymd.split('-');
    return today && today.startsWith(year) ? `${month}/${day}` : `${year}/${month}/${day}`;
};
