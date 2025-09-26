<template>
  <div id="analytics-dashboard" class="min-h-screen bg-gray-50 dark:bg-gray-900">
    <!-- Navigation Header -->
    <nav class="bg-white dark:bg-gray-800 shadow-sm border-b border-gray-200 dark:border-gray-700">
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between h-16">
          <div class="flex">
            <!-- Logo -->
            <div class="flex-shrink-0 flex items-center">
              <div class="text-2xl font-bold text-blue-600 dark:text-blue-400">
                🔐 Laravel 2FA Analytics
              </div>
            </div>

            <!-- Navigation Links -->
            <div class="hidden sm:ml-8 sm:flex sm:space-x-8">
              <router-link
                v-for="route in navigationRoutes"
                :key="route.name"
                :to="route.path"
                :class="[
                  'inline-flex items-center px-1 pt-1 text-sm font-medium border-b-2 transition-colors',
                  $route.name === route.name
                    ? 'border-blue-500 text-gray-900 dark:text-white'
                    : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 dark:text-gray-400 dark:hover:text-gray-300'
                ]"
              >
                <span class="mr-2">{{ route.icon }}</span>
                {{ route.label }}
              </router-link>
            </div>
          </div>

          <!-- Status and Controls -->
          <div class="flex items-center space-x-4">
            <!-- Connection Status -->
            <div class="flex items-center space-x-2">
              <div
                :class="[
                  'w-3 h-3 rounded-full transition-colors',
                  wsStore.isConnected ? 'bg-green-500' : 'bg-red-500'
                ]"
              ></div>
              <span class="text-sm text-gray-600 dark:text-gray-400">
                {{ wsStore.connectionStatus }}
              </span>
            </div>

            <!-- Refresh Button -->
            <button
              @click="refreshData"
              :disabled="analyticsStore.isLoading"
              class="inline-flex items-center px-3 py-1 border border-gray-300 dark:border-gray-600 rounded-md text-sm font-medium text-gray-700 dark:text-gray-300 bg-white dark:bg-gray-700 hover:bg-gray-50 dark:hover:bg-gray-600 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 disabled:opacity-50"
            >
              <svg
                :class="[
                  'w-4 h-4 mr-2',
                  analyticsStore.isLoading ? 'animate-spin' : ''
                ]"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
              >
                <path
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  stroke-width="2"
                  d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"
                />
              </svg>
              Refresh
            </button>

            <!-- Date Range Picker -->
            <div class="hidden md:flex items-center space-x-2">
              <input
                v-model="localStartDate"
                @change="updateDateRange"
                type="date"
                class="block w-32 px-3 py-1 text-sm border border-gray-300 dark:border-gray-600 rounded-md bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500"
              />
              <span class="text-gray-500">to</span>
              <input
                v-model="localEndDate"
                @change="updateDateRange"
                type="date"
                class="block w-32 px-3 py-1 text-sm border border-gray-300 dark:border-gray-600 rounded-md bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500"
              />
            </div>

            <!-- Dark Mode Toggle -->
            <button
              @click="toggleDarkMode"
              class="p-2 text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-300 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500"
            >
              <svg v-if="!isDarkMode" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" />
              </svg>
              <svg v-else class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" />
              </svg>
            </button>
          </div>
        </div>
      </div>
    </nav>

    <!-- Main Content -->
    <main class="max-w-7xl mx-auto py-6 sm:px-6 lg:px-8">
      <!-- Error Alert -->
      <div
        v-if="analyticsStore.error"
        class="mb-6 mx-4 sm:mx-0 bg-red-50 dark:bg-red-900/50 border border-red-200 dark:border-red-800 rounded-md p-4"
      >
        <div class="flex">
          <div class="flex-shrink-0">
            <svg class="h-5 w-5 text-red-400" fill="currentColor" viewBox="0 0 20 20">
              <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd" />
            </svg>
          </div>
          <div class="ml-3">
            <h3 class="text-sm font-medium text-red-800 dark:text-red-200">
              Error Loading Analytics Data
            </h3>
            <div class="mt-2 text-sm text-red-700 dark:text-red-300">
              {{ analyticsStore.error }}
            </div>
            <div class="mt-3">
              <button
                @click="analyticsStore.clearError(); refreshData()"
                class="text-sm bg-red-100 dark:bg-red-800 text-red-800 dark:text-red-200 px-3 py-1 rounded-md hover:bg-red-200 dark:hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-red-500"
              >
                Retry
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- Loading Overlay -->
      <div
        v-if="analyticsStore.isLoading && !analyticsStore.hasData"
        class="mx-4 sm:mx-0 flex items-center justify-center h-64 bg-white dark:bg-gray-800 rounded-lg shadow"
      >
        <div class="text-center">
          <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-blue-600 mx-auto"></div>
          <p class="mt-4 text-gray-600 dark:text-gray-400">Loading analytics data...</p>
        </div>
      </div>

      <!-- Router View -->
      <div v-else class="px-4 sm:px-0">
        <router-view />
      </div>
    </main>

    <!-- Mobile Navigation -->
    <nav class="sm:hidden fixed bottom-0 left-0 right-0 bg-white dark:bg-gray-800 border-t border-gray-200 dark:border-gray-700">
      <div class="flex">
        <router-link
          v-for="route in mobileRoutes"
          :key="route.name"
          :to="route.path"
          :class="[
            'flex-1 px-2 py-3 text-center text-xs font-medium transition-colors',
            $route.name === route.name
              ? 'text-blue-600 dark:text-blue-400 bg-blue-50 dark:bg-blue-900/30'
              : 'text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-white'
          ]"
        >
          <div class="text-lg">{{ route.icon }}</div>
          <div>{{ route.label }}</div>
        </router-link>
      </div>
    </nav>
  </div>
