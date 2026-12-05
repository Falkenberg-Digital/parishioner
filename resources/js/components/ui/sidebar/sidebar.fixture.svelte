<script lang="ts">
    // Test fixture: renders every variant of this component for sidebar.test.ts.
    import { Sidebar, SidebarContent, SidebarFooter, SidebarGroup, SidebarGroupContent, SidebarGroupLabel, SidebarHeader, SidebarInset, SidebarMenu, SidebarMenuButton, SidebarMenuItem, SidebarProvider, SidebarTrigger } from '.';
</script>

<SidebarProvider>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>Header</SidebarHeader>
        <SidebarContent>
            <SidebarGroup>
                <SidebarGroupLabel>Platform</SidebarGroupLabel>
                <SidebarGroupContent>
                    <SidebarMenu>
                        <SidebarMenuItem>
                            <SidebarMenuButton isActive tooltip="Dashboard">Dashboard</SidebarMenuButton>
                        </SidebarMenuItem>
                        <SidebarMenuItem>
                            <SidebarMenuButton size="lg" asChild>
                                {#snippet children(props)}
                                    <a {...props} href="/settings">Settings</a>
                                {/snippet}
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    </SidebarMenu>
                </SidebarGroupContent>
            </SidebarGroup>
        </SidebarContent>
        <SidebarFooter>Footer</SidebarFooter>
    </Sidebar>
    <SidebarInset>
        <SidebarTrigger />
        <p>Page</p>
    </SidebarInset>
</SidebarProvider>
