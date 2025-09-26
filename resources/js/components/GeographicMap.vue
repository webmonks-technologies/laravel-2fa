<template>
  <div class="space-y-6">
    <!-- Geographic Overview Header -->
    <div class="bg-white dark:bg-gray-800 rounded-lg shadow">
      <div class="p-6">
        <div class="flex items-center justify-between">
          <div>
            <h2 class="text-2xl font-bold text-gray-900 dark:text-white">
              Geographic Distribution
            </h2>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
              Global usage patterns and regional security insights
            </p>
          </div>
          <div class="flex items-center space-x-6">
            <div class="text-center">
              <div class="text-2xl font-bold text-blue-600 dark:text-blue-400">
                {{ totalCountries }}
              </div>
              <div class="text-xs font-medium text-gray-600 dark:text-gray-400">
                Countries
              </div>
            </div>
            <div class="text-center">
              <div class="text-2xl font-bold text-green-600 dark:text-green-400">
                {{ formatNumber(totalEvents) }}
              </div>
              <div class="text-xs font-medium text-gray-600 dark:text-gray-400">
                Total Events
              </div>
            </div>
            <div class="text-center">
              <div class="text-2xl font-bold text-purple-600 dark:text-purple-400">
                {{ formatNumber(totalUsers) }}
              </div>
              <div class="text-xs font-medium text-gray-600 dark:text-gray-400">
                Unique Users
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Map and Statistics -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
      <!-- World Map Placeholder -->
      <div class="lg:col-span-2 bg-white dark:bg-gray-800 rounded-lg shadow">
        <div class="p-6 border-b border-gray-200 dark:border-gray-700">
          <div class="flex items-center justify-between">
            <h3 class="text-lg font-medium text-gray-900 dark:text-white">
              Global Activity Map
            </h3>
            <div class="flex items-center space-x-4">
              <div class="flex items-center space-x-2 text-sm">
                <div class="w-3 h-3 bg-green-500 rounded-full"></div>
                <span class="text-gray-600 dark:text-gray-400">Low Risk</span>
              </div>
              <div class="flex items-center space-x-2 text-sm">
                <div class="w-3 h-3 bg-yellow-500 rounded-full"></div>
                <span class="text-gray-600 dark:text-gray-400">Medium Risk</span>
              </div>
              <div class="flex items-center space-x-2 text-sm">
                <div class="w-3 h-3 bg-red-500 rounded-full"></div>
                <span class="text-gray-600 dark:text-gray-400">High Risk</span>
              </div>
            </div>
          </div>
        </div>
        <div class="p-6">
          <!-- SVG World Map Placeholder -->
          <div class="bg-gray-50 dark:bg-gray-700 rounded-lg h-80 flex items-center justify-center">
            <div class="text-center">
              <div class="text-6xl mb-4">🌍</div>
              <p class="text-gray-600 dark:text-gray-400 font-medium">Interactive World Map</p>
              <p class="text-sm text-gray-500 dark:text-gray-500 mt-2">
                Click on countries to view detailed analytics
              </p>
              <!-- This would be replaced with an actual map library like D3.js or Leaflet -->
              <div class="mt-4 grid grid-cols-6 gap-2 max-w-md mx-auto">
                <div
                  v-for="(country, index) in topCountries.slice(0, 12)"
                  :key="country.country_code"
                  @click="selectCountry(country)"
                  :class="[
                    'p-2 rounded-lg cursor-pointer transition-colors text-center',
                    selectedCountry?.country_code === country.country_code
                      ? 'bg-blue-100 dark:bg-blue-900/30 border-2 border-blue-500'
                      : 'bg-white dark:bg-gray-600 hover:bg-gray-50 dark:hover:bg-gray-500 border border-gray-200 dark:border-gray-500'
                  ]"
                >
                  <div class="text-lg">{{ getCountryFlag(country.country_code) }}</div>
                  <div class="text-xs font-medium text-gray-900 dark:text-white mt-1">
                    {{ country.country_code }}
                  </div>
                  <div class="text-xs text-gray-600 dark:text-gray-400">
                    {{ formatNumber(country.total_events) }}
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Country Statistics -->
      <div class="space-y-6">
        <!-- Selected Country Details -->
        <div v-if="selectedCountry" class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
          <div class="flex items-center space-x-3 mb-4">
            <span class="text-3xl">{{ getCountryFlag(selectedCountry.country_code) }}</span>
            <div>
              <h4 class="text-lg font-medium text-gray-900 dark:text-white">
                {{ selectedCountry.country_name || selectedCountry.country_code }}
              </h4>
              <p class="text-sm text-gray-600 dark:text-gray-400">
                {{ getRiskLevelText(selectedCountry.risk_level) }} Risk Level
              </p>
            </div>
          </div>

          <div class="space-y-4">
            <div class="flex justify-between">
              <span class="text-sm text-gray-600 dark:text-gray-400">Total Events</span>
              <span class="font-medium text-gray-900 dark:text-white">
                {{ formatNumber(selectedCountry.total_events) }}
              </span>
            </div>
            <div class="flex justify-between">
              <span class="text-sm text-gray-600 dark:text-gray-400">Unique Users</span>
              <span class="font-medium text-gray-900 dark:text-white">
                {{ formatNumber(selectedCountry.unique_users) }}
              </span>
            </div>
            <div class="flex justify-between">
              <span class="text-sm text-gray-600 dark:text-gray-400">Success Rate</span>
              <span class="font-medium text-gray-900 dark:text-white">
                {{ selectedCountry.success_rate.toFixed(1) }}%
              </span>
            </div>
            <div class="flex justify-between">
              <span class="text-sm text-gray-600 dark:text-gray-400">Security Incidents</span>
              <span
                :class="[
                  'font-medium',
                  selectedCountry.security_incidents > 0 ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400'
                ]"
              >
                {{ selectedCountry.security_incidents }}
              </span>
            </div>
            <div class="pt-2 border-t border-gray-200 dark:border-gray-700">
              <div class="flex justify-between items-center">
                <span class="text-sm text-gray-600 dark:text-gray-400">Risk Assessment</span>
                <div class="flex items-center space-x-2">
                  <div
                    :class="[
                      'w-3 h-3 rounded-full',
                      getRiskLevelColor(selectedCountry.risk_level)
                    ]"
                  ></div>
                  <span class="text-sm font-medium text-gray-900 dark:text-white capitalize">
                    {{ selectedCountry.risk_level }}
                  </span>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Global Insights -->
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
          <h4 class="text-lg font-medium text-gray-900 dark:text-white mb-4">
            Global Insights
          </h4>
          <div class="space-y-4">
            <div class="p-4 bg-blue-50 dark:bg-blue-900/20 rounded-lg">
              <div class="flex items-center space-x-2 mb-2">
                <span class="text-lg">🌟</span>
                <span class="font-medium text-gray-900 dark:text-white">Top Region</span>
              </div>
              <p class="text-sm text-gray-600 dark:text-gray-400">
                {{ getTopRegion() }} leads with {{ getTopRegionPercentage() }}% of global activity
              </p>
            </div>

            <div class="p-4 bg-green-50 dark:bg-green-900/20 rounded-lg">
              <div class="flex items-center space-x-2 mb-2">
                <span class="text-lg">🛡️</span>
                <span class="font-medium text-gray-900 dark:text-white">Safest Region</span>
              </div>
              <p class="text-sm text-gray-600 dark:text-gray-400">
                {{ getSafestRegion() }} has the highest success rate at {{ getSafestRegionRate() }}%
              </p>
            </div>

            <div class="p-4 bg-yellow-50 dark:bg-yellow-900/20 rounded-lg">
              <div class="flex items-center space-x-2 mb-2">
                <span class="text-lg">⚠️</span>
                <span class="font-medium text-gray-900 dark:text-white">Watch List</span>
              </div>
              <p class="text-sm text-gray-600 dark:text-gray-400">
                {{ getWatchListCount() }} regions require additional monitoring
              </p>
            </div>
          </div>
        </div>

        <!-- Time Zone Activity -->
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
          <h4 class="text-lg font-medium text-gray-900 dark:text-white mb-4">
            Peak Activity Times
          </h4>
          <div class="space-y-3">
            <div
              v-for="timeSlot in peakActivityTimes"
              :key="timeSlot.hour"
              class="flex items-center justify-between"
            >
              <div class="flex items-center space-x-2">
                <span class="text-lg">🕐</span>
                <span class="text-sm font-medium text-gray-900 dark:text-white">
                  {{ timeSlot.hour }}:00 - {{ (timeSlot.hour + 1) % 24 }}:00 UTC
                </span>
              </div>
              <div class="flex items-center space-x-2">
                <div class="w-16 bg-gray-200 dark:bg-gray-700 rounded-full h-2">
                  <div
                    class="h-2 rounded-full bg-blue-500"
                    :style="{ width: `${(timeSlot.activity / maxActivity) * 100}%` }"
                  ></div>
                </div>
                <span class="text-sm text-gray-500 dark:text-gray-400 w-8 text-right">
                  {{ timeSlot.activity }}
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Country Rankings Table -->
    <div class="bg-white dark:bg-gray-800 rounded-lg shadow">
      <div class="p-6 border-b border-gray-200 dark:border-gray-700">
        <div class="flex items-center justify-between">
          <h3 class="text-lg font-medium text-gray-900 dark:text-white">
            Country Rankings
          </h3>
          <div class="flex space-x-2">
            <button
              v-for="metric in sortMetrics"
              :key="metric.key"
              @click="setSortMetric(metric.key)"
              :class="[
                'px-3 py-1 text-sm rounded-md transition-colors',
                currentSortMetric === metric.key
                  ? 'bg-blue-100 dark:bg-blue-900/30 text-blue-700 dark:text-blue-300'
                  : 'text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-300'
              ]"
            >
              {{ metric.label }}
            </button>
          </div>
        </div>
      </div>
      <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
          <thead class="bg-gray-50 dark:bg-gray-700">
            <tr>
              <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                Rank
              </th>
              <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                Country
              </th>
              <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                Events
              </th>
              <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                Users
              </th>
              <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                Success Rate
              </th>
              <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                Incidents
              </th>
              <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                Risk Level
              </th>
            </tr>
          </thead>
          <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
            <tr
              v-for="(country, index) in sortedCountries"
              :key="country.country_code"
              @click="selectCountry(country)"
              class="hover:bg-gray-50 dark:hover:bg-gray-700 cursor-pointer transition-colors"
            >
              <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white">
                #{{ index + 1 }}
              </td>
              <td class="px-6 py-4 whitespace-nowrap">
                <div class="flex items-center space-x-3">
                  <span class="text-xl">{{ getCountryFlag(country.country_code) }}</span>
                  <div>
                    <div class="text-sm font-medium text-gray-900 dark:text-white">
                      {{ country.country_name || country.country_code }}
                    </div>
                    <div class="text-xs text-gray-500 dark:text-gray-400">
                      {{ country.country_code }}
                    </div>
                  </div>
                </div>
              </td>
              <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white">
                {{ formatNumber(country.total_events) }}
              </td>
              <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white">
                {{ formatNumber(country.unique_users) }}
              </td>
              <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white">
                {{ country.success_rate.toFixed(1) }}%
              </td>
              <td class="px-6 py-4 whitespace-nowrap">
                <span
                  :class="[
                    'text-sm font-medium',
                    country.security_incidents > 0 ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400'
                  ]"
                >
                  {{ country.security_incidents }}
                </span>
              </td>
              <td class="px-6 py-4 whitespace-nowrap">
                <div class="flex items-center space-x-2">
                  <div
                    :class="[
                      'w-3 h-3 rounded-full',
                      getRiskLevelColor(country.risk_level)
                    ]"
                  ></div>
                  <span class="text-sm font-medium text-gray-900 dark:text-white capitalize">
                    {{ country.risk_level }}
                  </span>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import { useAnalyticsStore } from '../stores/analytics';

