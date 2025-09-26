<template>
  <div class="space-y-6">
    <!-- Security Status Header -->
    <div class="bg-white dark:bg-gray-800 rounded-lg shadow">
      <div class="p-6">
        <div class="flex items-center justify-between">
          <div>
            <h2 class="text-2xl font-bold text-gray-900 dark:text-white">
              Security Monitor
            </h2>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
              Real-time security threat detection and incident monitoring
            </p>
          </div>
          <div class="flex items-center space-x-4">
            <div class="text-center">
              <div
                :class="[
                  'w-4 h-4 rounded-full mx-auto mb-1',
                  getRiskLevelColor(currentRiskLevel)
                ]"
              ></div>
              <div class="text-xs font-medium text-gray-600 dark:text-gray-400 uppercase">
                {{ currentRiskLevel }} Risk
              </div>
            </div>
            <div class="text-center">
              <div class="text-2xl font-bold" :style="{ color: getThreatColor() }">
                {{ totalThreats }}
              </div>
              <div class="text-xs font-medium text-gray-600 dark:text-gray-400">
                Active Threats
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Security Metrics Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
      <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
        <div class="flex items-center">
          <div class="flex-shrink-0">
            <div class="w-8 h-8 bg-red-100 dark:bg-red-900/30 rounded-lg flex items-center justify-center">
              🚨
            </div>
          </div>
          <div class="ml-4">
            <p class="text-sm font-medium text-gray-500 dark:text-gray-400">
              Security Incidents
            </p>
            <p class="text-2xl font-bold text-gray-900 dark:text-white">
              {{ formatNumber(securityMetrics.total_incidents || 0) }}
            </p>
          </div>
        </div>
      </div>

      <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
        <div class="flex items-center">
          <div class="flex-shrink-0">
            <div class="w-8 h-8 bg-orange-100 dark:bg-orange-900/30 rounded-lg flex items-center justify-center">
              ⚠️
            </div>
          </div>
          <div class="ml-4">
            <p class="text-sm font-medium text-gray-500 dark:text-gray-400">
              Failed Attempts
            </p>
            <p class="text-2xl font-bold text-gray-900 dark:text-white">
              {{ formatNumber(securityMetrics.failed_attempts || 0) }}
            </p>
          </div>
        </div>
      </div>

      <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
        <div class="flex items-center">
          <div class="flex-shrink-0">
            <div class="w-8 h-8 bg-purple-100 dark:bg-purple-900/30 rounded-lg flex items-center justify-center">
              🌐
            </div>
          </div>
          <div class="ml-4">
            <p class="text-sm font-medium text-gray-500 dark:text-gray-400">
              Suspicious IPs
            </p>
            <p class="text-2xl font-bold text-gray-900 dark:text-white">
              {{ securityMetrics.suspicious_ips || 0 }}
            </p>
          </div>
        </div>
      </div>

      <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
        <div class="flex items-center">
          <div class="flex-shrink-0">
            <div class="w-8 h-8 bg-blue-100 dark:bg-blue-900/30 rounded-lg flex items-center justify-center">
              🛡️
            </div>
          </div>
          <div class="ml-4">
            <p class="text-sm font-medium text-gray-500 dark-gray-400">
              Blocked Attempts
            </p>
            <p class="text-2xl font-bold text-gray-900 dark:text-white">
              {{ formatNumber(securityMetrics.blocked_attempts || 0) }}
            </p>
          </div>
        </div>
      </div>
    </div>

    <!-- Security Trends Chart -->
    <div class="bg-white dark:bg-gray-800 rounded-lg shadow">
      <div class="p-6 border-b border-gray-200 dark:border-gray-700">
        <div class="flex items-center justify-between">
          <h3 class="text-lg font-medium text-gray-900 dark:text-white">
            Security Incidents Timeline
          </h3>
          <div class="flex items-center space-x-2">
            <div class="flex items-center space-x-1">
              <div class="w-3 h-3 bg-red-500 rounded-full"></div>
              <span class="text-sm text-gray-600 dark:text-gray-400">High Risk</span>
            </div>
            <div class="flex items-center space-x-1">
              <div class="w-3 h-3 bg-yellow-500 rounded-full"></div>
              <span class="text-sm text-gray-600 dark:text-gray-400">Medium Risk</span>
            </div>
            <div class="flex items-center space-x-1">
              <div class="w-3 h-3 bg-green-500 rounded-full"></div>
              <span class="text-sm text-gray-600 dark:text-gray-400">Low Risk</span>
            </div>
          </div>
        </div>
      </div>
      <div class="p-6">
        <canvas ref="securityChart" class="w-full h-80"></canvas>
      </div>
    </div>

    <!-- Threat Intelligence and Recent Incidents -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
      <!-- Recent Security Incidents -->
      <div class="bg-white dark:bg-gray-800 rounded-lg shadow">
        <div class="p-6 border-b border-gray-200 dark:border-gray-700">
          <h3 class="text-lg font-medium text-gray-900 dark:text-white">
            Recent Security Incidents
          </h3>
        </div>
        <div class="max-h-96 overflow-y-auto">
          <div class="divide-y divide-gray-200 dark:divide-gray-700">
            <div
              v-for="incident in securityIncidents"
              :key="incident.id || incident.date + incident.failure_reason"
              class="p-4 hover:bg-gray-50 dark:hover:bg-gray-700/50"
            >
              <div class="flex items-start space-x-3">
                <div
                  :class="[
                    'flex-shrink-0 w-2 h-2 rounded-full mt-2',
                    getSeverityColor(incident.severity)
                  ]"
                ></div>
                <div class="flex-1 min-w-0">
                  <div class="flex items-center space-x-2">
                    <p class="text-sm font-medium text-gray-900 dark:text-white">
                      {{ incident.failure_reason || 'Security Incident' }}
                    </p>
                    <span
                      :class="[
                        'inline-flex items-center px-2 py-0.5 rounded text-xs font-medium',
                        getSeverityBadgeClass(incident.severity)
                      ]"
                    >
                      {{ incident.severity?.toUpperCase() || 'UNKNOWN' }}
                    </span>
                  </div>
                  <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                    {{ incident.incident_count }} incidents •
                    {{ incident.unique_ips }} unique IPs •
                    {{ incident.affected_users }} users affected
                  </p>
                  <p class="mt-1 text-xs text-gray-500 dark:text-gray-500">
                    Risk Score: {{ incident.avg_risk_score }} • {{ formatDate(incident.date) }}
                  </p>
                </div>
              </div>
            </div>
            <div v-if="securityIncidents.length === 0" class="p-8 text-center">
              <div class="text-gray-400 text-4xl mb-2">🛡️</div>
              <p class="text-gray-500 dark:text-gray-400">No security incidents detected</p>
              <p class="text-sm text-gray-400 dark:text-gray-500 mt-1">
                Your 2FA system is secure
              </p>
            </div>
          </div>
        </div>
      </div>

      <!-- Threat Intelligence -->
      <div class="space-y-6">
        <!-- Risk Assessment -->
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
          <h4 class="text-lg font-medium text-gray-900 dark:text-white mb-4">
            Risk Assessment
          </h4>
          <div class="space-y-4">
            <div class="flex items-center justify-between">
              <span class="text-sm text-gray-600 dark:text-gray-400">Current Risk Level</span>
              <div class="flex items-center space-x-2">
                <div
                  :class="['w-3 h-3 rounded-full', getRiskLevelColor(currentRiskLevel)]"
                ></div>
                <span class="text-sm font-medium text-gray-900 dark:text-white capitalize">
                  {{ currentRiskLevel }}
                </span>
              </div>
            </div>

            <div class="flex items-center justify-between">
              <span class="text-sm text-gray-600 dark:text-gray-400">Threat Score</span>
              <span class="text-sm font-medium text-gray-900 dark:text-white">
                {{ Math.round(averageRiskScore * 100) }}/100
              </span>
            </div>

            <div class="flex items-center justify-between">
              <span class="text-sm text-gray-600 dark:text-gray-400">Security Posture</span>
              <span
                :class="[
                  'text-sm font-medium',
                  getSecurityPostureColor()
                ]"
              >
                {{ getSecurityPosture() }}
              </span>
            </div>
          </div>
        </div>

        <!-- Top Attack Vectors -->
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
          <h4 class="text-lg font-medium text-gray-900 dark:text-white mb-4">
            Top Attack Vectors
          </h4>
          <div class="space-y-3">
            <div
              v-for="vector in topAttackVectors"
              :key="vector.type"
              class="flex items-center justify-between"
            >
              <div class="flex items-center space-x-2">
                <span class="text-lg">{{ getAttackVectorIcon(vector.type) }}</span>
                <span class="text-sm font-medium text-gray-900 dark:text-white">
                  {{ vector.type }}
                </span>
              </div>
              <div class="flex items-center space-x-2">
                <div class="w-16 bg-gray-200 dark:bg-gray-700 rounded-full h-2">
                  <div
                    :class="['h-2 rounded-full', getAttackVectorColor(vector.severity)]"
                    :style="{ width: `${vector.percentage}%` }"
                  ></div>
                </div>
                <span class="text-sm text-gray-500 dark:text-gray-400 w-8 text-right">
                  {{ vector.count }}
                </span>
              </div>
            </div>
          </div>
        </div>

        <!-- Security Recommendations -->
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
          <h4 class="text-lg font-medium text-gray-900 dark:text-white mb-4">
            Security Recommendations
          </h4>
          <div class="space-y-3">
            <div
              v-for="recommendation in securityRecommendations"
              :key="recommendation.id"
              class="flex items-start space-x-3 p-3 bg-blue-50 dark:bg-blue-900/20 rounded-lg"
            >
              <div class="flex-shrink-0">
                <span class="text-lg">{{ recommendation.icon }}</span>
              </div>
              <div class="flex-1">
                <p class="text-sm font-medium text-gray-900 dark:text-white">
                  {{ recommendation.title }}
                </p>
                <p class="text-xs text-gray-600 dark:text-gray-400 mt-1">
                  {{ recommendation.description }}
                </p>
              </div>
              <div
                :class="[
                  'flex-shrink-0 px-2 py-1 rounded text-xs font-medium',
                  getPriorityBadgeClass(recommendation.priority)
                ]"
              >
                {{ recommendation.priority }}
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Real-time Security Feed -->
    <div class="bg-white dark:bg-gray-800 rounded-lg shadow">
      <div class="p-6 border-b border-gray-200 dark:border-gray-700">
        <div class="flex items-center justify-between">
          <h3 class="text-lg font-medium text-gray-900 dark:text-white">
            Real-time Security Feed
          </h3>
          <div class="flex items-center space-x-2">
            <div class="flex items-center space-x-1">
              <div class="w-2 h-2 bg-green-500 rounded-full animate-pulse"></div>
              <span class="text-sm text-gray-600 dark:text-gray-400">Live</span>
            </div>
          </div>
        </div>
      </div>
      <div class="max-h-80 overflow-y-auto">
        <div class="divide-y divide-gray-200 dark:divide-gray-700">
          <div
            v-for="event in securityFeed"
            :key="event.id"
            class="p-4 hover:bg-gray-50 dark:hover:bg-gray-700/50"
          >
            <div class="flex items-center space-x-3">
              <span class="text-2xl">{{ event.event_icon }}</span>
              <div class="flex-1 min-w-0">
                <div class="flex items-center space-x-2">
                  <span class="font-medium text-gray-900 dark:text-white">
                    {{ event.event_type.replace('_', ' ').toUpperCase() }}
                  </span>
                  <span
                    v-if="event.is_incident"
                    class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-300"
                  >
                    High Risk
                  </span>
                </div>
                <div class="flex items-center space-x-2 mt-1">
                  <span class="text-sm text-gray-500 dark:text-gray-400">
                    {{ event.ip_address }} • {{ event.location || 'Unknown Location' }}
                  </span>
                  <span class="text-sm text-gray-500 dark:text-gray-400">
                    • {{ event.relative_time }}
                  </span>
                </div>
              </div>
              <div class="flex items-center">
                <span
                  :class="[
                    'inline-flex items-center px-2 py-0.5 rounded text-xs font-medium',
                    event.success
                      ? 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300'
                      : 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-300'
                  ]"
                >
                  {{ event.success ? 'Success' : 'Failed' }}
                </span>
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
const securityChart = ref(null);
let securityChartInstance = null;

