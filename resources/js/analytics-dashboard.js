/**
 * Laravel 2FA Analytics Dashboard
 * Enterprise-grade real-time analytics dashboard built with Vue 3
 */

import { createApp } from 'vue';
import { createRouter, createWebHistory } from 'vue-router';
import { createPinia } from 'pinia';

// Dashboard components
import AnalyticsDashboard from './components/AnalyticsDashboard.vue';
import DashboardOverview from './components/DashboardOverview.vue';
import SecurityMonitor from './components/SecurityMonitor.vue';
import MethodAnalytics from './components/MethodAnalytics.vue';
import GeographicMap from './components/GeographicMap.vue';
import ProviderPerformance from './components/ProviderPerformance.vue';
import RealtimeActivity from './components/RealtimeActivity.vue';
import ExportManager from './components/ExportManager.vue';

// Stores
import { useAnalyticsStore } from './stores/analytics';
import { useWebSocketStore } from './stores/websocket';

// Utilities
import { setupWebSocket } from './utils/websocket';
import { setupCharts } from './utils/charts';

// Routes
const routes = [
    {
        path: '/',
        name: 'dashboard',
        component: DashboardOverview,
        meta: { title: 'Dashboard Overview' }
    },
    {
        path: '/security',
        name: 'security',
        component: SecurityMonitor,
        meta: { title: 'Security Monitor' }
    },
    {
        path: '/methods',
        name: 'methods',
        component: MethodAnalytics,
        meta: { title: 'Method Analytics' }
    },
    {
        path: '/geographic',
        name: 'geographic',
        component: GeographicMap,
        meta: { title: 'Geographic Distribution' }
    },
    {
        path: '/providers',
        name: 'providers',
        component: ProviderPerformance,
        meta: { title: 'Provider Performance' }
    },
    {
        path: '/activity',
        name: 'activity',
        component: RealtimeActivity,
        meta: { title: 'Real-time Activity' }
    },
    {
        path: '/export',
        name: 'export',
        component: ExportManager,
        meta: { title: 'Export Manager' }
    }
];

const router = createRouter({
    history: createWebHistory('/2fa/analytics'),
    routes
});

// Pinia store
const pinia = createPinia();

// Create Vue app
const app = createApp(AnalyticsDashboard);

app.use(router);
app.use(pinia);

// Setup global services
app.config.globalProperties.$charts = setupCharts();

// Mount the app
app.mount('#analytics-dashboard');

// Initialize WebSocket connection
const analyticsStore = useAnalyticsStore();
const wsStore = useWebSocketStore();

setupWebSocket(wsStore, analyticsStore);

// Export for external use
window.Analytics2FA = {
    app,
    router,
    stores: {
        analytics: analyticsStore,
        websocket: wsStore
    }
};