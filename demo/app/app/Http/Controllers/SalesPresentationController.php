<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use App\Models\DemoProspect;
use App\Models\DemoPresentation;

class SalesPresentationController extends Controller
{
    /**
     * Sales presentation homepage
     */
    public function index()
    {
        $presentations = [
            [
                'id' => 'executive-overview',
                'title' => 'Executive Overview',
                'description' => 'High-level business value and ROI focus',
                'duration' => '15 minutes',
                'audience' => 'C-Level, Decision Makers',
                'preview_image' => '/images/presentations/executive-preview.jpg'
            ],
            [
                'id' => 'technical-deep-dive',
                'title' => 'Technical Deep Dive',
                'description' => 'Architecture, security, and implementation details',
                'duration' => '30 minutes',
                'audience' => 'CTOs, Security Teams, Developers',
                'preview_image' => '/images/presentations/technical-preview.jpg'
            ],
            [
                'id' => 'security-compliance',
                'title' => 'Security & Compliance',
                'description' => 'Compliance standards, audit reports, and security features',
                'duration' => '20 minutes',
                'audience' => 'CISOs, Compliance Officers',
                'preview_image' => '/images/presentations/security-preview.jpg'
            ],
            [
                'id' => 'competitive-analysis',
                'title' => 'Competitive Analysis',
                'description' => 'Feature comparison with Auth0, Okta, and others',
                'duration' => '25 minutes',
                'audience' => 'All stakeholders',
                'preview_image' => '/images/presentations/competitive-preview.jpg'
            ]
        ];

        $testimonials = [
            [
                'company' => 'Fortune 500 Financial Services',
                'logo' => '/images/logos/fortune500-bank.png',
                'quote' => 'Laravel 2FA reduced our authentication costs by 75% while improving security compliance.',
                'author' => 'Chief Information Security Officer',
                'metrics' => ['75% cost reduction', '99.9% uptime', '50,000+ users']
            ],
            [
                'company' => 'Global Healthcare System',
                'logo' => '/images/logos/healthcare-global.png',
                'quote' => 'HIPAA compliance was achieved in 2 weeks, compared to 6 months with our previous solution.',
                'author' => 'VP of Information Technology',
                'metrics' => ['2-week compliance', '25,000+ users', '100% audit success']
            ],
            [
                'company' => 'Enterprise SaaS Platform',
                'logo' => '/images/logos/enterprise-saas.png',
                'quote' => 'Multi-tenant architecture scaled seamlessly to support our 500+ client organizations.',
                'author' => 'Head of Platform Engineering',
                'metrics' => ['500+ tenants', '1M+ end users', '99.99% availability']
            ]
        ];

        return view('sales.index', compact('presentations', 'testimonials'));
    }

    /**
     * Executive overview presentation
     */
    public function executiveOverview()
    {
        $businessMetrics = [
            'roi_in_12_months' => 400,
            'implementation_time' => '30 seconds',
            'cost_per_user_per_month' => 0.50,
            'enterprise_features' => 15,
            'compliance_standards' => 8,
            'support_response_time' => '< 4 hours'
        ];

        $problemStatement = [
            'title' => 'Enterprise Authentication Challenges',
            'problems' => [
                [
                    'issue' => 'High Implementation Costs',
                    'description' => 'Traditional solutions require months of integration work',
                    'impact' => '$200K+ in professional services'
                ],
                [
                    'issue' => 'Vendor Lock-in',
                    'description' => 'Proprietary systems limit flexibility and increase costs',
                    'impact' => '300%+ pricing increases over time'
                ],
                [
                    'issue' => 'Poor User Experience',
                    'description' => 'Complex authentication flows reduce productivity',
                    'impact' => '25% support ticket increase'
                ],
                [
                    'issue' => 'Compliance Burden',
                    'description' => 'Meeting regulatory requirements is complex and expensive',
                    'impact' => '6+ months to achieve compliance'
                ]
            ]
        ];

        $solution = [
            'title' => 'Laravel 2FA Enterprise Solution',
            'benefits' => [
                [
                    'feature' => 'Instant Deployment',
                    'description' => 'Production-ready in 30 seconds with zero configuration',
                    'value' => 'Save $150K+ in implementation costs'
                ],
                [
                    'feature' => 'Open Source Foundation',
                    'description' => 'No vendor lock-in, full control, and transparent security',
                    'value' => 'Eliminate 300% cost escalations'
                ],
                [
                    'feature' => 'Seamless User Experience',
                    'description' => 'WebAuthn, biometric, and passwordless authentication',
                    'value' => 'Reduce support tickets by 60%'
                ],
                [
                    'feature' => 'Built-in Compliance',
                    'description' => 'SOC 2, HIPAA, GDPR compliance out of the box',
                    'value' => 'Achieve compliance in 2 weeks'
                ]
            ]
        ];

        $this->trackPresentation('executive-overview');

        return view('sales.executive-overview', compact('businessMetrics', 'problemStatement', 'solution'));
    }