// Store
const analyticsStore = useAnalyticsStore();

// Local state
const selectedCountry = ref(null);
const currentSortMetric = ref('total_events');

// Sort options
const sortMetrics = [
  { key: 'total_events', label: 'Events' },
  { key: 'unique_users', label: 'Users' },
  { key: 'success_rate', label: 'Success Rate' },
  { key: 'security_incidents', label: 'Incidents' }
];

// Mock data for demonstration
const peakActivityTimes = [
  { hour: 9, activity: 245 },
  { hour: 13, activity: 189 },
  { hour: 15, activity: 167 },
  { hour: 11, activity: 134 },
  { hour: 14, activity: 123 }
];

// Computed
const geographicData = computed(() => analyticsStore.geographicData);

const topCountries = computed(() => {
  return [...geographicData.value]
    .sort((a, b) => b.total_events - a.total_events);
});

const sortedCountries = computed(() => {
  return [...geographicData.value]
    .sort((a, b) => {
      const aValue = a[currentSortMetric.value];
      const bValue = b[currentSortMetric.value];
      return bValue - aValue;
    });
});

const totalCountries = computed(() => geographicData.value.length);
const totalEvents = computed(() => geographicData.value.reduce((sum, country) => sum + country.total_events, 0));
const totalUsers = computed(() => geographicData.value.reduce((sum, country) => sum + country.unique_users, 0));

