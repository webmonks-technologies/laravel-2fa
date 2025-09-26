<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Enterprise SSO Configuration
    |--------------------------------------------------------------------------
    |
    | This file contains the configuration options for enterprise Single
    | Sign-On (SSO) integration with SAML 2.0, OAuth2/OpenID Connect,
    | and Active Directory support.
    |
    */

    /*
    |--------------------------------------------------------------------------
    | SSO Provider Configuration
    |--------------------------------------------------------------------------
    |
    | Define the available SSO providers and their configurations. Each
    | provider can have multiple configurations for different environments
    | or tenants.
    |
    */

    'providers' => [

        /*
        |----------------------------------------------------------------------
        | SAML 2.0 Providers
        |----------------------------------------------------------------------
        */

        'azure_ad_saml' => [
            'driver' => 'saml2',
            'enabled' => env('SSO_AZURE_AD_SAML_ENABLED', false),
            'priority' => env('SSO_AZURE_AD_SAML_PRIORITY', 10),

            'sp' => [
                'entity_id' => env('SSO_AZURE_AD_SAML_SP_ENTITY_ID', env('APP_URL') . '/sso/saml/metadata'),
                'assertion_consumer_service' => [
                    'url' => env('SSO_AZURE_AD_SAML_ACS_URL', env('APP_URL') . '/sso/saml/azure-ad/callback'),
                    'binding' => 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST',
                ],
                'single_logout_service' => [
                    'url' => env('SSO_AZURE_AD_SAML_SLS_URL', env('APP_URL') . '/sso/saml/azure-ad/logout'),
                    'binding' => 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect',
                ],
                'name_id_format' => 'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress',
                'x509cert' => env('SSO_AZURE_AD_SAML_SP_CERT'),
                'private_key' => env('SSO_AZURE_AD_SAML_SP_PRIVATE_KEY'),
            ],

            'idp' => [
                'entity_id' => env('SSO_AZURE_AD_SAML_IDP_ENTITY_ID'),
                'single_sign_on_service' => [
                    'url' => env('SSO_AZURE_AD_SAML_SSO_URL'),
                    'binding' => 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect',
                ],
                'single_logout_service' => [
                    'url' => env('SSO_AZURE_AD_SAML_SLO_URL'),
                    'binding' => 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect',
                ],
                'x509cert' => env('SSO_AZURE_AD_SAML_IDP_CERT'),
            ],

            'security' => [
                'name_id_encrypted' => env('SSO_AZURE_AD_SAML_NAME_ID_ENCRYPTED', false),
                'authn_requests_signed' => env('SSO_AZURE_AD_SAML_AUTHN_REQUESTS_SIGNED', true),
                'logout_request_signed' => env('SSO_AZURE_AD_SAML_LOGOUT_REQUEST_SIGNED', true),
                'logout_response_signed' => env('SSO_AZURE_AD_SAML_LOGOUT_RESPONSE_SIGNED', true),
                'sign_metadata' => env('SSO_AZURE_AD_SAML_SIGN_METADATA', true),
                'want_assertions_signed' => env('SSO_AZURE_AD_SAML_WANT_ASSERTIONS_SIGNED', true),
                'want_name_id' => env('SSO_AZURE_AD_SAML_WANT_NAME_ID', true),
                'want_name_id_encrypted' => env('SSO_AZURE_AD_SAML_WANT_NAME_ID_ENCRYPTED', false),
                'want_assertions_encrypted' => env('SSO_AZURE_AD_SAML_WANT_ASSERTIONS_ENCRYPTED', false),
                'signature_algorithm' => env('SSO_AZURE_AD_SAML_SIGNATURE_ALGORITHM', 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256'),
                'digest_algorithm' => env('SSO_AZURE_AD_SAML_DIGEST_ALGORITHM', 'http://www.w3.org/2001/04/xmlenc#sha256'),
                'time_window' => env('SSO_AZURE_AD_SAML_TIME_WINDOW', 300),
                'certificate_pinning' => [
                    'enabled' => env('SSO_AZURE_AD_SAML_CERT_PINNING', false),
                    'fingerprints' => env('SSO_AZURE_AD_SAML_CERT_FINGERPRINTS', []),
                ],
            ],

            'attribute_mapping' => [
                'user_id' => env('SSO_AZURE_AD_SAML_ATTR_USER_ID', 'http://schemas.microsoft.com/identity/claims/objectidentifier'),
                'email' => env('SSO_AZURE_AD_SAML_ATTR_EMAIL', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/emailaddress'),
                'name' => env('SSO_AZURE_AD_SAML_ATTR_NAME', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/name'),
                'first_name' => env('SSO_AZURE_AD_SAML_ATTR_FIRST_NAME', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/givenname'),
                'last_name' => env('SSO_AZURE_AD_SAML_ATTR_LAST_NAME', 'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/surname'),
                'groups' => env('SSO_AZURE_AD_SAML_ATTR_GROUPS', 'http://schemas.microsoft.com/ws/2008/06/identity/claims/groups'),
            ],
        ],

        'okta_saml' => [
            'driver' => 'saml2',
            'enabled' => env('SSO_OKTA_SAML_ENABLED', false),
            'priority' => env('SSO_OKTA_SAML_PRIORITY', 20),

            'sp' => [
                'entity_id' => env('SSO_OKTA_SAML_SP_ENTITY_ID', env('APP_URL') . '/sso/saml/metadata'),
                'assertion_consumer_service' => [
                    'url' => env('SSO_OKTA_SAML_ACS_URL', env('APP_URL') . '/sso/saml/okta/callback'),
                    'binding' => 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST',
                ],
                'single_logout_service' => [
                    'url' => env('SSO_OKTA_SAML_SLS_URL', env('APP_URL') . '/sso/saml/okta/logout'),
                    'binding' => 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect',
                ],
                'name_id_format' => 'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress',
                'x509cert' => env('SSO_OKTA_SAML_SP_CERT'),
                'private_key' => env('SSO_OKTA_SAML_SP_PRIVATE_KEY'),
            ],

            'idp' => [
                'entity_id' => env('SSO_OKTA_SAML_IDP_ENTITY_ID'),
                'single_sign_on_service' => [
                    'url' => env('SSO_OKTA_SAML_SSO_URL'),
                    'binding' => 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect',
                ],
                'single_logout_service' => [
                    'url' => env('SSO_OKTA_SAML_SLO_URL'),
                    'binding' => 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect',
                ],
                'x509cert' => env('SSO_OKTA_SAML_IDP_CERT'),
            ],

            'security' => [
                'authn_requests_signed' => true,
                'want_assertions_signed' => true,
                'signature_algorithm' => 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256',
                'digest_algorithm' => 'http://www.w3.org/2001/04/xmlenc#sha256',
            ],

            'attribute_mapping' => [
                'user_id' => 'user_id',
                'email' => 'email',
                'name' => 'name',
                'first_name' => 'firstName',
                'last_name' => 'lastName',
                'groups' => 'groups',
            ],
        ],

        /*
        |----------------------------------------------------------------------
        | OAuth2/OpenID Connect Providers
        |----------------------------------------------------------------------
        */

        'azure_ad_oidc' => [
            'driver' => 'oidc',
            'enabled' => env('SSO_AZURE_AD_OIDC_ENABLED', false),
            'priority' => env('SSO_AZURE_AD_OIDC_PRIORITY', 15),

            'client_id' => env('SSO_AZURE_AD_OIDC_CLIENT_ID'),
            'client_secret' => env('SSO_AZURE_AD_OIDC_CLIENT_SECRET'),
            'tenant_id' => env('SSO_AZURE_AD_OIDC_TENANT_ID'),
            'issuer' => env('SSO_AZURE_AD_OIDC_ISSUER', 'https://login.microsoftonline.com/' . env('SSO_AZURE_AD_OIDC_TENANT_ID') . '/v2.0'),
            'base_uri' => env('SSO_AZURE_AD_OIDC_BASE_URI', 'https://login.microsoftonline.com/' . env('SSO_AZURE_AD_OIDC_TENANT_ID') . '/oauth2/v2.0/'),
            'redirect_uri' => env('SSO_AZURE_AD_OIDC_REDIRECT_URI', env('APP_URL') . '/sso/oidc/azure-ad/callback'),
            'post_logout_redirect_uri' => env('SSO_AZURE_AD_OIDC_POST_LOGOUT_URI', env('APP_URL')),

            'scopes' => env('SSO_AZURE_AD_OIDC_SCOPES', 'openid profile email'),
            'discovery_url' => env('SSO_AZURE_AD_OIDC_DISCOVERY_URL', 'https://login.microsoftonline.com/' . env('SSO_AZURE_AD_OIDC_TENANT_ID') . '/v2.0/.well-known/openid_configuration'),

            'attribute_mapping' => [
                'user_id' => 'oid',
                'email' => 'email',
                'name' => 'name',
                'first_name' => 'given_name',
                'last_name' => 'family_name',
                'groups' => 'groups',
            ],

            'security' => [
                'validate_issuer' => true,
                'validate_audience' => true,
                'validate_expiry' => true,
                'clock_skew' => 300, // 5 minutes
            ],
        ],

        'google_workspace' => [
            'driver' => 'oidc',
            'enabled' => env('SSO_GOOGLE_WORKSPACE_ENABLED', false),
            'priority' => env('SSO_GOOGLE_WORKSPACE_PRIORITY', 25),

            'client_id' => env('SSO_GOOGLE_WORKSPACE_CLIENT_ID'),
            'client_secret' => env('SSO_GOOGLE_WORKSPACE_CLIENT_SECRET'),
            'issuer' => 'https://accounts.google.com',
            'base_uri' => 'https://oauth2.googleapis.com/',
            'redirect_uri' => env('SSO_GOOGLE_WORKSPACE_REDIRECT_URI', env('APP_URL') . '/sso/oidc/google/callback'),

            'scopes' => 'openid profile email',
            'discovery_url' => 'https://accounts.google.com/.well-known/openid_configuration',

            'attribute_mapping' => [
                'user_id' => 'sub',
                'email' => 'email',
                'name' => 'name',
                'first_name' => 'given_name',
                'last_name' => 'family_name',
            ],

            'hosted_domain' => env('SSO_GOOGLE_WORKSPACE_HOSTED_DOMAIN'),
        ],

        /*
        |----------------------------------------------------------------------
        | Active Directory / LDAP Providers
        |----------------------------------------------------------------------
        */

        'active_directory' => [
            'driver' => 'active_directory',
            'enabled' => env('SSO_ACTIVE_DIRECTORY_ENABLED', false),
            'priority' => env('SSO_ACTIVE_DIRECTORY_PRIORITY', 30),

            'domain' => env('SSO_AD_DOMAIN'),
            'servers' => explode(',', env('SSO_AD_SERVERS', 'dc1.example.com,dc2.example.com')),
            'port' => env('SSO_AD_PORT', 389),
            'base_dn' => env('SSO_AD_BASE_DN'),
            'bind_dn' => env('SSO_AD_BIND_DN'),
            'bind_password' => env('SSO_AD_BIND_PASSWORD'),

            'ldap_version' => 3,
            'use_ssl' => env('SSO_AD_USE_SSL', false),
            'use_tls' => env('SSO_AD_USE_TLS', true),
            'timeout' => env('SSO_AD_TIMEOUT', 10),
            'network_timeout' => env('SSO_AD_NETWORK_TIMEOUT', 10),
            'follow_referrals' => env('SSO_AD_FOLLOW_REFERRALS', false),

            'ssl_verify_cert' => env('SSO_AD_SSL_VERIFY_CERT', true),
            'ssl_ca_file' => env('SSO_AD_SSL_CA_FILE'),
            'ssl_min_version' => env('SSO_AD_SSL_MIN_VERSION', '1.2'),

            'user_search_attributes' => ['samaccountname', 'userprincipalname'],
            'additional_attributes' => explode(',', env('SSO_AD_ADDITIONAL_ATTRIBUTES', '')),

            'session_lifetime_hours' => env('SSO_AD_SESSION_LIFETIME', 8),

            'attribute_mapping' => [
                'user_id' => 'samaccountname',
                'username' => 'samaccountname',
                'email' => 'mail',
                'name' => 'displayname',
                'first_name' => 'givenname',
                'last_name' => 'sn',
                'phone' => 'telephonenumber',
                'department' => 'department',
                'title' => 'title',
                'manager' => 'manager',
                'groups' => 'memberof',
            ],

            'kerberos' => [
                'enabled' => env('SSO_AD_KERBEROS_ENABLED', false),
                'realm' => env('SSO_AD_KERBEROS_REALM', strtoupper(env('SSO_AD_DOMAIN'))),
                'kdc' => env('SSO_AD_KERBEROS_KDC'),
                'service_principal' => env('SSO_AD_KERBEROS_SERVICE_PRINCIPAL'),
                'config_file' => env('SSO_AD_KERBEROS_CONFIG_FILE'),
                'lifetime' => env('SSO_AD_KERBEROS_LIFETIME', '8h'),
                'renewable_lifetime' => env('SSO_AD_KERBEROS_RENEWABLE_LIFETIME', '24h'),
                'forwardable' => env('SSO_AD_KERBEROS_FORWARDABLE', true),
                'renewable' => env('SSO_AD_KERBEROS_RENEWABLE', true),
            ],
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Global SSO Settings
    |--------------------------------------------------------------------------
    */

    'enabled' => env('SSO_ENABLED', false),
    'default_provider' => env('SSO_DEFAULT_PROVIDER'),
    'auto_provision_users' => env('SSO_AUTO_PROVISION_USERS', true),
    'auto_update_users' => env('SSO_AUTO_UPDATE_USERS', true),

    /*
    |--------------------------------------------------------------------------
    | Session Management
    |--------------------------------------------------------------------------
    */

    'session' => [
        'lifetime_minutes' => env('SSO_SESSION_LIFETIME', 480), // 8 hours
        'renewal_window_minutes' => env('SSO_SESSION_RENEWAL_WINDOW', 60), // 1 hour
        'validate_ip' => env('SSO_SESSION_VALIDATE_IP', false),
        'validate_user_agent' => env('SSO_SESSION_VALIDATE_USER_AGENT', false),
        'concurrent_sessions' => env('SSO_CONCURRENT_SESSIONS', 5),
        'idle_timeout_minutes' => env('SSO_IDLE_TIMEOUT', 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | Security Policies
    |--------------------------------------------------------------------------
    */

    'security' => [
        // Encryption settings
        'encryption' => [
            'enabled' => env('SSO_ENCRYPTION_ENABLED', true),
            'algorithm' => env('SSO_ENCRYPTION_ALGORITHM', 'AES-256-GCM'),
            'key_rotation_days' => env('SSO_KEY_ROTATION_DAYS', 90),
        ],

        // Certificate validation
        'certificates' => [
            'validate_chain' => env('SSO_VALIDATE_CERT_CHAIN', true),
            'validate_expiry' => env('SSO_VALIDATE_CERT_EXPIRY', true),
            'validate_hostname' => env('SSO_VALIDATE_CERT_HOSTNAME', true),
            'allow_self_signed' => env('SSO_ALLOW_SELF_SIGNED', false),
            'minimum_key_size' => env('SSO_MIN_KEY_SIZE', 2048),
        ],

        // Rate limiting
        'rate_limiting' => [
            'enabled' => env('SSO_RATE_LIMITING_ENABLED', true),
            'max_attempts' => env('SSO_RATE_LIMIT_ATTEMPTS', 10),
            'decay_minutes' => env('SSO_RATE_LIMIT_DECAY', 15),
            'key_prefix' => env('SSO_RATE_LIMIT_PREFIX', 'sso'),
        ],

        // Attack prevention
        'attack_prevention' => [
            'block_suspicious_ips' => env('SSO_BLOCK_SUSPICIOUS_IPS', true),
            'max_failures_per_ip' => env('SSO_MAX_FAILURES_PER_IP', 20),
            'block_duration_minutes' => env('SSO_BLOCK_DURATION', 60),
            'detect_user_enumeration' => env('SSO_DETECT_USER_ENUM', true),
        ],

        // Content security
        'content_security' => [
            'validate_xml_signatures' => true,
            'prevent_xml_bombs' => true,
            'max_xml_size' => env('SSO_MAX_XML_SIZE', 1048576), // 1MB
            'sanitize_user_input' => true,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Audit and Compliance
    |--------------------------------------------------------------------------
    */

    'audit' => [
        'enabled' => env('SSO_AUDIT_ENABLED', true),
        'log_channel' => env('SSO_AUDIT_LOG_CHANNEL', 'sso_audit'),
        'log_level' => env('SSO_AUDIT_LOG_LEVEL', 'info'),
        'include_request_data' => env('SSO_AUDIT_INCLUDE_REQUEST_DATA', false),
        'include_response_data' => env('SSO_AUDIT_INCLUDE_RESPONSE_DATA', false),
        'retention_days' => env('SSO_AUDIT_RETENTION_DAYS', 365),

        // Database storage
        'store_in_database' => env('SSO_AUDIT_DATABASE', true),
        'database_connection' => env('SSO_AUDIT_DB_CONNECTION'),
        'table_name' => env('SSO_AUDIT_TABLE', 'sso_audit_logs'),

        // External systems
        'siem_integration' => [
            'enabled' => env('SSO_SIEM_INTEGRATION', false),
            'endpoint' => env('SSO_SIEM_ENDPOINT'),
            'api_key' => env('SSO_SIEM_API_KEY'),
            'format' => env('SSO_SIEM_FORMAT', 'cef'), // cef, json, syslog
        ],

        // Compliance reporting
        'compliance' => [
            'generate_reports' => env('SSO_GENERATE_COMPLIANCE_REPORTS', false),
            'report_schedule' => env('SSO_COMPLIANCE_REPORT_SCHEDULE', 'monthly'),
            'report_recipients' => explode(',', env('SSO_COMPLIANCE_REPORT_RECIPIENTS', '')),
            'standards' => explode(',', env('SSO_COMPLIANCE_STANDARDS', 'SOX,GDPR,HIPAA')),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Health Monitoring
    |--------------------------------------------------------------------------
    */

    'health' => [
        'enabled' => env('SSO_HEALTH_MONITORING', true),
        'check_interval_minutes' => env('SSO_HEALTH_CHECK_INTERVAL', 5),
        'cache_ttl_minutes' => env('SSO_HEALTH_CACHE_TTL', 5),
        'alert_threshold' => env('SSO_HEALTH_ALERT_THRESHOLD', 3), // failures
        'alert_cooldown_minutes' => env('SSO_HEALTH_ALERT_COOLDOWN', 30),

        'checks' => [
            'provider_connectivity' => true,
            'certificate_expiry' => true,
            'configuration_validation' => true,
            'database_connectivity' => true,
        ],

        'notifications' => [
            'enabled' => env('SSO_HEALTH_NOTIFICATIONS', false),
            'channels' => explode(',', env('SSO_HEALTH_NOTIFICATION_CHANNELS', 'mail')),
            'recipients' => explode(',', env('SSO_HEALTH_NOTIFICATION_RECIPIENTS', '')),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Fallback and Recovery
    |--------------------------------------------------------------------------
    */

    'fallback' => [
        'enabled' => env('SSO_FALLBACK_ENABLED', true),
        'allow_local_login' => env('SSO_ALLOW_LOCAL_LOGIN', true),
        'grace_period_minutes' => env('SSO_GRACE_PERIOD', 30),
        'maintenance_mode_message' => env('SSO_MAINTENANCE_MESSAGE', 'SSO is temporarily unavailable. Please try again later.'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Integration with Two-Factor Authentication
    |--------------------------------------------------------------------------
    */

    'two_factor' => [
        'require_2fa' => env('SSO_REQUIRE_2FA', false),
        'allow_2fa_bypass' => env('SSO_ALLOW_2FA_BYPASS', false),
        'trusted_providers' => explode(',', env('SSO_TRUSTED_2FA_PROVIDERS', '')),
        'step_up_authentication' => env('SSO_STEP_UP_AUTH', false),
    ],

];