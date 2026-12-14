<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { ImagePlus, Trash2, TriangleAlert } from '@lucide/vue';
import { computed } from 'vue';
import BalanceIndicator from '@/components/BalanceIndicator.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import MoneyAmount from '@/components/MoneyAmount.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { estimateCharge } from '@/lib/estimate';
import { create, store } from '@/routes/generations';
import type { Option, Pricing, TokenType } from '@/types/pixelforge';

const props = defineProps<{
    pricing: Pricing | null;
    markupPercent: number;
    sizes: Option[];
    qualities: Option[];
    maxPromptLength: number;
    maxReferenceImages: number;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Generate', href: create() }],
    },
});

const page = usePage();

const form = useForm({
    prompt: '',
    size: '1024x1024',
    quality: 'medium',
    reference_images: [] as string[],
});

const filledReferenceImages = computed(
    () => form.reference_images.filter((url) => url.trim() !== '').length,
);

const estimate = computed(() =>
    props.pricing === null
        ? null
        : estimateCharge(
              props.pricing,
              props.markupPercent,
              form.prompt.trim(),
              form.size,
              form.quality,
              filledReferenceImages.value,
          ),
);

const balance = computed(() => BigInt(page.props.auth.balancePico ?? '0'));

const canAfford = computed(
    () =>
        estimate.value !== null &&
        balance.value >= estimate.value.maxChargePico,
);

const promptLength = computed(() => Array.from(form.prompt).length);

const canSubmit = computed(
    () =>
        estimate.value !== null &&
        canAfford.value &&
        form.prompt.trim() !== '' &&
        promptLength.value <= props.maxPromptLength &&
        !form.processing,
);

const tokenLabels: Record<TokenType, string> = {
    input_text_tokens: 'Prompt text',
    input_image_tokens: 'Reference images',
    output_tokens: 'Output image',
    reasoning_tokens: 'Reasoning',
};

function formatTokens(range: { min: number; max: number }): string {
    return range.min === range.max
        ? range.min.toLocaleString()
        : `${range.min.toLocaleString()}–${range.max.toLocaleString()}`;
}

// Errors the server can return that aren't tied to a form field.
const serverErrors = computed(() => form.errors as Record<string, string>);

function referenceImageError(index: number): string | undefined {
    return serverErrors.value[`reference_images.${index}`];
}

function addReferenceImage(): void {
    form.reference_images.push('');
}

function removeReferenceImage(index: number): void {
    form.reference_images.splice(index, 1);
}

function submit(): void {
    form.post(store().url);
}
</script>

