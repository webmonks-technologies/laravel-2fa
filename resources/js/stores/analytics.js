/**
 * Analytics Store - Pinia store for managing analytics data
 */

import { defineStore } from 'pinia';
import { ref, computed } from 'vue';
import axios from 'axios';

export const useAnalyticsStore = defineStore('analytics', () => {
    // State
    const isLoading = ref(false);
    const error = ref(null);
    const lastUpdated = ref(null);

    // Dashboard data
    const overviewData = ref([]);
    const overviewSummary = ref({});
    const methodsData = ref([]);
    const geographicData = ref([]);
    const securityData = ref([]);
    const providersData = ref([]);
    const realtimeActivity = ref([]);
    const liveStats = ref({});

    // Filters
    const currentTenantId = ref(null);
    const dateRange = ref({
        start: new Date(Date.now() - 30 * 24 * 60 * 60 * 1000).toISOString().split('T')[0],
        end: new Date().toISOString().split('T')[0]
    });
    const granularity = ref('day');

    // Computed
    const hasData = computed(() => overviewData.value.length > 0);
    const totalEvents = computed(() => overviewSummary.value.total_events || 0);
    const successRate = computed(() => overviewSummary.value.success_rate || 0);
    const securityIncidents = computed(() => overviewSummary.value.security_incidents || 0);

    const riskLevel = computed(() => {
        const incidents = securityIncidents.value;
        const total = totalEvents.value;

        if (total === 0) return 'unknown';

        const incidentRate = (incidents / total) * 100;

        if (incidentRate === 0) return 'low';
        if (incidentRate < 1) return 'low';
        if (incidentRate < 5) return 'medium';
        if (incidentRate < 10) return 'high';
        return 'critical';
    });

    const riskColor = computed(() => {
        switch (riskLevel.value) {
            case 'low': return '#10B981'; // green
            case 'medium': return '#F59E0B'; // yellow
            case 'high': return '#EF4444'; // red
            case 'critical': return '#7C2D12'; // dark red
            default: return '#6B7280'; // gray
        }
    });

    // Actions
    async function fetchOverview() {
        isLoading.value = true;
        error.value = null;

        try {
            const response = await axios.get('/2fa/api/analytics/overview', {
                params: {
                    start_date: dateRange.value.start,
                    end_date: dateRange.value.end,
                    tenant_id: currentTenantId.value,
                    granularity: granularity.value
                }
            });

            overviewData.value = response.data.data;
            overviewSummary.value = response.data.summary;
            lastUpdated.value = new Date();
        } catch (err) {
            error.value = err.response?.data?.message || 'Failed to fetch overview data';
            console.error('Analytics overview error:', err);
        } finally {
            isLoading.value = false;
        }
    }

    async function fetchMethods() {
        try {
            const response = await axios.get('/2fa/api/analytics/methods', {
                params: {
                    start_date: dateRange.value.start,
                    end_date: dateRange.value.end,
                    tenant_id: currentTenantId.value
                }
            });

            methodsData.value = response.data.data;
        } catch (err) {
            error.value = err.response?.data?.message || 'Failed to fetch methods data';
            console.error('Methods analytics error:', err);
        }
    }

    async function fetchGeographic() {
        try {
            const response = await axios.get('/2fa/api/analytics/geographic', {
                params: {
                    start_date: dateRange.value.start,
                    end_date: dateRange.value.end,
                    tenant_id: currentTenantId.value
                }
            });

            geographicData.value = response.data.data;
        } catch (err) {
            error.value = err.response?.data?.message || 'Failed to fetch geographic data';
            console.error('Geographic analytics error:', err);
        }
    }

    async function fetchSecurity() {
        try {
            const response = await axios.get('/2fa/api/analytics/security', {
                params: {
                    start_date: dateRange.value.start,
                    end_date: dateRange.value.end,
                    tenant_id: currentTenantId.value
                }
            });

            securityData.value = response.data.data;
        } catch (err) {
            error.value = err.response?.data?.message || 'Failed to fetch security data';
            console.error('Security analytics error:', err);
        }
    }

    async function fetchProviders() {
        try {
            const response = await axios.get('/2fa/api/analytics/providers', {
                params: {
                    start_date: dateRange.value.start,
                    end_date: dateRange.value.end,
                    tenant_id: currentTenantId.value
                }
            });

            providersData.value = response.data.data;
        } catch (err) {
            error.value = err.response?.data?.message || 'Failed to fetch providers data';
            console.error('Providers analytics error:', err);
        }
    }

    async function fetchRealtimeActivity() {
        try {
            const response = await axios.get('/2fa/api/analytics/realtime', {
                params: {
                    tenant_id: currentTenantId.value,
                    limit: 50
                }
            });

            realtimeActivity.value = response.data.data;
        } catch (err) {
            console.error('Realtime activity error:', err);
        }
    }

    async function fetchLiveStats() {
        try {
            const response = await axios.get('/2fa/api/analytics/stats', {
                params: {
                    tenant_id: currentTenantId.value
                }
            });

            liveStats.value = response.data;
        } catch (err) {
            console.error('Live stats error:', err);
        }
    }

    async function exportData(format, type) {
        isLoading.value = true;

        try {
            const response = await axios.post('/2fa/api/analytics/export', {
                format,
                type,
                start_date: dateRange.value.start,
                end_date: dateRange.value.end,
                tenant_id: currentTenantId.value
            }, {
                responseType: 'blob'
            });

            // Create download link
            const blob = new Blob([response.data]);
            const url = window.URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;

            const filename = response.headers['content-disposition']
                ?.split('filename=')[1]
                ?.replace(/"/g, '') || `analytics-${type}-${Date.now()}.${format}`;

            link.download = filename;
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
            window.URL.revokeObjectURL(url);

            return true;
        } catch (err) {
            error.value = err.response?.data?.message || 'Export failed';
            console.error('Export error:', err);
            return false;
        } finally {
            isLoading.value = false;
        }
    }

    async function refreshAll() {
        await Promise.all([
            fetchOverview(),
            fetchMethods(),
            fetchGeographic(),
            fetchSecurity(),
            fetchProviders(),
            fetchRealtimeActivity(),
            fetchLiveStats()
        ]);
    }

    function updateDateRange(start, end) {
        dateRange.value = { start, end };
    }

    function setGranularity(newGranularity) {
        granularity.value = newGranularity;
    }

    function setTenantId(tenantId) {
        currentTenantId.value = tenantId;
    }

    function addRealtimeEvent(event) {
        // Add new event to the beginning of the array
        realtimeActivity.value.unshift(event);

        // Keep only the latest 100 events
        if (realtimeActivity.value.length > 100) {
            realtimeActivity.value = realtimeActivity.value.slice(0, 100);
        }

        // Update live stats
        if (liveStats.value.today) {
            liveStats.value.today.total_events += 1;

            if (event.success) {
                const currentTotal = liveStats.value.today.total_events;
                const currentSuccessRate = liveStats.value.today.success_rate || 0;
                const previousSuccessCount = Math.round((currentSuccessRate / 100) * (currentTotal - 1));
                const newSuccessCount = previousSuccessCount + 1;
                liveStats.value.today.success_rate = (newSuccessCount / currentTotal) * 100;
            }

            if (event.is_incident) {
                liveStats.value.today.security_incidents += 1;
            }
        }
    }

    function clearError() {
        error.value = null;
    }

    return {
        // State
        isLoading,
        error,
        lastUpdated,
        overviewData,
        overviewSummary,
        methodsData,
        geographicData,
        securityData,
        providersData,
        realtimeActivity,
        liveStats,
        currentTenantId,
        dateRange,
        granularity,

        // Computed
        hasData,
        totalEvents,
        successRate,
        securityIncidents,
        riskLevel,
        riskColor,

        // Actions
        fetchOverview,
        fetchMethods,
        fetchGeographic,
        fetchSecurity,
        fetchProviders,
        fetchRealtimeActivity,
        fetchLiveStats,
        exportData,
        refreshAll,
        updateDateRange,
        setGranularity,
        setTenantId,
        addRealtimeEvent,
        clearError
    };
});