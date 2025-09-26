<template>
  <div class="webauthn-authentication">
    <!-- Browser Support Check -->
    <div v-if="!browserSupported" class="alert alert-warning mb-4">
      <div class="d-flex align-items-center">
        <i class="fas fa-exclamation-triangle me-2"></i>
        <div>
          <strong>WebAuthn Not Supported</strong>
          <p class="mb-0">Your browser doesn't support WebAuthn. Please use a different authentication method.</p>
        </div>
      </div>
    </div>

    <!-- Configuration Loading -->
    <div v-if="loading && !config" class="text-center py-4">
      <div class="spinner-border text-primary" role="status">
        <span class="visually-hidden">Loading...</span>
      </div>
      <p class="mt-2 text-muted">Loading WebAuthn configuration...</p>
    </div>

    <!-- No Credentials Available -->
    <div v-if="config && credentials !== null && credentials.length === 0" class="text-center py-5">
      <i class="fas fa-key text-muted mb-3" style="font-size: 3rem;"></i>
      <h5 class="mb-3 text-muted">No Security Keys Registered</h5>
      <p class="text-muted mb-4">You need to register a security key before you can use WebAuthn authentication.</p>
      <button @click="$emit('register-credential')" class="btn btn-primary">
        <i class="fas fa-plus me-2"></i>
        Register Security Key
      </button>
    </div>

    <!-- Authentication Interface -->
    <div v-if="config && browserSupported && credentials && credentials.length > 0" class="authentication-interface">
      <!-- Registered Credentials Display -->
      <div v-if="!authenticating && !authenticated && showCredentials" class="mb-4">
        <h5 class="mb-3">
          <i class="fas fa-shield-alt me-2"></i>
          Your Security Keys
        </h5>
        <div class="row g-3">
          <div
            v-for="credential in credentials"
            :key="credential.id"
            class="col-md-6"
          >
            <div class="card border">
              <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                  <div>
                    <h6 class="card-title mb-1">{{ credential.name }}</h6>
                    <p class="card-text text-muted small mb-2">{{ credential.device_description }}</p>
                    <div class="d-flex align-items-center mb-2">
                      <span
                        v-for="icon in credential.transport_icons"
                        :key="icon"
                        class="badge bg-secondary me-1"
                      >
                        <i :class="`fas fa-${icon}`"></i>
                      </span>
                      <span
                        :class="`badge ${getSecurityLevelClass(credential.security_level)}`"
                        class="ms-1"
                      >
                        {{ credential.security_level }}
                      </span>
                    </div>
                    <small class="text-muted">
                      Last used: {{ formatLastUsed(credential.last_used_at) }}
                    </small>
                  </div>
                  <div class="text-end">
                    <span
                      v-if="credential.is_active"
                      class="badge bg-success"
                    >
                      Active
                    </span>
                    <span
                      v-else
                      class="badge bg-danger"
                    >
                      Inactive
                    </span>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Quick Authentication Button -->
      <div v-if="!authenticating && !authenticated" class="authentication-prompt">
        <div class="text-center mb-4">
          <h4 class="mb-3">
            <i class="fas fa-fingerprint me-2"></i>
            Authenticate with Security Key
          </h4>
          <p class="text-muted mb-4">
            Use your registered security key or built-in authenticator to complete two-factor authentication.
          </p>
        </div>

        <!-- Authentication Options -->
        <div class="row g-3 mb-4" v-if="showOptions">
          <div class="col-md-6">
            <label class="form-label">User Verification</label>
            <select v-model="authenticationForm.userVerification" class="form-select">
              <option value="preferred">Preferred (recommended)</option>
              <option value="required">Required</option>
              <option value="discouraged">Discouraged</option>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label">Timeout</label>
            <select v-model="authenticationForm.timeout" class="form-select">
              <option :value="30000">30 seconds</option>
              <option :value="60000">1 minute</option>
              <option :value="120000">2 minutes</option>
            </select>
          </div>
        </div>

        <div class="d-grid gap-2">
          <button
            @click="startAuthentication"
            class="btn btn-primary btn-lg"
            :disabled="loading"
          >
            <i class="fas fa-shield-alt me-2"></i>
            Authenticate with Security Key
          </button>

          <!-- Toggle Options -->
          <button
            @click="showOptions = !showOptions"
            class="btn btn-outline-secondary btn-sm"
            type="button"
          >
            <i :class="`fas fa-chevron-${showOptions ? 'up' : 'down'} me-1`"></i>
            {{ showOptions ? 'Hide' : 'Show' }} Options
          </button>

          <!-- Show/Hide Credentials -->
          <button
            @click="showCredentials = !showCredentials"
            class="btn btn-outline-info btn-sm"
            type="button"
          >
            <i :class="`fas fa-${showCredentials ? 'eye-slash' : 'eye'} me-1`"></i>
            {{ showCredentials ? 'Hide' : 'Show' }} Registered Keys
          </button>
        </div>
      </div>

      <!-- Authentication In Progress -->
      <div v-if="authenticating" class="text-center py-5">
        <div class="mb-4">
          <div class="spinner-border text-primary" style="width: 3rem; height: 3rem;" role="status">
            <span class="visually-hidden">Authenticating...</span>
          </div>
        </div>
        <h5 class="mb-3">Authenticating with Security Key</h5>
        <p class="text-muted mb-4">{{ authenticationStatus }}</p>

        <!-- Authentication Instructions -->
        <div class="alert alert-info">
          <i class="fas fa-info-circle fa-2x mb-3 d-block"></i>
          <p class="mb-2"><strong>Authentication Instructions:</strong></p>
          <ul class="list-unstyled mb-0">
            <li>1. Follow your browser's authentication prompt</li>
            <li>2. Use your security key or built-in authenticator</li>
            <li>3. Touch the sensor or complete biometric verification</li>
            <li>4. Wait for authentication to complete</li>
          </ul>
        </div>

        <div class="mt-4">
          <button @click="cancelAuthentication" class="btn btn-outline-secondary">
            Cancel Authentication
          </button>
        </div>
      </div>

      <!-- Authentication Success -->
      <div v-if="authenticated" class="text-center py-5">
        <div class="mb-4">
          <i class="fas fa-check-circle text-success" style="font-size: 4rem;"></i>
        </div>
        <h4 class="mb-3 text-success">Authentication Successful!</h4>
        <p class="text-muted mb-4">You have been successfully authenticated using your security key.</p>
        <div class="d-grid gap-2" style="max-width: 300px; margin: 0 auto;">
          <button @click="$emit('authentication-complete')" class="btn btn-success">
            <i class="fas fa-arrow-right me-2"></i>
            Continue
          </button>
        </div>
      </div>

      <!-- Authentication Error -->
      <div v-if="error" class="alert alert-danger">
        <div class="d-flex align-items-start">
          <i class="fas fa-exclamation-circle me-2 mt-1"></i>
          <div>
            <strong>Authentication Failed</strong>
            <p class="mb-2">{{ error.message }}</p>
            <div class="d-flex gap-2">
              <button @click="resetAuthentication" class="btn btn-outline-danger btn-sm">
                Try Again
              </button>
              <button
                v-if="fallbackMethods && fallbackMethods.length > 0"
                @click="$emit('use-fallback')"
                class="btn btn-outline-primary btn-sm"
              >
                Use Different Method
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- Rate Limit Warning -->
      <div v-if="rateLimited" class="alert alert-warning">
        <div class="d-flex align-items-start">
          <i class="fas fa-clock me-2 mt-1"></i>
          <div>
            <strong>Too Many Attempts</strong>
            <p class="mb-2">You've made too many authentication attempts. Please wait before trying again.</p>
            <p class="mb-0">Try again in: <strong>{{ formatRetryAfter(retryAfter) }}</strong></p>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
