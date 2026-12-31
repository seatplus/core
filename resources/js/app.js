import './bootstrap';
import '../css/app.css';

import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3'
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import pluginPages from 'virtual:seatplus-plugin-pages';
import { pagePath } from '@/Functions/pagePath';
import { useDocumentLanguage } from '@/composables/useDocumentLanguage';
import { useTheme } from '@/composables/useTheme';
import SingleColumnLayout from "@/Shared/SidebarLayout/SingleColumnLayout.vue";

createInertiaApp({
    resolve: async (name) => {
        const module = await resolvePageComponent(pagePath(name), { ...import.meta.glob('./Pages/**/*.vue'), ...pluginPages });

        // Default persistent layout only for pages that don't declare one at all. Use
        // `=== undefined` (not ??=) so a page that opts out with an explicit `layout: null`
        // — e.g. mails, which render their own MultiColumnLayout — isn't double-wrapped
        // with SingleColumnLayout (which stacks a second sidebar).
        if (module.default.layout === undefined) {
            module.default.layout = SingleColumnLayout;
        }

        return module;
    },
    setup({ el, App, props, plugin }) {
        // Without this only the settings page would follow a change of the system theme.
        useTheme();
        useDocumentLanguage();

        return createApp({ render: () => h(App, props) })
            .use(plugin)
            .mount(el);
    },
    progress: {
        color: 'var(--accent)',
    }
});
