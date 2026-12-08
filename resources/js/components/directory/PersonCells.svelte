<script lang="ts">
    // The cells of one person in a directory view; the same columns in every view (FR-DIR-017).
    import { Link, page } from '@inertiajs/svelte';
    import { ValueMarker } from '@/components/ui/value-marker';
    import { phonesOf, telLink, type DirectoryRow } from '@/lib/directory';
    import { t } from '@/lib/i18n';
    import { show } from '@/routes/people';

    let { row, columns }: { row: DirectoryRow; columns: string[] } = $props();

    const href = $derived(`${show(row.id).url}?from=${encodeURIComponent(page.url)}`);
</script>

{#each columns as column (column)}
    <td class="py-2 pr-4">
        {#if column === 'number'}
            {row.number}
        {:else if column === 'name'}
            <Link {href} class="inline-flex min-h-6 items-center font-medium underline-offset-4 hover:underline" data-test="open-person">{row.name}</Link>
            {#if row.colourTag !== null}
                <ValueMarker class="ms-2" token={row.colourTag} label={t('directory.colour', { number: row.colourTag })} />
            {/if}
        {:else if column === 'abbreviation'}
            {row.abbreviation ?? ''}
        {:else if column === 'function'}
            {row.function ?? ''}
        {:else if column === 'groups'}
            {row.groups.join(', ')}
        {:else if column === 'visibility'}
            <span class="text-xs text-muted-foreground">
                {[
                    row.visibility.listInternally ? t('directory.flag.list_internally') : null,
                    row.visibility.listPublicly ? t('directory.flag.list_publicly') : null,
                    row.visibility.showOnWebsite ? t('directory.flag.show_on_website') : null,
                ]
                    .filter((flag) => flag !== null)
                    .join(', ')}
            </span>
        {:else if column === 'phones'}
            {#each phonesOf(row.contact) as phone (phone.kind)}
                <div><a href={telLink(phone.number)} class="inline-flex min-h-6 items-center underline-offset-4 hover:underline">{phone.number}</a> <span class="text-xs text-muted-foreground">{t(`directory.phone.${phone.kind}`)}</span></div>
            {/each}
        {:else if column === 'emails'}
            {#each row.contact?.emails ?? [] as email (email)}
                <div><a href={`mailto:${email}`} class="inline-flex min-h-6 items-center underline-offset-4 hover:underline">{email}</a></div>
            {/each}
        {/if}
    </td>
{/each}
