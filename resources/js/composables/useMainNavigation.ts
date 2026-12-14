import { usePage } from '@inertiajs/vue3';
import {
    BookOpen,
    ChartColumn,
    FolderGit2,
    Images,
    Sparkles,
} from '@lucide/vue';
import { report } from '@/routes/admin';
import { create, index } from '@/routes/generations';
import type { NavItem } from '@/types';

export function useMainNavigation(): {
    mainNavItems: NavItem[];
    footerNavItems: NavItem[];
} {
    const page = usePage();

    const mainNavItems: NavItem[] = [
        { title: 'Generate', href: create(), icon: Sparkles },
        { title: 'History', href: index(), icon: Images },
    ];

    if (page.props.auth.user?.is_admin) {
        mainNavItems.push({
            title: 'Cost report',
            href: report(),
            icon: ChartColumn,
        });
    }

    const footerNavItems: NavItem[] = [
        {
            title: 'Repository',
            href: 'https://github.com/seipher91/pixelforge-studio',
            icon: FolderGit2,
        },
        {
            title: 'Pixelforge API',
            href: 'https://pixelforge.promptedit.dev/docs',
            icon: BookOpen,
        },
    ];

    return { mainNavItems, footerNavItems };
}
