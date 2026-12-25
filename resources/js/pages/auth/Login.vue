<script setup>
import { onMounted, ref } from 'vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import Icon from '@/components/Icon.vue';
import { offline } from '@/lib/offline';

const waitingOnDevice = offline.outbox.length;

const page = usePage();
const show = ref(false);
const usernameInput = ref(null);

const form = useForm({
    username: '',
    password: '',
    remember: false,
});

function submit() {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
}

// autofocus لا يعمل دائماً عند الوصول للصفحة بالتنقل (بعد الخروج مثلاً)
onMounted(() => usernameInput.value?.focus());
</script>

<template>
    <Head title="تسجيل الدخول" />

    <div class="flex min-h-screen flex-col lg:flex-row">
        <!-- لوحة الهوية -->
        <div class="relative flex flex-col bg-aubergine-700 lg:order-last lg:w-1/2">
            <div class="flex flex-1 flex-col items-center justify-center px-8 py-7 lg:py-0">
                <img src="/brand/mark-light.svg" alt="" class="h-16 w-16 lg:h-36 lg:w-36" />
                <img src="/brand/wordmark-ar-light.png" alt="البيت الدمشقي" class="mt-4 h-9 w-auto lg:mt-8 lg:h-16" />
                <img src="/brand/wordmark-en-light.png" alt="" class="mt-3 h-2 w-auto opacity-90 lg:mt-4 lg:h-3" />
                <p class="mt-6 hidden text-sm text-aubergine-200 lg:block">جلايل طاولة ومفروشات</p>
            </div>
            <div class="h-1.5 bg-apricot-400 lg:h-2" aria-hidden="true"></div>
            <div class="pattern h-12 bg-[length:48px_48px] lg:h-32 lg:bg-[length:80px_80px]" style="background-image: url('/brand/pattern.png')" aria-hidden="true"></div>
        </div>

        <!-- نموذج الدخول -->
        <div class="flex flex-1 flex-col">
            <div class="flex flex-1 items-center justify-center px-6 py-10 lg:py-12">
                <div class="w-full max-w-sm">
                    <h1 class="text-3xl font-semibold">أهلاً بك</h1>
                    <p class="mt-2 text-sm text-aubergine-500">سجّل دخولك لنظام الفواتير والمبيعات.</p>

                    <p v-if="page.props.flash?.error" class="alert alert-error mt-6 py-2.5" role="alert">
                        <Icon name="alert" />
                        {{ page.props.flash.error }}
                    </p>

                    <!-- فواتير حُفظت بدون إنترنت ولم تصل (انتهت الجلسة قبل إرسالها مثلاً): تُرسل بعد الدخول -->
                    <p v-if="waitingOnDevice" class="alert alert-warning mt-6 py-2.5" role="status">
                        <Icon name="upload" />
                        على هذا الجهاز فواتير محفوظة بدون إنترنت لم تُرسل بعد ({{ waitingOnDevice }}). ادخل بالحساب الذي أدخلها لتُرسل تلقائياً.
                    </p>

                    <form class="mt-8 space-y-5" @submit.prevent="submit">
                        <div>
                            <label for="username" class="label">اسم المستخدم</label>
                            <!-- الحقل باتجاه LTR: أيقونة المستخدم على اليمين (pr) وزر العين على اليسار (pl) -->
                            <div class="relative">
                                <input
                                    id="username"
                                    ref="usernameInput"
                                    v-model="form.username"
                                    type="text"
                                    required
                                    autocomplete="username"
                                    dir="ltr"
                                    autocapitalize="none"
                                    spellcheck="false"
                                    class="input py-3 pr-11 text-right"
                                    :class="{ 'input-error': form.errors.username }"
                                    :aria-invalid="form.errors.username ? 'true' : undefined"
                                    :aria-describedby="form.errors.username ? 'username-error' : undefined"
                                />
                                <span class="pointer-events-none absolute inset-y-0 right-0 flex w-11 items-center justify-center text-aubergine-400">
                                    <Icon name="user" class="h-5 w-5" />
                                </span>
                            </div>
                            <p v-if="form.errors.username" id="username-error" class="field-error" role="alert">{{ form.errors.username }}</p>
                        </div>
                        <div>
                            <label for="password" class="label">كلمة المرور</label>
                            <div class="relative">
                                <input
                                    id="password"
                                    v-model="form.password"
                                    :type="show ? 'text' : 'password'"
                                    required
                                    autocomplete="current-password"
                                    dir="ltr"
                                    class="input py-3 pr-11 pl-11 text-right"
                                    :class="{ 'input-error': form.errors.password }"
                                />
                                <span class="pointer-events-none absolute inset-y-0 right-0 flex w-11 items-center justify-center text-aubergine-400">
                                    <Icon name="lock" class="h-5 w-5" />
                                </span>
                                <button
                                    type="button"
                                    class="absolute inset-y-0 left-0 flex w-11 items-center justify-center rounded-xl text-aubergine-400 hover:text-aubergine-700"
                                    :aria-label="show ? 'إخفاء كلمة المرور' : 'إظهار كلمة المرور'"
                                    @click="show = !show"
                                >
                                    <Icon :name="show ? 'eye-off' : 'eye'" class="h-5 w-5" />
                                </button>
                            </div>
                            <p v-if="form.errors.password" class="field-error" role="alert">{{ form.errors.password }}</p>
                        </div>
                        <label class="flex items-center gap-2 text-sm text-aubergine-600">
                            <input v-model="form.remember" type="checkbox" class="h-4 w-4 rounded border-aubergine-300 accent-aubergine-700" />
                            تذكرني على هذا الجهاز
                        </label>
                        <button type="submit" class="btn btn-primary w-full py-3 text-base" :disabled="form.processing">
                            {{ form.processing ? 'جارٍ الدخول…' : 'دخول' }}
                        </button>
                    </form>
                </div>
            </div>
            <p class="px-6 pb-6 text-center text-xs text-aubergine-500">نظام داخلي لفريق البيت الدمشقي · لا تملك حساباً؟ اطلبه من المدير.</p>
        </div>
    </div>
</template>
