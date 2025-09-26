<template>
  <div class="space-y-6">
    <!-- Live Stats Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
      <!-- Total Events -->
      <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
        <div class="flex items-center">
          <div class="flex-shrink-0">
            <div class="w-8 h-8 bg-blue-100 dark:bg-blue-900/30 rounded-lg flex items-center justify-center">
              📊
            </div>
          </div>
          <div class="ml-4 flex-1">
            <p class="text-sm font-medium text-gray-500 dark:text-gray-400 truncate">
              Total Events Today
            </p>
            <p class="text-2xl font-bold text-gray-900 dark:text-white">
              {{ formatNumber(liveStats.today?.total_events || 0) }}
            </p>
            <p
              v-if="liveStats.comparison?.events_change !== undefined"
              :class="[
                'text-sm font-medium',
                liveStats.comparison.events_change >= 0 ? 'text-green-600' : 'text-red-600'
              ]"
            >
              {{ liveStats.comparison.events_change >= 0 ? '+' : '' }}{{ liveStats.comparison.events_change }}%
              vs yesterday
            </p>
          </div>
        </div>
      </div>

      <!-- Success Rate -->
      <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
        <div class="flex items-center">
          <div class="flex-shrink-0">
            <div class="w-8 h-8 bg-green-100 dark:bg-green-900/30 rounded-lg flex items-center justify-center">
              ✅
            </div>
          </div>
          <div class="ml-4 flex-1">
            <p class="text-sm font-medium text-gray-500 dark:text-gray-400 truncate">
              Success Rate
            </p>
            <p class="text-2xl font-bold text-gray-900 dark:text-white">
              {{ Math.round(liveStats.today?.success_rate || 0) }}%
            </p>
            <p
              v-if="liveStats.comparison?.success_rate_change !== undefined"
              :class="[
                'text-sm font-medium',
                liveStats.comparison.success_rate_change >= 0 ? 'text-green-600' : 'text-red-600'
              ]"
            >
              {{ liveStats.comparison.success_rate_change >= 0 ? '+' : '' }}{{ liveStats.comparison.success_rate_change }}%
              vs yesterday
            </p>
          </div>
        </div>
      </div>

      <!-- Security Incidents -->
      <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
        <div class="flex items-center">
          <div class="flex-shrink-0">
            <div class="w-8 h-8 bg-red-100 dark:bg-red-900/30 rounded-lg flex items-center justify-center">
              🚨
            </div>
          </div>
          <div class="ml-4 flex-1">
            <p class="text-sm font-medium text-gray-500 dark:text-gray-400 truncate">
              Security Incidents
            </p>
            <p class="text-2xl font-bold text-gray-900 dark:text-white">
              {{ liveStats.today?.security_incidents || 0 }}
            </p>
            <p
              :class="[
                'text-sm font-medium',
                getCurrentRiskLevel() === 'low' ? 'text-green-600' :
                getCurrentRiskLevel() === 'medium' ? 'text-yellow-600' : 'text-red-600'
              ]"
            >
              Risk Level: {{ getCurrentRiskLevel().toUpperCase() }}
            </p>
          </div>
        </div>
      </div>

      <!-- Active Users -->
      <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
        <div class="flex items-center">
          <div class="flex-shrink-0">
            <div class="w-8 h-8 bg-purple-100 dark:bg-purple-900/30 rounded-lg flex items-center justify-center">
              👥
            </div>
          </div>
          <div class="ml-4 flex-1">
            <p class="text-sm font-medium text-gray-500 dark:text-gray-400 truncate">
              Unique Users
            </p>
            <p class="text-2xl font-bold text-gray-900 dark:text-white">
              {{ formatNumber(liveStats.today?.unique_users || 0) }}
            </p>
            <p class="text-sm font-medium text-purple-600">
              {{ liveStats.live_metrics?.recent_events_per_minute || 0 }} events/min
            </p>
          </div>
        </div>
      </div>
    </div>

    <!-- Charts Section -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
      <!-- Events Timeline Chart -->
      <div class="bg-white dark:bg-gray-800 rounded-lg shadow">
        <div class="p-6 border-b border-gray-200 dark:border-gray-700">
          <div class="flex items-center justify-between">
            <h3 class="text-lg font-medium text-gray-900 dark:text-white">
              Events Timeline
            </h3>
            <div class="flex space-x-2">
              <button
                v-for="period in ['day', 'week', 'month']"
                :key="period"
                @click="setGranularity(period)"
                :class="[
                  'px-3 py-1 text-sm rounded-md transition-colors',
                  analyticsStore.granularity === period
                    ? 'bg-blue-100 dark:bg-blue-900/30 text-blue-700 dark:text-blue-300'
                    : 'text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-300'
                ]"
              >
                {{ period.charAt(0).toUpperCase() + period.slice(1) }}
              </button>
            </div>
          </div>
        </div>
        <div class="p-6">
          <canvas ref="timelineChart" class="w-full h-64"></canvas>
        </div>
      </div>

      <!-- Method Distribution -->
      <div class="bg-white dark:bg-gray-800 rounded-lg shadow">
        <div class="p-6 border-b border-gray-200 dark:border-gray-700">
          <h3 class="text-lg font-medium text-gray-900 dark:text-white">
            Authentication Methods
          </h3>
        </div>
        <div class="p-6">
          <canvas ref="methodsChart" class="w-full h-64"></canvas>
        </div>
      </div>
    </div>

    <!-- Success Rate Trend -->
    <div class="bg-white dark:bg-gray-800 rounded-lg shadow">
      <div class="p-6 border-b border-gray-200 dark:border-gray-700">
        <div class="flex items-center justify-between">
          <h3 class="text-lg font-medium text-gray-900 dark:text-white">
            Success Rate Trend
          </h3>
          <div class="flex items-center space-x-2">
            <div class="flex items-center space-x-1">
              <div class="w-3 h-3 bg-green-500 rounded-full"></div>
              <span class="text-sm text-gray-600 dark:text-gray-400">Success</span>
            </div>
            <div class="flex items-center space-x-1">
              <div class="w-3 h-3 bg-red-500 rounded-full"></div>
              <span class="text-sm text-gray-600 dark:text-gray-400">Failure</span>
            </div>
          </div>
        </div>
      </div>
      <div class="p-6">
        <canvas ref="successChart" class="w-full h-80"></canvas>
      </div>
    </div>

    <!-- Recent Activity and Quick Stats -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
      <!-- Recent Activity -->
      <div class="lg:col-span-2 bg-white dark:bg-gray-800 rounded-lg shadow">
        <div class="p-6 border-b border-gray-200 dark:border-gray-700">
          <div class="flex items-center justify-between">
            <h3 class="text-lg font-medium text-gray-900 dark:text-white">
              Recent Activity
            </h3>
            <router-link
              to="/activity"
              class="text-sm text-blue-600 dark:text-blue-400 hover:text-blue-500 dark:hover:text-blue-300"
            >
              View All
            </router-link>
          </div>
        </div>
        <div class="divide-y divide-gray-200 dark:divide-gray-700">
          <div
            v-for="activity in recentActivities"
            :key="activity.id"
            class="p-4 hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors"
          >
            <div class="flex items-center space-x-3">
              <span class="text-2xl">{{ activity.event_icon }}</span>
              <div class="flex-1 min-w-0">
                <div class="flex items-center space-x-2">
                  <span class="font-medium text-gray-900 dark:text-white">
                    {{ activity.event_type.replace('_', ' ').toUpperCase() }}
                  </span>
                  <span v-if="activity.auth_method" class="text-sm">
                    {{ activity.method_icon }} {{ activity.auth_method.replace('_', ' ').toUpperCase() }}
                  </span>
                </div>
                <div class="flex items-center space-x-2 mt-1">
                  <span class="text-sm text-gray-500 dark:text-gray-400">
                    {{ activity.user_display }}
                  </span>
                  <span v-if="activity.location" class="text-sm text-gray-500 dark:text-gray-400">
                    • {{ activity.location }}
                  </span>
                  <span class="text-sm text-gray-500 dark:text-gray-400">
                    • {{ activity.relative_time }}
                  </span>
                </div>
              </div>
              <div class="flex items-center space-x-2">
                <span
                  v-if="activity.is_incident"
                  class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-300"
                >
                  Security Risk
                </span>
                <span
                  :class="[
                    'inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium',
                    activity.success
                      ? 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300'
                      : 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-300'
                  ]"
                >
                  {{ activity.success ? 'Success' : 'Failed' }}
                </span>
              </div>
            </div>
          </div>
          <div v-if="recentActivities.length === 0" class="p-8 text-center">
            <p class="text-gray-500 dark:text-gray-400">No recent activity</p>
          </div>
        </div>
      </div>

      <!-- Quick Stats -->
      <div class="space-y-6">
        <!-- Performance Summary -->
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
          <h4 class="text-lg font-medium text-gray-900 dark:text-white mb-4">
            Performance Summary
          </h4>
          <div class="space-y-4">
            <div>
              <div class="flex justify-between text-sm">
                <span class="text-gray-600 dark:text-gray-400">Overall Health</span>
                <span class="font-medium text-gray-900 dark:text-white">
                  {{ getOverallHealthStatus() }}
                </span>
              </div>
              <div class="mt-1 bg-gray-200 dark:bg-gray-700 rounded-full h-2">
                <div
                  :class="[
                    'h-2 rounded-full transition-all',
                    getOverallHealthColor()
                  ]"
                  :style="{ width: `${getOverallHealthPercentage()}%` }"
                ></div>
              </div>
            </div>

            <div>
              <div class="flex justify-between text-sm">
                <span class="text-gray-600 dark:text-gray-400">Avg Response Time</span>
                <span class="font-medium text-gray-900 dark:text-white">
                  {{ getAverageResponseTime() }}ms
                </span>
              </div>
            </div>

            <div>
              <div class="flex justify-between text-sm">
                <span class="text-gray-600 dark:text-gray-400">Peak Usage</span>
                <span class="font-medium text-gray-900 dark:text-white">
                  {{ getPeakUsageTime() }}
                </span>
              </div>
            </div>
          </div>
        </div>

        <!-- Top Countries -->
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
          <div class="flex items-center justify-between mb-4">
            <h4 class="text-lg font-medium text-gray-900 dark:text-white">
              Top Countries
            </h4>
            <router-link
              to="/geographic"
              class="text-sm text-blue-600 dark:text-blue-400 hover:text-blue-500"
            >
              View Map
            </router-link>
          </div>
          <div class="space-y-3">
            <div
              v-for="country in topCountries.slice(0, 5)"
              :key="country.country_code"
              class="flex items-center justify-between"
            >
              <div class="flex items-center space-x-2">
                <span class="text-lg">🌍</span>
                <span class="text-sm font-medium text-gray-900 dark:text-white">
                  {{ country.country_name || country.country_code }}
                </span>
              </div>
              <div class="text-sm text-gray-500 dark:text-gray-400">
                {{ formatNumber(country.total_events) }}
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, watch, nextTick } from 'vue';
import { useAnalyticsStore } from '../stores/analytics';
import { Chart, registerables } from 'chart.js';

