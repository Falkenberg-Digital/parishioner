import { createInertiaApp, router } from '@inertiajs/svelte';
import AppLayout from '@/layouts/AppLayout.svelte';
import AuthLayout from '@/layouts/AuthLayout.svelte';
import SettingsLayout from '@/layouts/settings/Layout.svelte';
import { initializeFlashToast } from '@/components/ui/sonner';
import { initializeTheme } from '@/lib/theme.svelte';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name.startsWith('dev/'):
            case name.startsWith('print/'):
            case name.startsWith('personal/'):
            case name.startsWith('monitor/'):
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    // The bar's rules are in resources/css/progress.css: an injected <style> breaks the CSP (ADR-0040).
    progress: {
        includeCSS: false,
        showSpinner: false,
    },
});

// The page declares the language it is rendered in, also after a visit that changed it (ADR-0041 item 4).
router.on('success', (event) => {
    document.documentElement.lang = event.detail.page.props.i18n.locale;
});

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();
