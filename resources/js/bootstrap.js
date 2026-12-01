import axios from 'axios';
window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
if (token) {
    window.axios.defaults.headers.common['X-CSRF-TOKEN'] = token;
}

// Garantizar cookie XSRF-TOKEN fresca antes de envíos mutantes desde páginas públicas servidas desde Redis
let csrfRefreshPromise = null;
async function ensureCsrfCookie() {
    if (typeof document === 'undefined') return;
    if (!csrfRefreshPromise) {
        csrfRefreshPromise = window.axios
            .get('/api/csrf-init', { headers: { 'Cache-Control': 'no-cache' } })
            .finally(() => {
                csrfRefreshPromise = null;
            });
    }
    return csrfRefreshPromise;
}

window.axios.interceptors.request.use(async (config) => {
    const method = (config.method || 'get').toLowerCase();
    const isMutating = ['post', 'put', 'patch', 'delete'].includes(method);
    if (
        isMutating &&
        typeof document !== 'undefined' &&
        config.url !== '/api/csrf-init' &&
        !window.axios.defaults.headers.common['X-CSRF-TOKEN'] &&
        !document.cookie.includes('XSRF-TOKEN=')
    ) {
        try {
            await ensureCsrfCookie();
        } catch {
            // Continuar normalmente si la red falla temporalmente
        }
    }
    return config;
});

window.axios.interceptors.response.use(
    (response) => response,
    async (error) => {
        const originalConfig = error?.config;
        if (
            error?.response?.status === 419 &&
            originalConfig &&
            !originalConfig._csrfRetried &&
            originalConfig.url !== '/api/csrf-init'
        ) {
            originalConfig._csrfRetried = true;
            delete window.axios.defaults.headers.common['X-CSRF-TOKEN'];
            await ensureCsrfCookie();
            return window.axios(originalConfig);
        }
        return Promise.reject(error);
    }
);
