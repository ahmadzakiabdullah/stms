import '../css/app.css';
import './bootstrap';
import '@/lib/zodConfig';

import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';

import { FlashListener } from '@/components/FlashListener';
import { Toaster } from '@/components/ui/toaster';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.tsx`,
            import.meta.glob('./Pages/**/*.tsx'),
        ),
    setup({ el, App, props }) {
        const root = createRoot(el);

        root.render(
            <>
                <Toaster locale={props.locale} />
                <FlashListener />
                <App {...props} />
            </>,
        );
    },
    progress: {
        color: '#4B5563',
        includeCSS: false,
    },
});
