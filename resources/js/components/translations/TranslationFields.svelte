<script lang="ts">
    import InputError from '@/components/InputError.svelte';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { t } from '@/lib/i18n';
    import type { Translations } from '@/lib/translations';
    import { translated } from '@/lib/translations';

    // Optional names per enabled language for a user-entered text (ADR-0060 item 6): none is required,
    // each shows the original as its placeholder, and an outdated one is marked.
    let {
        id,
        locales,
        translations,
        original,
        maxlength,
        errors = {},
        summary,
        hint,
    }: {
        id: string;
        locales: string[];
        translations: Translations;
        original: string;
        maxlength: number;
        errors?: Record<string, string | undefined>;
        /** Said instead of the texts for names, when the fields are not names. */
        summary?: string;
        hint?: string;
    } = $props();
</script>

<details class="w-full text-sm" data-test="translations">
    <summary class="cursor-pointer py-1 text-muted-foreground">
        {summary ??
            t('translations.summary', {
                count: String(translated(translations, locales)),
            })}
    </summary>
    <p class="py-1 text-muted-foreground">{hint ?? t('translations.hint')}</p>
    <div class="grid gap-3 py-2 sm:grid-cols-2">
        {#each locales as locale (locale)}
            {@const translation = translations[locale]}
            <div class="grid gap-1">
                <Label for={`${id}-${locale}`}>{t(`language.${locale}`)}</Label>
                <Input
                    id={`${id}-${locale}`}
                    name={`translations[${locale}]`}
                    value={translation?.text ?? ''}
                    placeholder={original}
                    {maxlength}
                    autocomplete="off"
                    lang={locale}
                />
                {#if translation !== undefined && !translation.current}
                    <StatusBadge label={t('translations.outdated')} tone="warning" />
                {/if}
                {#if translation?.source === 'machine'}
                    <p class="text-muted-foreground">{t('translations.machine')}</p>
                {/if}
                <InputError message={errors[`translations.${locale}`]} />
            </div>
        {/each}
    </div>
</details>
