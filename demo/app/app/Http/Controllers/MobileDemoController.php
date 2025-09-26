<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

class MobileDemoController extends Controller
{
    /**
     * Mobile demo overview
     */
    public function index()
    {
        $mobileStats = [
            'mobile_users_percentage' => 65,
            'authentication_success_rate' => 98.7,
            'average_auth_time_mobile' => '1.2s',
            'biometric_adoption_rate' => 87,
            'push_notification_success' => 96.4,
            'offline_capability' => true
        ];

        $supportedDevices = [
            'ios' => [
                'versions' => 'iOS 14.0+',
                'devices' => ['iPhone 8+', 'iPad (6th gen)+', 'iPod Touch (7th gen)'],
                'authentication_methods' => ['TouchID', 'FaceID', 'Passcode', 'Hardware Keys'],
                'special_features' => ['Keychain Integration', 'App Clips', 'Shortcuts Support']
            ],
            'android' => [
                'versions' => 'Android 8.0+ (API 26+)',
                'devices' => ['Android phones', 'Tablets', 'Android TV'],
                'authentication_methods' => ['Fingerprint', 'Face Unlock', 'PIN/Pattern', 'Hardware Keys'],
                'special_features' => ['Autofill Integration', 'Firebase Cloud Messaging', 'Work Profile Support']
            ],
            'web' => [
                'browsers' => ['Chrome 90+', 'Safari 14+', 'Firefox 90+', 'Edge 90+'],
                'features' => ['WebAuthn API', 'Credential Management', 'Push Notifications'],
                'pwa_capabilities' => ['Offline Mode', 'Install Prompt', 'Background Sync']
            ]
        ];

        return view('mobile.index', compact('mobileStats', 'supportedDevices'));
    }

    /**
     * Responsive web demo
     */
    public function web()
    {
        $webFeatures = [
            'responsive_design' => [
                'mobile_first' => true,
                'breakpoints' => ['320px', '768px', '1024px', '1200px'],
                'touch_optimization' => 'Optimized for touch interactions',
                'accessibility' => 'WCAG 2.1 AA compliant'
            ],
            'pwa_features' => [
                'offline_mode' => 'Works without internet connection',
                'push_notifications' => 'Real-time security alerts',
                'app_install' => 'Add to home screen capability',
                'background_sync' => 'Sync when connection restored'
            ],
            'authentication_flows' => [
                'webauthn' => 'Hardware key and biometric support',
                'touch_id_face_id' => 'Native biometric integration',
                'sms_email' => 'Traditional OTP methods',
                'push_approval' => 'Tap to approve authentication'
            ]
        ];

        $demoScenarios = [
            [
                'name' => 'Login Flow',
                'description' => 'Complete authentication process',
                'steps' => [
                    'Enter username/email',
                    'Choose authentication method',
                    'Complete 2FA verification',
                    'Access granted'
                ]
            ],
            [
                'name' => 'Hardware Key',
                'description' => 'WebAuthn security key authentication',
                'steps' => [
                    'Insert security key',
                    'Touch key sensor',
                    'Biometric verification',
                    'Authenticated'
                ]
            ],
            [
                'name' => 'Biometric Auth',
                'description' => 'Fingerprint/face recognition',
                'steps' => [
                    'Select biometric option',
                    'Scan fingerprint/face',
                    'Verification complete',
                    'Access granted'
                ]
            ]
        ];

        return view('mobile.web', compact('webFeatures', 'demoScenarios'));
    }

