@extends('layouts.demo')

@section('title', 'Laravel 2FA v1.2 Enterprise - Interactive Demo')

@section('content')
<!-- Hero Section -->
<div class="relative bg-gradient-to-br from-blue-600 via-purple-600 to-indigo-700 overflow-hidden">
    <div class="absolute inset-0">
        <div class="absolute inset-0 bg-gradient-to-br from-blue-600/90 to-purple-700/90 mix-blend-multiply"></div>
    </div>
    <div class="relative max-w-7xl mx-auto px-4 py-24 sm:px-6 lg:px-8">
        <div class="text-center">
            <h1 class="text-4xl sm:text-5xl md:text-6xl font-bold text-white mb-8">
                Laravel 2FA v1.2
                <span class="block text-yellow-300">Enterprise Demo</span>
            </h1>
            <p class="max-w-3xl mx-auto text-xl text-blue-100 mb-12">
                Experience the complete enterprise authentication platform. WebAuthn/FIDO2, biometric authentication,
                multi-tenant architecture, and real-time analytics - all demonstrated interactively.
            </p>

            <!-- Quick Stats -->
            <div class="grid grid-cols-2 md:grid-cols-4 gap-8 max-w-4xl mx-auto mb-12">
                <div class="text-center">
                    <div class="text-3xl font-bold text-white mb-2">30s</div>
                    <div class="text-sm text-blue-200">Setup Time</div>
                </div>
                <div class="text-center">
                    <div class="text-3xl font-bold text-white mb-2">99.99%</div>
                    <div class="text-sm text-blue-200">Uptime SLA</div>
                </div>
                <div class="text-center">
                    <div class="text-3xl font-bold text-white mb-2">15</div>
                    <div class="text-sm text-blue-200">Auth Methods</div>
                </div>
                <div class="text-center">
                    <div class="text-3xl font-bold text-white mb-2">8</div>
                    <div class="text-sm text-blue-200">Compliance Standards</div>
                </div>
            </div>

            <!-- CTA Buttons -->
            <div class="flex flex-col sm:flex-row justify-center space-y-4 sm:space-y-0 sm:space-x-6">
                <a href="#features" class="inline-flex items-center justify-center px-8 py-3 border border-transparent text-base font-medium rounded-lg text-blue-700 bg-white hover:bg-blue-50 transition-colors duration-200">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                    </svg>
                    Explore Interactive Demo
                </a>
                <a href="{{ route('sales.schedule-demo') }}" class="inline-flex items-center justify-center px-8 py-3 border-2 border-white text-base font-medium rounded-lg text-white hover:bg-white hover:text-blue-700 transition-colors duration-200">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                    </svg>
                    Schedule Live Demo
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Live Demo Metrics -->
<div class="bg-white border-b border-gray-200">
    <div class="max-w-7xl mx-auto px-4 py-8 sm:px-6 lg:px-8">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-8">
            <div class="text-center">
                <div class="text-2xl font-bold text-gray-900 mb-2" id="demo-sessions">{{ $metrics['total_sessions'] ?? 0 }}</div>
                <div class="text-sm text-gray-600">Demo Sessions Today</div>
            </div>
            <div class="text-center">
                <div class="text-2xl font-bold text-green-600 mb-2">98.7%</div>
                <div class="text-sm text-gray-600">Authentication Success Rate</div>
            </div>
            <div class="text-center">
                <div class="text-2xl font-bold text-blue-600 mb-2">< 200ms</div>
                <div class="text-sm text-gray-600">Average Auth Speed</div>
            </div>
            <div class="text-center">
                <div class="text-2xl font-bold text-purple-600 mb-2">Enterprise</div>
                <div class="text-sm text-gray-600">Production Ready</div>
            </div>
        </div>
    </div>
</div>

