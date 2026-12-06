<script lang="ts">
    // Test fixture: renders every variant of this component for dropdown-menu.test.ts.
    import {
        DropdownMenu,
        DropdownMenuContent,
        DropdownMenuGroup,
        DropdownMenuItem,
        DropdownMenuLabel,
        DropdownMenuRadioGroup,
        DropdownMenuRadioItem,
        DropdownMenuSeparator,
        DropdownMenuTrigger,
    } from '.';

    let chosen = $state('');
    let language = $state('en');
</script>

<DropdownMenu>
    <DropdownMenuTrigger>Open menu</DropdownMenuTrigger>
    <DropdownMenuContent>
        <DropdownMenuLabel>Account</DropdownMenuLabel>
        <DropdownMenuSeparator />
        <DropdownMenuGroup>
            <DropdownMenuItem onSelect={() => (chosen = 'profile')}>Profile</DropdownMenuItem>
            <DropdownMenuItem asChild onSelect={() => (chosen = 'link')}>
                {#snippet children(props)}
                    <a {...props} href="#somewhere">Somewhere</a>
                {/snippet}
            </DropdownMenuItem>
        </DropdownMenuGroup>
        <DropdownMenuRadioGroup label="Language" value={language} onValueChange={(value) => (language = value)}>
            <DropdownMenuRadioItem value="en">English</DropdownMenuRadioItem>
            <DropdownMenuRadioItem value="de">Deutsch</DropdownMenuRadioItem>
        </DropdownMenuRadioGroup>
    </DropdownMenuContent>
</DropdownMenu>
<p>Chosen: {chosen}</p>
<p>Language: {language}</p>
