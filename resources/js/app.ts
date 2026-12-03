import 'vue-sonner/style.css';
import { createPinia } from 'pinia';
import { createApp } from 'vue';
import App from './App.vue';
import { configureHttp } from './api/http';
import { ApexChart } from './components/charts/apexChart';
import { toastApi } from './composables/useToast';
import { vCan } from './directives/can';
import { createAppRouter } from './router';
import { useAuthStore } from './stores/auth';
import { useSettingsStore } from './stores/settings';
import { useUiStore } from './stores/ui';

const app = createApp(App);
const pinia = createPinia();
app.use(pinia);

const router = createAppRouter();

const auth = useAuthStore(pinia);
const settings = useSettingsStore(pinia);
// Applies the persisted theme and starts listening to system changes.
useUiStore(pinia);

configureHttp({
    notify(level, message) {
        if (level === 'warning') {
            toastApi.warning(message);
        } else {
            toastApi.error(message);
        }
    },
    onUnauthenticated() {
        const wasSignedIn = auth.isAuthenticated;
        auth.clear();
        const current = router.currentRoute.value;
        if (current.meta.guest || current.meta.public) {
            return;
        }
        void router.replace({
            name: 'login',
            query: {
                redirect: current.fullPath,
                ...(wasSignedIn ? { reason: 'expired' } : {}),
            },
        });
    },
    onAccountInactive() {
        auth.clear();
        void router.replace({ name: 'login', query: { reason: 'inactive' } });
    },
});

app.use(router);
app.directive('can', vCan);
app.config.globalProperties.$can = (permission) => auth.can(permission);
app.component('apexchart', ApexChart);

// Branding/currency load in parallel with the session check; defaults apply until then.
void settings.load();

void router.isReady().then(() => {
    app.mount('#app');
});