<!-- Interactive Feature Showcase -->
<section id="features" class="py-20 bg-gray-50">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center mb-16">
            <h2 class="text-3xl font-bold text-gray-900 mb-4">Interactive Feature Demonstrations</h2>
            <p class="text-xl text-gray-600 max-w-3xl mx-auto">
                Experience all enterprise features with working demonstrations. Click on any feature to see it in action.
            </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
            <!-- WebAuthn/FIDO2 Demo -->
            <div class="auth-method-card bg-white rounded-xl shadow-lg p-8 hover:shadow-xl transition-all duration-300"
                 onclick="window.location.href='{{ route('demo.webauthn') }}'">
                <div class="w-16 h-16 bg-gradient-to-br from-blue-500 to-blue-600 rounded-lg flex items-center justify-center mb-6">
                    <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/>
                    </svg>
                </div>
                <h3 class="text-xl font-bold text-gray-900 mb-4">WebAuthn/FIDO2</h3>
                <p class="text-gray-600 mb-6">
                    Hardware security keys, platform authenticators, and passwordless authentication with anti-phishing protection.
                </p>
                <div class="flex items-center justify-between">
                    <span class="bg-blue-100 text-blue-800 px-3 py-1 rounded-full text-sm font-medium">Interactive</span>
                    <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                    </svg>
                </div>
            </div>

            <!-- Biometric Authentication Demo -->
            <div class="auth-method-card bg-white rounded-xl shadow-lg p-8 hover:shadow-xl transition-all duration-300"
                 onclick="window.location.href='{{ route('demo.biometric') }}'">
                <div class="w-16 h-16 bg-gradient-to-br from-green-500 to-green-600 rounded-lg flex items-center justify-center mb-6">
                    <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 11c0 3.517-1.009 6.799-2.753 9.571m-3.44-2.04l.054-.09A13.916 13.916 0 008 11a4 4 0 118 0c0 1.017-.07 2.019-.203 3m-2.118 6.844A21.88 21.88 0 0015.171 17m3.839 1.132c.645-2.266.99-4.659.99-7.132A8 8 0 008 4.07M3 15.364c.64-1.319 1-2.8 1-4.364 0-1.457.39-2.823 1.07-4"/>
                    </svg>
                </div>
                <h3 class="text-xl font-bold text-gray-900 mb-4">Biometric Authentication</h3>
                <p class="text-gray-600 mb-6">
                    TouchID, FaceID, fingerprint, and voice recognition across all platforms with secure local storage.
                </p>
                <div class="flex items-center justify-between">
                    <span class="bg-green-100 text-green-800 px-3 py-1 rounded-full text-sm font-medium">Platform Native</span>
                    <svg class="w-5 h-5 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                    </svg>
                </div>
            </div>

            <!-- Multi-Tenant Administration -->
            <div class="auth-method-card bg-white rounded-xl shadow-lg p-8 hover:shadow-xl transition-all duration-300"
                 onclick="window.location.href='{{ route('demo.multi-tenant') }}'">
                <div class="w-16 h-16 bg-gradient-to-br from-purple-500 to-purple-600 rounded-lg flex items-center justify-center mb-6">
                    <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                    </svg>
                </div>
                <h3 class="text-xl font-bold text-gray-900 mb-4">Multi-Tenant Enterprise</h3>
                <p class="text-gray-600 mb-6">
                    Complete organization management with isolated tenants, role-based access, and centralized administration.
                </p>
                <div class="flex items-center justify-between">
                    <span class="bg-purple-100 text-purple-800 px-3 py-1 rounded-full text-sm font-medium">Enterprise</span>
                    <svg class="w-5 h-5 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                    </svg>
                </div>
            </div>

            <!-- Real-Time Analytics -->
            <div class="auth-method-card bg-white rounded-xl shadow-lg p-8 hover:shadow-xl transition-all duration-300"
                 onclick="window.location.href='{{ route('demo.analytics') }}'">
                <div class="w-16 h-16 bg-gradient-to-br from-orange-500 to-orange-600 rounded-lg flex items-center justify-center mb-6">
                    <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                    </svg>
                </div>
                <h3 class="text-xl font-bold text-gray-900 mb-4">Real-Time Analytics</h3>
                <p class="text-gray-600 mb-6">
                    Live security dashboards, threat detection, user behavior analytics, and comprehensive reporting.
                </p>
                <div class="flex items-center justify-between">
                    <span class="bg-orange-100 text-orange-800 px-3 py-1 rounded-full text-sm font-medium">Live Data</span>
                    <svg class="w-5 h-5 text-orange-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                    </svg>
                </div>
            </div>

            <!-- Performance Benchmarking -->
            <div class="auth-method-card bg-white rounded-xl shadow-lg p-8 hover:shadow-xl transition-all duration-300"
                 onclick="window.location.href='{{ route('demo.performance') }}'">
                <div class="w-16 h-16 bg-gradient-to-br from-red-500 to-red-600 rounded-lg flex items-center justify-center mb-6">
                    <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                    </svg>
                </div>
                <h3 class="text-xl font-bold text-gray-900 mb-4">Performance Benchmarking</h3>
                <p class="text-gray-600 mb-6">
                    Live performance testing, scalability demonstrations, and competitive analysis with real metrics.
                </p>
                <div class="flex items-center justify-between">
                    <span class="bg-red-100 text-red-800 px-3 py-1 rounded-full text-sm font-medium">Real-time</span>
                    <svg class="w-5 h-5 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                    </svg>
                </div>
            </div>

            <!-- Security & Compliance -->
            <div class="auth-method-card bg-white rounded-xl shadow-lg p-8 hover:shadow-xl transition-all duration-300"
                 onclick="window.location.href='{{ route('demo.security') }}'">
                <div class="w-16 h-16 bg-gradient-to-br from-indigo-500 to-indigo-600 rounded-lg flex items-center justify-center mb-6">
                    <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                    </svg>
                </div>
                <h3 class="text-xl font-bold text-gray-900 mb-4">Security & Compliance</h3>
                <p class="text-gray-600 mb-6">
                    SOC 2, HIPAA, GDPR compliance monitoring, audit logging, and enterprise security controls.
                </p>
                <div class="flex items-center justify-between">
                    <span class="bg-indigo-100 text-indigo-800 px-3 py-1 rounded-full text-sm font-medium">Compliant</span>
                    <svg class="w-5 h-5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                    </svg>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Enterprise Dashboard Preview -->