// Computed
const securityData = computed(() => analyticsStore.securityData);
const realtimeActivity = computed(() => analyticsStore.realtimeActivity);

const securityIncidents = computed(() => securityData.value.slice(0, 10));
const securityFeed = computed(() => realtimeActivity.value.filter(event => event.is_incident || !event.success));

const totalThreats = computed(() => {
  return securityData.value.reduce((sum, item) => sum + item.incident_count, 0);
});

const averageRiskScore = computed(() => {
  const scores = securityData.value.map(item => item.avg_risk_score).filter(score => score > 0);
  return scores.length > 0 ? scores.reduce((sum, score) => sum + score, 0) / scores.length : 0;
});

const currentRiskLevel = computed(() => {
  const score = averageRiskScore.value;
  if (score >= 0.8) return 'critical';
  if (score >= 0.6) return 'high';
  if (score >= 0.4) return 'medium';
  return 'low';
});

const securityMetrics = computed(() => {
  return {
    total_incidents: totalThreats.value,
    failed_attempts: realtimeActivity.value.filter(event => !event.success).length,
    suspicious_ips: new Set(securityFeed.value.map(event => event.ip_address)).size,
    blocked_attempts: securityFeed.value.filter(event => event.event_type === 'blocked').length
  };
});

const topAttackVectors = computed(() => {
  const vectors = [
    { type: 'Brute Force', count: 25, severity: 'high', percentage: 45 },
    { type: 'Credential Stuffing', count: 18, severity: 'high', percentage: 35 },
    { type: 'Suspicious Location', count: 12, severity: 'medium', percentage: 25 },
    { type: 'Multiple Failures', count: 8, severity: 'medium', percentage: 15 },
    { type: 'Anomalous Behavior', count: 5, severity: 'low', percentage: 10 }
  ];
  return vectors;
});

