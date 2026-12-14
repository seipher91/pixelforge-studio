<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import MoneyAmount from '@/components/MoneyAmount.vue';
import { Button } from '@/components/ui/button';
import { store as buyCredits } from '@/routes/credits';

const page = usePage();
</script>

<template>
    <div
        v-if="page.props.auth.balancePico !== null"
        class="flex items-center gap-3 text-sm"
    >
        <span class="text-muted-foreground">
            Balance
            <MoneyAmount
                :pico="page.props.auth.balancePico"
                class="font-medium text-foreground"
            />
        </span>
        <Button variant="outline" size="sm" as-child>
            <Link :href="buyCredits()" as="button" preserve-scroll>
                <Plus />
                Buy credits
            </Link>
        </Button>
    </div>
</template>
