<script module lang="ts">
    import { index } from '@/routes/people';

    export const layout = {
        breadcrumbs: [{ title: 'directory.title', href: index() }],
    };
</script>

<script lang="ts">
    // Adding and changing a person, for who holds the directory permission (FR-DIR-001 to FR-DIR-009,
    // ADR-0092). A save that resembles another person goes through and names it (FR-DIR-026).
    import { Form } from '@inertiajs/svelte';
    import DirectoryController from '@/actions/App/Adapters/Http/Directory/DirectoryController';
    import AppHead from '@/components/AppHead.svelte';
    import ContactFields from '@/components/directory/ContactFields.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { ValueMarker } from '@/components/ui/value-marker';
    import type { ContactRow } from '@/lib/directory';
    import { t } from '@/lib/i18n';

    type Draft = {
        id: number;
        number: number;
        given: string;
        family: string;
        abbreviation: string | null;
        colourTag: number | null;
        function: string | null;
        profession: string | null;
        visibility: { listInternally: boolean; listPublicly: boolean; showOnWebsite: boolean };
        archived: boolean;
        groups: number[];
        contact: ContactRow | null;
    };

    let {
        person,
        groups,
        limits,
    }: {
        person: Draft | null;
        groups: { id: number; name: string; path: string; parish: number | null; active: boolean }[];
        limits: { name: number; abbreviation: number; text: number; phone: number; emails: number };
    } = $props();

    const title = $derived(person === null ? t('directory.add') : t('directory.edit', { name: `${person.given} ${person.family}` }));
    const action = $derived(person === null ? DirectoryController.store.form() : DirectoryController.update.form(person.id));
    const visibility = $derived(person?.visibility ?? { listInternally: true, listPublicly: false, showOnWebsite: false });
    const flags = [
        { key: 'listInternally', label: 'directory.flag.list_internally', hint: 'directory.flag.list_internally_hint' },
        { key: 'listPublicly', label: 'directory.flag.list_publicly', hint: 'directory.flag.list_publicly_hint' },
        { key: 'showOnWebsite', label: 'directory.flag.show_on_website', hint: 'directory.flag.show_on_website_hint' },
    ] as const;
    const colours = [1, 2, 3, 4, 5, 6, 7, 8];
    const field = 'h-9 rounded-md border border-input bg-background px-3 text-sm';
</script>

<AppHead {title} />

<div class="max-w-3xl space-y-6 p-4">
    <Heading level={1} {title} description={person === null ? t('directory.add_description') : t('directory.number', { number: person.number })} />

    <Form {...action} class="space-y-8" options={{ preserveScroll: true }}>
        {#snippet children({ errors, processing })}
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid gap-1">
                    <Label for="given">{t('directory.field.given')}</Label>
                    <Input id="given" name="given" required maxlength={limits.name} autocomplete="off" value={person?.given ?? ''} />
                    <InputError message={errors.given} />
                </div>
                <div class="grid gap-1">
                    <Label for="family">{t('directory.field.family')}</Label>
                    <Input id="family" name="family" required maxlength={limits.name} autocomplete="off" value={person?.family ?? ''} />
                    <InputError message={errors.family} />
                </div>
                <div class="grid gap-1">
                    <Label for="abbreviation">{t('directory.column.abbreviation')}</Label>
                    <Input id="abbreviation" name="abbreviation" maxlength={limits.abbreviation} autocomplete="off" value={person?.abbreviation ?? ''} />
                    <InputError message={errors.abbreviation} />
                </div>
                <div class="grid gap-1">
                    <Label for="colourTag">{t('directory.field.colour_tag')}</Label>
                    <select id="colourTag" name="colourTag" class={field} value={person?.colourTag === null || person === null ? '' : String(person.colourTag)}>
                        <option value="">{t('directory.no_colour')}</option>
                        {#each colours as colour (colour)}
                            <option value={String(colour)}>{t('directory.colour', { number: colour })}</option>
                        {/each}
                    </select>
                    <div class="flex flex-wrap gap-2" aria-hidden="true">
                        {#each colours as colour (colour)}<ValueMarker token={colour} label={String(colour)} />{/each}
                    </div>
                    <InputError message={errors.colourTag} />
                </div>
                <div class="grid gap-1">
                    <Label for="function">{t('directory.column.function')}</Label>
                    <Input id="function" name="function" maxlength={limits.text} autocomplete="off" value={person?.function ?? ''} />
                    <InputError message={errors.function} />
                </div>
                <div class="grid gap-1">
                    <Label for="profession">{t('directory.field.profession')}</Label>
                    <Input id="profession" name="profession" maxlength={limits.text} autocomplete="off" value={person?.profession ?? ''} />
                    <InputError message={errors.profession} />
                </div>
            </div>

            <ContactFields contact={person?.contact ?? null} limits={{ phone: limits.phone, emails: limits.emails }} {errors} />

            <fieldset class="space-y-3">
                <legend class="mb-2 text-base font-medium">{t('directory.column.visibility')}</legend>
                {#each flags as flag (flag.key)}
                    <label class="flex items-start gap-2 text-sm">
                        <input type="checkbox" name={flag.key} value="1" checked={visibility[flag.key]} class="mt-1" />
                        <span>{t(flag.label)}<span class="block text-muted-foreground">{t(flag.hint)}</span></span>
                    </label>
                {/each}
            </fieldset>

            <fieldset class="space-y-2" data-test="person-group-choices">
                <legend class="mb-2 text-base font-medium">{t('directory.column.groups')}</legend>
                {#if groups.length === 0}
                    <p class="text-sm text-muted-foreground">{t('directory.no_groups')}</p>
                {/if}
                <div class="grid gap-1 sm:grid-cols-2">
                    {#each groups as group (group.id)}
                        <label class="flex items-start gap-2 text-sm">
                            <input type="checkbox" name="groups[]" value={String(group.id)} checked={person?.groups.includes(group.id) ?? false} class="mt-1" />
                            <span>{group.name}<span class="block text-xs text-muted-foreground">{group.path}</span></span>
                        </label>
                    {/each}
                </div>
                <InputError message={errors.groups} />
            </fieldset>

            {#if person !== null && person.archived}
                <input type="hidden" name="archived" value="1" />
            {/if}

            <Button type="submit" disabled={processing} data-test="save-person">{t('common.save')}</Button>
        {/snippet}
    </Form>
</div>
