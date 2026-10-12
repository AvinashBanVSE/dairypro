<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Invoice Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for invoice generation and PDF templates.
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Default Invoice Template
    |--------------------------------------------------------------------------
    |
    | The default template to use for generating invoice PDFs.
    |
    */
    'template' => 'pdfs.invoice-enhanced',

    /*
    |--------------------------------------------------------------------------
    | Due Date
    |--------------------------------------------------------------------------
    |
    | Number of days added after the end of the billing month to compute the
    | invoice due date. Wired to config('invoice.due_days') (audit M5).
    |
    */
    'due_days' => 15,

    /*
    |--------------------------------------------------------------------------
    | PDF Settings
    |--------------------------------------------------------------------------
    |
    | PDF generation settings for invoices.
    |
    */
    'pdf' => [
        'format' => 'a4',
        'margins' => [
            'top' => 10,
            'right' => 10,
            'bottom' => 10,
            'left' => 10,
        ],
        'orientation' => 'portrait',
    ],

    /*
    |--------------------------------------------------------------------------
    | Company Information
    |--------------------------------------------------------------------------
    |
    | Default company information for invoices.
    |
    */
    'company' => [
        'name' => '',
        'tagline' => '',
        'address' => '',
        'phone' => '',
        'email' => '',
        'gstin' => '',
        'upi' => '',
        'website' => '',
    ],

    /*
    |--------------------------------------------------------------------------
    | Payment Information
    |--------------------------------------------------------------------------
    |
    | Default payment information for invoices.
    |
    */
    'payment' => [
        'bank' => [
            'name' => '',
            'account' => '',
            'ifsc' => '',
        ],
        'upi' => '',
        'terms' => 'Payment within 10 days of invoice date',
        'late_fee' => 'Late payment charges may apply',
    ],

    /*
    |--------------------------------------------------------------------------
    | Business Information
    |--------------------------------------------------------------------------
    |
    | Business hours and service information.
    |
    */
    'business' => [
        'hours' => [
            'weekdays' => 'Monday - Saturday: 6:00 AM - 8:00 PM',
            'sunday' => 'Sunday: 8:00 AM - 6:00 PM',
            'delivery' => 'Delivery: 6:00 AM - 7:00 PM',
            'emergency' => 'Emergency: 24/7 Support',
        ],
        'service_areas' => [
            'primary' => 'Milk City & Surrounding Areas',
            'delivery' => 'Free Delivery within 5km',
            'express' => 'Express Delivery Available',
            'bulk' => 'Bulk Orders Welcome',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Tax Configuration
    |--------------------------------------------------------------------------
    |
    | Tax rates and configuration for invoices.
    |
    */
    'tax' => [
        'gst_5_percent' => 0.05,
        'gst_12_percent' => 0.12,
        'default_rate' => 0.17, // Combined GST rate
    ],

    /*
    |--------------------------------------------------------------------------
    | Invoice Numbering
    |--------------------------------------------------------------------------
    |
    | Configuration for invoice numbering.
    |
    */
    'numbering' => [
        'prefix' => 'INV',
        'format' => 'Y-m',
        'separator' => '-',
        'padding' => 3,
    ],

    /*
    |--------------------------------------------------------------------------
    | QR Code Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for QR code generation in invoices.
    |
    */
    'qr_code' => [
        'enabled' => true,
        'size' => 150,
        'type' => 'upi',
        'data' => [
            'upi_id' => '',
            'merchant_name' => '',
        ],
    ],
];
