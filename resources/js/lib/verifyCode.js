// رمز التحقق من client_uuid، مطابق لـ App\Support\VerifyCode::fromUuid
export function verifyCodeFromUuid(uuid) {
    let rest = 0;
    for (const hex of String(uuid).replaceAll('-', '').toLowerCase()) rest = (rest * 16 + parseInt(hex, 16)) % 1e12;
    return String(rest).padStart(12, '0');
}
