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
</script>

<template>
    <Head title="Welcome" />

    <div
        class="flex min-h-screen flex-col items-center justify-center gap-8 bg-background p-6 text-center"
    >
        <AppLogoIcon class="size-12 fill-current" />
        <div class="flex max-w-xl flex-col gap-3">
            <h1 class="text-3xl font-semibold">{{ $page.props.name }}</h1>
            <p class="text-muted-foreground">
                Generate images with Pixelforge. See the price range before you
                submit, pay exactly what it cost plus 25%, and never pay for a
                failed image.
            </p>
        </div>
        <div class="flex gap-3">
            <Button v-if="$page.props.auth.user" as-child>
                <Link :href="create()">Open the studio</Link>
            </Button>
            <template v-else>
                <Button as-child>
                    <Link :href="login()">Log in</Link>
                </Button>
                <Button v-if="canRegister" variant="outline" as-child>
                    <Link :href="register()">Register</Link>
                </Button>
            </template>
        </div>
    </div>
</template>
