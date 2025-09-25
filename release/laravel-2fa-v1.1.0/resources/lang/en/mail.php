<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Two-Factor Authentication Mail Language Lines
    |--------------------------------------------------------------------------
    |
    | The following language lines are used for two-factor authentication
    | email messages. You are free to modify these language lines according
    | to your application's requirements.
    |
    */

    'subject' => 'Your :app Two-Factor Authentication Code',

    'greeting' => 'Hello :name,',

    'message' => 'We received a request to verify your identity. Please use the following code to complete your two-factor authentication:',

    'code_label' => 'Verification Code',

    'instructions' => 'This code will expire in :minutes minutes. Enter this code in your application to proceed.',

    'warning_title' => 'Security Notice',

    'warning_message' => 'If you did not request this code, someone may be trying to access your account. Please contact support immediately if this was not you.',

    'footer' => 'This email was sent by :app to verify your identity.',

    'no_action' => 'If you did not request this verification code, no further action is required.',

];