const maxActivity = computed(() => {
  return Math.max(...peakActivityTimes.map(slot => slot.activity));
});

// Methods
function formatNumber(num) {
  if (num >= 1000000) return (num / 1000000).toFixed(1) + 'M';
  if (num >= 1000) return (num / 1000).toFixed(1) + 'K';
  return num.toString();
}

function getCountryFlag(countryCode) {
  // This is a simplified flag representation
  // In a real implementation, you'd use a proper flag library or Unicode flags
  const flags = {
    'US': '🇺🇸', 'CA': '🇨🇦', 'GB': '🇬🇧', 'DE': '🇩🇪', 'FR': '🇫🇷',
    'JP': '🇯🇵', 'AU': '🇦🇺', 'BR': '🇧🇷', 'IN': '🇮🇳', 'CN': '🇨🇳',
    'IT': '🇮🇹', 'ES': '🇪🇸', 'RU': '🇷🇺', 'KR': '🇰🇷', 'NL': '🇳🇱'
  };
  return flags[countryCode] || '🌍';
}

function getRiskLevelColor(level) {
  switch (level) {
    case 'critical': return 'bg-red-600';
    case 'high': return 'bg-red-500';
    case 'medium': return 'bg-yellow-500';
    case 'low': return 'bg-green-500';
    default: return 'bg-gray-500';
  }
}