const securityRecommendations = computed(() => [
  {
    id: 1,
    icon: '🔒',
    title: 'Enable Account Lockout',
    description: 'Implement automatic account lockout after multiple failed attempts',
    priority: 'high'
  },
  {
    id: 2,
    icon: '🌐',
    title: 'GeoIP Filtering',
    description: 'Block or flag attempts from suspicious geographic locations',
    priority: 'medium'
  },
  {
    id: 3,
    icon: '📧',
    title: 'Security Alerts',
    description: 'Set up email notifications for security incidents',
    priority: 'medium'
  },
  {
    id: 4,
    icon: '🔍',
    title: 'Enhanced Monitoring',
    description: 'Increase monitoring frequency during high-risk periods',
    priority: 'low'
  }
]);

// Methods
function formatNumber(num) {
  if (num >= 1000000) return (num / 1000000).toFixed(1) + 'M';
  if (num >= 1000) return (num / 1000).toFixed(1) + 'K';
  return num.toString();
}

function formatDate(dateString) {
  return new Date(dateString).toLocaleDateString('en-US', {
    month: 'short',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit'
  });
}

function getRiskLevelColor(level) {
  switch (level) {
    case 'critical': return 'bg-red-500';
    case 'high': return 'bg-red-400';
    case 'medium': return 'bg-yellow-500';
    case 'low': return 'bg-green-500';
    default: return 'bg-gray-500';
  }
}