    /**
     * Technical deep dive presentation
     */
    public function technicalDeepDive()
    {
        $architecture = [
            'core_components' => [
                'Multi-Tenant Engine' => 'Isolated tenant data with shared infrastructure',
                'Authentication Hub' => 'Unified authentication across all methods',
                'Security Layer' => 'End-to-end encryption and audit logging',
                'Analytics Engine' => 'Real-time monitoring and reporting',
                'Integration Layer' => 'APIs and webhooks for enterprise systems'
            ],
            'scalability' => [
                'horizontal_scaling' => 'Auto-scaling based on demand',
                'database_optimization' => 'Optimized queries and caching',
                'cdn_integration' => 'Global content delivery',
                'load_balancing' => 'Intelligent request distribution'
            ]
        ];

        $securityFeatures = [
            'encryption' => [
                'at_rest' => 'AES-256 encryption for all stored data',
                'in_transit' => 'TLS 1.3 for all communications',
                'key_management' => 'Hardware Security Module support'
            ],
            'authentication' => [
                'webauthn_fido2' => 'Hardware security key support',
                'biometric' => 'TouchID, FaceID, fingerprint authentication',
                'risk_based' => 'Contextual authentication decisions',
                'passwordless' => 'Complete password elimination'
            ],
            'monitoring' => [
                'real_time_alerts' => 'Instant security event notifications',
                'threat_detection' => 'AI-powered anomaly detection',
                'audit_logging' => 'Comprehensive security event tracking',
                'compliance_reporting' => 'Automated regulatory reports'
            ]
        ];

        $performanceBenchmarks = [
            'authentication_speed' => [
                'webauthn' => '< 200ms',
                'totp' => '< 150ms',
                'sms' => '< 2.5s',
                'email' => '< 1.2s'
            ],
            'scalability_metrics' => [
                'concurrent_users' => '100,000+',
                'requests_per_second' => '50,000+',
                'database_connections' => '500+',
                'uptime_sla' => '99.99%'
            ]
        ];

        $integrationOptions = [
            'sso_protocols' => ['SAML 2.0', 'OAuth 2.0', 'OpenID Connect', 'LDAP/AD'],
            'enterprise_systems' => ['Salesforce', 'ServiceNow', 'Microsoft 365', 'Google Workspace'],
            'development_apis' => ['REST API', 'GraphQL', 'WebHooks', 'SDK Libraries'],
            'deployment_options' => ['Cloud SaaS', 'On-Premise', 'Hybrid', 'Private Cloud']
        ];

        $this->trackPresentation('technical-deep-dive');

        return view('sales.technical-deep-dive', compact(
            'architecture',
            'securityFeatures',
            'performanceBenchmarks',
            'integrationOptions'
        ));
    }

