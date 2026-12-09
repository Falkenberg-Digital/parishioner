<script module lang="ts">
    import { edit } from '@/routes/export-profiles';

    export const layout = {
        breadcrumbs: [{ title: 'settings.nav.export_profiles', href: edit() }],
    };
</script>

<script lang="ts">
    // The account's export profiles (FR-USR-018, FR-USR-019, INT-EXP-025, ADR-0102 item 1, ADR-0103
    // item 11): a name, the calendar feed format and, if wanted, the options of a file export; the
    // default profile decides the format a new feed starts with and fills the export form.
    import { router } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Heading from '@/components/Heading.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { t } from '@/lib/i18n';
    import { destroy, store, update } from '@/routes/export-profiles';

    type File = { format: string; columns: string; rows: number | null; paper: string; landscape: boolean; long_names: boolean; buildings: boolean; end_columns: boolean };
    type Profile = { id: number; name: string; format: string; isDefault: boolean; file: Partial<File> };

    let { profiles, formats, fileFormats, papers }: { profiles: Profile[]; formats: string[]; fileFormats: string[]; papers: string[] } = $props();

    const blank = (): File => ({ format: 'pdf', columns: 'shown', rows: null, paper: 'a4', landscape: false, long_names: false, buildings: false, end_columns: false });

    const field = 'h-9 rounded-md border border-input bg-background px-3 text-sm';

    let open = $state(false);
    let editing = $state<number | null>(null);
    let name = $state('');
    let format = $state('ical_standard');
    let isDefault = $state(false);
    let withFile = $state(false);
    let file = $state<File>(blank());
    let errors = $state<Record<string, string>>({});

    function begin(profile: Profile | null) {
        errors = {};
        editing = profile?.id ?? null;
        name = profile?.name ?? '';
        format = profile?.format ?? 'ical_standard';
        isDefault = profile?.isDefault ?? profiles.length === 0;
        withFile = profile !== null && profile.file.format !== undefined;
        file = { ...blank(), ...profile?.file };
        open = true;
    }

    function save() {
        const data = { name, format, default: isDefault, ...(withFile ? { file: { ...file, rows: file.rows === null || String(file.rows) === '' ? null : file.rows } } : {}) };
        const options = { preserveScroll: true, onSuccess: () => (open = false), onError: (refused: Record<string, string>) => (errors = refused) };
        if (editing === null) {
            router.post(store().url, data, options);
        } else {
            router.put(update(editing).url, data, options);
        }
    }
</script>

<AppHead title={t('settings.nav.export_profiles')} />

<h1 class="sr-only">{t('settings.nav.export_profiles')}</h1>

