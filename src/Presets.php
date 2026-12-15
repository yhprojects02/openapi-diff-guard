<?php

declare(strict_types=1);

namespace OpenApiDiffGuard;

final class Presets
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            [
                'id' => 'payment-checkout-v2',
                'label' => 'Payment Checkout API (Breaking v1.4 -> v2.0)',
                'summary' => 'Removes MYR from currency enum, changes amount from string to integer, adds required idempotency header, and drops receipt_url from response.',
                'baseline' => [
                    'openapi' => '3.0.3',
                    'info' => ['title' => 'Checkout Payments API', 'version' => '1.4.0'],
                    'paths' => [
                        '/v1/charges' => [
                            'post' => [
                                'parameters' => [
                                    ['name' => 'X-Request-Id', 'in' => 'header', 'required' => false, 'schema' => ['type' => 'string']],
                                ],
                                'requestBody' => [
                                    'required' => true,
                                    'content' => [
                                        'application/json' => [
                                            'schema' => [
                                                'type' => 'object',
                                                'required' => ['amount', 'currency'],
                                                'properties' => [
                                                    'amount' => ['type' => 'string'],
                                                    'currency' => ['type' => 'string', 'enum' => ['MYR', 'SGD', 'USD']],
                                                    'customer_email' => ['type' => 'string', 'nullable' => true],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                                'responses' => [
                                    '200' => [
                                        'content' => [
                                            'application/json' => [
                                                'schema' => [
                                                    'type' => 'object',
                                                    'properties' => [
                                                        'charge_id' => ['type' => 'string'],
                                                        'status' => ['type' => 'string', 'enum' => ['paid', 'pending', 'failed']],
                                                        'receipt_url' => ['type' => 'string'],
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                'candidate' => [
                    'openapi' => '3.0.3',
                    'info' => ['title' => 'Checkout Payments API', 'version' => '2.0.0'],
                    'paths' => [
                        '/v1/charges' => [
                            'post' => [
                                'parameters' => [
                                    ['name' => 'X-Request-Id', 'in' => 'header', 'required' => false, 'schema' => ['type' => 'string']],
                                    ['name' => 'Idempotency-Key', 'in' => 'header', 'required' => true, 'schema' => ['type' => 'string']],
                                ],
                                'requestBody' => [
                                    'required' => true,
                                    'content' => [
                                        'application/json' => [
                                            'schema' => [
                                                'type' => 'object',
                                                'required' => ['amount', 'currency', 'merchant_id'],
                                                'properties' => [
                                                    'amount' => ['type' => 'integer'],
                                                    'currency' => ['type' => 'string', 'enum' => ['SGD', 'USD']],
                                                    'customer_email' => ['type' => 'string', 'nullable' => false],
                                                    'merchant_id' => ['type' => 'string'],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                                'responses' => [
                                    '200' => [
                                        'content' => [
                                            'application/json' => [
                                                'schema' => [
                                                    'type' => 'object',
                                                    'properties' => [
                                                        'charge_id' => ['type' => 'string'],
                                                        'status' => ['type' => 'string', 'enum' => ['paid', 'pending', 'failed', 'refunded']],
                                                        'settled_at' => ['type' => 'string'],
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'id' => 'einvoice-submission',
                'label' => 'MyInvois E-Invoice API (Deprecations v1.1 -> v1.2)',
                'summary' => 'Adds optional webhook callback and tin_verified response field while deprecating legacy tax_code_v1.',
                'baseline' => [
                    'openapi' => '3.0.3',
                    'info' => ['title' => 'E-Invoice Submission Hub', 'version' => '1.1.0'],
                    'paths' => [
                        '/v1/invoices/submit' => [
                            'post' => [
                                'requestBody' => [
                                    'required' => true,
                                    'content' => [
                                        'application/json' => [
                                            'schema' => [
                                                'type' => 'object',
                                                'required' => ['invoice_no', 'supplier_tin'],
                                                'properties' => [
                                                    'invoice_no' => ['type' => 'string'],
                                                    'supplier_tin' => ['type' => 'string'],
                                                    'tax_code_v1' => ['type' => 'string'],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                                'responses' => [
                                    '200' => [
                                        'content' => [
                                            'application/json' => [
                                                'schema' => [
                                                    'type' => 'object',
                                                    'properties' => [
                                                        'submission_uid' => ['type' => 'string'],
                                                        'validation_status' => ['type' => 'string'],
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                'candidate' => [
                    'openapi' => '3.0.3',
                    'info' => ['title' => 'E-Invoice Submission Hub', 'version' => '1.2.0'],
                    'paths' => [
                        '/v1/invoices/submit' => [
                            'post' => [
                                'requestBody' => [
                                    'required' => true,
                                    'content' => [
                                        'application/json' => [
                                            'schema' => [
                                                'type' => 'object',
                                                'required' => ['invoice_no', 'supplier_tin'],
                                                'properties' => [
                                                    'invoice_no' => ['type' => 'string'],
                                                    'supplier_tin' => ['type' => 'string'],
                                                    'tax_code_v1' => ['type' => 'string', 'deprecated' => true],
                                                    'webhook_callback_url' => ['type' => 'string'],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                                'responses' => [
                                    '200' => [
                                        'content' => [
                                            'application/json' => [
                                                'schema' => [
                                                    'type' => 'object',
                                                    'properties' => [
                                                        'submission_uid' => ['type' => 'string'],
                                                        'validation_status' => ['type' => 'string'],
                                                        'tin_verified' => ['type' => 'boolean'],
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'id' => 'catalog-safe-expansion',
                'label' => 'Product Catalog API (Safe Expansion v1.2 -> v1.3)',
                'summary' => 'Adds a new trending endpoint, relaxes category query parameter to optional, and enriches response with stock_badge.',
                'baseline' => [
                    'openapi' => '3.0.3',
                    'info' => ['title' => 'Storefront Catalog API', 'version' => '1.2.0'],
                    'paths' => [
                        '/v1/products' => [
                            'get' => [
                                'parameters' => [
                                    ['name' => 'category', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string']],
                                ],
                                'responses' => [
                                    '200' => [
                                        'content' => [
                                            'application/json' => [
                                                'schema' => [
                                                    'type' => 'object',
                                                    'properties' => [
                                                        'sku' => ['type' => 'string'],
                                                        'price_cents' => ['type' => 'integer'],
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                'candidate' => [
                    'openapi' => '3.0.3',
                    'info' => ['title' => 'Storefront Catalog API', 'version' => '1.3.0'],
                    'paths' => [
                        '/v1/products' => [
                            'get' => [
                                'parameters' => [
                                    ['name' => 'category', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'string']],
                                    ['name' => 'region', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'string']],
                                ],
                                'responses' => [
                                    '200' => [
                                        'content' => [
                                            'application/json' => [
                                                'schema' => [
                                                    'type' => 'object',
                                                    'properties' => [
                                                        'sku' => ['type' => 'string'],
                                                        'price_cents' => ['type' => 'integer'],
                                                        'stock_badge' => ['type' => 'string'],
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        '/v1/products/trending' => [
                            'get' => [
                                'responses' => [
                                    '200' => [
                                        'content' => [
                                            'application/json' => [
                                                'schema' => [
                                                    'type' => 'object',
                                                    'properties' => [
                                                        'items' => ['type' => 'array', 'items' => ['type' => 'string']],
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'id' => 'auth-session-hardening',
                'label' => 'Auth Session API (Endpoint Removal v2.0 -> v3.0)',
                'summary' => 'Removes legacy /v1/auth/basic route, makes device_fingerprint required, and flips expires_in to nullable.',
                'baseline' => [
                    'openapi' => '3.0.3',
                    'info' => ['title' => 'Identity Session API', 'version' => '2.0.0'],
                    'paths' => [
                        '/v1/auth/basic' => [
                            'post' => [
                                'responses' => ['200' => ['content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['token' => ['type' => 'string']]]]]]],
                            ],
                        ],
                        '/v2/sessions' => [
                            'post' => [
                                'requestBody' => [
                                    'required' => true,
                                    'content' => [
                                        'application/json' => [
                                            'schema' => [
                                                'type' => 'object',
                                                'required' => ['email'],
                                                'properties' => [
                                                    'email' => ['type' => 'string'],
                                                    'device_fingerprint' => ['type' => 'string'],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                                'responses' => [
                                    '200' => [
                                        'content' => [
                                            'application/json' => [
                                                'schema' => [
                                                    'type' => 'object',
                                                    'properties' => [
                                                        'access_token' => ['type' => 'string'],
                                                        'expires_in' => ['type' => 'integer', 'nullable' => false],
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                'candidate' => [
                    'openapi' => '3.0.3',
                    'info' => ['title' => 'Identity Session API', 'version' => '3.0.0'],
                    'paths' => [
                        '/v2/sessions' => [
                            'post' => [
                                'requestBody' => [
                                    'required' => true,
                                    'content' => [
                                        'application/json' => [
                                            'schema' => [
                                                'type' => 'object',
                                                'required' => ['email', 'device_fingerprint'],
                                                'properties' => [
                                                    'email' => ['type' => 'string'],
                                                    'device_fingerprint' => ['type' => 'string'],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                                'responses' => [
                                    '200' => [
                                        'content' => [
                                            'application/json' => [
                                                'schema' => [
                                                    'type' => 'object',
                                                    'properties' => [
                                                        'access_token' => ['type' => 'string'],
                                                        'expires_in' => ['type' => 'integer', 'nullable' => true],
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
