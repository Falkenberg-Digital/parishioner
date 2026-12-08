{{-- The error page of ADR-0040 item 5: server-rendered, because a failure can come before Inertia's middleware. A page may name its own title and text keys (FR-CAL-058). --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <title>{{ __($title ?? "errors.{$status}.title") }}</title>
        @vite(['resources/css/app.css'])
    </head>
    <body class="bg-background font-sans text-foreground antialiased">
        <main class="mx-auto flex min-h-screen max-w-xl flex-col justify-center gap-4 p-6">
            <p class="text-sm text-muted-foreground">{{ __('errors.status', ['status' => $status]) }}</p>
            <h1 class="text-2xl font-semibold">{{ __($title ?? "errors.{$status}.title") }}</h1>
            <p>{{ __($text ?? "errors.{$status}.text") }}</p>
            @if (in_array($status, [500, 503], true))
                <p class="text-sm text-muted-foreground" data-test="correlation">
                    {{ __('errors.correlation', ['id' => \App\Platform\Http\Correlate::of(app(\Illuminate\Log\Context\Repository::class))]) }}
                </p>
            @endif
            <p><a class="underline underline-offset-4" href="/">{{ __('errors.home') }}</a></p>
        </main>
    </body>
</html>
