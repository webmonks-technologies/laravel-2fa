/**
 * WebAuthn API Wrapper for Laravel 2FA
 *
 * Provides a comprehensive JavaScript interface for WebAuthn/FIDO2 operations
 * including registration, authentication, and credential management.
 */

class WebAuthnAPI {
    constructor(options = {}) {
        this.baseUrl = options.baseUrl || '/two-factor/webauthn';
        this.csrfToken = options.csrfToken || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        this.guard = options.guard || 'web';
        this.debug = options.debug || false;
        this.timeout = options.timeout || 60000;
        this.config = null;

        // Browser support detection
        this.isSupported = this.checkWebAuthnSupport();

        // Event callbacks
        this.callbacks = {
            onRegistrationStart: options.onRegistrationStart || (() => {}),
            onRegistrationSuccess: options.onRegistrationSuccess || (() => {}),
            onRegistrationError: options.onRegistrationError || (() => {}),
            onAuthenticationStart: options.onAuthenticationStart || (() => {}),
            onAuthenticationSuccess: options.onAuthenticationSuccess || (() => {}),
            onAuthenticationError: options.onAuthenticationError || (() => {}),
            onBrowserUnsupported: options.onBrowserUnsupported || (() => {}),
        };

        this.init();
    }

    /**
     * Initialize the WebAuthn API
     */
    async init() {
        try {
            await this.loadConfig();
            this.log('WebAuthn API initialized', this.config);
        } catch (error) {
            this.log('Failed to initialize WebAuthn API', error);
        }
    }

    /**
     * Load WebAuthn configuration from server
     */
    async loadConfig() {
        const response = await this.fetch(`${this.baseUrl}/config`, {
            method: 'GET',
            params: { guard: this.guard }
        });

        if (!response.success) {
            throw new Error('Failed to load WebAuthn configuration');
        }

        this.config = response.config;
        return this.config;
    }

    /**
     * Check if WebAuthn is supported by the current browser
     */
    checkWebAuthnSupport() {
        if (!window.PublicKeyCredential) {
            return false;
        }

        return typeof window.PublicKeyCredential === 'function' &&
               typeof navigator.credentials !== 'undefined' &&
               typeof navigator.credentials.create === 'function' &&
               typeof navigator.credentials.get === 'function';
    }

    /**
     * Check if platform authenticator is available
     */
    async isPlatformAuthenticatorAvailable() {
        if (!this.isSupported) {
            return false;
        }

        try {
            return await PublicKeyCredential.isUserVerifyingPlatformAuthenticatorAvailable();
        } catch (error) {
            this.log('Error checking platform authenticator availability', error);
            return false;
        }
    }

    /**
     * Check if conditional UI is available
     */
    async isConditionalUIAvailable() {
        if (!this.isSupported) {
            return false;
        }

        try {
            return await PublicKeyCredential.isConditionalMediationAvailable();
        } catch (error) {
            this.log('Error checking conditional UI availability', error);
            return false;
        }
    }

    /**
     * Register a new WebAuthn credential
     */
    async registerCredential(options = {}) {
        if (!this.isSupported) {
            const error = new Error('WebAuthn is not supported by this browser');
            this.callbacks.onBrowserUnsupported(error);
            throw error;
        }

        this.callbacks.onRegistrationStart();

        try {
            // Get registration options from server
            const optionsResponse = await this.fetch(`${this.baseUrl}/register/options`, {
                method: 'POST',
                body: {
                    guard: this.guard,
                    user_icon: options.userIcon,
                    authenticator_attachment: options.authenticatorAttachment,
                    user_verification: options.userVerification,
                    timeout: options.timeout,
                    extensions: options.extensions,
                }
            });

            if (!optionsResponse.success) {
                throw new Error(optionsResponse.error || 'Failed to generate registration options');
            }

            const createOptions = this.parseCredentialCreationOptions(optionsResponse.options);
            this.log('Registration options received', createOptions);

            // Create the credential
            const credential = await navigator.credentials.create({
                publicKey: createOptions
            });

            if (!credential) {
                throw new Error('Failed to create credential');
            }

            this.log('Credential created', credential);

            // Send credential to server for verification
            const verificationResponse = await this.fetch(`${this.baseUrl}/register/verify`, {
                method: 'POST',
                body: {
                    guard: this.guard,
                    credential: this.serializeCredential(credential),
                    name: options.name || 'Security Key',
                    device_name: options.deviceName,
                    transports: this.getCredentialTransports(credential),
                }
            });

            if (!verificationResponse.success) {
                throw new Error(verificationResponse.error || 'Registration verification failed');
            }

            this.log('Registration successful', verificationResponse.credential);
            this.callbacks.onRegistrationSuccess(verificationResponse.credential);

            return verificationResponse.credential;

        } catch (error) {
            this.log('Registration failed', error);
            this.callbacks.onRegistrationError(error);
            throw this.formatError(error);
        }
    }