Chart.register(...registerables);

// Store
const analyticsStore = useAnalyticsStore();

// Chart references
const timelineChart = ref(null);
const methodsChart = ref(null);
const successChart = ref(null);

// Chart instances
let timelineChartInstance = null;
let methodsChartInstance = null;
let successChartInstance = null;

// Computed
const liveStats = computed(() => analyticsStore.liveStats);
const overviewData = computed(() => analyticsStore.overviewData);
const methodsData = computed(() => analyticsStore.methodsData);
const geographicData = computed(() => analyticsStore.geographicData);
const recentActivities = computed(() => analyticsStore.realtimeActivity.slice(0, 10));

const topCountries = computed(() => {
  return [...geographicData.value]
    .sort((a, b) => b.total_events - a.total_events)
    .slice(0, 5);
});

// Methods
function formatNumber(num) {
  if (num >= 1000000) return (num / 1000000).toFixed(1) + 'M';
  if (num >= 1000) return (num / 1000).toFixed(1) + 'K';
  return num.toString();
}

function getCurrentRiskLevel() {
  return analyticsStore.liveStats.live_metrics?.current_risk_level || 'low';
}

function getOverallHealthStatus() {
  const successRate = liveStats.value.today?.success_rate || 0;
  if (successRate >= 95) return 'Excellent';
  if (successRate >= 90) return 'Good';
  if (successRate >= 80) return 'Fair';
  return 'Poor';
}