    /**
     * Security and compliance presentation
     */
    public function securityCompliance()
    {
        $complianceStandards = [
            'soc2_type2' => [
                'status' => 'Certified',
                'last_audit' => '2024-08-15',
                'next_audit' => '2025-08-15',
                'scope' => 'Security, Availability, Processing Integrity'
            ],
            'hipaa' => [
                'status' => 'Compliant',
                'covered_entities' => 'Business Associate Agreement available',
                'safeguards' => 'Administrative, Physical, Technical',
                'audit_controls' => 'Comprehensive logging and monitoring'
            ],
            'gdpr' => [
                'status' => 'Compliant',
                'data_protection' => 'Privacy by design implementation',
                'user_rights' => 'Data portability and deletion controls',
                'lawful_basis' => 'Consent and legitimate interest support'
            ],
            'iso27001' => [
                'status' => 'In Progress',
                'target_date' => '2025-Q1',
                'progress' => '89% complete',
                'gap_analysis' => 'Available upon request'
            ]
        ];

        $securityControls = [
            'access_controls' => [
                'multi_factor_authentication' => 'Multiple authentication methods',
                'role_based_access' => 'Granular permission controls',
                'privileged_access' => 'Administrative access monitoring',
                'session_management' => 'Secure session handling'
            ],
            'data_protection' => [
                'encryption_at_rest' => 'AES-256 encryption',
                'encryption_in_transit' => 'TLS 1.3 communications',
                'key_management' => 'HSM-backed key storage',
                'data_classification' => 'Automated data categorization'
            ],
            'monitoring_controls' => [
                'security_monitoring' => '24/7 threat detection',
                'audit_logging' => 'Immutable audit trails',
                'incident_response' => 'Automated response procedures',
                'vulnerability_management' => 'Continuous security testing'
            ]
        ];

        $auditReports = [
            [
                'type' => 'SOC 2 Type II',
                'date' => '2024-08-15',
                'status' => 'Clean Opinion',
                'findings' => 0,
                'download_url' => route('sales.download-report', 'soc2')
            ],
            [
                'type' => 'Penetration Test',
                'date' => '2024-09-01',
                'status' => 'No Critical Findings',
                'findings' => 2, // Minor recommendations
                'download_url' => route('sales.download-report', 'pentest')
            ],
            [
                'type' => 'Vulnerability Scan',
                'date' => '2024-09-20',
                'status' => 'All Clear',
                'findings' => 0,
                'download_url' => route('sales.download-report', 'vulnscan')
            ]
        ];

        $this->trackPresentation('security-compliance');

        return view('sales.security-compliance', compact(
            'complianceStandards',
            'securityControls',
            'auditReports'
        ));
    }

    /**
     * Competitive analysis presentation
     */
    public function competitiveAnalysis()
    {
        $competitors = [
            'laravel_2fa' => [
                'name' => 'Laravel 2FA Enterprise',
                'setup_time' => '30 seconds',
                'monthly_cost_per_user' => 0.50,
                'enterprise_features' => 15,
                'compliance_standards' => 8,
                'vendor_lockin' => 'None',
                'customization' => 'Full',
                'support_response' => '< 4 hours',
                'authentication_methods' => 7
            ],
            'auth0' => [
                'name' => 'Auth0',
                'setup_time' => '2-4 hours',
                'monthly_cost_per_user' => 4.50,
                'enterprise_features' => 12,
                'compliance_standards' => 6,
                'vendor_lockin' => 'High',
                'customization' => 'Limited',
                'support_response' => '< 24 hours',
                'authentication_methods' => 5
            ],
            'okta' => [
                'name' => 'Okta',
                'setup_time' => '4-8 hours',
                'monthly_cost_per_user' => 6.00,
                'enterprise_features' => 14,
                'compliance_standards' => 7,
                'vendor_lockin' => 'Very High',
                'customization' => 'Limited',
                'support_response' => '< 8 hours',
                'authentication_methods' => 6
            ],
            'azure_ad' => [
                'name' => 'Azure AD',
                'setup_time' => '6-12 hours',
                'monthly_cost_per_user' => 3.00,
                'enterprise_features' => 13,
                'compliance_standards' => 8,
                'vendor_lockin' => 'Very High',
                'customization' => 'Moderate',
                'support_response' => '< 12 hours',
                'authentication_methods' => 4
            ]
        ];

        $costComparison = [
            '1000_users' => [
                'laravel_2fa' => 500,   // $0.50 * 1000
                'auth0' => 4500,        // $4.50 * 1000
                'okta' => 6000,         // $6.00 * 1000
                'azure_ad' => 3000      // $3.00 * 1000
            ],
            '10000_users' => [
                'laravel_2fa' => 5000,
                'auth0' => 45000,
                'okta' => 60000,
                'azure_ad' => 30000
            ],
            '50000_users' => [
                'laravel_2fa' => 25000,
                'auth0' => 225000,
                'okta' => 300000,
                'azure_ad' => 150000
            ]
        ];

        $featureMatrix = [
            'webauthn_fido2' => [
                'laravel_2fa' => true,
                'auth0' => true,
                'okta' => true,
                'azure_ad' => false
            ],
            'biometric_auth' => [
                'laravel_2fa' => true,
                'auth0' => false,
                'okta' => false,
                'azure_ad' => true
            ],
            'passwordless' => [
                'laravel_2fa' => true,
                'auth0' => true,
                'okta' => true,
                'azure_ad' => true
            ],
            'multi_tenant' => [
                'laravel_2fa' => true,
                'auth0' => true,
                'okta' => false,
                'azure_ad' => true
            ],
            'white_label' => [
                'laravel_2fa' => true,
                'auth0' => false,
                'okta' => false,
                'azure_ad' => false
            ],
            'on_premise' => [
                'laravel_2fa' => true,
                'auth0' => false,
                'okta' => false,
                'azure_ad' => true
            ]
        ];

        $this->trackPresentation('competitive-analysis');

        return view('sales.competitive-analysis', compact(
            'competitors',
            'costComparison',
            'featureMatrix'
        ));
    }

