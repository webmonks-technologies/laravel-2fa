<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>Laravel 2FA Analytics Dashboard</title>

    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'sans-serif'],
                    },
                    animation: {
                        'pulse-slow': 'pulse 3s cubic-bezier(0.4, 0, 0.6, 1) infinite',
                    }
                }
            }
        }
    </script>

    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <!-- Vue 3 and related dependencies -->
    <script src="https://unpkg.com/vue@3/dist/vue.global.js"></script>
    <script src="https://unpkg.com/vue-router@4/dist/vue-router.global.js"></script>
    <script src="https://unpkg.com/pinia@2/dist/pinia.iife.js"></script>
    <script src="https://unpkg.com/axios/dist/axios.min.js"></script>

    <!-- Laravel Echo (if using Pusher/Socket.IO) -->
    @if(config('broadcasting.default') !== 'log')
        <script src="https://js.pusher.com/8.2.0/pusher.min.js"></script>
        <script src="https://unpkg.com/laravel-echo@1.15.0/dist/echo.iife.js"></script>
        <script>
            window.Pusher = Pusher;
            window.Echo = new Echo({
                broadcaster: '{{ config('broadcasting.default') }}',
                key: '{{ config('broadcasting.connections.pusher.key') }}',
                cluster: '{{ config('broadcasting.connections.pusher.options.cluster') ?? 'mt1' }}',
                forceTLS: {{ config('broadcasting.connections.pusher.options.encrypted', 'false') }},
                auth: {
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Authorization': 'Bearer {{ auth()->user()?->createToken("analytics")?->plainTextToken ?? "" }}'
                    }
                }
            });
        </script>
    @endif

    <!-- Global Configuration -->
    <script>
        // Global configuration for the analytics dashboard
        window.analyticsConfig = {
            apiUrl: '{{ url('2fa/analytics/api') }}',
            wsUrl: '{{ config('analytics.realtime.enabled') ? (config('broadcasting.connections.pusher.options.wsHost') . ':' . config('broadcasting.connections.pusher.options.wsPort')) : null }}',
            wsToken: '{{ auth()->user()?->createToken("analytics-ws")?->plainTextToken ?? "" }}',
            tenantId: '{{ request()->header('X-Tenant-ID') ?? null }}',
            user: {
                id: {{ auth()->id() ?? 'null' }},
                name: '{{ auth()->user()?->name ?? 'Anonymous' }}',
                permissions: @json(auth()->user()?->getAllPermissions()?->pluck('name') ?? [])
            },
            features: {
                realtime: {{ config('analytics.realtime.enabled') ? 'true' : 'false' }},
                export: {{ config('analytics.export.enabled') ? 'true' : 'false' }},
                tenancy: {{ config('analytics.tenancy.enabled') ? 'true' : 'false' }}
            }
        };

        // Set up Axios defaults
        axios.defaults.baseURL = window.analyticsConfig.apiUrl;
        axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';
        axios.defaults.headers.common['X-CSRF-TOKEN'] = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

        @if(auth()->user())
        axios.defaults.headers.common['Authorization'] = 'Bearer {{ auth()->user()->createToken("analytics-api")->plainTextToken }}';
        @endif

        @if(request()->header('X-Tenant-ID'))
        axios.defaults.headers.common['X-Tenant-ID'] = '{{ request()->header('X-Tenant-ID') }}';
        @endif
    </script>

    <!-- Custom Styles -->
    <style>
        [v-cloak] { display: none; }

        /* Custom scrollbar */
        ::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }

        ::-webkit-scrollbar-track {
            background: #f1f5f9;
        }

        html.dark ::-webkit-scrollbar-track {
            background: #1f2937;
        }

        ::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 3px;
        }

        html.dark ::-webkit-scrollbar-thumb {
            background: #4b5563;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }

        html.dark ::-webkit-scrollbar-thumb:hover {
            background: #6b7280;
        }

        /* Loading animation */
        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: .5; }
        }

        .pulse {
            animation: pulse 2s cubic-bezier(0.4, 0, 0.6, 1) infinite;
        }

        /* Chart container */
        .chart-container {
            position: relative;
            height: 100%;
            width: 100%;
        }

        /* Mobile optimizations */
        @media (max-width: 640px) {
            .mobile-padding {
                padding-bottom: 5rem;
            }
        }

        /* Dark mode transitions */
        * {
            transition: background-color 0.2s ease-in-out, border-color 0.2s ease-in-out, color 0.2s ease-in-out;
        }
    </style>
