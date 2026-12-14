<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { ImageOff, Sparkles } from '@lucide/vue';
import { computed, watch } from 'vue';
import BalanceIndicator from '@/components/BalanceIndicator.vue';
import GenerationStatusBadge from '@/components/GenerationStatusBadge.vue';
import Heading from '@/components/Heading.vue';
import MoneyAmount from '@/components/MoneyAmount.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { create, index } from '@/routes/generations';
import type { Generation, Paginated } from '@/types/pixelforge';

const props = defineProps<{
    generations: Paginated<Generation>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'History', href: index() }],
    },
});

// Refresh every 3 seconds, but only while something is still in flight.
const hasInFlight = computed(() =>
    props.generations.data.some((generation) => !generation.is_final),
);

const { start, stop } = usePoll(
    3000,
    { only: ['generations', 'auth'] },
    { autoStart: false },
);

watch(hasInFlight, (inFlight) => (inFlight ? start() : stop()), {
    immediate: true,
});

function waitingMessage(generation: Generation): string {
    if (generation.status === 'queued') {
        return 'Queued at Pixelforge…';
    }

    if (generation.status === 'processing') {
        return 'Generating…';
    }

    switch (generation.last_submit_error) {
        case 'concurrency_limit_exceeded':
            return 'Pixelforge runs 3 images at a time. Waiting for a free slot…';
        case null:
            return 'Sending to Pixelforge…';
        default:
            return `Pixelforge is busy, retrying (attempt ${generation.submit_attempts + 1})…`;
    }
}

function formatDate(iso: string): string {
    return new Date(iso).toLocaleString();
}
</script>

<template>
    <Head title="History" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                title="History"
                description="Every image you asked for, what we estimated and what it actually cost."
            />
            <BalanceIndicator />
        </div>

        <div
            v-if="generations.data.length === 0"
            class="flex flex-col items-center gap-4 rounded-xl border border-dashed p-12 text-center"
        >
            <p class="text-muted-foreground">No images yet.</p>
            <Button as-child>
                <Link :href="create()">
                    <Sparkles />
                    Generate your first image
                </Link>
            </Button>
        </div>

        <ul v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <li
                v-for="generation in generations.data"
                :key="generation.id"
                class="flex flex-col overflow-hidden rounded-xl border bg-card"
            >
                <div
                    class="flex aspect-square items-center justify-center bg-muted"
                >
                    <a
                        v-if="generation.image_url"
                        :href="generation.image_url"
                        target="_blank"
                        rel="noopener"
                        class="size-full"
                    >
                        <img
                            :src="generation.image_url"
                            :alt="generation.prompt"
                            class="size-full object-contain"
                            loading="lazy"
                        />
                    </a>
                    <div
                        v-else-if="generation.image_expired"
                        class="flex flex-col items-center gap-2 p-6 text-center text-sm text-muted-foreground"
                    >
                        <ImageOff class="size-8" />
                        Image expired. Pixelforge keeps images for 24 hours.
                    </div>
                    <div
                        v-else-if="!generation.is_final"
                        class="flex flex-col items-center gap-2 p-6 text-center text-sm text-muted-foreground"
                    >
                        <Spinner class="size-6" />
                        {{ waitingMessage(generation) }}
                    </div>
                    <div
                        v-else
                        class="flex flex-col items-center gap-2 p-6 text-center text-sm text-destructive"
                    >
                        <ImageOff class="size-8" />
                        {{
                            generation.error_message ??
                            'This generation did not produce an image.'
                        }}
                    </div>
                </div>

                <div class="flex flex-1 flex-col gap-3 p-4">
                    <div class="flex flex-wrap items-center gap-2">
                        <GenerationStatusBadge :generation="generation" />
                        <Badge variant="outline">{{ generation.size }}</Badge>
                        <Badge variant="outline">{{
                            generation.quality
                        }}</Badge>
                        <Badge
                            v-if="generation.reference_images.length"
                            variant="outline"
                        >
                            {{ generation.reference_images.length }} ref.
                        </Badge>
                    </div>

                    <p class="line-clamp-3 text-sm" :title="generation.prompt">
                        {{ generation.prompt }}
                    </p>

                    <dl
                        class="mt-auto grid grid-cols-2 gap-x-4 gap-y-1 text-sm"
                    >
                        <dt class="text-muted-foreground">Estimated</dt>
                        <dd class="text-right">
                            <MoneyAmount
                                :pico="generation.estimate_min_charge_pico"
                            />
                            –
                            <MoneyAmount
                                :pico="generation.estimate_max_charge_pico"
                            />
                        </dd>
                        <dt class="text-muted-foreground">Charged</dt>
                        <dd class="text-right font-medium">
                            <template v-if="generation.charged_pico === null">
                                <span class="text-muted-foreground">
                                    pending
                                </span>
                            </template>
                            <template
                                v-else-if="generation.charged_pico === '0'"
                            >
                                Nothing (free)
                            </template>
                            <MoneyAmount
                                v-else
                                :pico="generation.charged_pico"
                            />
                        </dd>
                        <dt class="text-muted-foreground">Created</dt>
                        <dd class="text-right">
                            {{ formatDate(generation.created_at) }}
                        </dd>
                    </dl>
                </div>
            </li>
        </ul>

        <nav
            v-if="generations.meta.last_page > 1"
            class="flex items-center justify-between text-sm"
        >
            <Button
                variant="outline"
                size="sm"
                :disabled="!generations.links.prev"
                as-child
            >
                <Link
                    :href="generations.links.prev ?? ''"
                    :class="{
                        'pointer-events-none opacity-50':
                            !generations.links.prev,
                    }"
                    preserve-scroll
                >
                    Newer
                </Link>
            </Button>
            <span class="text-muted-foreground">
                Page {{ generations.meta.current_page }} of
                {{ generations.meta.last_page }}
            </span>
            <Button variant="outline" size="sm" as-child>
                <Link
                    :href="generations.links.next ?? ''"
                    :class="{
                        'pointer-events-none opacity-50':
                            !generations.links.next,
                    }"
                    preserve-scroll
                >
                    Older
                </Link>
            </Button>
        </nav>
    </div>
</template>
