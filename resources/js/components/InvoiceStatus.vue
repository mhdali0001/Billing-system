<script setup>
defineProps({ cancelled: { type: Boolean, default: false } });
</script>

<template>
    <span v-if="cancelled" class="badge badge-red"><span class="badge-dot" aria-hidden="true"></span> ملغاة</span>
    <span v-else class="badge badge-green"><span class="badge-dot" aria-hidden="true"></span> فعّالة</span>
</template>
