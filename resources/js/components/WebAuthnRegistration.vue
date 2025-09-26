<template>
  <div class="webauthn-registration">
    <!-- Browser Support Check -->
    <div v-if="!browserSupported" class="alert alert-warning mb-4">
      <div class="d-flex align-items-center">
        <i class="fas fa-exclamation-triangle me-2"></i>
        <div>
          <strong>WebAuthn Not Supported</strong>
          <p class="mb-0">Your browser doesn't support WebAuthn. Please use a compatible browser or try a different 2FA method.</p>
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

    <!-- Registration Form -->
    <div v-if="config && browserSupported" class="registration-form">
      <div class="mb-4">
        <h4 class="h5 mb-3">
          <i class="fas fa-key me-2"></i>
          Add Security Key
        </h4>
        <p class="text-muted">
          Register a hardware security key or use your device's built-in authenticator for secure two-factor authentication.
        </p>
      </div>

      <!-- Platform Authenticator Available -->
      <div v-if="platformAuthenticatorAvailable" class="alert alert-info mb-4">
        <div class="d-flex align-items-start">
          <i class="fas fa-fingerprint me-2 mt-1"></i>
          <div>
            <strong>Built-in Authenticator Available</strong>
            <p class="mb-0">You can use your device's built-in authenticator (Touch ID, Face ID, Windows Hello, etc.) for authentication.</p>
          </div>
        </div>
      </div>

      <!-- Registration Options -->
      <form @submit.prevent="startRegistration" v-if="!registering && !registered">
        <div class="row">
          <div class="col-md-8">
            <div class="mb-3">
              <label for="credential-name" class="form-label">Security Key Name</label>
              <input
                id="credential-name"
                v-model="registrationForm.name"
                type="text"
                class="form-control"
                placeholder="e.g., YubiKey, iPhone, Work Laptop"
                maxlength="255"
                required
              >
              <div class="form-text">Give your security key a memorable name for easy identification.</div>
            </div>
          </div>
        </div>

        <!-- Authenticator Type Selection -->
        <div class="mb-3">
          <label class="form-label">Authenticator Type</label>
          <div class="row g-3">
            <div class="col-md-6">
              <div class="card border h-100" :class="{ 'border-primary': registrationForm.authenticatorAttachment === 'platform' }">
                <div class="card-body text-center">
                  <input
                    id="platform-auth"
                    v-model="registrationForm.authenticatorAttachment"
                    type="radio"
                    class="btn-check"
                    value="platform"
                  >
                  <label for="platform-auth" class="btn btn-outline-primary w-100 mb-2">
                    <i class="fas fa-mobile-alt fa-2x mb-2 d-block"></i>
                    Built-in Authenticator
                  </label>
                  <small class="text-muted">Touch ID, Face ID, Windows Hello</small>
                </div>
              </div>
            </div>
            <div class="col-md-6">
              <div class="card border h-100" :class="{ 'border-primary': registrationForm.authenticatorAttachment === 'cross-platform' }">
                <div class="card-body text-center">
                  <input
                    id="cross-platform-auth"
                    v-model="registrationForm.authenticatorAttachment"
                    type="radio"
                    class="btn-check"
                    value="cross-platform"
                  >
                  <label for="cross-platform-auth" class="btn btn-outline-primary w-100 mb-2">
                    <i class="fas fa-usb fa-2x mb-2 d-block"></i>
                    Security Key
                  </label>
                  <small class="text-muted">YubiKey, Google Titan, etc.</small>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- User Verification -->
        <div class="mb-4">
          <label class="form-label">User Verification</label>
          <select v-model="registrationForm.userVerification" class="form-select">
            <option value="preferred">Preferred (recommended)</option>
            <option value="required">Required</option>
            <option value="discouraged">Discouraged</option>
          </select>
          <div class="form-text">
            Determines if user verification (PIN, biometric) is required during authentication.
          </div>
        </div>

        <div class="d-grid">
          <button
            type="submit"
            class="btn btn-primary btn-lg"
            :disabled="!registrationForm.name.trim()"
          >
            <i class="fas fa-plus me-2"></i>
            Register Security Key
          </button>
        </div>
      </form>

      <!-- Registration In Progress -->
      <div v-if="registering" class="text-center py-5">
        <div class="mb-4">
          <div class="spinner-border text-primary" style="width: 3rem; height: 3rem;" role="status">
            <span class="visually-hidden">Registering...</span>
          </div>
        </div>
        <h5 class="mb-3">Registering Security Key</h5>
        <p class="text-muted mb-4">{{ registrationStatus }}</p>

        <!-- Registration Instructions -->
        <div class="alert alert-info">
          <div v-if="registrationForm.authenticatorAttachment === 'cross-platform'">
            <i class="fas fa-usb fa-2x mb-3 d-block"></i>
            <p class="mb-2"><strong>Hardware Security Key Instructions:</strong></p>
            <ul class="list-unstyled mb-0">
              <li>1. Insert your security key into a USB port</li>
              <li>2. Touch the button/sensor on your security key when it glows</li>
              <li>3. Follow any additional prompts from your browser</li>
            </ul>
          </div>
          <div v-else-if="registrationForm.authenticatorAttachment === 'platform'">
            <i class="fas fa-fingerprint fa-2x mb-3 d-block"></i>
            <p class="mb-2"><strong>Built-in Authenticator Instructions:</strong></p>
            <ul class="list-unstyled mb-0">
              <li>1. Follow your browser's authentication prompt</li>
              <li>2. Use Touch ID, Face ID, Windows Hello, or PIN</li>
              <li>3. Complete the biometric verification</li>
            </ul>
          </div>
          <div v-else>
            <i class="fas fa-key fa-2x mb-3 d-block"></i>
            <p class="mb-2"><strong>Authentication Instructions:</strong></p>
            <ul class="list-unstyled mb-0">
              <li>1. Follow your browser's authentication prompt</li>
              <li>2. Use your preferred authentication method</li>
              <li>3. Complete the verification process</li>
            </ul>
          </div>
        </div>

        <button @click="cancelRegistration" class="btn btn-outline-secondary">
          Cancel Registration
        </button>
      </div>

      <!-- Registration Success -->
      <div v-if="registered && newCredential" class="text-center py-5">
        <div class="mb-4">
          <i class="fas fa-check-circle text-success" style="font-size: 4rem;"></i>
        </div>
        <h5 class="mb-3 text-success">Security Key Registered Successfully!</h5>
        <div class="card mx-auto" style="max-width: 400px;">
          <div class="card-body">
            <h6 class="card-title">{{ newCredential.name }}</h6>
            <p class="card-text text-muted">{{ newCredential.device_description }}</p>
            <div class="d-flex justify-content-center">
              <span
                v-for="icon in newCredential.transport_icons"
                :key="icon"
                class="badge bg-primary me-1"
              >
                <i :class="`fas fa-${icon}`"></i>
              </span>
            </div>
          </div>
        </div>
        <div class="mt-4">
          <button @click="registerAnother" class="btn btn-outline-primary me-2">
            <i class="fas fa-plus me-1"></i>
            Register Another
          </button>
          <button @click="$emit('registration-complete', newCredential)" class="btn btn-success">
            <i class="fas fa-check me-1"></i>
            Done
          </button>
        </div>
      </div>

      <!-- Registration Error -->
      <div v-if="error" class="alert alert-danger">
        <div class="d-flex align-items-start">
          <i class="fas fa-exclamation-circle me-2 mt-1"></i>
          <div>
            <strong>Registration Failed</strong>
            <p class="mb-2">{{ error.message }}</p>
            <button @click="resetRegistration" class="btn btn-outline-danger btn-sm">
              Try Again
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
import { WebAuthnAPI } from '../webauthn-api.js';

