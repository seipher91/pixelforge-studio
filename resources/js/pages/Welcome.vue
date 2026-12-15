<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Button } from '@/components/ui/button';
import { login, register } from '@/routes';
import { create } from '@/routes/generations';

withDefaults(
    defineProps<{
        canRegister?: boolean;
    }>(),
    {
        canRegister: true,
    },
);

const features = [
    {
        title: 'Price range upfront',
        body: 'The form shows what an image can cost before you submit. You pay the real Pixelforge cost plus 25%, only when it succeeds.',
    },
    {
        title: 'A ledger that adds up',
        body: 'The maximum is held, then released and settled in integer picodollars. Failed or rejected images are free.',
    },
    {
        title: 'Webhooks you can trust',
        body: 'Signed, deduplicated and queued, with a polling fallback. The admin cost report is reconciled day by day against GET /v1/usage.',
    },
];

const keywords = [
    '[succeed]',
    '[fail]',
    '[blocked]',
    '[overloaded]',
    '[slow]',
    '[duplicate]',
];
</script>

<template>
    <Head title="Welcome" />

    <main
        class="mx-auto flex min-h-screen max-w-4xl flex-col justify-center gap-10 bg-background p-6"
    >
        <header class="flex flex-col items-center gap-4 text-center">
            <AppLogoIcon class="size-12 fill-current" />
            <h1 class="text-3xl font-semibold">{{ $page.props.name }}</h1>
            <p class="max-w-xl text-muted-foreground">
                Generate images with Pixelforge and see the exact cost before
                you submit.
            </p>
            <div class="flex gap-3">
                <Button v-if="$page.props.auth.user" as-child>
                    <Link :href="create()">Open the studio</Link>
                </Button>
                <template v-else>
                    <Button v-if="canRegister" as-child>
                        <Link :href="register()">Register</Link>
                    </Button>
                    <Button variant="outline" as-child>
                        <Link :href="login()">Log in</Link>
                    </Button>
                </template>
            </div>
        </header>

        <ul class="grid gap-4 sm:grid-cols-3">
            <li
                v-for="feature in features"
                :key="feature.title"
                class="rounded-xl border p-4"
            >
                <h2 class="font-medium">{{ feature.title }}</h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ feature.body }}
                </p>
            </li>
        </ul>

        <section class="rounded-xl border p-4 text-sm">
            <h2 class="font-medium">Try it</h2>
            <ol class="mt-2 list-decimal space-y-1 pl-5 text-muted-foreground">
                <li>
                    Register, then press <strong>Buy credits</strong> (a fake $5
                    top-up).
                </li>
                <li>
                    Generate. To see the failure modes, put a keyword in the
                    prompt:
                    <code
                        v-for="keyword in keywords"
                        :key="keyword"
                        class="mx-0.5 rounded bg-muted px-1 py-0.5 font-mono text-xs text-foreground"
                        >{{ keyword }}</code
                    >
                </li>
                <li>
                    Submit four or more at once to see
                    <strong>Waiting for a slot</strong>.
                </li>
                <li>
                    The admin account for the Cost report is in the application
                    form.
                </li>
            </ol>
        </section>
    </main>
</template>
