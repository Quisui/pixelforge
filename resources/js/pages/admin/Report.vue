<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { report } from '@/routes/admin';
import { exportMethod } from '@/routes/admin/report';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Report', href: report() }] },
});

type Money = {
    generations: number;
    charged_label: string;
    provider_label: string;
    profit_label: string;
};
type Day = Money & {
    date: string;
    reported_label: string | null;
    difference_label: string | null;
    comparison:
        | 'match'
        | 'difference'
        | 'possible midnight shift'
        | 'unavailable';
};
type Person = Money & {
    user_id: number;
    label: string;
    email: string | null;
};
const props = defineProps<{
    range: { start: string; end: string; days: number };
    today: string;
    daily: { rows: Day[]; total: Day };
    users: { rows: Person[]; total: Money };
    usage_available: boolean;
}>();
const form = useForm({ start: props.range.start, end: props.range.end });
const columns: { key: keyof Money; label: string }[] = [
    { key: 'generations', label: 'Generations' },
    { key: 'charged_label', label: 'Charged' },
    { key: 'provider_label', label: 'Provider cost (USD)' },
    { key: 'profit_label', label: 'Profit (USD)' },
];
function apply() {
    form.get(report.url(), { preserveScroll: true });
}
function download(table: 'daily' | 'users') {
    return exportMethod.url({
        query: { start: props.range.start, end: props.range.end, table },
    });
}
</script>