function getThreatColor() {
  if (totalThreats.value === 0) return '#10B981'; // green
  if (totalThreats.value < 10) return '#F59E0B'; // yellow
  return '#EF4444'; // red
}

function getSeverityColor(severity) {
  switch (severity) {
    case 'critical': return 'bg-red-600';
    case 'high': return 'bg-red-500';
    case 'medium': return 'bg-yellow-500';
    case 'low': return 'bg-green-500';
    default: return 'bg-gray-500';
  }
}

function getSeverityBadgeClass(severity) {
  switch (severity) {
    case 'critical':
    case 'high':
      return 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-300';
    case 'medium':
      return 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-300';
    case 'low':
      return 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300';
    default:
      return 'bg-gray-100 text-gray-800 dark:bg-gray-900/30 dark:text-gray-300';
  }
}

function getSecurityPosture() {
  const score = averageRiskScore.value;
  if (score >= 0.8) return 'Critical';
  if (score >= 0.6) return 'Poor';
  if (score >= 0.4) return 'Fair';
  if (score >= 0.2) return 'Good';
  return 'Excellent';
}

function getSecurityPostureColor() {
  const posture = getSecurityPosture();
  switch (posture) {
    case 'Critical': return 'text-red-600';
    case 'Poor': return 'text-red-500';
    case 'Fair': return 'text-yellow-600';
    case 'Good': return 'text-green-600';
    case 'Excellent': return 'text-green-700';
    default: return 'text-gray-600';
  }
}

