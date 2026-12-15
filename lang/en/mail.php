<?php

// Shared words of the store's e-mails (App\Services\Mail\BrandedMail and the order e-mails).
return [
    'button_fallback' => 'Button not working? Copy this link into your browser (":action"):',
    'discount' => 'Discount',
    'total' => 'Total',
    'open_drive' => 'Open in Google Drive',
    'open_link' => 'Open',
    'login' => [
        'title' => 'Your account',
        'username' => 'Username (e-mail)',
        'password' => 'Default password',
        'note' => 'Sign in any time with these details. Choose your own password whenever you like.',
        'note_no_password' => 'Set a password once and every purchase stays in your account.',
        'copy_hint' => 'Tap or double-click a value to select it, then copy.',
        'password_label' => 'Password',
        'own_password' => 'Your current password',
        'note_own' => 'Sign in with your current password. Forgot it? Set a new one in one click below.',
        'change_password' => 'Set a new password',
        'sign_in' => 'Sign in',
        'set_password' => 'Set my own password',
    ],
    'menu' => ['shop' => 'Shop', 'tools' => 'Tools', 'account' => 'My account', 'help' => 'Help'],
    'footer' => [
        'help' => 'Questions? Write to',
        'account' => 'My account',
        'help_center' => 'Help center',
        'why' => 'You are getting this e-mail because of an order or account at our store.',
    ],
    'delivery' => [
        'preheader' => 'Order :number is paid. Your files and login details are inside.',
        'files' => 'Your files',
        'summary' => 'Order summary',
    ],
    'cancelled' => [
        'subject' => 'Order :number was cancelled',
        'preheader' => 'Nothing was charged for order :number.',
        'intro' => 'Your order :number has been cancelled. If you paid for it, the refund goes back to the same account.',
        'help' => 'Cancelled by mistake, or still want these products? You can order again any time.',
        'action' => 'Back to the store',
    ],
    'failed' => [
        'subject' => 'Payment for order :number did not go through',
        'preheader' => 'Your order is saved. Try the payment again in one click.',
        'intro' => 'The payment for order :number was not completed, so nothing was charged. Your order is saved: try again with the button below.',
        'help' => 'If the money left your account, reply to this e-mail with the transaction ID and we will sort it out.',
        'action' => 'Retry payment',
    ],
    'alert' => [
        'intro' => 'A new order was paid.',
        'customer' => 'Customer',
        'payment' => 'Paid with',
        'action' => 'Open the order',
    ],
];
