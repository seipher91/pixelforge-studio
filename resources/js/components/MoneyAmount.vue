<script setup lang="ts">
import { exactUsd, formatUsd } from '@/lib/money';
import type { Pico } from '@/lib/money';

defineProps<{
    pico: Pico;
}>();
</script>

<template>
    <span class="tabular-nums" :title="exactUsd(pico)">{{
        formatUsd(pico)
    }}</span>
</template>