export default {
  name: 'WebAuthnRegistration',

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
    }
  },

  emits: ['registration-complete', 'registration-error'],

  data() {
    return {
      webauthn: null,
      config: null,
      loading: true,
      browserSupported: false,
      platformAuthenticatorAvailable: false,
      registering: false,
      registered: false,
      error: null,
      registrationStatus: '',
      newCredential: null,
      registrationForm: {
        name: '',
        authenticatorAttachment: null,
        userVerification: 'preferred'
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
          onRegistrationStart: () => {
            this.registrationStatus = 'Preparing registration options...';
          },
          onRegistrationSuccess: (credential) => {
            this.newCredential = credential;
            this.registered = true;
            this.registering = false;
          },
          onRegistrationError: (error) => {
            this.error = error;
            this.registering = false;
          }
        });

        this.browserSupported = this.webauthn.isSupported;

        if (this.browserSupported) {
          await this.loadConfig();
          this.platformAuthenticatorAvailable = await this.webauthn.isPlatformAuthenticatorAvailable();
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

    async startRegistration() {
      this.error = null;
      this.registering = true;
      this.registrationStatus = 'Generating registration challenge...';

      try {
        await this.webauthn.registerCredential({
          name: this.registrationForm.name,
          authenticatorAttachment: this.registrationForm.authenticatorAttachment,
          userVerification: this.registrationForm.userVerification
        });
      } catch (error) {
        console.error('Registration error:', error);
        // Error is handled by the WebAuthn API callbacks
      }
    },

    cancelRegistration() {
      this.registering = false;
      this.registrationStatus = '';
      this.error = null;
    },

    resetRegistration() {
      this.registering = false;
      this.registered = false;
      this.error = null;
      this.registrationStatus = '';
      this.newCredential = null;
    },

    registerAnother() {
      this.registered = false;
      this.newCredential = null;
      this.registrationForm.name = '';
    }
  }
};
</script>

<style scoped>
.webauthn-registration {
  max-width: 600px;
}

.card.border-primary {
  box-shadow: 0 0 0 0.2rem rgba(13, 110, 253, 0.25);
}

.btn-check:checked + .btn {
  background-color: var(--bs-primary);
  border-color: var(--bs-primary);
  color: white;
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

@media (max-width: 768px) {
  .webauthn-registration {
    max-width: 100%;
  }

  .row.g-3 .col-md-6 {
    margin-bottom: 1rem;
  }
}
</style>