<template>
    <Head title="Generate" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                title="Generate an image"
                description="Describe it, pick a size and quality, and see what it will cost before you submit."
            />
            <BalanceIndicator />
        </div>

        <Alert v-if="pricing === null" variant="destructive">
            <TriangleAlert />
            <AlertTitle>Pricing is unavailable</AlertTitle>
            <AlertDescription>
                We couldn't reach Pixelforge to price your image, so generating
                is paused. Reload the page in a moment.
            </AlertDescription>
        </Alert>

        <form
            class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]"
            @submit.prevent="submit"
        >
            <div class="flex flex-col gap-6">
                <div class="grid gap-2">
                    <div class="flex items-baseline justify-between">
                        <Label for="prompt">Prompt</Label>
                        <span
                            class="text-xs tabular-nums"
                            :class="
                                promptLength > maxPromptLength
                                    ? 'text-destructive'
                                    : 'text-muted-foreground'
                            "
                        >
                            {{ promptLength.toLocaleString() }} /
                            {{ maxPromptLength.toLocaleString() }}
                        </span>
                    </div>
                    <textarea
                        id="prompt"
                        v-model="form.prompt"
                        name="prompt"
                        rows="6"
                        required
                        placeholder="A lighthouse on a cliff at dawn, oil painting"
                        :aria-invalid="!!form.errors.prompt"
                        class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive md:text-sm dark:bg-input/30"
                    />
                    <InputError :message="form.errors.prompt" />
                </div>

                <fieldset class="grid gap-2">
                    <legend class="mb-2 text-sm font-medium">Size</legend>
                    <div class="grid gap-2 sm:grid-cols-3">
                        <label
                            v-for="size in sizes"
                            :key="size.value"
                            class="flex cursor-pointer items-center gap-2 rounded-md border px-3 py-2 text-sm has-checked:border-primary has-checked:bg-accent"
                        >
                            <input
                                v-model="form.size"
                                type="radio"
                                name="size"
                                :value="size.value"
                                class="accent-primary"
                            />
                            {{ size.label }}
                        </label>
                    </div>
                    <InputError :message="form.errors.size" />
                </fieldset>

                <fieldset class="grid gap-2">
                    <legend class="mb-2 text-sm font-medium">Quality</legend>
                    <div class="grid gap-2 sm:grid-cols-3">
                        <label
                            v-for="quality in qualities"
                            :key="quality.value"
                            class="flex cursor-pointer items-center gap-2 rounded-md border px-3 py-2 text-sm has-checked:border-primary has-checked:bg-accent"
                        >
                            <input
                                v-model="form.quality"
                                type="radio"
                                name="quality"
                                :value="quality.value"
                                class="accent-primary"
                            />
                            {{ quality.label }}
                        </label>
                    </div>
                    <InputError :message="form.errors.quality" />
                </fieldset>

                <div class="grid gap-2">
                    <Label>Reference images (optional)</Label>
                    <p class="text-sm text-muted-foreground">
                        Public image URLs to guide the style, up to
                        {{ maxReferenceImages }}. Each one adds 765 tokens.
                    </p>
                    <div
                        v-for="(_url, index) in form.reference_images"
                        :key="index"
                        class="grid gap-1"
                    >
                        <div class="flex gap-2">
                            <input
                                v-model="form.reference_images[index]"
                                class="h-9 w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-1 text-base shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm dark:bg-input/30"
                                type="url"
                                placeholder="https://example.com/style.png"
                                :aria-label="'Reference image ' + (index + 1)"
                            />
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                :aria-label="
                                    'Remove reference image ' + (index + 1)
                                "
                                @click="removeReferenceImage(index)"
                            >
                                <Trash2 />
                            </Button>
                        </div>
                        <InputError :message="referenceImageError(index)" />
                    </div>
                    <div>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="
                                form.reference_images.length >=
                                maxReferenceImages
                            "
                            @click="addReferenceImage"
                        >
                            <ImagePlus />
                            Add reference image
                        </Button>
                    </div>
                    <InputError :message="form.errors.reference_images" />
                </div>
            </div>

            <Card class="h-fit lg:sticky lg:top-4">
                <CardHeader>
                    <CardTitle>Estimated cost</CardTitle>
                    <CardDescription>
                        Pixelforge price plus {{ markupPercent }}%. The exact
                        amount is known when the image is ready.
                    </CardDescription>
                </CardHeader>
                <CardContent v-if="estimate" class="flex flex-col gap-4">
                    <p class="text-2xl font-semibold">
                        <MoneyAmount :pico="estimate.minChargePico" />
                        <span class="text-muted-foreground"> – </span>
                        <MoneyAmount :pico="estimate.maxChargePico" />
                    </p>

                    <table class="w-full text-sm">
                        <thead class="sr-only">
                            <tr>
                                <th>Tokens</th>
                                <th>Count</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(range, tokenType) in estimate.tokens"
                                :key="tokenType"
                                class="border-b last:border-0"
                            >
                                <td class="py-1.5 text-muted-foreground">
                                    {{ tokenLabels[tokenType] }}
                                </td>
                                <td class="py-1.5 text-right tabular-nums">
                                    {{ formatTokens(range) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <p class="text-xs text-muted-foreground">
                        We reserve the upper amount from your balance while the
                        image is generated, then charge only what it actually
                        cost. Failed generations are free.
                    </p>

                    <Alert v-if="!canAfford" variant="destructive">
                        <TriangleAlert />
                        <AlertTitle>Not enough credits</AlertTitle>
                        <AlertDescription>
                            This image can cost up to
                            <MoneyAmount :pico="estimate.maxChargePico" />. Buy
                            credits to generate it.
                        </AlertDescription>
                    </Alert>
                    <InputError :message="serverErrors.balance" />
                    <InputError :message="serverErrors.pixelforge" />

                    <Button type="submit" :disabled="!canSubmit">
                        <Spinner v-if="form.processing" />
                        Generate
                    </Button>
                </CardContent>
            </Card>
        </form>
    </div>
</template>