<div class="space-y-6">
    <Heading variant="small" title={t('settings.nav.export_profiles')} description={t('export_profiles.description')} />

    <Button type="button" onclick={() => begin(null)} data-test="add-profile">{t('export_profiles.add')}</Button>

    {#if profiles.length === 0}
        <p class="text-sm text-muted-foreground" data-test="no-profiles">{t('export_profiles.none')}</p>
    {:else}
        <ul class="divide-y divide-border rounded-lg border border-border">
            {#each profiles as profile (profile.id)}
                <li class="flex flex-wrap items-center justify-between gap-4 p-4" data-test="profile">
                    <div class="min-w-0 space-y-1 text-sm">
                        <p class="flex flex-wrap items-center gap-2 font-medium">
                            <span class="truncate">{profile.name}</span>
                            {#if profile.isDefault}
                                <StatusBadge label={t('export_profiles.default')} tone="info" />
                            {/if}
                        </p>
                        <p class="text-muted-foreground">{t(`feeds.format.${profile.format}`)}</p>
                        <p class="text-muted-foreground" data-test="profile-file">{profile.file.format === undefined ? t('export_profiles.file_none') : t(`exports.formats.${profile.file.format}`)}</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <Button variant="outline" size="sm" onclick={() => begin(profile)} data-test="edit-profile">{t('common.edit')}</Button>
                        <Button
                            variant="destructive"
                            size="sm"
                            aria-label={t('export_profiles.delete_named', { name: profile.name })}
                            onclick={() => router.delete(destroy(profile.id).url, { preserveScroll: true })}
                            data-test="delete-profile"
                        >
                            {t('export_profiles.delete')}
                        </Button>
                    </div>
                </li>
            {/each}
        </ul>
    {/if}
</div>

<Dialog {open} onOpenChange={(value: boolean) => (open = value)}>
    <DialogContent class="max-h-screen max-w-md overflow-y-auto">
        <DialogTitle>{editing === null ? t('export_profiles.add') : t('export_profiles.edit')}</DialogTitle>
        <DialogDescription>{t('export_profiles.dialog')}</DialogDescription>
        <form
            class="space-y-4"
            onsubmit={(event) => {
                event.preventDefault();
                save();
            }}
        >
            <label class="grid gap-1 text-sm">
                <span>{t('export_profiles.name')}</span>
                <input class={field} bind:value={name} required maxlength="100" data-test="profile-name" />
            </label>
            <InputError message={errors.name} />
            <label class="grid gap-1 text-sm">
                <span>{t('feeds.format')}</span>
                <select class={field} bind:value={format} data-test="profile-format">
                    {#each formats as offered (offered)}
                        <option value={offered}>{t(`feeds.format.${offered}`)}</option>
                    {/each}
                </select>
            </label>
            <InputError message={errors.format} />
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" class="size-4 accent-primary" bind:checked={withFile} data-test="profile-with-file" />
                {t('export_profiles.with_file')}
            </label>
            {#if withFile}
                <fieldset class="grid gap-3 rounded-lg border border-border p-3">
                    <legend class="px-1 text-sm font-medium">{t('export_profiles.file')}</legend>
                    <label class="grid gap-1 text-sm">
                        <span>{t('export_profiles.file_format')}</span>
                        <select class={field} bind:value={file.format} data-test="profile-file-format">
                            {#each fileFormats as offered (offered)}
                                <option value={offered}>{t(`exports.formats.${offered}`)}</option>
                            {/each}
                        </select>
                    </label>
                    <InputError message={errors['file.format']} />
                    <div class="flex flex-wrap gap-3">
                        <label class="grid gap-1 text-sm">
                            <span>{t('exports.paper')}</span>
                            <select class={field} bind:value={file.paper} data-test="profile-paper">
                                {#each papers as paper (paper)}
                                    <option value={paper}>{t(`exports.papers.${paper}`)}</option>
                                {/each}
                            </select>
                        </label>
                        <label class="grid gap-1 text-sm">
                            <span>{t('exports.orientation')}</span>
                            <select class={field} bind:value={file.landscape} data-test="profile-landscape">
                                <option value={false}>{t('exports.portrait')}</option>
                                <option value={true}>{t('exports.landscape')}</option>
                            </select>
                        </label>
                    </div>
                    <label class="grid gap-1 text-sm">
                        <span>{t('export_profiles.rows')}</span>
                        <input class={field} type="number" min="1" bind:value={file.rows} data-test="profile-rows" />
                    </label>
                    <InputError message={errors['file.rows']} />
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" class="size-4 accent-primary" checked={file.columns === 'all'} onchange={(event) => (file.columns = event.currentTarget.checked ? 'all' : 'shown')} />
                        {t('exports.columns_all')}
                    </label>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" class="size-4 accent-primary" bind:checked={file.end_columns} /> {t('exports.end_columns')}</label>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" class="size-4 accent-primary" bind:checked={file.long_names} /> {t('exports.long_names')}</label>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" class="size-4 accent-primary" bind:checked={file.buildings} /> {t('exports.buildings')}</label>
                </fieldset>
            {/if}
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" class="size-4 accent-primary" bind:checked={isDefault} data-test="profile-default" />
                {t('export_profiles.make_default')}
            </label>
            <DialogFooter>
                <Button type="button" variant="outline" onclick={() => (open = false)}>{t('common.cancel')}</Button>
                <Button type="submit" data-test="save-profile">{t('common.save')}</Button>
            </DialogFooter>
        </form>
    </DialogContent>
</Dialog>
