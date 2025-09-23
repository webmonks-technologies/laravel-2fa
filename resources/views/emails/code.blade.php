<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('two-factor::mail.subject', ['app' => $appName]) }}</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            line-height: 1.6;
            color: #333;
            max-width: 600px;
            margin: 0 auto;
            padding: 20px;
            background-color: #f8f9fa;
        }
        .container {
            background-color: #ffffff;
            border-radius: 8px;
            padding: 40px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }
        .header {
            text-align: center;
            margin-bottom: 30px;
        }
        .header h1 {
            color: #2d3748;
            margin: 0;
            font-size: 24px;
        }
        .code-container {
            background-color: #f7fafc;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            padding: 30px;
            text-align: center;
            margin: 30px 0;
        }
        .code {
            font-size: 32px;
            font-weight: bold;
            letter-spacing: 4px;
            color: #2d3748;
            font-family: 'Courier New', monospace;
            background-color: #ffffff;
            padding: 15px 20px;
            border-radius: 6px;
            border: 1px solid #cbd5e0;
            display: inline-block;
        }
        .message {
            text-align: center;
            color: #4a5568;
            margin: 20px 0;
        }
        .warning {
            background-color: #fed7d7;
            border: 1px solid #fc8181;
            border-radius: 6px;
            padding: 15px;
            margin: 20px 0;
            color: #742a2a;
        }
        .footer {
            text-align: center;
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #e2e8f0;
            color: #718096;
            font-size: 14px;
        }
        .security-icon {
            font-size: 48px;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <div class="security-icon">🔐</div>
            <h1>{{ __('two-factor::mail.greeting', ['name' => $user->getTwoFactorDisplayName()]) }}</h1>
        </div>

        <div class="message">
            <p>{{ __('two-factor::mail.message') }}</p>
        </div>

        <div class="code-container">
            <div class="code">{{ $code }}</div>
        </div>

        <div class="message">
            <p>{{ __('two-factor::mail.instructions', ['minutes' => $expireMinutes]) }}</p>
        </div>

        <div class="warning">
            <strong>{{ __('two-factor::mail.warning_title') }}</strong><br>
            {{ __('two-factor::mail.warning_message') }}
        </div>

        <div class="footer">
            <p>{{ __('two-factor::mail.footer', ['app' => $appName]) }}</p>
            <p>{{ __('two-factor::mail.no_action') }}</p>
        </div>
    </div>
</body>
</html>