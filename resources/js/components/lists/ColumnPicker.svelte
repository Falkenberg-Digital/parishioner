<script lang="ts">
    // The columns a reader chooses for themselves (FR-LST-063, ADR-0080 item 13): one dialog with
    // the columns in their order. What the reader keeps is theirs; the list is not changed.
    import { Button } from '@/components/ui/button';
    import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
    import { t } from '@/lib/i18n';
    import { moved } from '@/lib/lists';
    import { keepable } from '@/lib/results';

    let {
        offered,
        shown,
        personal,
        max,
        onapply,
    }: {
        /** The columns a reader may choose. */
        offered: { name: string; label: string }[];
        /** The columns of the result as it is shown. */
        shown: string[];
        /** Whether the result is shown in the reader's own columns. */
        personal: boolean;
        max: number;
        /** Keeps the columns; null takes the reader's choice back. */
        onapply: (columns: string[] | null) => void;
    } = $props();

    const field = 'h-9 rounded-md border border-input bg-background px-3 text-sm';

    let open = $state(false);
    let chosen = $state<string[]>([]);

    const unused = $derived(offered.filter((column) => !chosen.includes(column.name)));

    function begin() {
        // A column that is no longer offered is not carried into the reader's own choice.
        chosen = shown.filter((name) => offered.some((column) => column.name === name));
        open = true;
    }

    function apply(columns: string[] | null) {
        open = false;
        onapply(columns);
    }
</script>

<div class="flex flex-wrap items-center gap-3 text-sm" data-test="personal-columns">
    <Button type="button" variant="outline" size="sm" onclick={begin} data-test="choose-columns">{t('lists.columns.choose')}</Button>
    {#if personal}
        <span class="text-muted-foreground" data-test="columns-personal">{t('lists.columns.own.personal')}</span>
        <Button type="button" variant="ghost" size="sm" onclick={() => apply(null)} data-test="reset-columns">{t('lists.columns.own.reset')}</Button>
    {/if}
</div>

<Dialog {open} onOpenChange={(value: boolean) => (open = value)}>
    <DialogContent class="max-w-lg">
        <DialogTitle>{t('lists.columns.own.title')}</DialogTitle>
        <DialogDescription>{t('lists.columns.own.description', { max })}</DialogDescription>
        <ol class="max-h-96 space-y-2 overflow-y-auto">
            {#each chosen as name, position (position)}
                <li class="flex flex-wrap items-end gap-2" data-test="chosen-column">
                    <label class="grid gap-1 text-sm">
                        <span>{t('lists.columns.attribute', { number: position + 1 })}</span>
                        <select class={field} bind:value={chosen[position]} data-test="chosen-attribute">
                            {#each offered as entry (entry.name)}
                                <option value={entry.name}>{entry.label}</option>
                            {/each}
                        </select>
                    </label>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={position === 0}
                        aria-label={t('lists.columns.up', { number: position + 1 })}
                        onclick={() => (chosen = moved(chosen, position, position - 1))}
                        data-test="chosen-up"
                    >
                        {t('lists.columns.up.short')}
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={position === chosen.length - 1}
                        aria-label={t('lists.columns.down', { number: position + 1 })}
                        onclick={() => (chosen = moved(chosen, position, position + 1))}
                        data-test="chosen-down"
                    >
                        {t('lists.columns.down.short')}
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        aria-label={t('lists.columns.remove', { number: position + 1 })}
                        onclick={() => (chosen = chosen.filter((_, index) => index !== position))}
                        data-test="chosen-remove"
                    >
                        {t('search.row.remove')}
                    </Button>
                </li>
            {/each}
        </ol>
        <div>
            <Button
                type="button"
                variant="outline"
                size="sm"
                disabled={chosen.length >= max || unused.length === 0}
                onclick={() => (chosen = [...chosen, unused[0].name])}
                data-test="add-chosen"
            >
                {t('lists.columns.add')}
            </Button>
        </div>
        {#if !keepable(chosen, max)}
            <p role="alert" class="text-sm text-destructive" data-test="columns-invalid">{t('lists.columns.invalid')}</p>
        {/if}
        <DialogFooter>
            <Button type="button" variant="outline" onclick={() => (open = false)}>{t('common.cancel')}</Button>
            <Button type="button" disabled={!keepable(chosen, max)} onclick={() => apply([...chosen])} data-test="apply-columns">{t('lists.columns.own.apply')}</Button>
        </DialogFooter>
    </DialogContent>
</Dialog>
