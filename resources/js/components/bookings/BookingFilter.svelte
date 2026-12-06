<script lang="ts">
    // The filter of the booking list (ADR-0064): every criterion states the kinds it applies to
    // (FR-BKG-032 criterion 3); the chosen values go to the address of the list.
    import { Button } from '@/components/ui/button';
    import { t } from '@/lib/i18n';

    type Criterion = {
        name: string;
        kinds: string[];
        options: { value: string; label: string }[];
    };

    let {
        criteria,
        filter,
        refusal = null,
        onapply,
    }: {
        criteria: Criterion[];
        filter: Record<string, string[]>;
        refusal?: { criterion: string; kinds: string[] } | null;
        onapply: (filter: Record<string, string[]>) => void;
    } = $props();

    const active = $derived(Object.keys(filter).length > 0);

    function kinds(names: string[]): string {
        return names.map((kind) => t(`bookings.kind.${kind}`)).join(', ');
    }

    function apply(event: SubmitEvent) {
        event.preventDefault();
        const data = new FormData(event.currentTarget as HTMLFormElement);
        const chosen: Record<string, string[]> = {};

        for (const criterion of criteria) {
            const values = data.getAll(criterion.name).map(String);

            if (values.length > 0) {
                chosen[criterion.name] = values;
            }
        }

        onapply(chosen);
    }
</script>

<details class="rounded-lg border border-border" open={active}>
    <summary class="min-h-6 cursor-pointer p-4 text-sm font-medium">
        {t('bookings.filter.title')}
    </summary>
    <form class="space-y-4 border-t border-border p-4" onsubmit={apply} data-test="booking-filter">
        {#if refusal !== null}
            <p role="alert" class="text-sm text-destructive" data-test="filter-refusal">
                {t('bookings.filter.refused', {
                    criterion: t(`bookings.filter.criterion.${refusal.criterion}`),
                    kinds: kinds(refusal.kinds),
                })}
            </p>
        {/if}
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {#each criteria as criterion (criterion.name)}
                {#if criterion.options.length > 0}
                    <fieldset class="space-y-1" data-test={`criterion-${criterion.name}`}>
                        <legend class="text-sm font-medium">
                            {t(`bookings.filter.criterion.${criterion.name}`)}
                        </legend>
                        <p class="text-xs text-muted-foreground">
                            {t('bookings.filter.applies_to', { kinds: kinds(criterion.kinds) })}
                        </p>
                        <div class="max-h-40 space-y-1 overflow-y-auto">
                            {#each criterion.options as option (option.value)}
                                <label class="flex min-h-6 items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        name={criterion.name}
                                        value={option.value}
                                        checked={(filter[criterion.name] ?? []).includes(option.value)}
                                    />
                                    {option.label}
                                </label>
                            {/each}
                        </div>
                    </fieldset>
                {/if}
            {/each}
        </div>
        <div class="flex flex-wrap gap-2">
            <Button type="submit" data-test="apply-filter">{t('bookings.filter.apply')}</Button>
            {#if active}
                <Button type="button" variant="outline" onclick={() => onapply({})} data-test="clear-filter">
                    {t('bookings.filter.clear')}
                </Button>
            {/if}
        </div>
    </form>
</details>
