import { Link, usePage } from '@inertiajs/react';
import {
    Activity,
    BookOpen,
    FolderOpen,
    HardDrive,
    KeyRound,
    LayoutDashboard,
    Mail,
    Rocket,
    Server,
    Settings,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutDashboard,
    },
    {
        title: 'Projects',
        href: '/projects',
        icon: FolderOpen,
    },
    {
        title: 'Guide',
        href: '/guide',
        icon: BookOpen,
    },
];

const infrastructureNavItems: NavItem[] = [
    {
        title: 'Servers',
        href: '/servers',
        icon: Server,
    },
    {
        title: 'Deployments',
        href: '/deployments',
        icon: Rocket,
    },
    {
        title: 'Activity',
        href: '/activity',
        icon: Activity,
    },
    {
        title: 'Email',
        href: '/mail',
        icon: Mail,
    },
];

const settingsNavItems: NavItem[] = [
    {
        title: 'SSH Keys',
        href: '/ssh-keys',
        icon: KeyRound,
    },
    {
        title: 'Settings',
        href: '/settings/profile',
        icon: Settings,
    },
];

export function AppSidebar() {
    const { url } = usePage();
    const isActive = (href: string | { url: string } | undefined): boolean => {
        if (!href) {
            return false;
        }

        const hrefStr = typeof href === 'string' ? href : href.url;

        return url.startsWith(hrefStr);
    };

    // Extract project context from URL if on a project page
    const projectMatch = url.match(/^\/projects\/(\d+)/);
    const projectId = projectMatch ? projectMatch[1] : null;

    const projectNavItems: NavItem[] = projectId
        ? [
              {
                  title: 'Overview',
                  href: `/projects/${projectId}`,
                  icon: LayoutDashboard,
              },
          ]
        : [];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader className="bg-gradient-to-b from-[var(--primary-deep)] to-[var(--surface)]">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />

                {projectId && (
                    <SidebarGroup className="px-2 py-0">
                        <SidebarGroupLabel>
                            <div className="flex items-center gap-1.5">
                                <HardDrive className="h-3 w-3" />
                                Project
                            </div>
                        </SidebarGroupLabel>
                        <SidebarMenu>
                            {projectNavItems.map((item) => (
                                <SidebarMenuItem key={item.title}>
                                    <SidebarMenuButton
                                        asChild
                                        isActive={isActive(item.href)}
                                        tooltip={{ children: item.title }}
                                        className={
                                            isActive(item.href)
                                                ? 'border-l-2 border-[var(--primary)] bg-[var(--surface)] text-foreground'
                                                : 'text-muted-foreground transition-colors duration-150 hover:bg-[var(--surface)] hover:text-foreground'
                                        }
                                    >
                                        <Link href={item.href} prefetch>
                                            {item.icon && <item.icon />}
                                            <span>{item.title}</span>
                                        </Link>
                                    </SidebarMenuButton>
                                </SidebarMenuItem>
                            ))}
                        </SidebarMenu>
                    </SidebarGroup>
                )}

                <SidebarGroup className="px-2 py-0">
                    <SidebarGroupLabel>Infrastructure</SidebarGroupLabel>
                    <SidebarMenu>
                        {infrastructureNavItems.map((item) => (
                            <SidebarMenuItem key={item.title}>
                                <SidebarMenuButton
                                    asChild
                                    isActive={isActive(item.href)}
                                    tooltip={{ children: item.title }}
                                    className={
                                        isActive(item.href)
                                            ? 'border-l-2 border-[var(--primary)] bg-[var(--surface)] text-foreground'
                                            : 'text-muted-foreground transition-colors duration-150 hover:bg-[var(--surface)] hover:text-foreground'
                                    }
                                >
                                    <Link href={item.href} prefetch>
                                        {item.icon && <item.icon />}
                                        <span>{item.title}</span>
                                    </Link>
                                </SidebarMenuButton>
                            </SidebarMenuItem>
                        ))}
                    </SidebarMenu>
                </SidebarGroup>

                <SidebarGroup className="px-2 py-0">
                    <SidebarGroupLabel>Settings</SidebarGroupLabel>
                    <SidebarMenu>
                        {settingsNavItems.map((item) => (
                            <SidebarMenuItem key={item.title}>
                                <SidebarMenuButton
                                    asChild
                                    isActive={isActive(item.href)}
                                    tooltip={{ children: item.title }}
                                    className={
                                        isActive(item.href)
                                            ? 'border-l-2 border-[var(--primary)] bg-[var(--surface)] text-foreground'
                                            : 'text-muted-foreground transition-colors duration-150 hover:bg-[var(--surface)] hover:text-foreground'
                                    }
                                >
                                    <Link href={item.href} prefetch>
                                        {item.icon && <item.icon />}
                                        <span>{item.title}</span>
                                    </Link>
                                </SidebarMenuButton>
                            </SidebarMenuItem>
                        ))}
                    </SidebarMenu>
                </SidebarGroup>
            </SidebarContent>

            <SidebarFooter className="border-t border-[var(--border)]">
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