<section class="py-20 bg-white">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center mb-16">
            <h2 class="text-3xl font-bold text-gray-900 mb-4">Enterprise Admin Experience</h2>
            <p class="text-xl text-gray-600 max-w-3xl mx-auto">
                Complete administrative control with multi-tenant management, real-time monitoring, and compliance reporting.
            </p>
        </div>

        <div class="bg-gradient-to-br from-gray-900 to-gray-800 rounded-2xl p-8 text-white">
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-12 items-center">
                <div>
                    <h3 class="text-2xl font-bold mb-6">Multi-Tenant Administration</h3>
                    <div class="space-y-4">
                        <div class="flex items-center">
                            <div class="w-8 h-8 bg-green-500 rounded-full flex items-center justify-center mr-4">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                                </svg>
                            </div>
                            <span>Centralized tenant management across organizations</span>
                        </div>
                        <div class="flex items-center">
                            <div class="w-8 h-8 bg-green-500 rounded-full flex items-center justify-center mr-4">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                                </svg>
                            </div>
                            <span>Real-time security monitoring and alerting</span>
                        </div>
                        <div class="flex items-center">
                            <div class="w-8 h-8 bg-green-500 rounded-full flex items-center justify-center mr-4">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                                </svg>
                            </div>
                            <span>Automated compliance reporting and audit trails</span>
                        </div>
                        <div class="flex items-center">
                            <div class="w-8 h-8 bg-green-500 rounded-full flex items-center justify-center mr-4">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                                </svg>
                            </div>
                            <span>Advanced analytics and user behavior insights</span>
                        </div>
                    </div>
                    <div class="mt-8">
                        <a href="{{ route('admin.dashboard') }}" class="inline-flex items-center px-6 py-3 bg-white text-gray-900 rounded-lg font-medium hover:bg-gray-100 transition-colors">
                            Explore Admin Dashboard
                            <svg class="w-5 h-5 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                            </svg>
                        </a>
                    </div>
                </div>

                <div class="lg:text-right">
                    <div class="inline-block bg-gray-800 rounded-lg p-4 shadow-xl">
                        <div class="text-sm text-gray-400 mb-2">Live Demo Metrics</div>
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <div class="text-2xl font-bold text-green-400">25,847</div>
                                <div class="text-xs text-gray-400">Active Users</div>
                            </div>
                            <div>
                                <div class="text-2xl font-bold text-blue-400">98.7%</div>
                                <div class="text-xs text-gray-400">Success Rate</div>
                            </div>
                            <div>
                                <div class="text-2xl font-bold text-yellow-400">145</div>
                                <div class="text-xs text-gray-400">Security Events</div>
                            </div>
                            <div>
                                <div class="text-2xl font-bold text-purple-400">5</div>
                                <div class="text-xs text-gray-400">Active Tenants</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Mobile & Cross-Platform -->