function getOverallHealthColor() {
  const status = getOverallHealthStatus();
  switch (status) {
    case 'Excellent': return 'bg-green-500';
    case 'Good': return 'bg-blue-500';
    case 'Fair': return 'bg-yellow-500';
    case 'Poor': return 'bg-red-500';
    default: return 'bg-gray-500';
  }
}

function getOverallHealthPercentage() {
  return liveStats.value.today?.success_rate || 0;
}

function getAverageResponseTime() {
  const avgDuration = overviewData.value.reduce((sum, item) => sum + (item.avg_duration || 0), 0);
  return overviewData.value.length > 0 ? Math.round(avgDuration / overviewData.value.length) : 0;
}

function getPeakUsageTime() {
  if (overviewData.value.length === 0) return 'N/A';

  const peak = overviewData.value.reduce((max, item) =>
    item.total_events > max.total_events ? item : max
  );

  return peak.period || 'N/A';
}

function setGranularity(granularity) {
  analyticsStore.setGranularity(granularity);
  analyticsStore.fetchOverview();
}

// Chart setup functions
function setupTimelineChart() {
  if (!timelineChart.value || !overviewData.value.length) return;

  const ctx = timelineChart.value.getContext('2d');

  if (timelineChartInstance) {
    timelineChartInstance.destroy();
  }

  const isDark = document.documentElement.classList.contains('dark');

  timelineChartInstance = new Chart(ctx, {
    type: 'line',
    data: {
      labels: overviewData.value.map(item => item.period),
      datasets: [
        {
          label: 'Total Events',
          data: overviewData.value.map(item => item.total_events),
          borderColor: '#3B82F6',
          backgroundColor: 'rgba(59, 130, 246, 0.1)',
          fill: true,
          tension: 0.4
        },
        {
          label: 'Success Count',
          data: overviewData.value.map(item => item.success_count),
          borderColor: '#10B981',
          backgroundColor: 'rgba(16, 185, 129, 0.1)',
          fill: false,
          tension: 0.4
        }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: {
        intersect: false,
        mode: 'index'
      },
      plugins: {
        legend: {
          labels: {
            color: isDark ? '#E5E7EB' : '#374151'
          }
        }
      },
      scales: {
        x: {
          grid: {
            color: isDark ? '#374151' : '#E5E7EB'
          },
          ticks: {
            color: isDark ? '#9CA3AF' : '#6B7280'
          }
        },
        y: {
          grid: {
            color: isDark ? '#374151' : '#E5E7EB'
          },
          ticks: {
            color: isDark ? '#9CA3AF' : '#6B7280'
          }
        }
      }
    }
  });
}

function setupMethodsChart() {
  if (!methodsChart.value || !methodsData.value.length) return;

  const ctx = methodsChart.value.getContext('2d');

  if (methodsChartInstance) {
    methodsChartInstance.destroy();
  }

  const isDark = document.documentElement.classList.contains('dark');

  methodsChartInstance = new Chart(ctx, {
    type: 'doughnut',
    data: {
      labels: methodsData.value.map(item => `${item.icon} ${item.method.replace('_', ' ').toUpperCase()}`),
      datasets: [{
        data: methodsData.value.map(item => item.total_usage),
        backgroundColor: [
          '#3B82F6', // Blue
          '#10B981', // Green
          '#F59E0B', // Yellow
          '#EF4444', // Red
          '#8B5CF6'  // Purple
        ],
        borderWidth: 0
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: {
          position: 'bottom',
          labels: {
            padding: 20,
            color: isDark ? '#E5E7EB' : '#374151'
          }
        }
      }
    }
  });
}

function setupSuccessChart() {
  if (!successChart.value || !overviewData.value.length) return;

  const ctx = successChart.value.getContext('2d');

  if (successChartInstance) {
    successChartInstance.destroy();
  }

  const isDark = document.documentElement.classList.contains('dark');

  successChartInstance = new Chart(ctx, {
    type: 'bar',
    data: {
      labels: overviewData.value.map(item => item.period),
      datasets: [
        {
          label: 'Success Count',
          data: overviewData.value.map(item => item.success_count),
          backgroundColor: '#10B981',
          stack: 'stack1'
        },
        {
          label: 'Failure Count',
          data: overviewData.value.map(item => item.failure_count),
          backgroundColor: '#EF4444',
          stack: 'stack1'
        }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: {
        intersect: false,
        mode: 'index'
      },
      plugins: {
        legend: {
          labels: {
            color: isDark ? '#E5E7EB' : '#374151'
          }
        }
      },
      scales: {
        x: {
          stacked: true,
          grid: {
            color: isDark ? '#374151' : '#E5E7EB'
          },
          ticks: {
            color: isDark ? '#9CA3AF' : '#6B7280'
          }
        },
        y: {
          stacked: true,
          grid: {
            color: isDark ? '#374151' : '#E5E7EB'
          },
          ticks: {
            color: isDark ? '#9CA3AF' : '#6B7280'
          }
        }
      }
    }
  });
}

// Lifecycle
onMounted(async () => {
  // Load data first
  await Promise.all([
    analyticsStore.fetchOverview(),
    analyticsStore.fetchMethods(),
    analyticsStore.fetchGeographic(),
    analyticsStore.fetchLiveStats()
  ]);

  // Setup charts after data is loaded
  nextTick(() => {
    setupTimelineChart();
    setupMethodsChart();
    setupSuccessChart();
  });
});

// Watch for data changes
watch(overviewData, () => {
  nextTick(() => {
    setupTimelineChart();
    setupSuccessChart();
  });
});

watch(methodsData, () => {
  nextTick(() => {
    setupMethodsChart();
  });
});
</script>