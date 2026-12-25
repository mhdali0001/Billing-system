<script setup>
import { computed } from 'vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import Icon from '@/components/Icon.vue';
import PageHeader from '@/components/PageHeader.vue';

const page = usePage();
const user = computed(() => page.props.auth.user);

const form = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

function submit() {
    // كلمات المرور لا تبقى في الحقول بعد الإرسال، نجح أو فشل
    form.put(route('account.password.update'), {
        onFinish: () => form.reset(),
    });
}
</script>

<template>
    <Head title="تغيير كلمة المرور" />

    <PageHeader title="تغيير كلمة المرور" :subtitle="`${user.name} · ${user.username}`" />

    <form class="card max-w-lg" @submit.prevent="submit">
        <div class="card-header">
            <h2 class="card-title"><Icon name="lock" /> كلمة مرور جديدة</h2>
        </div>
        <div class="card-body space-y-5">
        <div>
            <label for="current_password" class="label">كلمة المرور الحالية</label>
            <input
                id="current_password"
                v-model="form.current_password"
                type="password"
                required
                autocomplete="current-password"
                dir="ltr"
                class="input text-right"
                :class="{ 'input-error': form.errors.current_password }"
            />
            <p v-if="form.errors.current_password" class="field-error">{{ form.errors.current_password }}</p>
        </div>
        <div>
            <label for="password" class="label">كلمة المرور الجديدة</label>
            <input
                id="password"
                v-model="form.password"
                type="password"
                required
                minlength="6"
                autocomplete="new-password"
                dir="ltr"
                class="input text-right"
                :class="{ 'input-error': form.errors.password }"
            />
            <p v-if="form.errors.password" class="field-error">{{ form.errors.password }}</p>
            <p v-else class="hint">6 أحرف على الأقل.</p>
        </div>
        <div>
            <label for="password_confirmation" class="label">تأكيد كلمة المرور الجديدة</label>
            <input
                id="password_confirmation"
                v-model="form.password_confirmation"
                type="password"
                required
                autocomplete="new-password"
                dir="ltr"
                class="input text-right"
            />
        </div>
        </div>
        <div class="card-footer">
            <button type="submit" class="btn btn-primary" :disabled="form.processing">
                <Icon name="key" class="h-4 w-4" /> تغيير كلمة المرور
            </button>
        </div>
    </form>
</template>
