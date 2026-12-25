/**
 * تثبيت التطبيق على الجهاز (PWA). المتصفح (Chrome/Edge، على HTTPS) يطلق beforeinstallprompt مرة مبكرة،
 * فنحتفظ به لزر «تثبيت التطبيق». على iPhone لا يوجد هذا الحدث: التثبيت من زر المشاركة ← إضافة إلى الشاشة الرئيسية.
 */
import { ref, shallowRef } from 'vue';

const prompt = shallowRef(null);
export const canInstall = ref(false);

window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    prompt.value = event;
    canInstall.value = true;
});

window.addEventListener('appinstalled', () => {
    canInstall.value = false;
});

export async function install() {
    const event = prompt.value;
    if (!event) return;
    // الحدث يُستعمل مرة واحدة
    prompt.value = null;
    canInstall.value = false;
    await event.prompt();
}