<template>
    <Head title="Report" />
    <div class="workspace-page space-y-8">
        <header class="workspace-heading">
            <div>
                <h1>Report</h1>
                <p>
                    Credit spend, provider costs and profit. All days use UTC.
                </p>
            </div>
        </header>
        <form
            class="flex flex-wrap items-end gap-4 rounded-xl border bg-card p-5 sm:p-8"
            aria-label="Report date range"
            @submit.prevent="apply"
        >
            <div class="grid gap-2">
                <Label for="report-start">Start date (UTC)</Label>
                <Input
                    id="report-start"
                    class="dark:scheme-dark"
                    v-model="form.start"
                    type="date"
                    :max="today"
                    required
                    :aria-invalid="!!form.errors.start"
                    aria-describedby="report-start-error"
                />
                <InputError
                    id="report-start-error"
                    :message="form.errors.start"
                />
            </div>
            <div class="grid gap-2">
                <Label for="report-end">End date (UTC)</Label>
                <Input
                    id="report-end"
                    class="dark:scheme-dark"
                    v-model="form.end"
                    type="date"
                    :max="today"
                    required
                    :aria-invalid="!!form.errors.end"
                    aria-describedby="report-end-error report-range-help"
                />
                <InputError id="report-end-error" :message="form.errors.end" />
            </div>
            <Button type="submit" :disabled="form.processing">{{
                form.processing ? 'Loading…' : 'Apply range'
            }}</Button>
            <p
                id="report-range-help"
                class="basis-full text-sm text-muted-foreground"
            >
                Up to 92 days, inclusive. Only succeeded generations count.
                Charged amounts are what users paid.
            </p>
        </form>
        <p
            v-if="!usage_available"
            role="status"
            class="rounded-xl border bg-card p-5 text-sm"
        >
            Some Pixelforge figures are unavailable. Local totals remain
            available. Try again later to compare provider costs.
        </p>
        <section
            aria-labelledby="daily-title"
            class="min-w-0 rounded-xl border bg-card p-5 sm:p-8"
        >
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                <h2 id="daily-title" class="text-xl">Daily report</h2>
                <Button variant="outline" as-child
                    ><a :href="download('daily')" download
                        >Download daily CSV</a
                    ></Button
                >
            </div>
            <p id="daily-help" class="mb-4 text-sm text-muted-foreground">
                Pixelforge is checked on each request. Difference is Pixelforge
                cost minus local provider cost. A matching range total with
                daily differences may indicate a midnight shift.
            </p>
            <div
                tabindex="0"
                role="region"
                aria-label="Daily report table"
                aria-describedby="daily-help"
                class="overflow-x-auto rounded-md"
            >
                <table class="w-full text-sm">
                    <caption class="pb-4 text-left text-muted-foreground">
                        Daily report, UTC days.
                        {{ range.start }}
                        to
                        {{ range.end
                        }}.
                    </caption>
                    <thead>
                        <tr class="border-b text-right">
                            <th scope="col" class="p-3 text-left">UTC day</th>
                            <th
                                v-for="column in columns"
                                :key="column.key"
                                scope="col"
                                class="p-3"
                            >
                                {{ column.label }}
                            </th>
                            <th scope="col" class="p-3">
                                Pixelforge cost (USD)
                            </th>
                            <th scope="col" class="p-3">Cross-check</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in daily.rows"
                            :key="row.date"
                            class="border-b text-right"
                            :class="{
                                'text-muted-foreground': row.generations === 0,
                            }"
                        >
                            <th
                                scope="row"
                                class="p-3 text-left font-normal whitespace-nowrap"
                            >
                                {{ row.date }}
                            </th>
                            <td
                                v-for="column in columns"
                                :key="column.key"
                                class="p-3 tabular-nums"
                            >
                                {{ row[column.key] }}
                            </td>
                            <td class="p-3 tabular-nums">
                                {{ row.reported_label ?? 'unavailable' }}
                            </td>
                            <td class="p-3 whitespace-nowrap tabular-nums">
                                <span v-if="row.comparison === 'match'"
                                    >✓ match</span
                                >
                                <span
                                    v-else-if="row.comparison === 'unavailable'"
                                    >unavailable</span
                                >
                                <span
                                    v-else
                                    :title="`Differs from Pixelforge by ${row.difference_label} USD`"
                                >
                                    <span class="sr-only"
                                        >Difference (USD): </span
                                    >{{ row.difference_label }}
                                    <span
                                        v-if="
                                            row.comparison ===
                                            'possible midnight shift'
                                        "
                                        class="block text-xs"
                                        >possible midnight shift</span
                                    >
                                </span>
                            </td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr class="text-right font-semibold">
                            <th scope="row" class="p-3 text-left">Total</th>
                            <td
                                v-for="column in columns"
                                :key="column.key"
                                class="p-3 tabular-nums"
                            >
                                {{ daily.total[column.key] }}
                            </td>
                            <td class="p-3 tabular-nums">
                                {{
                                    daily.total.reported_label ?? 'unavailable'
                                }}
                            </td>
                            <td class="p-3 whitespace-nowrap tabular-nums">
                                {{
                                    daily.total.comparison === 'match'
                                        ? '✓ match'
                                        : (daily.total.difference_label ??
                                          'unavailable')
                                }}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>
        <section
            aria-labelledby="users-title"
            class="min-w-0 rounded-xl border bg-card p-5 sm:p-8"
        >
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                <h2 id="users-title" class="text-xl">Per-user report</h2>
                <Button variant="outline" as-child
                    ><a :href="download('users')" download
                        >Download per-user CSV</a
                    ></Button
                >
            </div>
            <p
                v-if="!users.rows.length"
                class="mb-4 text-sm text-muted-foreground"
            >
                No succeeded generations in this range.
            </p>
            <div
                tabindex="0"
                role="region"
                aria-label="Per-user report table"
                class="overflow-x-auto rounded-md"
            >
                <table class="w-full text-sm">
                    <caption class="pb-4 text-left text-muted-foreground">
                        Per-user report. Ordered by charged amount, then user
                        ID.
                    </caption>
                    <thead>
                        <tr class="border-b text-right">
                            <th scope="col" class="min-w-48 p-3 text-left">
                                User
                            </th>
                            <th
                                v-for="column in columns"
                                :key="column.key"
                                scope="col"
                                class="p-3"
                            >
                                {{ column.label }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in users.rows"
                            :key="row.user_id"
                            class="border-b text-right"
                        >
                            <th scope="row" class="p-3 text-left font-normal">
                                <span class="block">{{ row.label }}</span
                                ><span
                                    v-if="row.email"
                                    class="text-xs break-all text-muted-foreground"
                                    >{{ row.email }}</span
                                >
                            </th>
                            <td
                                v-for="column in columns"
                                :key="column.key"
                                class="p-3 tabular-nums"
                            >
                                {{ row[column.key] }}
                            </td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr class="text-right font-semibold">
                            <th scope="row" class="p-3 text-left">Total</th>
                            <td
                                v-for="column in columns"
                                :key="column.key"
                                class="p-3 tabular-nums"
                            >
                                {{ users.total[column.key] }}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>
    </div>
</template>