    /**
     * Authenticate using WebAuthn
     */
    async authenticate(options = {}) {
        if (!this.isSupported) {
            const error = new Error('WebAuthn is not supported by this browser');
            this.callbacks.onBrowserUnsupported(error);
            throw error;
        }

        this.callbacks.onAuthenticationStart();

        try {
            // Get authentication options from server
            const optionsResponse = await this.fetch(`${this.baseUrl}/authenticate/options`, {
                method: 'POST',
                body: {
                    guard: this.guard,
                    user_verification: options.userVerification,
                    timeout: options.timeout,
                    extensions: options.extensions,
                }
            });

            if (!optionsResponse.success) {
                throw new Error(optionsResponse.error || 'Failed to generate authentication options');
            }

            const getOptions = this.parseCredentialRequestOptions(optionsResponse.options);
            this.log('Authentication options received', getOptions);

            // Get the credential
            const credential = await navigator.credentials.get({
                publicKey: getOptions,
                mediation: options.mediation || 'optional'
            });

            if (!credential) {
                throw new Error('Authentication was cancelled or failed');
            }

            this.log('Authentication credential obtained', credential);

            // Send credential to server for verification
            const verificationResponse = await this.fetch(`${this.baseUrl}/authenticate/verify`, {
                method: 'POST',
                body: {
                    guard: this.guard,
                    credential: this.serializeCredential(credential),
                }
            });

            if (!verificationResponse.success) {
                throw new Error(verificationResponse.error || 'Authentication verification failed');
            }

            this.log('Authentication successful');
            this.callbacks.onAuthenticationSuccess(verificationResponse);

            return verificationResponse;

        } catch (error) {
            this.log('Authentication failed', error);
            this.callbacks.onAuthenticationError(error);
            throw this.formatError(error);
        }
    }

    /**
     * Get user's WebAuthn credentials
     */
    async getUserCredentials() {
        const response = await this.fetch(`${this.baseUrl}/credentials`, {
            method: 'GET',
            params: { guard: this.guard }
        });

        if (!response.success) {
            throw new Error(response.error || 'Failed to get user credentials');
        }

        return response.credentials;
    }

    /**
     * Update a WebAuthn credential
     */
    async updateCredential(credentialId, data) {
        const response = await this.fetch(`${this.baseUrl}/credentials/${credentialId}`, {
            method: 'PUT',
            body: {
                guard: this.guard,
                ...data
            }
        });

        if (!response.success) {
            throw new Error(response.error || 'Failed to update credential');
        }

        return response;
    }

    /**
     * Remove a WebAuthn credential
     */
    async removeCredential(credentialId) {
        const response = await this.fetch(`${this.baseUrl}/credentials/${credentialId}`, {
            method: 'DELETE',
            body: { guard: this.guard }
        });

        if (!response.success) {
            throw new Error(response.error || 'Failed to remove credential');
        }

        return response;
    }

    /**
     * Check browser support status
     */
    async getBrowserSupport() {
        const response = await this.fetch(`${this.baseUrl}/browser-support`, {
            method: 'GET',
            params: { guard: this.guard }
        });

        if (!response.success) {
            throw new Error(response.error || 'Failed to check browser support');
        }

        return {
            ...response,
            client_supported: this.isSupported,
            platform_authenticator_available: await this.isPlatformAuthenticatorAvailable(),
            conditional_ui_available: await this.isConditionalUIAvailable(),
        };
    }

    /**
     * Parse credential creation options from server
     */
    parseCredentialCreationOptions(options) {
        return {
            ...options,
            challenge: this.base64urlDecode(options.challenge),
            user: {
                ...options.user,
                id: this.base64urlDecode(options.user.id),
            },
            excludeCredentials: options.excludeCredentials?.map(cred => ({
                ...cred,
                id: this.base64urlDecode(cred.id),
            })) || [],
        };
    }

    /**
     * Parse credential request options from server
     */
    parseCredentialRequestOptions(options) {
        return {
            ...options,
            challenge: this.base64urlDecode(options.challenge),
            allowCredentials: options.allowCredentials?.map(cred => ({
                ...cred,
                id: this.base64urlDecode(cred.id),
            })) || [],
        };
    }