</head>
<body class="font-sans antialiased bg-gray-50 dark:bg-gray-900">
    <!-- Loading Screen -->
    <div id="loading-screen" class="fixed inset-0 z-50 flex items-center justify-center bg-white dark:bg-gray-900">
        <div class="text-center">
            <div class="text-6xl mb-4">🔐</div>
            <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-blue-600 mx-auto mb-4"></div>
            <h1 class="text-2xl font-bold text-gray-900 dark:text-white mb-2">
                Laravel 2FA Analytics
            </h1>
            <p class="text-gray-600 dark:text-gray-400">
                Loading dashboard...
            </p>
        </div>
    </div>

    <!-- Vue App Container -->
    <div id="analytics-dashboard" v-cloak class="min-h-screen">
        <!-- Dashboard will be mounted here -->
    </div>

    <!-- Notification Container -->
    <div id="notifications" class="fixed top-4 right-4 z-50 space-y-2"></div>

    <!-- Error Boundary -->
    <div id="error-boundary" class="hidden fixed inset-0 z-50 bg-gray-900 bg-opacity-50 flex items-center justify-center">
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow-xl p-6 max-w-md mx-4">
            <div class="flex items-center space-x-3 mb-4">
                <div class="flex-shrink-0">
                    <div class="w-8 h-8 bg-red-100 dark:bg-red-900/30 rounded-full flex items-center justify-center">
                        <span class="text-red-600 dark:text-red-400 text-lg">⚠️</span>
                    </div>
                </div>
                <div>
                    <h3 class="text-lg font-medium text-gray-900 dark:text-white">
                        Dashboard Error
                    </h3>
                </div>
            </div>
            <p class="text-sm text-gray-600 dark:text-gray-400 mb-4" id="error-message">
                An unexpected error occurred while loading the dashboard. Please refresh the page to try again.
            </p>
            <div class="flex space-x-3">
                <button
                    onclick="location.reload()"
                    class="flex-1 bg-blue-600 text-white px-4 py-2 rounded-md text-sm font-medium hover:bg-blue-700 transition-colors"
                >
                    Refresh Page
                </button>
                <button
                    onclick="document.getElementById('error-boundary').classList.add('hidden')"
                    class="flex-1 bg-gray-300 dark:bg-gray-600 text-gray-700 dark:text-gray-300 px-4 py-2 rounded-md text-sm font-medium hover:bg-gray-400 dark:hover:bg-gray-500 transition-colors"
                >
                    Dismiss
                </button>
            </div>
        </div>
    </div>

    <!-- Analytics Dashboard JavaScript -->
    <script type="module">
        // Import the dashboard components dynamically
        const { createApp } = Vue;
        const { createRouter, createWebHistory } = VueRouter;
        const { createPinia } = Pinia;

        // Error handling
        window.addEventListener('error', function(event) {
            console.error('Global error:', event.error);
            document.getElementById('error-message').textContent = event.error.message || 'An unexpected error occurred';
            document.getElementById('error-boundary').classList.remove('hidden');
            document.getElementById('loading-screen').style.display = 'none';
        });

        window.addEventListener('unhandledrejection', function(event) {
            console.error('Unhandled promise rejection:', event.reason);
            document.getElementById('error-message').textContent = event.reason.message || 'Failed to load dashboard data';
            document.getElementById('error-boundary').classList.remove('hidden');
            document.getElementById('loading-screen').style.display = 'none';
        });

        // Initialize dark mode
        function initializeDarkMode() {
            const isDarkMode = localStorage.getItem('darkMode') === 'true' ||
                (!localStorage.getItem('darkMode') && window.matchMedia('(prefers-color-scheme: dark)').matches);

            if (isDarkMode) {
                document.documentElement.classList.add('dark');
            }
        }

        initializeDarkMode();

        // Check if required dependencies are available
        if (typeof Vue === 'undefined' || typeof VueRouter === 'undefined' || typeof Pinia === 'undefined') {
            document.getElementById('error-message').textContent = 'Required JavaScript libraries failed to load. Please check your internet connection.';
            document.getElementById('error-boundary').classList.remove('hidden');
            document.getElementById('loading-screen').style.display = 'none';
        } else {
            // Load the main dashboard application
            import('{{ asset('js/analytics-dashboard.js') }}')
                .then(() => {
                    // Hide loading screen after successful initialization
                    setTimeout(() => {
                        document.getElementById('loading-screen').style.display = 'none';
                    }, 1000);
                })
                .catch(error => {
                    console.error('Failed to load dashboard:', error);
                    document.getElementById('error-message').textContent = 'Failed to load dashboard components. Please refresh the page.';
                    document.getElementById('error-boundary').classList.remove('hidden');
                    document.getElementById('loading-screen').style.display = 'none';
                });
        }

        // Notification system
        window.showNotification = function(message, type = 'info', duration = 5000) {
            const container = document.getElementById('notifications');
            const notification = document.createElement('div');

            const colors = {
                success: 'bg-green-500',
                error: 'bg-red-500',
                warning: 'bg-yellow-500',
                info: 'bg-blue-500'
            };

            notification.className = `${colors[type] || colors.info} text-white px-4 py-3 rounded-lg shadow-lg transform transition-all duration-300 translate-x-full`;
            notification.innerHTML = `
                <div class="flex items-center space-x-2">
                    <span>${message}</span>
                    <button onclick="this.parentElement.parentElement.remove()" class="ml-2 text-white hover:text-gray-200">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                    </button>
                </div>
            `;

            container.appendChild(notification);

            // Animate in
            setTimeout(() => {
                notification.classList.remove('translate-x-full');
            }, 100);

            // Auto remove
            setTimeout(() => {
                notification.classList.add('translate-x-full');
                setTimeout(() => notification.remove(), 300);
            }, duration);
        };

        // Request notification permission
        if ('Notification' in window && Notification.permission === 'default') {
            Notification.requestPermission();
        }

        // Service worker registration for offline support (optional)
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.register('/sw.js')
                .then(registration => console.log('SW registered:', registration))
                .catch(error => console.log('SW registration failed:', error));
        }
    </script>

    <!-- Fallback for users with JavaScript disabled -->
    <noscript>
        <div class="fixed inset-0 z-50 bg-gray-900 bg-opacity-75 flex items-center justify-center">
            <div class="bg-white rounded-lg shadow-xl p-6 max-w-md mx-4 text-center">
                <div class="text-red-600 text-4xl mb-4">⚠️</div>
                <h1 class="text-xl font-bold text-gray-900 mb-2">JavaScript Required</h1>
                <p class="text-gray-600 mb-4">
                    This analytics dashboard requires JavaScript to function properly.
                    Please enable JavaScript in your browser and refresh the page.
                </p>
                <button onclick="location.reload()" class="bg-blue-600 text-white px-4 py-2 rounded-md font-medium">
                    Refresh Page
                </button>
            </div>
        </div>
    </noscript>
</body>
</html>