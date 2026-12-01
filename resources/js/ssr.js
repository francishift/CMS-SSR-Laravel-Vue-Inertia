/**
 * Punto de entrada SSR (Server-Side Rendering) de Inertia.
 *
 * Este archivo es ejecutado por Node.js en el servidor para generar
 * el HTML completo de cada página en la primera visita.
 * Replica la configuración de app.js pero usando createSSRApp.
 */
import http from 'node:http';
import { createInertiaApp } from '@inertiajs/vue3';
import { renderToString } from 'vue/server-renderer';
import { createSSRApp, h } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';
import PrimeVue from 'primevue/config';
import ToastService from 'primevue/toastservice';
import ConfirmationService from 'primevue/confirmationservice';
import { CmsTheme } from '@/Config/theme';
import { EsLocale } from '@/Config/locale';

/**
 * Caché efímera por instancia SSR para compatibilidad entre @inertiajs/vue3 v2
 * y @vue/server-renderer >= 3.5.40.
 */
const renderedApps = new WeakMap();
const SSR_PORT = Number(process.env.SSR_PORT || 13714);
const SSR_HOST = process.env.SSR_HOST || '127.0.0.1';
const MAX_BODY_BYTES = 4 * 1024 * 1024; // Límite defensivo de 4 MB por petición SSR

async function renderPage(page) {
    return createInertiaApp({
        page,
        render: (app) => {
            if (renderedApps.has(app)) {
                const html = renderedApps.get(app);
                renderedApps.delete(app);
                return html;
            }
            return renderToString(app);
        },
        title: (title) => {
            const defaultName = import.meta.env.VITE_APP_NAME || 'CMS SSR';
            return title || defaultName;
        },
        resolve: (name) => {
            const pages = import.meta.glob('./Pages/**/*.vue', { eager: true });
            return pages[`./Pages/${name}.vue`];
        },
        async setup({ App, props, plugin }) {
            const ssrApp = createSSRApp({ render: () => h(App, props) })
                .use(plugin)
                .use(ZiggyVue, {
                    ...(page.props?.ziggy || {}),
                    location: new URL(page.props?.ziggy?.location || 'http://localhost'),
                })
                .use(PrimeVue, {
                    theme: {
                        preset: CmsTheme,
                        options: { darkModeSelector: '.dark' },
                    },
                    locale: EsLocale,
                })
                .use(ToastService)
                .use(ConfirmationService)
                .directive('tooltip', {});

            const html = await renderToString(ssrApp);
            renderedApps.set(ssrApp, html);

            return ssrApp;
        },
    });
}

function readJsonBody(request) {
    return new Promise((resolve, reject) => {
        const chunks = [];
        let totalBytes = 0;

        request.on('data', (chunk) => {
            totalBytes += chunk.length;
            if (totalBytes > MAX_BODY_BYTES) {
                request.destroy();
                reject(new Error('SSR payload exceeded maximum allowed size.'));
                return;
            }
            chunks.push(chunk);
        });

        request.on('end', () => {
            try {
                resolve(JSON.parse(Buffer.concat(chunks).toString('utf8')));
            } catch (err) {
                reject(err);
            }
        });

        request.on('error', reject);
    });
}

// Servidor HTTP SSR confinado exclusivamente a loopback (127.0.0.1) para impedir acceso externo a /render o /shutdown
const server = http.createServer(async (request, response) => {
    const remoteIp = request.socket?.remoteAddress || '';
    if (remoteIp !== '127.0.0.1' && remoteIp !== '::1' && remoteIp !== '::ffff:127.0.0.1') {
        response.writeHead(403, { 'Content-Type': 'application/json' });
        response.end(JSON.stringify({ status: 'FORBIDDEN' }));
        return;
    }

    const urlPath = (request.url || '/').split('?')[0];

    try {
        if (urlPath === '/health') {
            response.writeHead(200, { 'Content-Type': 'application/json', Server: 'Inertia.js SSR' });
            response.end(JSON.stringify({ status: 'OK', timestamp: Date.now() }));
            return;
        }

        if (urlPath === '/shutdown') {
            response.writeHead(200, { 'Content-Type': 'application/json', Server: 'Inertia.js SSR' });
            response.end(JSON.stringify({ status: 'SHUTTING_DOWN' }), () => {
                process.exit(0);
            });
            return;
        }

        if (urlPath === '/render' && request.method === 'POST') {
            const pagePayload = await readJsonBody(request);
            const rendered = await renderPage(pagePayload);
            response.writeHead(200, { 'Content-Type': 'application/json', Server: 'Inertia.js SSR' });
            response.end(JSON.stringify(rendered));
            return;
        }

        response.writeHead(404, { 'Content-Type': 'application/json', Server: 'Inertia.js SSR' });
        response.end(JSON.stringify({ status: 'NOT_FOUND', timestamp: Date.now() }));
    } catch (error) {
        console.error('[SSR Error]', error?.message || error);
        if (!response.headersSent) {
            response.writeHead(500, { 'Content-Type': 'application/json', Server: 'Inertia.js SSR' });
        }
        response.end(JSON.stringify({ status: 'ERROR' }));
    }
});

server.listen(SSR_PORT, SSR_HOST, () => {
    console.log(`Inertia SSR server started securely on http://${SSR_HOST}:${SSR_PORT}`);
});
