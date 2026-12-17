<?php

// Match module paths exactly or below a slash boundary; `module*` also matches sibling modules.
// These patterns are shared by routeActive() and the workspace sidebar highlighting.
return [
    [
        'type'  => 'single',
        'active' => 'admin/product/*',
        'path' => 'admin/product/list/1',
        'permission' => ['product-view'],
        'name' => [
            'en' => 'Product',
            'km' => 'ផលិតផល',
        ],
        'icon' => 'bx-package',
    ],
    [
        'type'  => 'single',
        'active' => 'admin/order/*',
        'path' => 'admin/order/list/1',
        'permission' => ['order-view'],
        'name' => [
            'en' => 'Orders',
            'km' => 'ការបញ្ជាទិញ',
        ],
        'icon' => 'bx-calendar',
    ],
    [
        'type' => 'single',
        'active' => 'admin/general-transaction/*',
        'path' => 'admin/general-transaction/list/1',
        'permission' => ['general-transaction-view'],
        'name' => [
            'en' => 'General Transaction Recording',
            'km' => 'ការកត់ត្រាប្រតិបត្តិការទូទៅ',
        ],
        'icon' => 'bx-receipt',
    ],
    [
        'type'  => 'single',
        'active' => 'admin/order-bulk-print,admin/order-bulk-print/*',
        'path' => 'admin/order-bulk-print',
        'permission' => ['order-bulk-print-view'],
        'name' => [
            'en' => 'Order Bulk Print',
            'km' => 'បោះពុម្ពការបញ្ជាទិញជាច្រើន',
        ],
        'icon' => 'bx-printer',
    ],
    [
        'type'  => 'single',
        'active' => 'admin/remaining-amount/*',
        'path' => 'admin/remaining-amount/list/partial',
        'permission' => 'remaining-amount-view',
        'name' => [
            'en' => 'Remaining Amount',
            'km' => 'គ្រប់គ្រងទឹកប្រាក់នៅសល់',
        ],
        'icon' => 'bx-wallet',
    ],
    [
        'type'  => 'single',
        'active' => 'admin/shop/*',
        'path' => 'admin/shop/list/1',
        'permission' => ['shop-view'],
        'name' => [
            'en' => 'Shop',
            'km' => 'ហាង',
        ],
        'icon' => 'bx-store-alt',
    ],
    [
        'type'  => 'single',
        'active' => 'admin/customer/*',
        'path' => 'admin/customer/list/1',
        'permission' => ['customer-view'],
        'name' => [
            'en' => 'Customer',
            'km' => 'អតិថិជន',
        ],
        'icon' => 'bx-user',
    ],
    // Inventory Management
    [
        'type'  => 'dropdown-multiple',
        'label' => [
            'en' => 'Inventory Management',
            'km' => 'ការគ្រប់គ្រងស្តុក',
        ],
        'listMenu' => [
            [
                'type'  => 'single',
                'active' => 'admin/stock-in/*',
                'path' => 'admin/stock-in/list/1',
                'permission' => ['stock-in-view'],
                'name' => [
                    'en' => 'Purchase Stock In',
                    'km' => 'ការបញ្ជាទិញ & បញ្ចូលស្តុក',
                ],
                'icon' => 'bx-cart-download',
                'dropDown' => 'disable',
            ],
            [
                'type'  => 'single',
                'active' => 'admin/stock-out/*',
                'path' => 'admin/stock-out/list/1',
                'permission' => ['stock-out-view'],
                'name' => [
                    'en' => 'Stock Out',
                    'km' => 'ការដកស្តុក',
                ],
                'icon' => 'bx-universal-access',
                'dropDown' => 'disable',
            ],
            [
                'type'  => 'single',
                'active' => 'admin/stock-transfer/*',
                'path' => 'admin/stock-transfer/list/1',
                'permission' => ['stock-transfer-view'],
                'name' => [
                    'en' => 'Stock Transfer',
                    'km' => 'ការផ្ទេរស្តុក',
                ],
                'icon' => 'bxl-redux',
                'dropDown' => 'disable',
            ],
            [
                'type'  => 'single',
                'active' => 'admin/stock-on-hand/*',
                'path' => 'admin/stock-on-hand/list/1',
                'permission' => ['stock-on-hand-view'],
                'name' => [
                    'en' => 'Stock On Hand',
                    'km' => 'ស្តុកដែលមាន',
                ],
                'icon' => 'bx-infinite',
                'dropDown' => 'disable',
            ],
            [
                'active' => 'admin/stock-movement/*',
                'path' => 'admin/stock-movement/list/1',
                'permission' => ['stock-movement-view'],
                'name' => [
                    'en' => 'Stock Movement',
                    'km' => 'ការផ្លាស់ប្ដូរស្តុក',
                ],
                'icon' => 'bx-user',
                'dropDown' => 'disable',
                'children' => [],
            ]
        ]
    ],

    // Report Management
    [
        'type'  => 'dropdown-multiple',
        'label' => [
            'en' => 'Report Management',
            'km' => 'ការគ្រប់គ្រងរបាយការណ៍',
        ],
        'listMenu' => [
            [
                'type'  => 'single',
                'active' => 'admin/report/sales,admin/report/sales/*',
                'path' => 'admin/report/sales/daily',
                'permission' => ['report-sales-view'],
                'name' => [
                    'en' => 'Sales Report',
                    'km' => 'របាយការណ៍ការលក់',
                ],
                'icon' => 'bx-bar-chart-alt-2',
                'dropDown' => 'disable',
            ],
            [
                'type' => 'single',
                'active' => 'admin/report/consolidated-product-quantity,admin/report/consolidated-product-quantity/*',
                'path' => 'admin/report/consolidated-product-quantity',
                'permission' => ['report-consolidated-product-quantity-view'],
                'name' => [
                    'en' => 'Consolidated Product Quantity',
                    'km' => 'របាយការណ៍បរិមាណផលិតផលសរុប',
                ],
                'icon' => 'bx-package',
                'dropDown' => 'disable',
            ],
            [
                'type'  => 'single',
                'active' => 'admin/report/customer-remaining-amount,admin/report/customer-remaining-amount/*',
                'path' => 'admin/report/customer-remaining-amount',
                'permission' => ['report-sales-view'],
                'name' => [
                    'en' => 'Customer Remaining Amount Report',
                    'km' => 'របាយការណ៍ទឹកប្រាក់នៅសល់របស់អតិថិជន',
                ],
                'icon' => 'bx-wallet',
                'dropDown' => 'disable',
            ],
            [
                'type' => 'single',
                'active' => 'admin/report/inventory-movement,admin/report/inventory-movement/*',
                'path' => 'admin/report/inventory-movement/daily',
                'permission' => ['report-inventory-view'],
                'name' => [
                    'en' => 'Inventory Movement Report',
                    'km' => 'របាយការណ៍បម្រែបម្រួលស្តុក',
                ],
                'icon' => 'bx-transfer-alt',
                'dropDown' => 'disable',
            ],
            [
                'type' => 'single',
                'active' => 'admin/report/stock-on-hand,admin/report/stock-on-hand/*',
                'path' => 'admin/report/stock-on-hand',
                'permission' => ['report-stock-on-hand-view'],
                'name' => [
                    'en' => 'Stock On Hand Report',
                    'km' => 'របាយការណ៍ស្តុកដែលមាន',
                ],
                'icon' => 'bx-box',
                'dropDown' => 'disable',
            ],
            [
                'type'  => 'single',
                'active' => 'admin/report/staff-expense,admin/report/staff-expense/*',
                'path' => 'admin/report/staff-expense/daily',
                'permission' => ['report-staff-expense-view'],
                'name' => [
                    'en' => 'Staff Expense Report',
                    'km' => 'របាយការណ៍ចំណាយបុគ្គលិក',
                ],
                'icon' => 'bx-wallet-alt',
                'dropDown' => 'disable',
            ],
            [
                'type'  => 'single',
                'active' => 'admin/report/other-income,admin/report/other-income/*',
                'path' => 'admin/report/other-income/daily',
                'permission' => ['report-other-income-view'],
                'name' => [
                    'en' => 'Other Income Report',
                    'km' => 'របាយការណ៍ចំណូលផ្សេងៗ',
                ],
                'icon' => 'bx-trending-up',
                'dropDown' => 'disable',
            ],
            [
                'type'  => 'single',
                'active' => 'admin/report/income-expense,admin/report/income-expense/*',
                'path' => 'admin/report/income-expense/daily',
                'permission' => ['report-income-expense-view'],
                'name' => [
                    'en' => 'Income and Expense Report',
                    'km' => 'របាយការណ៍ចំណូល និងចំណាយ',
                ],
                'icon' => 'bx-transfer-alt',
                'dropDown' => 'disable',
            ],
        ]
    ],

    // Setting
    [
        'type'  => 'dropdown-multiple',
        'label' => [
            'en' => 'Setting & Application',
            'km' => 'ការកំណត់ និងកម្មវិធី',
        ],
        'listMenu' => [
            // [
            //     'path' => 'admin/OurService',
            //     'active' => 'admin/OurService*',
            //     'permission' => ['currency-view', 'page-view'],
            //     'name' => [
            //         'en' => 'Setting',
            //     ],
            //     'icon' => 'bx-cog',
            //     'dropDown' => 'disable',
            //     'children' => [],
            // ],
            [
                'type'  => 'single',
                'active' => 'admin/staff/*',
                'path' => 'admin/staff/list/1',
                'permission' => ['staff-view'],
                'name' => [
                    'en' => 'Staff Management',
                    'km' => 'ការគ្រប់គ្រងបុគ្គលិក',
                ],
                'icon' => 'bx-group',
                'dropDown' => 'disable',
            ],
            [
                'type'  => 'single',
                'active' => 'admin/staff-expense,admin/staff-expense/*',
                'path' => 'admin/staff-expense/list/1',
                'permission' => ['staff-expense-view'],
                'name' => [
                    'en' => 'Staff Expenses',
                    'km' => 'ចំណាយបុគ្គលិក',
                ],
                'icon' => 'bx-dollar-circle',
                'dropDown' => 'disable',
            ],
            [
                'type'  => 'single',
                'active' => 'admin/other-income,admin/other-income/*',
                'path' => 'admin/other-income/list/1',
                'permission' => ['other-income-view'],
                'name' => [
                    'en' => 'Other Income',
                    'km' => 'ចំណូលផ្សេងៗ',
                ],
                'icon' => 'bx-money',
                'dropDown' => 'disable',
            ],
            [
                'active' => 'admin/user/*',
                'path' => 'admin/user/list/1',
                'permission' => 'user-view',
                'name' => [
                    'en' => 'User Management',
                    'km' => 'ការគ្រប់គ្រងអ្នកប្រើប្រាស់',
                ],
                'icon' => 'bx-user',
                'dropDown' => 'disable',
                'children' => [],
            ],
            [
                'type' => 'single',
                'active' => 'admin/file-manager/*',
                'path' => 'admin/file-manager/index',
                'permission' => 'file-manager-view',
                'name' => [
                    'en' => 'File Manager',
                    'km' => 'គ្រប់គ្រងឯកសារ',
                ],
                'icon' => 'bx-folder',
                'dropDown' => 'disable',
            ],
            [
                'active' => 'admin/about/privacy,admin/about/privacy/*,admin/aboutUs,admin/aboutUs/*,admin/uom/*,admin/category/*,admin/supplier/*,admin/setting/invoice,admin/setting/invoice/*,admin/app-setting,admin/app-setting/*,admin/backup,admin/backup/*,admin/position/*,admin/other-income-category,admin/other-income-category/*',
                'permission' => ['about-view', 'uom-view', 'backup-view', 'app-setting-view'],
                'name' => [
                    'en' => 'Setting',
                    'km' => 'ការកំណត់',
                ],
                'icon' => 'bx-wrench',
                'children' => [
                    [
                        'active' => 'admin/position/*',
                        'path' => 'admin/position/list/1',
                        'permission' => ['position-view'],
                        'name' => [
                            'en' => 'Position',
                            'km' => 'មុខតំណែង',
                        ],
                        'icon' => 'bx-universal-access',
                    ],
                    [
                        'active' => 'admin/category/*',
                        'path' => 'admin/category/list/1',
                        'permission' => 'category-view',
                        'name' => [
                            'en' => 'Category',
                            'km' => 'ប្រភេទ',
                        ],
                        'icon' => 'bx-category',
                    ],
                    [
                        'active' => 'admin/other-income-category,admin/other-income-category/*',
                        'path' => 'admin/other-income-category/list/1',
                        'permission' => ['other-income-category-view'],
                        'name' => [
                            'en' => 'Income Categories',
                            'km' => 'ប្រភេទចំណូល',
                        ],
                        'icon' => 'bx-category-alt',
                    ],
                    [
                        'active' => 'admin/supplier/*',
                        'path' => 'admin/supplier/list/1',
                        'permission' => 'supplier-view',
                        'name' => [
                            'en' => 'Supplier',
                            'km' => 'អ្នកផ្គត់ផ្គង់',
                        ],
                        'icon' => 'bx-ruler',
                    ],
                    [
                        'active' => 'admin/uom/*',
                        'path' => 'admin/uom/list/1',
                        'permission' => 'uom-view',
                        'name' => [
                            'en' => 'Unit of Measure',
                            'km' => 'ខ្នាត',
                        ],
                        'icon' => 'bx-ruler',
                    ],
                    [
                        'active' => 'admin/setting/invoice,admin/setting/invoice/*',
                        'path' => 'admin/setting/invoice',
                        'permission' => 'setting-invoice-view',
                        'name' => [
                            'en' => 'Invoice Setting',
                            'km' => 'ការកំណត់វិក្កយបត្រ',
                        ],
                        'icon' => 'bx-receipt',
                    ],
                    [
                        'active' => 'admin/app-setting,admin/app-setting/*',
                        'path' => 'admin/app-setting/list/1',
                        'permission' => 'app-setting-view',
                        'name' => [
                            'en' => 'App Setting',
                            'km' => 'ការកំណត់កម្មវិធី',
                        ],
                        'icon' => 'bx-slider-alt',
                    ],
                    [
                        'active' => 'admin/backup,admin/backup/*',
                        'path' => 'admin/backup',
                        'permission' => 'backup-view',
                        'name' => [
                            'en' => 'Backup & Restore',
                            'km' => 'បម្រុងទុក និងស្តារទិន្នន័យ',
                        ],
                        'icon' => 'bx-data',
                    ]
                ],
            ],
        ]
    ],
    // endSetting
];
