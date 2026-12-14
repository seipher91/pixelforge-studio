import { BookOpen, FolderGit2, Images, Sparkles } from '@lucide/vue';
import { create, index } from '@/routes/generations';
import type { NavItem } from '@/types';

export function useMainNavigation(): {
    mainNavItems: NavItem[];
    footerNavItems: NavItem[];
} {
    const mainNavItems: NavItem[] = [
        { title: 'Generate', href: create(), icon: Sparkles },
        { title: 'History', href: index(), icon: Images },
    ];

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