</template>

<script setup>
import { ref, onMounted, watch, computed } from 'vue';
import { useRouter, useRoute } from 'vue-router';
import { useAnalyticsStore } from '../stores/analytics';
import { useWebSocketStore } from '../stores/websocket';

// Stores
const analyticsStore = useAnalyticsStore();
const wsStore = useWebSocketStore();
const router = useRouter();
const route = useRoute();

// Local state
const isDarkMode = ref(localStorage.getItem('darkMode') === 'true');
const localStartDate = ref(analyticsStore.dateRange.start);
const localEndDate = ref(analyticsStore.dateRange.end);

// Navigation routes
const navigationRoutes = [
  { name: 'dashboard', path: '/', label: 'Overview', icon: '📊' },
  { name: 'security', path: '/security', label: 'Security', icon: '🛡️' },
  { name: 'methods', path: '/methods', label: 'Methods', icon: '🔐' },
  { name: 'geographic', path: '/geographic', label: 'Geographic', icon: '🌍' },
  { name: 'providers', path: '/providers', label: 'Providers', icon: '⚙️' },
  { name: 'activity', path: '/activity', label: 'Activity', icon: '📋' }
];

const mobileRoutes = [
  { name: 'dashboard', path: '/', label: 'Overview', icon: '📊' },
  { name: 'security', path: '/security', label: 'Security', icon: '🛡️' },
  { name: 'methods', path: '/methods', label: 'Methods', icon: '🔐' },
  { name: 'activity', path: '/activity', label: 'Activity', icon: '📋' }
];

// Computed
const currentRouteName = computed(() => route.name);

// Methods
async function refreshData() {
  await analyticsStore.refreshAll();
}

function updateDateRange() {
  analyticsStore.updateDateRange(localStartDate.value, localEndDate.value);
  refreshData();
}

function toggleDarkMode() {
  isDarkMode.value = !isDarkMode.value;
  localStorage.setItem('darkMode', isDarkMode.value.toString());

  if (isDarkMode.value) {
    document.documentElement.classList.add('dark');
  } else {
    document.documentElement.classList.remove('dark');
  }
}

// Initialize dark mode
function initializeDarkMode() {
  if (isDarkMode.value ||
      (!localStorage.getItem('darkMode') && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
    document.documentElement.classList.add('dark');
    isDarkMode.value = true;
  }
}

// WebSocket event listeners
function setupWebSocketListeners() {
  window.addEventListener('analytics:realtime-event', (event) => {
    console.log('Realtime event received:', event.detail);
  });

  window.addEventListener('analytics:security-alert', (event) => {
    // You can add additional UI handling for security alerts here
    console.log('Security alert received:', event.detail);
  });
}

// Lifecycle
onMounted(async () => {
  initializeDarkMode();
  setupWebSocketListeners();

  // Connect WebSocket
  try {
    await wsStore.connect();
    wsStore.startHeartbeatMonitor();
    await wsStore.requestNotificationPermission();
  } catch (error) {
    console.error('Failed to initialize WebSocket:', error);
  }

  // Load initial data
  await refreshData();

  // Set up auto-refresh for live stats
  setInterval(() => {
    if (!analyticsStore.isLoading) {
      analyticsStore.fetchLiveStats();
      analyticsStore.fetchRealtimeActivity();
    }
  }, 30000); // Every 30 seconds
});

// Watch for date range changes
watch(() => analyticsStore.dateRange, (newRange) => {
  localStartDate.value = newRange.start;
  localEndDate.value = newRange.end;
});

// Cleanup on unmount
onUnmounted(() => {
  wsStore.disconnect();
});
</script>

<style scoped>
/* Custom scrollbar for webkit browsers */
::-webkit-scrollbar {
  width: 6px;
  height: 6px;
}

::-webkit-scrollbar-track {
  @apply bg-gray-100 dark:bg-gray-800;
}

::-webkit-scrollbar-thumb {
  @apply bg-gray-300 dark:bg-gray-600 rounded-full;
}

::-webkit-scrollbar-thumb:hover {
  @apply bg-gray-400 dark:bg-gray-500;
}

/* Smooth transitions */
* {
  transition-property: color, background-color, border-color, text-decoration-color, fill, stroke;
  transition-timing-function: cubic-bezier(0.4, 0, 0.2, 1);
  transition-duration: 150ms;
}

/* Mobile bottom navigation padding */
@media (max-width: 640px) {
  main {
    padding-bottom: 4rem;
  }
}
</style>