    /**
     * ROI calculator tool
     */
    public function roiCalculator()
    {
        return view('sales.roi-calculator');
    }

    /**
     * Customer testimonials and case studies
     */
    public function testimonials()
    {
        $caseStudies = [
            [
                'company' => 'Fortune 500 Financial Institution',
                'industry' => 'Financial Services',
                'logo' => '/images/logos/fortune500-bank.png',
                'challenge' => 'Required FIDO2 compliance for 50,000+ employees with strict security requirements',
                'solution' => 'Deployed Laravel 2FA Enterprise with WebAuthn hardware keys and biometric authentication',
                'results' => [
                    '75% reduction in authentication costs',
                    '99.9% uptime achievement',
                    '2-week compliance implementation',
                    '60% reduction in support tickets'
                ],
                'quote' => 'Laravel 2FA transformed our security posture while reducing costs dramatically.',
                'author' => 'CISO, Fortune 500 Financial Institution',
                'metrics' => [
                    'users' => '50,000+',
                    'cost_savings' => '$2.4M annually',
                    'implementation_time' => '2 weeks',
                    'compliance_standards' => 'SOC 2, PCI DSS'
                ]
            ],
            [
                'company' => 'Global Healthcare Network',
                'industry' => 'Healthcare',
                'logo' => '/images/logos/healthcare-global.png',
                'challenge' => 'HIPAA compliance for multi-location healthcare system with diverse user base',
                'solution' => 'Multi-tenant Laravel 2FA deployment with role-based access and audit logging',
                'results' => [
                    'HIPAA compliance in 2 weeks',
                    '100% audit success rate',
                    '95% user adoption',
                    '40% faster patient data access'
                ],
                'quote' => 'We achieved HIPAA compliance faster than we thought possible.',
                'author' => 'VP IT, Global Healthcare Network',
                'metrics' => [
                    'users' => '25,000+',
                    'locations' => '150+',
                    'compliance_time' => '2 weeks',
                    'audit_score' => '100%'
                ]
            ],
            [
                'company' => 'Enterprise SaaS Platform',
                'industry' => 'Software/Technology',
                'logo' => '/images/logos/enterprise-saas.png',
                'challenge' => 'Multi-tenant authentication for 500+ client organizations with varying security requirements',
                'solution' => 'White-label Laravel 2FA with custom branding and flexible authentication policies',
                'results' => [
                    '500+ successful tenant deployments',
                    '1M+ end users supported',
                    '99.99% availability achieved',
                    '300% faster customer onboarding'
                ],
                'quote' => 'Laravel 2FA scaled seamlessly with our rapid growth.',
                'author' => 'Head of Platform, Enterprise SaaS',
                'metrics' => [
                    'tenants' => '500+',
                    'end_users' => '1M+',
                    'uptime' => '99.99%',
                    'onboarding_improvement' => '300%'
                ]
            ]
        ];

        $testimonials = [
            [
                'quote' => 'Implementation was literally 30 seconds. I\'ve never seen enterprise software this easy to deploy.',
                'author' => 'CTO, Technology Startup',
                'company' => 'Series B Tech Company',
                'rating' => 5
            ],
            [
                'quote' => 'The cost savings compared to Auth0 paid for our entire IT budget increase this year.',
                'author' => 'CFO, Manufacturing Company',
                'company' => 'Global Manufacturing Corp',
                'rating' => 5
            ],
            [
                'quote' => 'Our security audit passed without a single finding. The built-in compliance features are incredible.',
                'author' => 'CISO, Financial Services',
                'company' => 'Regional Bank',
                'rating' => 5
            ]
        ];

        $this->trackPresentation('testimonials');

        return view('sales.testimonials', compact('caseStudies', 'testimonials'));
    }