    /**
     * Native iOS demo
     */
    public function ios()
    {
        $iosFeatures = [
            'native_integration' => [
                'keychain_services' => 'Secure credential storage',
                'biometric_authentication' => 'TouchID and FaceID support',
                'app_transport_security' => 'Enforced HTTPS communications',
                'data_protection' => 'Hardware encryption support'
            ],
            'authentication_methods' => [
                'touch_id' => [
                    'description' => 'Fingerprint authentication',
                    'supported_devices' => 'iPhone 5s through iPhone 8/8 Plus',
                    'security_level' => 'High'
                ],
                'face_id' => [
                    'description' => 'Facial recognition authentication',
                    'supported_devices' => 'iPhone X and newer, iPad Pro',
                    'security_level' => 'Very High'
                ],
                'passcode' => [
                    'description' => 'Device passcode as fallback',
                    'supported_devices' => 'All iOS devices',
                    'security_level' => 'Medium'
                ]
            ],
            'app_features' => [
                'push_notifications' => 'APNs integration for auth requests',
                'app_clips' => 'Lightweight authentication experiences',
                'shortcuts' => 'Siri shortcuts for quick access',
                'widgets' => 'Quick status and authentication widgets'
            ]
        ];

        $codeExamples = [
            'biometric_setup' => '
import LocalAuthentication

let context = LAContext()
var error: NSError?

if context.canEvaluatePolicy(.biometryAny, error: &error) {
    let reason = "Authenticate with biometrics"

    context.evaluatePolicy(.biometryAny, localizedReason: reason) { success, error in
        if success {
            // Authentication successful
            self.completeAuthentication()
        } else {
            // Authentication failed
            self.handleAuthenticationError(error)
        }
    }
}',
            'keychain_storage' => '
import Security

func storeCredential(account: String, data: Data) -> OSStatus {
    let query: [String: Any] = [
        kSecClass as String: kSecClassGenericPassword,
        kSecAttrAccount as String: account,
        kSecValueData as String: data,
        kSecAttrAccessible as String: kSecAttrAccessibleWhenUnlockedThisDeviceOnly
    ]

    return SecItemAdd(query as CFDictionary, nil)
}'
        ];

        return view('mobile.ios', compact('iosFeatures', 'codeExamples'));
    }

