<template>
  <div class="webauthn-manager">
    <div class="d-flex justify-content-between align-items-center mb-4">
      <h4 class="mb-0">
        <i class="fas fa-key me-2"></i>
        Security Keys
      </h4>
      <button
        v-if="browserSupported && credentials.length < maxCredentials"
        @click="showRegistration = true"
        class="btn btn-primary"
      >
        <i class="fas fa-plus me-2"></i>
        Add Security Key
      </button>
    </div>

    <!-- Browser Support Warning -->
    <div v-if="!browserSupported" class="alert alert-warning mb-4">
      <div class="d-flex align-items-center">
        <i class="fas fa-exclamation-triangle me-2"></i>
        <div>
          <strong>WebAuthn Not Supported</strong>
          <p class="mb-0">Your browser doesn't support WebAuthn security keys. Please upgrade your browser or use a different 2FA method.</p>
        </div>
      </div>
    </div>

    <!-- Loading State -->
    <div v-if="loading" class="text-center py-5">
      <div class="spinner-border text-primary" role="status">
        <span class="visually-hidden">Loading...</span>
      </div>
      <p class="mt-2 text-muted">Loading security keys...</p>
    </div>

    <!-- No Credentials -->
    <div v-if="!loading && credentials.length === 0" class="text-center py-5">
      <i class="fas fa-key text-muted mb-3" style="font-size: 4rem;"></i>
      <h5 class="mb-3 text-muted">No Security Keys Registered</h5>
      <p class="text-muted mb-4">
        Security keys provide the strongest protection for your account. Add your first security key to get started.
      </p>
      <button
        v-if="browserSupported"
        @click="showRegistration = true"
        class="btn btn-primary btn-lg"
      >
        <i class="fas fa-plus me-2"></i>
        Register Your First Security Key
      </button>
    </div>

    <!-- Credentials List -->
    <div v-if="!loading && credentials.length > 0" class="credentials-list">
      <!-- Summary Stats -->
      <div class="row g-4 mb-4">
        <div class="col-md-3 col-6">
          <div class="card border-0 bg-light text-center">
            <div class="card-body">
              <h3 class="text-primary mb-1">{{ credentials.length }}</h3>
              <small class="text-muted">Total Keys</small>
            </div>
          </div>
        </div>
        <div class="col-md-3 col-6">
          <div class="card border-0 bg-light text-center">
            <div class="card-body">
              <h3 class="text-success mb-1">{{ activeCredentials }}</h3>
              <small class="text-muted">Active</small>
            </div>
          </div>
        </div>
        <div class="col-md-3 col-6">
          <div class="card border-0 bg-light text-center">
            <div class="card-body">
              <h3 class="text-info mb-1">{{ recentlyUsed }}</h3>
              <small class="text-muted">Recently Used</small>
            </div>
          </div>
        </div>
        <div class="col-md-3 col-6">
          <div class="card border-0 bg-light text-center">
            <div class="card-body">
              <h3 class="text-warning mb-1">{{ deviceTypes.size }}</h3>
              <small class="text-muted">Device Types</small>
            </div>
          </div>
        </div>
      </div>

      <!-- Credentials Grid -->
      <div class="row g-4">
        <div
          v-for="credential in sortedCredentials"
          :key="credential.id"
          class="col-lg-6"
        >
          <div class="card h-100" :class="getCredentialCardClass(credential)">
            <div class="card-body">
              <!-- Header -->
              <div class="d-flex justify-content-between align-items-start mb-3">
                <div>
                  <h6 class="card-title mb-1">{{ credential.name }}</h6>
                  <p class="card-text text-muted small mb-0">{{ credential.device_description }}</p>
                </div>
                <div class="dropdown">
                  <button
                    class="btn btn-sm btn-outline-secondary dropdown-toggle"
                    type="button"
                    :id="`credentialMenu${credential.id}`"
                    data-bs-toggle="dropdown"
                    aria-expanded="false"
                  >
                    <i class="fas fa-ellipsis-v"></i>
                  </button>
                  <ul class="dropdown-menu dropdown-menu-end" :aria-labelledby="`credentialMenu${credential.id}`">
                    <li>
                      <button @click="editCredential(credential)" class="dropdown-item">
                        <i class="fas fa-edit me-2"></i>
                        Edit Name
                      </button>
                    </li>
                    <li>
                      <button @click="testCredential(credential)" class="dropdown-item">
                        <i class="fas fa-vial me-2"></i>
                        Test Authentication
                      </button>
                    </li>
                    <li><hr class="dropdown-divider"></li>
                    <li>
                      <button
                        @click="confirmRemoveCredential(credential)"
                        class="dropdown-item text-danger"
                      >
                        <i class="fas fa-trash me-2"></i>
                        Remove Key
                      </button>
                    </li>
                  </ul>
                </div>
              </div>

              <!-- Status and Metadata -->
              <div class="mb-3">
                <div class="d-flex flex-wrap gap-1 mb-2">
                  <!-- Transport Icons -->
                  <span
                    v-for="icon in credential.transport_icons"
                    :key="icon"
                    class="badge bg-secondary"
                    :title="getTransportTitle(icon)"
                  >
                    <i :class="`fas fa-${icon}`"></i>
                  </span>

                  <!-- Security Level -->
                  <span
                    :class="`badge ${getSecurityLevelClass(credential.security_level)}`"
                    :title="`Security Level: ${credential.security_level}`"
                  >
                    {{ credential.security_level }}
                  </span>

                  <!-- Status -->
                  <span
                    v-if="credential.is_active"
                    class="badge bg-success"
                    title="Active and ready to use"
                  >
                    Active
                  </span>
                  <span
                    v-else
                    class="badge bg-danger"
                    title="Inactive - cannot be used for authentication"
                  >
                    Inactive
                  </span>

                  <!-- Additional Features -->
                  <span
                    v-if="credential.user_verified"
                    class="badge bg-info"
                    title="Supports user verification (PIN, biometric)"
                  >
                    UV
                  </span>
                  <span
                    v-if="credential.is_discoverable"
                    class="badge bg-primary"
                    title="Resident key - supports passwordless authentication"
                  >
                    RK
                  </span>
                  <span
                    v-if="credential.backup_eligible"
                    class="badge bg-warning"
                    title="Backup eligible"
                  >
                    Backup
                  </span>
                </div>
              </div>

              <!-- Usage Statistics -->
              <div class="row g-2 text-center mb-3">
                <div class="col-4">
                  <div class="small">
                    <div class="fw-bold text-primary">{{ credential.usage_count }}</div>
                    <div class="text-muted small">Uses</div>
                  </div>
                </div>
                <div class="col-4">
                  <div class="small">
                    <div class="fw-bold text-success">{{ formatDate(credential.registered_at) }}</div>
                    <div class="text-muted small">Registered</div>
                  </div>
                </div>
                <div class="col-4">
                  <div class="small">
                    <div class="fw-bold text-info">{{ formatLastUsed(credential.last_used_at) }}</div>
                    <div class="text-muted small">Last Used</div>
                  </div>
                </div>
              </div>

              <!-- Quick Actions -->
              <div class="d-grid gap-2">
                <button
                  v-if="credential.is_active"
                  @click="testCredential(credential)"
                  class="btn btn-outline-primary btn-sm"
                >
                  <i class="fas fa-shield-alt me-1"></i>
                  Test Authentication
                </button>
                <button
                  v-else
                  class="btn btn-outline-secondary btn-sm"
                  disabled
                >
                  <i class="fas fa-ban me-1"></i>
                  Inactive
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Add More Button -->
      <div v-if="credentials.length < maxCredentials && browserSupported" class="text-center mt-4">
        <button @click="showRegistration = true" class="btn btn-outline-primary">
          <i class="fas fa-plus me-2"></i>
          Add Another Security Key
        </button>
        <p class="text-muted small mt-2">
          You can register up to {{ maxCredentials }} security keys.
        </p>
      </div>
    </div>

    <!-- Registration Modal -->
    <div
      v-if="showRegistration"
      class="modal fade show"
      style="display: block; background-color: rgba(0,0,0,0.5);"
      tabindex="-1"
      @click.self="showRegistration = false"
    >
      <div class="modal-dialog modal-lg">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Register Security Key</h5>
            <button
              type="button"
              class="btn-close"
              @click="showRegistration = false"
            ></button>
          </div>
          <div class="modal-body">
            <WebAuthnRegistration
              :guard="guard"
              :csrf-token="csrfToken"
              :base-url="baseUrl"
              @registration-complete="onRegistrationComplete"
              @registration-error="onRegistrationError"
            />
          </div>
        </div>
      </div>
    </div>

    <!-- Edit Modal -->
    <div
      v-if="editingCredential"
      class="modal fade show"
      style="display: block; background-color: rgba(0,0,0,0.5);"
      tabindex="-1"
      @click.self="cancelEdit"
    >
      <div class="modal-dialog">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Edit Security Key</h5>
            <button type="button" class="btn-close" @click="cancelEdit"></button>
          </div>
          <div class="modal-body">
            <form @submit.prevent="saveCredential">
              <div class="mb-3">
                <label for="credential-name" class="form-label">Name</label>
                <input
                  id="credential-name"
                  v-model="editForm.name"
                  type="text"
                  class="form-control"
                  required
                  maxlength="255"
                >
              </div>
              <div class="mb-3">
                <label for="device-name" class="form-label">Device Name (Optional)</label>
                <input
                  id="device-name"
                  v-model="editForm.device_name"
                  type="text"
                  class="form-control"
                  maxlength="255"
                >
              </div>
            </form>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" @click="cancelEdit">
              Cancel
            </button>
            <button
              type="button"
              class="btn btn-primary"
              @click="saveCredential"
              :disabled="updating"
            >
              <span v-if="updating" class="spinner-border spinner-border-sm me-2"></span>
              Save Changes
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Remove Confirmation Modal -->
    <div
      v-if="removingCredential"
      class="modal fade show"
      style="display: block; background-color: rgba(0,0,0,0.5);"
      tabindex="-1"
      @click.self="cancelRemove"
    >
      <div class="modal-dialog">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title text-danger">Remove Security Key</h5>
            <button type="button" class="btn-close" @click="cancelRemove"></button>
          </div>
          <div class="modal-body">
            <div class="alert alert-warning">
              <i class="fas fa-exclamation-triangle me-2"></i>
              <strong>Warning:</strong> This action cannot be undone.
            </div>
            <p>Are you sure you want to remove this security key?</p>
            <div class="card bg-light">
              <div class="card-body">
                <h6 class="card-title">{{ removingCredential.name }}</h6>
                <p class="card-text text-muted">{{ removingCredential.device_description }}</p>
              </div>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" @click="cancelRemove">
              Cancel
            </button>
            <button
              type="button"
              class="btn btn-danger"
              @click="removeCredential"
              :disabled="removing"
            >
              <span v-if="removing" class="spinner-border spinner-border-sm me-2"></span>
              <i class="fas fa-trash me-1"></i>
              Remove Key
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Error Alert -->
    <div v-if="error" class="alert alert-danger alert-dismissible">
      <i class="fas fa-exclamation-circle me-2"></i>
      <strong>Error:</strong> {{ error }}
      <button type="button" class="btn-close" @click="error = null"></button>
    </div>

    <!-- Success Alert -->
    <div v-if="success" class="alert alert-success alert-dismissible">
      <i class="fas fa-check-circle me-2"></i>
      {{ success }}
      <button type="button" class="btn-close" @click="success = null"></button>
    </div>
  </div>
