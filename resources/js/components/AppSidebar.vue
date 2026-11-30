<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { History, ImagePlus, Wallet } from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { generate, history } from '@/routes';
import { index as creditsIndex } from '@/routes/credits';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    { title: 'Generate', href: generate(), icon: ImagePlus },
    { title: 'History', href: history(), icon: History },
    { title: 'Credits', href: creditsIndex(), icon: Wallet },
];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="generate()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