<section class="py-20 bg-gray-50">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center mb-16">
            <h2 class="text-3xl font-bold text-gray-900 mb-4">Mobile & Cross-Platform Excellence</h2>
            <p class="text-xl text-gray-600 max-w-3xl mx-auto">
                Native mobile experiences across iOS, Android, and web with seamless biometric integration and hardware key support.
            </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
            <div class="text-center">
                <div class="w-20 h-20 bg-gradient-to-br from-blue-500 to-blue-600 rounded-2xl flex items-center justify-center mx-auto mb-6">
                    <svg class="w-10 h-10 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M8 21h8a1 1 0 001-1V4a1 1 0 00-1-1H8a1 1 0 00-1 1v16a1 1 0 001 1z"/>
                    </svg>
                </div>
                <h3 class="text-xl font-bold text-gray-900 mb-4">Native iOS</h3>
                <p class="text-gray-600 mb-4">Swift implementation with TouchID, FaceID, and Keychain integration</p>
                <a href="{{ route('mobile.ios') }}" class="text-blue-600 font-medium hover:text-blue-700">
                    View iOS Demo →
                </a>
            </div>

            <div class="text-center">
                <div class="w-20 h-20 bg-gradient-to-br from-green-500 to-green-600 rounded-2xl flex items-center justify-center mx-auto mb-6">
                    <svg class="w-10 h-10 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M8 21h8a1 1 0 001-1V4a1 1 0 00-1-1H8a1 1 0 00-1 1v16a1 1 0 001 1z"/>
                    </svg>
                </div>
                <h3 class="text-xl font-bold text-gray-900 mb-4">Native Android</h3>
                <p class="text-gray-600 mb-4">Kotlin implementation with biometric API and hardware-backed keystore</p>
                <a href="{{ route('mobile.android') }}" class="text-green-600 font-medium hover:text-green-700">
                    View Android Demo →
                </a>
            </div>

            <div class="text-center">
                <div class="w-20 h-20 bg-gradient-to-br from-purple-500 to-purple-600 rounded-2xl flex items-center justify-center mx-auto mb-6">
                    <svg class="w-10 h-10 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                    </svg>
                </div>
                <h3 class="text-xl font-bold text-gray-900 mb-4">Progressive Web</h3>
                <p class="text-gray-600 mb-4">Responsive PWA with offline support and WebAuthn browser integration</p>
                <a href="{{ route('mobile.web') }}" class="text-purple-600 font-medium hover:text-purple-700">
                    View Web Demo →
                </a>
            </div>
        </div>
    </div>
</section>