    /**
     * Serialize credential for server transmission
     */
    serializeCredential(credential) {
        const response = credential.response;
        const clientDataJSON = new Uint8Array(response.clientDataJSON);

        let result = {
            id: credential.id,
            type: credential.type,
            rawId: this.base64urlEncode(new Uint8Array(credential.rawId)),
            response: {
                clientDataJSON: this.base64urlEncode(clientDataJSON),
            },
        };

        if (response.attestationObject) {
            // Registration response
            result.response.attestationObject = this.base64urlEncode(new Uint8Array(response.attestationObject));
        }

        if (response.authenticatorData) {
            // Authentication response
            result.response.authenticatorData = this.base64urlEncode(new Uint8Array(response.authenticatorData));
            result.response.signature = this.base64urlEncode(new Uint8Array(response.signature));

            if (response.userHandle) {
                result.response.userHandle = this.base64urlEncode(new Uint8Array(response.userHandle));
            }
        }

        return result;
    }

    /**
     * Get credential transports if available
     */
    getCredentialTransports(credential) {
        if (credential.response && credential.response.getTransports) {
            return credential.response.getTransports();
        }
        return [];
    }

    /**
     * Make HTTP request to server
     */
    async fetch(url, options = {}) {
        const config = {
            method: options.method || 'GET',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                ...(this.csrfToken && { 'X-CSRF-TOKEN': this.csrfToken }),
                ...options.headers,
            },
        };

        // Handle query parameters for GET requests
        if (options.params && config.method === 'GET') {
            const params = new URLSearchParams(options.params);
            url += (url.includes('?') ? '&' : '?') + params.toString();
        }

        // Handle request body
        if (options.body && config.method !== 'GET') {
            config.body = JSON.stringify(options.body);
        }

        const response = await fetch(url, config);

        if (!response.ok) {
            throw new Error(`HTTP ${response.status}: ${response.statusText}`);
        }

        return await response.json();
    }

    /**
     * Base64URL encode
     */
    base64urlEncode(buffer) {
        return btoa(String.fromCharCode(...new Uint8Array(buffer)))
            .replace(/\+/g, '-')
            .replace(/\//g, '_')
            .replace(/=/g, '');
    }

    /**
     * Base64URL decode
     */
    base64urlDecode(str) {
        const padding = '='.repeat((4 - str.length % 4) % 4);
        const base64 = (str + padding).replace(/-/g, '+').replace(/_/g, '/');
        const binary = atob(base64);
        const bytes = new Uint8Array(binary.length);

        for (let i = 0; i < binary.length; i++) {
            bytes[i] = binary.charCodeAt(i);
        }

        return bytes.buffer;
    }

    /**
     * Format error for better user experience
     */
    formatError(error) {
        // Map WebAuthn errors to user-friendly messages
        const errorMap = {
            'NotAllowedError': 'The operation was cancelled or timed out.',
            'InvalidStateError': 'The authenticator is already registered.',
            'NotSupportedError': 'WebAuthn is not supported by this browser.',
            'SecurityError': 'The operation is not allowed due to security restrictions.',
            'AbortError': 'The operation was aborted.',
            'ConstraintError': 'The authenticator does not meet the requirements.',
            'DataError': 'The provided data is invalid.',
            'HierarchyRequestError': 'The request is not allowed in this context.',
            'InvalidCharacterError': 'The request contains invalid characters.',
            'NetworkError': 'A network error occurred.',
            'NotFoundError': 'No matching credentials found.',
            'NotReadableError': 'The credential could not be read.',
            'TimeoutError': 'The operation timed out.',
            'UnknownError': 'An unknown error occurred.',
        };

        if (error.name && errorMap[error.name]) {
            return new Error(errorMap[error.name]);
        }

        return error;
    }

    /**
     * Log debug messages
     */
    log(message, data = null) {
        if (this.debug) {
            console.log(`[WebAuthn] ${message}`, data);
        }
    }

    /**
     * Create a simplified API instance
     */
    static create(options = {}) {
        return new WebAuthnAPI(options);
    }

    /**
     * Quick registration helper
     */
    static async register(options = {}) {
        const api = new WebAuthnAPI(options);
        await api.init();
        return api.registerCredential(options);
    }

    /**
     * Quick authentication helper
     */
    static async authenticate(options = {}) {
        const api = new WebAuthnAPI(options);
        await api.init();
        return api.authenticate(options);
    }

    /**
     * Check if WebAuthn is available
     */
    static isAvailable() {
        return new WebAuthnAPI().checkWebAuthnSupport();
    }
}

// Export for different module systems
if (typeof module !== 'undefined' && module.exports) {
    module.exports = WebAuthnAPI;
} else if (typeof define === 'function' && define.amd) {
    define([], () => WebAuthnAPI);
} else {
    window.WebAuthnAPI = WebAuthnAPI;
}