/**
 * WebSocket Store - Pinia store for managing real-time WebSocket connections
 */

import { defineStore } from 'pinia';
import { ref, computed } from 'vue';

export const useWebSocketStore = defineStore('websocket', () => {
    // State
    const connection = ref(null);
    const isConnected = ref(false);
    const isConnecting = ref(false);
    const connectionError = ref(null);
    const lastHeartbeat = ref(null);
    const reconnectAttempts = ref(0);
    const maxReconnectAttempts = ref(5);

    // Connection config
    const config = ref({
        url: window.wsUrl || 'ws://localhost:6001',
        channels: ['analytics', 'analytics.dashboard'],
        auth: {
            headers: {
                'Authorization': `Bearer ${window.wsToken || ''}`,
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
            }
        }
    });

    // Computed
    const connectionStatus = computed(() => {
        if (isConnecting.value) return 'connecting';
        if (isConnected.value) return 'connected';
        if (connectionError.value) return 'error';
        return 'disconnected';
    });

    const connectionStatusColor = computed(() => {
        switch (connectionStatus.value) {
            case 'connected': return '#10B981'; // green
            case 'connecting': return '#F59E0B'; // yellow
            case 'error': return '#EF4444'; // red
            case 'disconnected': return '#6B7280'; // gray
            default: return '#6B7280';
        }
    });

    const shouldReconnect = computed(() => {
        return reconnectAttempts.value < maxReconnectAttempts.value &&
               !isConnected.value &&
               !isConnecting.value;
    });

    // Actions
    function connect() {
        if (isConnected.value || isConnecting.value) {
            return Promise.resolve();
        }

        return new Promise((resolve, reject) => {
            try {
                isConnecting.value = true;
                connectionError.value = null;

                // Check if Laravel Echo is available
                if (typeof window.Echo === 'undefined') {
                    console.warn('Laravel Echo not available, using direct WebSocket connection');
                    connectDirectWebSocket(resolve, reject);
                    return;
                }

                // Use Laravel Echo for Pusher/Socket.IO
                connectWithEcho(resolve, reject);

            } catch (error) {
                console.error('WebSocket connection error:', error);
                connectionError.value = error.message;
                isConnecting.value = false;
                reject(error);
            }
        });
    }

    function connectWithEcho(resolve, reject) {
        try {
            // Subscribe to analytics channels
            const analyticsChannel = window.Echo.channel('analytics');
            const dashboardChannel = window.Echo.join('analytics.dashboard');

            // Set up event listeners
            analyticsChannel.listen('event.recorded', (data) => {
                handleRealtimeEvent(data);
            });

            dashboardChannel
                .here((users) => {
                    console.log('Dashboard users:', users);
                })
                .joining((user) => {
                    console.log('User joined dashboard:', user);
                })
                .leaving((user) => {
                    console.log('User left dashboard:', user);
                })
                .listen('event.recorded', (data) => {
                    handleRealtimeEvent(data);
                })
                .listen('metrics.updated', (data) => {
                    handleMetricsUpdate(data);
                })
                .listen('security.alert', (data) => {
                    handleSecurityAlert(data);
                });

            connection.value = {
                analytics: analyticsChannel,
                dashboard: dashboardChannel
            };

            isConnected.value = true;
            isConnecting.value = false;
            reconnectAttempts.value = 0;
            lastHeartbeat.value = new Date();

            console.log('WebSocket connected via Laravel Echo');
            resolve();

        } catch (error) {
            console.error('Echo connection error:', error);
            connectionError.value = error.message;
            isConnecting.value = false;
            reject(error);
        }
    }

    function connectDirectWebSocket(resolve, reject) {
        try {
            const ws = new WebSocket(config.value.url);

            ws.onopen = () => {
                isConnected.value = true;
                isConnecting.value = false;
                reconnectAttempts.value = 0;
                lastHeartbeat.value = new Date();

                // Send authentication
                ws.send(JSON.stringify({
                    type: 'auth',
                    token: window.wsToken || '',
                    channels: config.value.channels
                }));

                console.log('Direct WebSocket connected');
                resolve();
            };

            ws.onmessage = (event) => {
                try {
                    const data = JSON.parse(event.data);
                    handleWebSocketMessage(data);
                } catch (error) {
                    console.error('WebSocket message parse error:', error);
                }
            };

            ws.onclose = (event) => {
                console.log('WebSocket disconnected:', event.code, event.reason);
                isConnected.value = false;
                connection.value = null;

                if (event.code !== 1000 && shouldReconnect.value) {
                    setTimeout(reconnect, getReconnectDelay());
                }
            };

            ws.onerror = (error) => {
                console.error('WebSocket error:', error);
                connectionError.value = 'Connection failed';
                isConnecting.value = false;
                reject(error);
            };

            connection.value = ws;

        } catch (error) {
            console.error('Direct WebSocket connection error:', error);
            connectionError.value = error.message;
            isConnecting.value = false;
            reject(error);
        }
    }

    function disconnect() {
        if (connection.value) {
            if (typeof connection.value.disconnect === 'function') {
                // Laravel Echo connection
                connection.value.analytics?.stopListening('event.recorded');
                connection.value.dashboard?.leave();
            } else if (connection.value instanceof WebSocket) {
                // Direct WebSocket connection
                connection.value.close(1000, 'User initiated disconnect');
            }
        }

        isConnected.value = false;
        connection.value = null;
        connectionError.value = null;
        lastHeartbeat.value = null;

        console.log('WebSocket disconnected');
    }

    function reconnect() {
        if (reconnectAttempts.value >= maxReconnectAttempts.value) {
            console.log('Max reconnection attempts reached');
            return;
        }

        reconnectAttempts.value++;
        console.log(`Reconnecting... Attempt ${reconnectAttempts.value}/${maxReconnectAttempts.value}`);

        connect().catch((error) => {
            console.error('Reconnection failed:', error);
            if (shouldReconnect.value) {
                setTimeout(reconnect, getReconnectDelay());
            }
        });
    }

    function getReconnectDelay() {
        // Exponential backoff: 1s, 2s, 4s, 8s, 16s
        return Math.min(1000 * Math.pow(2, reconnectAttempts.value), 16000);
    }

    function handleRealtimeEvent(data) {
        console.log('Realtime event:', data);

        // Emit event for components to listen to
        window.dispatchEvent(new CustomEvent('analytics:realtime-event', {
            detail: data
        }));

        // Update stores directly if needed
        const analyticsStore = useAnalyticsStore();
        if (analyticsStore) {
            analyticsStore.addRealtimeEvent(data);
        }
    }

    function handleMetricsUpdate(data) {
        console.log('Metrics update:', data);

        window.dispatchEvent(new CustomEvent('analytics:metrics-update', {
            detail: data
        }));
    }

    function handleSecurityAlert(data) {
        console.log('Security alert:', data);

        // Show notification
        if ('Notification' in window && Notification.permission === 'granted') {
            new Notification('2FA Security Alert', {
                body: data.message || 'Security incident detected',
                icon: '/favicon.ico',
                tag: 'security-alert'
            });
        }

        window.dispatchEvent(new CustomEvent('analytics:security-alert', {
            detail: data
        }));
    }

    function handleWebSocketMessage(data) {
        switch (data.type) {
            case 'event':
                handleRealtimeEvent(data.payload);
                break;
            case 'metrics':
                handleMetricsUpdate(data.payload);
                break;
            case 'security':
                handleSecurityAlert(data.payload);
                break;
            case 'heartbeat':
                lastHeartbeat.value = new Date();
                break;
            default:
                console.log('Unknown message type:', data.type);
        }
    }

    function sendMessage(type, payload) {
        if (!isConnected.value || !connection.value) {
            console.warn('Cannot send message: WebSocket not connected');
            return false;
        }

        try {
            const message = { type, payload, timestamp: new Date().toISOString() };

            if (connection.value instanceof WebSocket) {
                connection.value.send(JSON.stringify(message));
            } else if (typeof connection.value.whisper === 'function') {
                connection.value.dashboard.whisper(type, payload);
            }

            return true;
        } catch (error) {
            console.error('Failed to send WebSocket message:', error);
            return false;
        }
    }

    function requestNotificationPermission() {
        if ('Notification' in window && Notification.permission === 'default') {
            return Notification.requestPermission();
        }
        return Promise.resolve(Notification.permission);
    }

    // Initialize heartbeat monitoring
    function startHeartbeatMonitor() {
        setInterval(() => {
            if (isConnected.value && lastHeartbeat.value) {
                const timeSinceLastHeartbeat = Date.now() - lastHeartbeat.value.getTime();

                // If no heartbeat for 60 seconds, consider connection lost
                if (timeSinceLastHeartbeat > 60000) {
                    console.log('Heartbeat timeout, reconnecting...');
                    isConnected.value = false;
                    if (shouldReconnect.value) {
                        reconnect();
                    }
                }
            }
        }, 10000); // Check every 10 seconds
    }

    return {
        // State
        connection,
        isConnected,
        isConnecting,
        connectionError,
        lastHeartbeat,
        reconnectAttempts,
        maxReconnectAttempts,
        config,

        // Computed
        connectionStatus,
        connectionStatusColor,
        shouldReconnect,

        // Actions
        connect,
        disconnect,
        reconnect,
        sendMessage,
        requestNotificationPermission,
        startHeartbeatMonitor,

        // Event handlers (exposed for testing)
        handleRealtimeEvent,
        handleMetricsUpdate,
        handleSecurityAlert
    };
});