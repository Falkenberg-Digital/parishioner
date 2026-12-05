// B8 and U2: frontend layering. lib imports no Svelte component; components/ui imports lib and the
// headless library; components import components/ui and lib; pages import everything but other
// pages. Only components/ui imports the headless component library and the icon library.
/** @type {import('dependency-cruiser').IConfiguration} */
module.exports = {
    forbidden: [
        {
            name: 'no-circular',
            severity: 'error',
            from: {},
            to: { circular: true },
        },
        {
            name: 'lib-imports-no-component',
            severity: 'error',
            from: { path: '^resources/js/lib/' },
            to: { path: '\\.svelte$' },
        },
        {
            name: 'lib-imports-no-ui-layer',
            severity: 'error',
            from: { path: '^resources/js/lib/' },
            to: { path: '^resources/js/(components|layouts|pages)/' },
        },
        {
            name: 'ui-imports-only-lib-and-headless',
            severity: 'error',
            from: { path: '^resources/js/components/ui/' },
            to: {
                path: '^resources/js/(components/(?!ui/)|layouts|pages)/',
            },
        },
        {
            name: 'components-import-no-pages-or-layouts',
            severity: 'error',
            from: { path: '^resources/js/components/' },
            to: { path: '^resources/js/(pages|layouts)/' },
        },
        {
            name: 'pages-import-no-other-page',
            severity: 'error',
            from: { path: '^resources/js/pages/' },
            to: { path: '^resources/js/pages/' },
        },
        {
            name: 'only-ui-imports-headless-and-icons',
            severity: 'error',
            from: { pathNot: '^resources/js/components/ui/|\\.test\\.ts$' },
            to: {
                path: 'node_modules/(bits-ui|@lucide|lucide|vaul-svelte|paneforge|svelte-sonner)',
            },
        },
    ],
    options: {
        doNotFollow: { path: 'node_modules' },
        tsPreCompilationDeps: true,
        tsConfig: { fileName: 'tsconfig.json' },
        exclude: { path: '^resources/js/(actions|routes|wayfinder)/' },
        enhancedResolveOptions: {
            exportsFields: ['exports'],
            conditionNames: ['import', 'require', 'node', 'default', 'svelte'],
            extensions: ['.ts', '.js', '.svelte'],
        },
    },
};
