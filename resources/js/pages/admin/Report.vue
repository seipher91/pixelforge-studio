<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { CircleCheck, TriangleAlert } from '@lucide/vue';
import { reactive } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import MoneyAmount from '@/components/MoneyAmount.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { report } from '@/routes/admin';

type Totals = {
    generations: number;
    charged_pico: string;
    provider_cost_pico: string;
    profit_pico: string;
};

type Day = Totals & {
    date: string;
    pixelforge_generations: number | null;
    pixelforge_cost_pico: string | null;
    difference_pico: string | null;
};

type UserDay = Totals & {
    date: string;
    user: { id: number; name: string; email: string } | null;
};

const props = defineProps<{
    startDate: string;
    endDate: string;
    maxDays: number;
    days: Day[];
    users: UserDay[];
    totals: Totals;
    pixelforgeError: string | null;
    errors?: Record<string, string>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Cost report', href: report() }],
    },
});

const range = reactive({
    start_date: props.startDate,
    end_date: props.endDate,
});

function applyRange(): void {
    router.get(report().url, range, { preserveScroll: true });
}

const mismatchedDays = props.days.filter(
    (day) => day.difference_pico !== null && day.difference_pico !== '0',
).length;
</script>

<template>
    <Head title="Cost report" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <Heading
            title="Cost report"
            description="Credits spent, Pixelforge cost and profit per UTC day, counted on the day each generation completed, the same way Pixelforge bills."
        />

        <form
            class="flex flex-wrap items-end gap-3"
            @submit.prevent="applyRange"
        >
            <div class="grid gap-1">
                <Label for="start_date">From (UTC)</Label>
                <input
                    id="start_date"
                    v-model="range.start_date"
                    type="date"
                    class="h-9 rounded-md border border-input bg-transparent px-3 text-sm"
                />
            </div>
            <div class="grid gap-1">
                <Label for="end_date">To (UTC)</Label>
                <input
                    id="end_date"
                    v-model="range.end_date"
                    type="date"
                    class="h-9 rounded-md border border-input bg-transparent px-3 text-sm"
                />
            </div>
            <Button type="submit" variant="outline">Show</Button>
            <span class="text-sm text-muted-foreground">
                At most {{ maxDays }} days.
            </span>
            <InputError class="w-full" :message="errors?.end_date" />
        </form>

        <Alert v-if="pixelforgeError" variant="destructive">
            <TriangleAlert />
            <AlertTitle>Could not reconcile</AlertTitle>
            <AlertDescription>{{ pixelforgeError }}</AlertDescription>
        </Alert>
        <Alert v-else-if="mismatchedDays > 0" variant="destructive">
            <TriangleAlert />
            <AlertTitle>
                {{ mismatchedDays }} day(s) don't match Pixelforge
            </AlertTitle>
            <AlertDescription>
                Usually a generation that finished at Pixelforge but hasn't
                reached us yet; the poller picks it up within a couple of
                minutes.
            </AlertDescription>
        </Alert>
        <Alert v-else>
            <CircleCheck />
            <AlertTitle>Matches Pixelforge exactly</AlertTitle>
            <AlertDescription>
                Our provider cost equals GET /v1/usage for every day in this
                range, to the nanodollar.
            </AlertDescription>
        </Alert>

        <dl class="grid gap-4 sm:grid-cols-4">
            <div class="rounded-xl border p-4">
                <dt class="text-sm text-muted-foreground">Generations</dt>
                <dd class="text-2xl font-semibold">{{ totals.generations }}</dd>
            </div>
            <div class="rounded-xl border p-4">
                <dt class="text-sm text-muted-foreground">Credits spent</dt>
                <dd class="text-2xl font-semibold">
                    <MoneyAmount :pico="totals.charged_pico" />
                </dd>
            </div>
            <div class="rounded-xl border p-4">
                <dt class="text-sm text-muted-foreground">Pixelforge cost</dt>
                <dd class="text-2xl font-semibold">
                    <MoneyAmount :pico="totals.provider_cost_pico" />
                </dd>
            </div>
            <div class="rounded-xl border p-4">
                <dt class="text-sm text-muted-foreground">Profit</dt>
                <dd class="text-2xl font-semibold">
                    <MoneyAmount :pico="totals.profit_pico" />
                </dd>
            </div>
        </dl>

        <section class="flex flex-col gap-2">
            <h2 class="font-medium">Per day</h2>
            <div class="overflow-x-auto rounded-xl border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left">
                        <tr>
                            <th class="px-3 py-2">Date (UTC)</th>
                            <th class="px-3 py-2 text-right">Generations</th>
                            <th class="px-3 py-2 text-right">Credits spent</th>
                            <th class="px-3 py-2 text-right">
                                Pixelforge cost
                            </th>
                            <th class="px-3 py-2 text-right">Profit</th>
                            <th class="px-3 py-2 text-right">
                                Pixelforge says
                            </th>
                            <th class="px-3 py-2 text-right">Difference</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="day in days"
                            :key="day.date"
                            class="border-t"
                            :class="{
                                'bg-destructive/10':
                                    day.difference_pico !== null &&
                                    day.difference_pico !== '0',
                            }"
                        >
                            <td class="px-3 py-2">{{ day.date }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">
                                {{ day.generations }}
                            </td>
                            <td class="px-3 py-2 text-right">
                                <MoneyAmount :pico="day.charged_pico" />
                            </td>
                            <td class="px-3 py-2 text-right">
                                <MoneyAmount :pico="day.provider_cost_pico" />
                            </td>
                            <td class="px-3 py-2 text-right">
                                <MoneyAmount :pico="day.profit_pico" />
                            </td>
                            <td class="px-3 py-2 text-right">
                                <MoneyAmount
                                    v-if="day.pixelforge_cost_pico !== null"
                                    :pico="day.pixelforge_cost_pico"
                                />
                                <span v-else class="text-muted-foreground"
                                    >n/a</span
                                >
                            </td>
                            <td class="px-3 py-2 text-right">
                                <span
                                    v-if="day.difference_pico === '0'"
                                    class="text-muted-foreground"
                                    >0</span
                                >
                                <MoneyAmount
                                    v-else-if="day.difference_pico !== null"
                                    :pico="day.difference_pico"
                                    class="font-medium text-destructive"
                                />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="flex flex-col gap-2">
            <h2 class="font-medium">Per user and day</h2>
            <p v-if="users.length === 0" class="text-sm text-muted-foreground">
                No completed generations in this range.
            </p>
            <div v-else class="overflow-x-auto rounded-xl border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left">
                        <tr>
                            <th class="px-3 py-2">Date (UTC)</th>
                            <th class="px-3 py-2">User</th>
                            <th class="px-3 py-2 text-right">Generations</th>
                            <th class="px-3 py-2 text-right">Credits spent</th>
                            <th class="px-3 py-2 text-right">
                                Pixelforge cost
                            </th>
                            <th class="px-3 py-2 text-right">Profit</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in users"
                            :key="`${row.date}-${row.user?.id ?? 'deleted'}`"
                            class="border-t"
                        >
                            <td class="px-3 py-2">{{ row.date }}</td>
                            <td class="px-3 py-2">
                                <template v-if="row.user">
                                    {{ row.user.name }}
                                    <span class="text-muted-foreground">
                                        {{ row.user.email }}
                                    </span>
                                </template>
                                <span v-else class="text-muted-foreground">
                                    Deleted user
                                </span>
                            </td>
                            <td class="px-3 py-2 text-right tabular-nums">
                                {{ row.generations }}
                            </td>
                            <td class="px-3 py-2 text-right">
                                <MoneyAmount :pico="row.charged_pico" />
                            </td>
                            <td class="px-3 py-2 text-right">
                                <MoneyAmount :pico="row.provider_cost_pico" />
                            </td>
                            <td class="px-3 py-2 text-right">
                                <MoneyAmount :pico="row.profit_pico" />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
