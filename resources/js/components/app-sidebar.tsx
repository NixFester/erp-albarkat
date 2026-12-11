import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem, type SharedData } from '@/types/index.d';
import { Link, usePage } from '@inertiajs/react';
import { ChartPieSliceIcon, UsersIcon, WarehouseIcon, ChartBarIcon, WalletIcon, BuildingsIcon } from '@phosphor-icons/react';
import AppLogo from './app-logo';

const mainNavItems: NavItem[] = [
    {
        title: 'Beranda',
        href: '/sales',
        icon: ChartPieSliceIcon,
    },
    {
        title: 'Gudang',
        href: '/gudang',
        icon: WarehouseIcon,
    },
    {
        title: 'Statistik',
        href: '/sales/statistics',
        icon: ChartBarIcon,
    },
    {
        title: 'Keuangan',
        href: '/finance',
        icon: WalletIcon,
    },
    {
        title: 'HR',
        href: '/hr/users',
        icon: UsersIcon,
        roles: ['super_admin'],
    },
    {
        title: 'Cabang',
        href: '/stores',
        icon: BuildingsIcon,
        roles: ['super_admin'],
    },
];

// const footerNavItems: NavItem[] = [
//     {
//         title: 'Repository',
//         href: 'https://github.com/laravel/react-starter-kit',
//         icon: Folder,
//     },
//     {
//         title: 'Documentation',
//         href: 'https://laravel.com/docs/starter-kits#react',
//         icon: BookOpen,
//     },
// ];

export function AppSidebar() {
    const { auth } = usePage<SharedData>().props;
    const userRole = auth.user.role || '';

    // Filter sidebar items based on user role
    const sidebarItems = mainNavItems.filter(item =>
        !item.roles || item.roles.includes(userRole)
    );

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <Link href="/beranda" prefetch>
                            <AppLogo />
                        </Link>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={sidebarItems} />
            </SidebarContent>

            <SidebarFooter>
                {/* <NavFooter items={footerNavItems} className="mt-auto" /> */}
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
