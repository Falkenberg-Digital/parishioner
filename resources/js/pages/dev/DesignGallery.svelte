<script lang="ts">
    import AppHead from '@/components/AppHead.svelte';
    import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
    import { Avatar, AvatarFallback } from '@/components/ui/avatar';
    import { Badge } from '@/components/ui/badge';
    import { Button } from '@/components/ui/button';
    import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
    import { Checkbox } from '@/components/ui/checkbox';
    import { Input } from '@/components/ui/input';
    import { Label } from '@/components/ui/label';
    import { Logo } from '@/components/ui/logo';
    import { Select, SelectContent, SelectItem, SelectTrigger } from '@/components/ui/select';
    import { Separator } from '@/components/ui/separator';
    import { Skeleton } from '@/components/ui/skeleton';
    import { Spinner } from '@/components/ui/spinner';
    import { StatusBadge } from '@/components/ui/status-badge';
    import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
    import { t } from '@/lib/i18n';
    import { getInitials } from '@/lib/initials';

    // The design gallery (U6): every ui component in light and dark, for review and for the
    // e2e accessibility check. Served only in the local and testing environments.
    const buttonVariants = ['default', 'secondary', 'destructive', 'outline', 'ghost', 'link'] as const;
    const badgeVariants = ['default', 'secondary', 'destructive', 'outline'] as const;
    const statuses = [
        { key: 'status.planned', tone: 'info' },
        { key: 'status.confirmed', tone: 'success' },
        { key: 'status.conflict', tone: 'warning' },
        { key: 'status.cancelled', tone: 'danger' },
    ] as const;
    const themes = [
        { id: 'light', className: '', title: 'gallery.theme_light' },
        { id: 'dark', className: 'dark', title: 'gallery.theme_dark' },
    ] as const;
    let selected = $state('one');
</script>

<AppHead title={t('gallery.title')} />

<TooltipProvider>
    <main class="grid gap-6 p-6 lg:grid-cols-2">
        <header class="lg:col-span-2">
            <h1 class="text-2xl font-semibold">{t('gallery.title')}</h1>
            <p class="text-muted-foreground">{t('gallery.description')}</p>
        </header>
        {#each themes as theme (theme.id)}
            <section
                class="{theme.className} flex flex-col gap-6 rounded-xl border bg-background p-6 text-foreground"
                data-theme={theme.id}
                aria-labelledby="theme-{theme.id}"
            >
                <h2 id="theme-{theme.id}" class="text-xl font-semibold">{t(theme.title)}</h2>

                <div class="flex flex-col gap-3">
                    <h3 class="font-medium">{t('gallery.section.buttons')}</h3>
                    <div class="flex flex-wrap gap-2">
                        {#each buttonVariants as variant (variant)}
                            <Button {variant}>{t(`gallery.variant.${variant}`)}</Button>
                        {/each}
                        <Button disabled>{t('gallery.variant.default')}</Button>
                    </div>
                </div>

                <div class="flex flex-col gap-3">
                    <h3 class="font-medium">{t('gallery.section.badges')}</h3>
                    <div class="flex flex-wrap gap-2">
                        {#each badgeVariants as variant (variant)}
                            <Badge {variant}>{t(`gallery.variant.${variant}`)}</Badge>
                        {/each}
                    </div>
                    <div class="flex flex-wrap gap-2">
                        {#each statuses as status (status.key)}
                            <StatusBadge label={t(status.key)} tone={status.tone} />
                        {/each}
                    </div>
                </div>

                <div class="flex flex-col gap-3">
                    <h3 class="font-medium">{t('gallery.section.fields')}</h3>
                    <div class="grid gap-2">
                        <Label for="gallery-input-{theme.id}">{t('gallery.sample.label')}</Label>
                        <Input id="gallery-input-{theme.id}" placeholder={t('gallery.sample.placeholder')} />
                    </div>
                    <div class="flex items-center gap-2">
                        <Checkbox id="gallery-check-{theme.id}" />
                        <Label for="gallery-check-{theme.id}">{t('gallery.sample.check')}</Label>
                    </div>
                    <Select type="single" bind:value={selected}>
                        <SelectTrigger class="w-48" aria-label={t('gallery.sample.select')}>
                            {selected === 'one' ? t('gallery.sample.option_one') : t('gallery.sample.option_two')}
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="one" label={t('gallery.sample.option_one')} />
                            <SelectItem value="two" label={t('gallery.sample.option_two')} />
                        </SelectContent>
                    </Select>
                </div>

                <div class="flex flex-col gap-3">
                    <h3 class="font-medium">{t('gallery.section.feedback')}</h3>
                    <Alert>
                        <AlertTitle>{t('gallery.sample.title')}</AlertTitle>
                        <AlertDescription>{t('gallery.sample.text')}</AlertDescription>
                    </Alert>
                    <Alert variant="destructive">
                        <AlertTitle>{t('gallery.variant.destructive')}</AlertTitle>
                        <AlertDescription>{t('gallery.sample.text')}</AlertDescription>
                    </Alert>
                    <div class="flex items-center gap-3">
                        <Spinner aria-hidden="true" />
                        <Skeleton class="h-4 w-32" />
                        <Tooltip>
                            <TooltipTrigger>
                                {#snippet child({ props })}
                                    <Button variant="outline" {...props}>{t('gallery.sample.open')}</Button>
                                {/snippet}
                            </TooltipTrigger>
                            <TooltipContent>{t('gallery.sample.tooltip')}</TooltipContent>
                        </Tooltip>
                    </div>
                </div>

                <div class="flex flex-col gap-3">
                    <h3 class="font-medium">{t('gallery.section.logo')}</h3>
                    <div class="flex items-end gap-4 rounded-md bg-sidebar p-3">
                        <Logo class="size-4" />
                        <Logo class="size-6" />
                        <Logo class="size-9" />
                        <Logo class="size-16" label={t('gallery.section.logo')} />
                    </div>
                </div>

                <div class="flex flex-col gap-3">
                    <h3 class="font-medium">{t('gallery.section.layout')}</h3>
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('gallery.sample.title')}</CardTitle>
                            <CardDescription>{t('gallery.sample.text')}</CardDescription>
                        </CardHeader>
                        <CardContent class="flex items-center gap-3">
                            <Avatar>
                                <AvatarFallback>{getInitials(t('gallery.sample.user'))}</AvatarFallback>
                            </Avatar>
                            <span>{t('gallery.sample.user')}</span>
                        </CardContent>
                    </Card>
                    <Separator />
                </div>
            </section>
        {/each}
    </main>
</TooltipProvider>