</template>

<script>
import { WebAuthnAPI } from '../webauthn-api.js';
import WebAuthnRegistration from './WebAuthnRegistration.vue';

export default {
  name: 'WebAuthnManager',

  components: {
    WebAuthnRegistration
  },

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
    maxCredentials: {
      type: Number,
      default: 10
    }
  },

  emits: ['credentials-updated'],

  data() {
    return {
      webauthn: null,
      credentials: [],
      loading: true,
      browserSupported: false,
      showRegistration: false,
      editingCredential: null,
      removingCredential: null,
      updating: false,
      removing: false,
      testing: false,
      error: null,
      success: null,
      editForm: {
        name: '',
        device_name: ''
      }
    };
  },

  computed: {
    sortedCredentials() {
      return [...this.credentials].sort((a, b) => {
        // Active credentials first
        if (a.is_active && !b.is_active) return -1;
        if (!a.is_active && b.is_active) return 1;

        // Then by last used date (most recent first)
        const aDate = a.last_used_at ? new Date(a.last_used_at) : new Date(0);
        const bDate = b.last_used_at ? new Date(b.last_used_at) : new Date(0);
        return bDate - aDate;
      });
    },

    activeCredentials() {
      return this.credentials.filter(c => c.is_active).length;
    },

    recentlyUsed() {
      const thirtyDaysAgo = new Date();
      thirtyDaysAgo.setDate(thirtyDaysAgo.getDate() - 30);

      return this.credentials.filter(c => {
        return c.last_used_at && new Date(c.last_used_at) > thirtyDaysAgo;
      }).length;
    },

    deviceTypes() {
      return new Set(this.credentials.map(c => c.device_type));
    }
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
          debug: process.env.NODE_ENV === 'development'
        });

        this.browserSupported = this.webauthn.isSupported;
        await this.loadCredentials();
        this.loading = false;
      } catch (error) {
        console.error('Failed to initialize WebAuthn:', error);
        this.error = 'Failed to initialize WebAuthn manager';
        this.loading = false;
      }
    },

    async loadCredentials() {
      try {
        this.credentials = await this.webauthn.getUserCredentials();
        this.$emit('credentials-updated', this.credentials);
      } catch (error) {
        console.error('Failed to load credentials:', error);
        this.error = 'Failed to load security keys';
        this.credentials = [];
      }
    },

    async onRegistrationComplete(credential) {
      this.showRegistration = false;
      this.success = `Security key "${credential.name}" registered successfully!`;
      await this.loadCredentials();

      // Auto-clear success message
      setTimeout(() => {
        this.success = null;
      }, 5000);
    },

    onRegistrationError(error) {
      this.error = `Registration failed: ${error.message}`;

      // Auto-clear error message
      setTimeout(() => {
        this.error = null;
      }, 10000);
    },

    editCredential(credential) {
      this.editingCredential = credential;
      this.editForm = {
        name: credential.name,
        device_name: credential.device_name || ''
      };
    },

    cancelEdit() {
      this.editingCredential = null;
      this.editForm = {
        name: '',
        device_name: ''
      };
    },

    async saveCredential() {
      this.updating = true;
      this.error = null;

      try {
        await this.webauthn.updateCredential(this.editingCredential.id, this.editForm);
        this.success = 'Security key updated successfully!';
        this.editingCredential = null;
        await this.loadCredentials();

        // Auto-clear success message
        setTimeout(() => {
          this.success = null;
        }, 5000);
      } catch (error) {
        console.error('Failed to update credential:', error);
        this.error = `Failed to update security key: ${error.message}`;
      } finally {
        this.updating = false;
      }
    },

    confirmRemoveCredential(credential) {
      this.removingCredential = credential;
    },

    cancelRemove() {
      this.removingCredential = null;
    },

    async removeCredential() {
      this.removing = true;
      this.error = null;

      try {
        await this.webauthn.removeCredential(this.removingCredential.id);
        this.success = `Security key "${this.removingCredential.name}" removed successfully!`;
        this.removingCredential = null;
        await this.loadCredentials();

        // Auto-clear success message
        setTimeout(() => {
          this.success = null;
        }, 5000);
      } catch (error) {
        console.error('Failed to remove credential:', error);
        this.error = `Failed to remove security key: ${error.message}`;
      } finally {
        this.removing = false;
      }
    },

    async testCredential(credential) {
      try {
        this.testing = true;
        this.error = null;

        // Create a test authentication instance
        const testWebauthn = new WebAuthnAPI({
          baseUrl: this.baseUrl,
          csrfToken: this.csrfToken,
          guard: this.guard,
          debug: process.env.NODE_ENV === 'development'
        });

        await testWebauthn.authenticate({
          userVerification: 'preferred',
          timeout: 30000
        });

        this.success = `Security key "${credential.name}" tested successfully!`;

        // Auto-clear success message
        setTimeout(() => {
          this.success = null;
        }, 5000);

        // Reload credentials to update usage stats
        await this.loadCredentials();
      } catch (error) {
        console.error('Credential test failed:', error);
        this.error = `Test failed: ${error.message}`;
      } finally {
        this.testing = false;
      }
    },

    getCredentialCardClass(credential) {
      if (!credential.is_active) {
        return 'border-danger';
      }
      if (credential.security_level === 'high') {
        return 'border-success';
      }
      if (credential.security_level === 'medium') {
        return 'border-warning';
      }
      return 'border-info';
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

    getTransportTitle(icon) {
      const titles = {
        'usb': 'USB Connection',
        'nfc': 'NFC/Wireless',
        'bluetooth': 'Bluetooth',
        'fingerprint': 'Platform Authenticator',
        'key': 'Security Key',
        'qr-code': 'Hybrid Transport',
        'wifi': 'NFC/Wireless'
      };
      return titles[icon] || 'Transport Method';
    },

    formatDate(dateString) {
      if (!dateString) return 'Unknown';
      return new Date(dateString).toLocaleDateString();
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
        return `${minutes}m ago`;
      } else if (hours < 24) {
        return `${hours}h ago`;
      } else if (days < 7) {
        return `${days}d ago`;
      } else {
        return date.toLocaleDateString();
      }
    }
  }
};
</script>

<style scoped>
.webauthn-manager {
  max-width: 1200px;
}

.card {
  transition: all 0.2s ease-in-out;
}

.card:hover {
  transform: translateY(-2px);
  box-shadow: 0 4px 8px rgba(0,0,0,0.1);
}

.badge {
  font-size: 0.75em;
}

.spinner-border-sm {
  width: 1rem;
  height: 1rem;
}

.modal {
  z-index: 1050;
}

.modal-backdrop {
  z-index: 1040;
}

.alert-dismissible .btn-close {
  padding: 0.75rem 1.25rem;
}

@media (max-width: 768px) {
  .row.g-4 .col-lg-6 {
    margin-bottom: 1.5rem;
  }

  .modal-dialog {
    margin: 1rem;
  }

  .btn {
    font-size: 0.875rem;
  }
}
</style>