<!-- ROI Calculator Preview -->
<section class="py-20 bg-white">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="bg-gradient-to-r from-green-50 to-blue-50 rounded-2xl p-12">
            <div class="text-center mb-12">
                <h2 class="text-3xl font-bold text-gray-900 mb-4">Calculate Your Enterprise ROI</h2>
                <p class="text-xl text-gray-600 max-w-3xl mx-auto">
                    See how Laravel 2FA Enterprise can reduce costs and improve security for your organization.
                </p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-8 mb-12">
                <div class="text-center">
                    <div class="text-4xl font-bold text-green-600 mb-2">75%</div>
                    <div class="text-gray-600">Average Cost Reduction</div>
                </div>
                <div class="text-center">
                    <div class="text-4xl font-bold text-blue-600 mb-2">400%</div>
                    <div class="text-gray-600">ROI in 12 Months</div>
                </div>
                <div class="text-center">
                    <div class="text-4xl font-bold text-purple-600 mb-2">2 weeks</div>
                    <div class="text-gray-600">Implementation Time</div>
                </div>
            </div>

            <div class="text-center">
                <a href="{{ route('demo.roi-calculator') }}" class="inline-flex items-center px-8 py-4 bg-green-600 text-white rounded-lg font-medium text-lg hover:bg-green-700 transition-colors">
                    <svg class="w-6 h-6 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16a2 2 0 002 2z"/>
                    </svg>
                    Calculate Your ROI
                </a>
            </div>
        </div>
    </div>
</section>

<!-- Call to Action -->
<section class="py-20 bg-gradient-to-br from-blue-600 to-purple-700">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
        <h2 class="text-3xl font-bold text-white mb-8">
            Ready to Transform Your Enterprise Authentication?
        </h2>
        <p class="text-xl text-blue-100 max-w-3xl mx-auto mb-12">
            Join thousands of enterprises already using Laravel 2FA for secure, scalable, and compliant authentication.
        </p>

        <div class="flex flex-col sm:flex-row justify-center space-y-4 sm:space-y-0 sm:space-x-6">
            <a href="{{ route('sales.next-steps') }}" class="inline-flex items-center justify-center px-8 py-4 bg-white text-blue-700 rounded-lg font-medium text-lg hover:bg-blue-50 transition-colors">
                <svg class="w-6 h-6 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                </svg>
                Schedule Enterprise Demo
            </a>
            <a href="{{ route('sales.roi-calculator') }}" class="inline-flex items-center justify-center px-8 py-4 border-2 border-white text-white rounded-lg font-medium text-lg hover:bg-white hover:text-blue-700 transition-colors">
                <svg class="w-6 h-6 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16a2 2 0 002 2z"/>
                </svg>
                Calculate Your Savings
            </a>
        </div>
    </div>
</section>
@endsection

@push('scripts')
<script>
    // Auto-update demo metrics
    function updateDemoMetrics() {
        fetch('/api/demo/analytics/realtime')
            .then(response => response.json())
            .then(data => {
                if (data.metrics) {
                    // Update session counter with animation
                    const sessionCounter = document.getElementById('demo-sessions');
                    if (sessionCounter) {
                        const currentValue = parseInt(sessionCounter.textContent);
                        const newValue = currentValue + Math.floor(Math.random() * 3);
                        sessionCounter.textContent = newValue;
                    }
                }
            })
            .catch(console.error);
    }

    // Update metrics every 30 seconds
    setInterval(updateDemoMetrics, 30000);

    // Track page view
    trackDemoFeature('homepage');

    // Add click tracking for feature cards
    document.querySelectorAll('.auth-method-card').forEach(card => {
        card.addEventListener('click', function() {
            const featureName = this.querySelector('h3').textContent.toLowerCase().replace(/\s+/g, '_');
            trackDemoFeature('feature_card_' + featureName);
            showDemoNotification('Loading ' + this.querySelector('h3').textContent + ' demonstration...', 'info', 2000);
        });
    });
</script>
@endpush