    /**
     * Native Android demo
     */
    public function android()
    {
        $androidFeatures = [
            'biometric_api' => [
                'fingerprint' => 'AndroidX Biometric API integration',
                'face_unlock' => 'Face recognition support',
                'iris_scanner' => 'Iris recognition where available',
                'voice_recognition' => 'Voice biometrics support'
            ],
            'security_features' => [
                'hardware_security' => 'Hardware-backed keystore',
                'app_signing' => 'APK signature verification',
                'network_security' => 'Network security configuration',
                'safetynet' => 'Device integrity verification'
            ],
            'integration_features' => [
                'autofill_service' => 'Android Autofill Framework',
                'work_profile' => 'Android for Work support',
                'firebase_messaging' => 'FCM push notifications',
                'app_shortcuts' => 'Dynamic shortcuts for quick access'
            ]
        ];

        $codeExamples = [
            'biometric_setup' => '
import androidx.biometric.BiometricManager
import androidx.biometric.BiometricPrompt

val biometricManager = BiometricManager.from(this)
when (biometricManager.canAuthenticate(BiometricManager.Authenticators.BIOMETRIC_WEAK)) {
    BiometricManager.BIOMETRIC_SUCCESS -> {
        val biometricPrompt = BiometricPrompt(this, ContextCompat.getMainExecutor(this),
            object : BiometricPrompt.AuthenticationCallback() {
                override fun onAuthenticationSucceeded(result: BiometricPrompt.AuthenticationResult) {
                    super.onAuthenticationSucceeded(result)
                    completeAuthentication()
                }
            })

        val promptInfo = BiometricPrompt.PromptInfo.Builder()
            .setTitle("Biometric Authentication")
            .setSubtitle("Use your biometric to authenticate")
            .setNegativeButtonText("Cancel")
            .build()

        biometricPrompt.authenticate(promptInfo)
    }
}',
            'hardware_keystore' => '
import android.security.keystore.KeyGenParameterSpec
import java.security.KeyStore

val keyStore = KeyStore.getInstance("AndroidKeyStore")
keyStore.load(null)

val keyGenerator = KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, "AndroidKeyStore")
val keyGenParameterSpec = KeyGenParameterSpec.Builder(
    "secure_key_alias",
    KeyProperties.PURPOSE_ENCRYPT or KeyProperties.PURPOSE_DECRYPT
)
    .setBlockModes(KeyProperties.BLOCK_MODE_GCM)
    .setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE)
    .setUserAuthenticationRequired(true)
    .setUserAuthenticationValidityDurationSeconds(300)
    .build()

keyGenerator.init(keyGenParameterSpec)
keyGenerator.generateKey()'
        ];

        $deviceSupport = [
            'minimum_requirements' => [
                'android_version' => 'Android 8.0 (API level 26)',
                'ram' => '2GB minimum, 4GB recommended',
                'storage' => '100MB for full SDK',
                'biometric_hardware' => 'Fingerprint sensor recommended'
            ],
            'tested_devices' => [
                'Samsung Galaxy S Series',
                'Google Pixel Series',
                'OnePlus devices',
                'Huawei P Series',
                'Xiaomi Mi Series'
            ]
        ];

        return view('mobile.android', compact('androidFeatures', 'codeExamples', 'deviceSupport'));
    }

    /**
     * Cross-platform solutions demo
     */
    public function crossPlatform()
    {
        $frameworks = [
            'react_native' => [
                'name' => 'React Native',
                'description' => 'JavaScript-based cross-platform development',
                'pros' => [
                    'Single codebase for iOS and Android',
                    'Hot reload development',
                    'Large ecosystem and community',
                    'Native performance'
                ],
                'cons' => [
                    'Bridge communication overhead',
                    'Platform-specific code still needed',
                    'Large bundle size'
                ],
                'auth_features' => [
                    'WebAuthn support via native modules',
                    'Biometric authentication library',
                    'Keychain/Keystore integration',
                    'Push notification support'
                ]
            ],
            'flutter' => [
                'name' => 'Flutter',
                'description' => 'Dart-based UI toolkit',
                'pros' => [
                    'Single codebase for all platforms',
                    'Excellent performance',
                    'Rich UI components',
                    'Growing ecosystem'
                ],
                'cons' => [
                    'Larger app size',
                    'Limited third-party libraries',
                    'New language (Dart)'
                ],
                'auth_features' => [
                    'local_auth package for biometrics',
                    'flutter_secure_storage for credentials',
                    'WebAuthn plugin support',
                    'Firebase integration'
                ]
            ],
            'ionic' => [
                'name' => 'Ionic',
                'description' => 'Web technologies in native container',
                'pros' => [
                    'Familiar web technologies',
                    'Rapid development',
                    'Easy web-to-mobile transition',
                    'Strong PWA support'
                ],
                'cons' => [
                    'Performance limitations',
                    'Platform look-and-feel differences',
                    'WebView dependencies'
                ],
                'auth_features' => [
                    'Capacitor biometric plugins',
                    'Secure storage plugins',
                    'WebAuthn browser support',
                    'Push notification plugins'
                ]
            ]
        ];

        $implementationGuide = [
            'react_native' => [
                'installation' => 'npm install @webmonks/laravel-2fa-react-native',
                'setup_code' => '
import { Laravel2FA } from "@webmonks/laravel-2fa-react-native";

const auth = new Laravel2FA({
  apiUrl: "https://your-api.com",
  apiKey: "your-api-key"
});

// Biometric authentication
const authenticateWithBiometric = async () => {
  try {
    const result = await auth.authenticateWithBiometric();
    console.log("Authentication successful:", result);
  } catch (error) {
    console.error("Authentication failed:", error);
  }
};',
                'features' => [
                    'TouchID/FaceID support',
                    'Fingerprint authentication',
                    'Hardware key integration',
                    'Secure credential storage'
                ]
            ],
            'flutter' => [
                'installation' => 'flutter pub add laravel_2fa',
                'setup_code' => '
import "package:laravel_2fa/laravel_2fa.dart";

final auth = Laravel2FA(
  apiUrl: "https://your-api.com",
  apiKey: "your-api-key",
);

// Biometric authentication
Future<void> authenticateWithBiometric() async {
  try {
    final result = await auth.authenticateWithBiometric();
    print("Authentication successful: $result");
  } catch (error) {
    print("Authentication failed: $error");
  }
}',
                'features' => [
                    'Local authentication support',
                    'Secure storage integration',
                    'Platform channels for native features',
                    'Hot reload development'
                ]
            ]
        ];

        return view('mobile.cross-platform', compact('frameworks', 'implementationGuide'));
    }

    /**
     * Hardware key integration demo
     */
    public function hardwareKeys()
    {
        $supportedKeys = [
            'yubikey' => [
                'name' => 'YubiKey Series',
                'models' => ['YubiKey 5 NFC', 'YubiKey 5C NFC', 'YubiKey 5 Nano', 'Security Key NFC'],
                'protocols' => ['FIDO2/WebAuthn', 'FIDO U2F', 'OTP', 'PIV'],
                'mobile_support' => ['NFC (Android/iOS)', 'Lightning (iOS)', 'USB-C'],
                'price_range' => '$25 - $70'
            ],
            'google_titan' => [
                'name' => 'Google Titan Security Key',
                'models' => ['Titan Security Key', 'Titan Security Key with NFC'],
                'protocols' => ['FIDO2/WebAuthn', 'FIDO U2F'],
                'mobile_support' => ['NFC (Android/iOS)', 'Bluetooth'],
                'price_range' => '$30 - $50'
            ],
            'feitian' => [
                'name' => 'Feitian Security Keys',
                'models' => ['ePass FIDO', 'MultiPass FIDO', 'BioPass FIDO2'],
                'protocols' => ['FIDO2/WebAuthn', 'FIDO U2F', 'Biometric'],
                'mobile_support' => ['NFC', 'USB-C', 'Fingerprint'],
                'price_range' => '$20 - $80'
            ]
        ];

        $integrationSteps = [
            [
                'step' => 1,
                'title' => 'Key Registration',
                'description' => 'User registers hardware key with their account',
                'technical_details' => 'WebAuthn credential creation with resident key support'
            ],
            [
                'step' => 2,
                'title' => 'Authentication Request',
                'description' => 'App requests authentication from hardware key',
                'technical_details' => 'Challenge-response protocol with origin verification'
            ],
            [
                'step' => 3,
                'title' => 'User Interaction',
                'description' => 'User touches/taps the hardware key',
                'technical_details' => 'Physical presence verification and user consent'
            ],
            [
                'step' => 4,
                'title' => 'Verification',
                'description' => 'Server validates the signed challenge',
                'technical_details' => 'Cryptographic signature verification and replay protection'
            ]
        ];

        $mobileImplementation = [
            'ios' => [
                'nfc_support' => 'Core NFC framework for NFC key reading',
                'external_accessory' => 'Lightning connector key support',
                'webauthn' => 'ASWebAuthenticationSession integration',
                'keychain' => 'Secure key handle storage'
            ],
            'android' => [
                'nfc_support' => 'NFC API for contactless key interaction',
                'usb_host' => 'USB OTG support for USB keys',
                'webauthn' => 'FIDO2 API integration',
                'keystore' => 'Android Keystore for secure storage'
            ]
        ];

        return view('mobile.hardware-keys', compact(
            'supportedKeys',
            'integrationSteps',
            'mobileImplementation'
        ));
    }

    /**
     * Performance benchmarks for mobile
     */
    public function performance()
    {
        $benchmarkData = [
            'authentication_speed' => [
                'biometric' => [
                    'ios' => ['touchid' => 0.8, 'faceid' => 1.2],
                    'android' => ['fingerprint' => 1.1, 'face' => 1.5]
                ],
                'hardware_key' => [
                    'nfc' => 2.3,
                    'usb' => 1.8,
                    'bluetooth' => 2.8
                ],
                'sms_otp' => [
                    'send_time' => 2.1,
                    'total_flow' => 15.3
                ],
                'push_notification' => [
                    'send_time' => 0.5,
                    'user_response' => 8.2
                ]
            ],
            'battery_impact' => [
                'biometric_auth' => '< 1% per authentication',
                'nfc_scanning' => '< 0.1% per scan',
                'bluetooth_le' => '< 0.5% per session',
                'background_sync' => '< 2% per day'
            ],
            'data_usage' => [
                'authentication_request' => '2-5 KB',
                'credential_sync' => '10-20 KB',
                'analytics_data' => '1-3 KB per event',
                'offline_capability' => '100% for biometric auth'
            ],
            'device_compatibility' => [
                'ios_support' => '95% of active devices',
                'android_support' => '87% of active devices',
                'biometric_hardware' => '78% availability',
                'nfc_capability' => '65% of devices'
            ]
        ];

        $comparisonData = [
            'app_size' => [
                'laravel_2fa_sdk' => '2.5 MB',
                'auth0_sdk' => '8.2 MB',
                'firebase_auth' => '12.1 MB',
                'okta_sdk' => '15.3 MB'
            ],
            'cold_start_time' => [
                'laravel_2fa' => '850ms',
                'auth0' => '1200ms',
                'firebase' => '1450ms',
                'okta' => '1800ms'
            ],
            'memory_usage' => [
                'laravel_2fa' => '12 MB',
                'auth0' => '28 MB',
                'firebase' => '35 MB',
                'okta' => '42 MB'
            ]
        ];

        return view('mobile.performance', compact('benchmarkData', 'comparisonData'));
    }

    /**
     * Generate mobile app download links
     */
    public function downloadApp(Request $request, string $platform)
    {
        $apps = [
            'ios' => [
                'name' => 'Laravel 2FA iOS Demo',
                'version' => '1.2.0',
                'size' => '25.3 MB',
                'requirements' => 'iOS 14.0+',
                'download_url' => 'https://apps.apple.com/app/laravel-2fa-demo',
                'testflight_url' => 'https://testflight.apple.com/join/laravel2fa'
            ],
            'android' => [
                'name' => 'Laravel 2FA Android Demo',
                'version' => '1.2.0',
                'size' => '18.7 MB',
                'requirements' => 'Android 8.0+',
                'download_url' => 'https://play.google.com/store/apps/details?id=com.webmonks.laravel2fa',
                'apk_url' => 'https://github.com/webmonks-technologies/laravel-2fa-android/releases'
            ]
        ];

        if (!isset($apps[$platform])) {
            return response()->json(['error' => 'Platform not supported'], 400);
        }

        $app = $apps[$platform];

        return response()->json([
            'status' => 'success',
            'message' => 'This is a demo environment. In production, these would be actual app store links.',
            'app_info' => $app,
            'qr_code_url' => route('mobile.qr-code', $platform)
        ]);
    }

    /**
     * Generate QR code for app download
     */
    public function qrCode(string $platform)
    {
        $urls = [
            'ios' => 'https://apps.apple.com/app/laravel-2fa-demo',
            'android' => 'https://play.google.com/store/apps/details?id=com.webmonks.laravel2fa',
            'web' => route('mobile.web')
        ];

        if (!isset($urls[$platform])) {
            abort(404);
        }

        // In a real implementation, this would generate an actual QR code
        $qrCodeSvg = '
        <svg width="200" height="200" viewBox="0 0 200 200">
            <rect width="200" height="200" fill="white"/>
            <text x="100" y="100" text-anchor="middle" font-size="12" fill="black">
                QR Code for ' . ucfirst($platform) . ' App
            </text>
            <text x="100" y="120" text-anchor="middle" font-size="10" fill="gray">
                Demo Environment
            </text>
        </svg>';

        return Response::make($qrCodeSvg, 200, [
            'Content-Type' => 'image/svg+xml'
        ]);
    }
}