function getRiskLevelText(level) {
  return level ? level.charAt(0).toUpperCase() + level.slice(1) : 'Unknown';
}

function selectCountry(country) {
  selectedCountry.value = country;
}

function setSortMetric(metric) {
  currentSortMetric.value = metric;
}

function getTopRegion() {
  if (topCountries.value.length === 0) return 'Unknown';
  return topCountries.value[0].country_name || topCountries.value[0].country_code;
}

function getTopRegionPercentage() {
  if (topCountries.value.length === 0 || totalEvents.value === 0) return 0;
  return ((topCountries.value[0].total_events / totalEvents.value) * 100).toFixed(1);
}

function getSafestRegion() {
  const safest = [...geographicData.value]
    .sort((a, b) => b.success_rate - a.success_rate)[0];
  return safest ? (safest.country_name || safest.country_code) : 'Unknown';
}

function getSafestRegionRate() {
  const safest = [...geographicData.value]
    .sort((a, b) => b.success_rate - a.success_rate)[0];
  return safest ? safest.success_rate.toFixed(1) : 0;
}

function getWatchListCount() {
  return geographicData.value.filter(country =>
    country.risk_level === 'high' || country.risk_level === 'critical'
  ).length;
}

// Lifecycle
onMounted(async () => {
  await analyticsStore.fetchGeographic();

  // Select the first country by default
  if (geographicData.value.length > 0) {
    selectedCountry.value = topCountries.value[0];
  }
});
</script>