<script setup lang="ts">
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Spinner } from '@/components/ui/spinner';
import type { Generation } from '@/types/pixelforge';

const props = defineProps<{
    generation: Generation;
}>();

const label = computed(() => {
    switch (props.generation.status) {
        case 'pending_submit':
            return props.generation.last_submit_error ===
                'concurrency_limit_exceeded'
                ? 'Waiting for a slot'
                : 'Submitting';
        case 'submit_failed':
            return 'Not submitted';
        case 'queued':
            return 'Queued';
        case 'processing':
            return 'Processing';
        case 'succeeded':
            return 'Succeeded';
        case 'failed':
            return 'Failed';
        default:
            return props.generation.status;
    }
});

const variant = computed(() => {
    switch (props.generation.status) {
        case 'succeeded':
            return 'default';
        case 'failed':
        case 'submit_failed':
            return 'destructive';
        default:
            return 'secondary';
    }
});
</script>

<template>
    <Badge :variant="variant">
        <Spinner v-if="!generation.is_final" />
        {{ label }}
    </Badge>
</template>