function getAttackVectorIcon(type) {
  switch (type) {
    case 'Brute Force': return '🔨';
    case 'Credential Stuffing': return '🗂️';
    case 'Suspicious Location': return '🌍';
    case 'Multiple Failures': return '❌';
    case 'Anomalous Behavior': return '🔍';
    default: return '⚠️';
  }
}

function getAttackVectorColor(severity) {
  switch (severity) {
    case 'high': return 'bg-red-500';
    case 'medium': return 'bg-yellow-500';
    case 'low': return 'bg-green-500';
    default: return 'bg-gray-500';
  }
}

function getPriorityBadgeClass(priority) {
  switch (priority) {
    case 'high':
      return 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-300';
    case 'medium':
      return 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-300';
    case 'low':
      return 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300';
    default:
      return 'bg-gray-100 text-gray-800 dark:bg-gray-900/30 dark:text-gray-300';
  }
}

function setupSecurityChart() {
  if (!securityChart.value || !securityData.value.length) return;

  const ctx = securityChart.value.getContext('2d');

  if (securityChartInstance) {
    securityChartInstance.destroy();
  }

  const isDark = document.documentElement.classList.contains('dark');

  securityChartInstance = new Chart(ctx, {
    type: 'line',
    data: {
      labels: securityData.value.map(item => formatDate(item.date)),
      datasets: [
        {
          label: 'Security Incidents',
          data: securityData.value.map(item => item.incident_count),
          borderColor: '#EF4444',
          backgroundColor: 'rgba(239, 68, 68, 0.1)',
          fill: true,
          tension: 0.4
        },
        {
          label: 'Risk Score (×10)',
          data: securityData.value.map(item => item.avg_risk_score * 10),
          borderColor: '#F59E0B',
          backgroundColor: 'rgba(245, 158, 11, 0.1)',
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

// Lifecycle
onMounted(async () => {
  await analyticsStore.fetchSecurity();
  nextTick(() => {
    setupSecurityChart();
  });
});

// Watch for data changes
watch(securityData, () => {
  nextTick(() => {
    setupSecurityChart();
  });
});
</script>