import { WebAuthnAPI } from '../webauthn-api.js';

export default {
  name: 'WebAuthnAuthentication',

  props: {
    guard: {
      type: String,
      default: 'web'
    },
    csrfToken: {
      type: String,
      required: true
    },
    baseUrl: {
      type: String,
      default: '/two-factor/webauthn'
    },
    autoStart: {
      type: Boolean,
      default: false
    },
    fallbackMethods: {
      type: Array,
      default: () => ['totp', 'email']
    }
  },

  emits: ['authentication-complete', 'authentication-error', 'register-credential', 'use-fallback'],

  data() {
    return {
      webauthn: null,
      config: null,
      credentials: null,
      loading: true,
      browserSupported: false,
      authenticating: false,
      authenticated: false,
      error: null,
      authenticationStatus: '',
      showCredentials: false,
      showOptions: false,
      rateLimited: false,
      retryAfter: 0,
      authenticationForm: {
        userVerification: 'preferred',
        timeout: 60000
      }
    };
  },

  async mounted() {
    await this.initWebAuthn();
  },

  methods: {
    async initWebAuthn() {
      try {
        this.webauthn = new WebAuthnAPI({
          baseUrl: this.baseUrl,
          csrfToken: this.csrfToken,
          guard: this.guard,
          debug: process.env.NODE_ENV === 'development',
          onAuthenticationStart: () => {
            this.authenticationStatus = 'Preparing authentication options...';
          },
          onAuthenticationSuccess: (result) => {
            this.authenticated = true;
            this.authenticating = false;
            this.$emit('authentication-complete', result);
          },
          onAuthenticationError: (error) => {
            this.error = error;
            this.authenticating = false;
            this.$emit('authentication-error', error);
          }
        });

        this.browserSupported = this.webauthn.isSupported;

        if (this.browserSupported) {
          await this.loadConfig();
          await this.loadCredentials();

          if (this.autoStart && this.credentials && this.credentials.length > 0) {
            await this.startAuthentication();
          }
        }

        this.loading = false;
      } catch (error) {
        console.error('Failed to initialize WebAuthn:', error);
        this.error = error;
        this.loading = false;
      }
    },

    async loadConfig() {
      this.config = await this.webauthn.loadConfig();
    },

    async loadCredentials() {
      try {
        this.credentials = await this.webauthn.getUserCredentials();
      } catch (error) {
        console.error('Failed to load credentials:', error);
        this.credentials = [];
      }
    },

    async startAuthentication() {
      this.error = null;
      this.rateLimited = false;
      this.authenticating = true;
      this.authenticationStatus = 'Generating authentication challenge...';

      try {
        await this.webauthn.authenticate({
          userVerification: this.authenticationForm.userVerification,
          timeout: this.authenticationForm.timeout
        });
      } catch (error) {
        console.error('Authentication error:', error);

        // Handle rate limiting
        if (error.message && error.message.includes('Too many')) {
          this.rateLimited = true;
          this.retryAfter = this.extractRetryAfter(error.message);
          this.startRetryCountdown();
        }

        // Error is handled by the WebAuthn API callbacks
      }
    },

    cancelAuthentication() {
      this.authenticating = false;
      this.authenticationStatus = '';
      this.error = null;
    },

    resetAuthentication() {
      this.authenticating = false;
      this.authenticated = false;
      this.error = null;
      this.authenticationStatus = '';
      this.rateLimited = false;
      this.retryAfter = 0;
    },

    getSecurityLevelClass(level) {
      switch (level) {
        case 'high':
          return 'bg-success';
        case 'medium':
          return 'bg-warning';
        case 'basic':
        default:
          return 'bg-info';
      }
    },

    formatLastUsed(lastUsed) {
      if (!lastUsed) {
        return 'Never';
      }

      const date = new Date(lastUsed);
      const now = new Date();
      const diff = now - date;

      const minutes = Math.floor(diff / 60000);
      const hours = Math.floor(diff / 3600000);
      const days = Math.floor(diff / 86400000);

      if (minutes < 1) {
        return 'Just now';
      } else if (minutes < 60) {
        return `${minutes} minute${minutes !== 1 ? 's' : ''} ago`;
      } else if (hours < 24) {
        return `${hours} hour${hours !== 1 ? 's' : ''} ago`;
      } else if (days < 7) {
        return `${days} day${days !== 1 ? 's' : ''} ago`;
      } else {
        return date.toLocaleDateString();
      }
    },

    extractRetryAfter(errorMessage) {
      // Extract retry after time from error message
      const match = errorMessage.match(/(\d+)/);
      return match ? parseInt(match[1]) : 60;
    },

    formatRetryAfter(seconds) {
      if (seconds < 60) {
        return `${seconds} second${seconds !== 1 ? 's' : ''}`;
      } else {
        const minutes = Math.floor(seconds / 60);
        return `${minutes} minute${minutes !== 1 ? 's' : ''}`;
      }
    },

    startRetryCountdown() {
      if (this.retryAfter > 0) {
        const interval = setInterval(() => {
          this.retryAfter--;
          if (this.retryAfter <= 0) {
            clearInterval(interval);
            this.rateLimited = false;
          }
        }, 1000);
      }
    }
  }
};
</script>

<style scoped>
.webauthn-authentication {
  max-width: 600px;
}

.card {
  transition: transform 0.2s ease-in-out;
}

.card:hover {
  transform: translateY(-2px);
}

.alert {
  border-radius: 0.5rem;
}

.spinner-border {
  animation: spinner-border 0.75s linear infinite;
}

@keyframes pulse {
  0% {
    transform: scale(1);
  }
  50% {
    transform: scale(1.05);
  }
  100% {
    transform: scale(1);
  }
}

.fa-check-circle {
  animation: pulse 2s infinite;
}

.badge {
  font-size: 0.75em;
}

.btn-lg {
  padding: 0.75rem 1.5rem;
  font-size: 1.125rem;
}

@media (max-width: 768px) {
  .webauthn-authentication {
    max-width: 100%;
  }

  .row.g-3 .col-md-6 {
    margin-bottom: 1rem;
  }

  .d-grid.gap-2 {
    gap: 0.5rem !important;
  }
}
</style>