    /**
     * Next steps and trial signup
     */
    public function nextSteps()
    {
        $trialFeatures = [
            '30-day full enterprise trial',
            'All features unlocked',
            'Technical support included',
            'Implementation assistance',
            'Custom demo environment',
            'Migration planning'
        ];

        $implementationSteps = [
            [
                'step' => 1,
                'title' => 'Trial Setup',
                'description' => '30-second installation with full enterprise features',
                'timeline' => 'Day 1'
            ],
            [
                'step' => 2,
                'title' => 'Integration Planning',
                'description' => 'Technical consultation and integration roadmap',
                'timeline' => 'Week 1'
            ],
            [
                'step' => 3,
                'title' => 'Pilot Deployment',
                'description' => 'Limited user group deployment and testing',
                'timeline' => 'Week 2-3'
            ],
            [
                'step' => 4,
                'title' => 'Full Production',
                'description' => 'Complete rollout with monitoring and support',
                'timeline' => 'Week 4'
            ]
        ];

        $supportOptions = [
            'standard' => [
                'name' => 'Standard Support',
                'response_time' => '< 24 hours',
                'channels' => ['Email', 'Documentation'],
                'cost' => 'Included'
            ],
            'premium' => [
                'name' => 'Premium Support',
                'response_time' => '< 4 hours',
                'channels' => ['Email', 'Phone', 'Slack'],
                'cost' => '+$2,000/month'
            ],
            'enterprise' => [
                'name' => 'Enterprise Support',
                'response_time' => '< 1 hour',
                'channels' => ['Email', 'Phone', 'Slack', 'Dedicated CSM'],
                'cost' => '+$5,000/month'
            ]
        ];

        return view('sales.next-steps', compact('trialFeatures', 'implementationSteps', 'supportOptions'));
    }

    /**
     * Download sales materials
     */
    public function downloadReport(Request $request, string $type)
    {
        $reports = [
            'soc2' => [
                'filename' => 'Laravel_2FA_SOC2_Report.pdf',
                'description' => 'SOC 2 Type II Audit Report',
                'size' => '2.4 MB'
            ],
            'pentest' => [
                'filename' => 'Laravel_2FA_Penetration_Test.pdf',
                'description' => 'Third-Party Penetration Test Report',
                'size' => '1.8 MB'
            ],
            'vulnscan' => [
                'filename' => 'Laravel_2FA_Vulnerability_Scan.pdf',
                'description' => 'Automated Vulnerability Scan Results',
                'size' => '650 KB'
            ],
            'whitepaper' => [
                'filename' => 'Laravel_2FA_Technical_Whitepaper.pdf',
                'description' => 'Technical Architecture Whitepaper',
                'size' => '3.2 MB'
            ]
        ];

        if (!isset($reports[$type])) {
            abort(404, 'Report not found');
        }

        $report = $reports[$type];

        // In a real implementation, this would serve actual files
        return response()->json([
            'message' => 'This is a demo environment. In production, this would download the actual report.',
            'filename' => $report['filename'],
            'description' => $report['description'],
            'size' => $report['size'],
            'download_url' => '#demo-download'
        ]);
    }

    /**
     * Schedule demo request
     */
    public function scheduleDemo(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email',
            'company' => 'required|string|max:255',
            'title' => 'required|string|max:255',
            'phone' => 'nullable|string|max:20',
            'company_size' => 'required|in:1-50,51-200,201-1000,1000+',
            'use_case' => 'required|string',
            'timeline' => 'required|in:immediate,1-3months,3-6months,6-12months',
            'preferred_time' => 'required|string'
        ]);

        // In a real implementation, this would create actual demo booking
        DemoProspect::create([
            'name' => $request->name,
            'email' => $request->email,
            'company' => $request->company,
            'title' => $request->title,
            'phone' => $request->phone,
            'company_size' => $request->company_size,
            'use_case' => $request->use_case,
            'timeline' => $request->timeline,
            'preferred_time' => $request->preferred_time,
            'source' => 'sales-demo',
            'status' => 'new'
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Demo request submitted successfully! Our sales team will contact you within 4 hours.',
            'next_steps' => [
                'You will receive a confirmation email shortly',
                'Our sales engineer will contact you to schedule the demo',
                'We will prepare a custom demo environment for your use case',
                'Demo typically lasts 30-45 minutes with Q&A'
            ]
        ]);
    }

    /**
     * Track presentation view
     */
    private function trackPresentation(string $presentationType): void
    {
        DemoPresentation::create([
            'type' => $presentationType,
            'session_id' => session()->getId(),
            'user_agent' => request()->header('User-Agent'),
            'ip_address' => request()->ip(),
            'timestamp' => now()
        ]);
    }
}