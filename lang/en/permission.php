<?php

return [
    'inherited' => 'Granted by role',
    'inherited_help' => 'Checkboxes manage direct permissions. Permissions granted by a role remain active when unchecked.',
    'super_admin_access' => 'Super administrators always have full access, regardless of the selected permissions.',

    'title' => 'Permission',
    'no_permission' => [
        'title' => 'No Permission',
        'description' => 'You do not have permission to access this page.',
    ],
    'button' => [
        'update' => 'Update',
        'submit' => 'Submit',
        'cancel' => 'Cancel',
    ],
    'selected' => 'Selected',
    'select_all' => 'Select All',
    'all' => 'All',
    'search_modules' => 'Search modules...',
    'no_actions' => 'No actions defined',
    'sync_catalog' => 'Sync System Permissions',
    'syncing' => 'Syncing permissions...',
    'sync_success' => 'System permissions synchronized successfully.',
    'group' => [
        'general' => 'General',
        'inventory_management' => 'Inventory Management',
        'page_management' => 'Page Management',
        'report_management' => 'Report Management',
        'setting' => 'Setting',
    ],
    'validation' => [
        'array' => 'The permission list must be an array.',
        'required' => 'Please select a permission.',
        'string' => 'The selected permission is invalid.',
        'distinct' => 'The same permission cannot be selected more than once.',
        'exists' => 'The selected permission does not exist.',
    ],
    'module' => [
        'dashboard' => 'Dashboard',
        'about' => 'About',
        'contact' => 'Contact',
        'term-condition' => 'Term Condition',
        'privacy' => 'Privacy',
        'user' => 'User Management',
        'garage' => 'Garage Management',
        'member' => 'Member Management',
        'slideshow' => 'Slideshow',
        'category' => 'Category',
        'brand' => 'Brand',
        'payment-method' => 'Payment Method',
        'type' => 'Type',
        'geo-data' => 'Geo Data',
        'store' => 'Store',
        'shop' => 'Shop',
        'service' => 'Service',
        'product' => 'Product',
        'point-value' => 'Point Value',
        'setting' => 'Setting',
        'customer' => 'Customer',
        'order' => 'Order',
        'order-bulk-print' => 'Order Bulk Print',
        'order_bulk_print' => 'Order Bulk Print',
        'remaining_amount' => 'Remaining Amount',
        'exchange-reward' => 'Exchange Reward',
        'package' => 'Package',
        'advertise' => 'Advertise',
        'page' => 'Page',
        'report' => 'Report',
        'province' => 'Province',
        'district' => 'District',
        'commune' => 'Commune',
        'village' => 'Village',
        'product-setting' => 'Product Setting',
        'store-setting' => 'Store Setting',
        'point-value-setting' => 'Point Value Setting',
        'hotel' => 'Hotel',
        'real-estate' => 'Real Estate',
        'job' => 'Job',
        'disclaim' => 'Disclaim',
        'blog' => 'Blog',
        'video' => 'Video',
        'category-blog' => 'Category Blog',
        'car-history' => 'Car History',
        'inventory' => 'Inventory Management',
        'stock_in' => 'Stock In',
        'stock_out' => 'Stock Out',
        'stock_transfer' => 'Stock Transfer',
        'stock_on_hand' => 'Stock On Hand',
        'stock_movement' => 'Stock Movement',
        'report_transaction' => 'Report Transaction',
        'order_transaction' => 'Order Transaction',
        'report_sales' => 'Report Sales',
        'sales_report' => 'Sales Report',
        'report_inventory' => 'Report Inventory Movement',
        'report_inventory_movement' => 'Report Inventory Movement',
        'inventory_movement' => 'Inventory Movement Report',
        'stock_on_hand_report' => 'Stock On Hand Report',
        'staff_expense' => 'Staff Expense',
        'report_staff_expense' => 'Staff Expense Report',
        'staff_expense_report' => 'Staff Expense Report',
        'staff' => 'Staff Management',
        'position' => 'Position',
        'supplier' => 'Supplier',
        'uom' => 'UOM',
        'app_setting' => 'App Setting',
    ],
    'permission' => [
        'file-manager-view' => 'View',
        'file-manager-create' => 'Create',
        'file-manager-update' => 'Update',
        'file-manager-delete' => 'Delete',
        'setting-invoice-view' => 'View',
        'setting-invoice-update' => 'Update',
        'order-bulk-print-view' => 'View',
        'remaining-amount-view' => 'View',
        'remaining-amount-update' => 'Update',
        'remaining-amount-delete' => 'Delete',
        'dashboard-view' => 'View',

        //user
        'user-view' => 'View',
        'user-create' => 'Create',
        'user-update' => 'Update',
        'user-delete' => 'Delete',
        //garage
        'garage-view' => 'View',
        'garage-create' => 'Create',
        'garage-update' => 'Update',
        'garage-delete' => 'Delete',
        //member
        'member-view' => 'View',
        'member-create' => 'Create',
        'member-update' => 'Update',
        'member-delete' => 'Delete',
        // slideshow
        'slideshow-view' => 'View',
        'slideshow-create' => 'Create',
        'slideshow-update' => 'Update',
        'slideshow-delete' => 'Delete',
        // category
        'category-view' => 'View',
        'category-create' => 'Create',
        'category-update' => 'Update',
        'category-delete' => 'Delete',
        // supplier
        'supplier-view' => 'View',
        'supplier-create' => 'Create',
        'supplier-update' => 'Update',
        'supplier-delete' => 'Delete',
        // uom
        'uom-view' => 'View',
        'uom-create' => 'Create',
        'uom-update' => 'Update',
        'uom-delete' => 'Delete',
        // paymentMethod
        'payment-method-view' => 'View',
        'payment-method-create' => 'Create',
        'payment-method-update' => 'Update',
        'payment-method-delete' => 'Delete',
        // brand
        'brand-view' => 'View',
        'brand-create' => 'Create',
        'brand-update' => 'Update',
        'brand-delete' => 'Delete',
        // type
        'type-view' => 'View',
        'type-create' => 'Create',
        'type-update' => 'Update',
        'type-delete' => 'Delete',
        // geo-data
        'geo-data-view' => 'View',
        // store
        'store-view' => 'View',
        'store-create' => 'Create',
        'store-update' => 'Update',
        'store-delete' => 'Delete',
        // shop
        'shop-view' => 'View',
        'shop-create' => 'Create',
        'shop-update' => 'Update',
        'shop-delete' => 'Delete',
        'shop-product' => 'Product',
        // product
        'product-view' => 'View',
        'product-create' => 'Create',
        'product-update' => 'Update',
        'product-delete' => 'Delete',
        'product-excel' => 'Export Excel',
        // service
        'service-view' => 'View',
        'service-create' => 'Create',
        'service-update' => 'Update',
        'service-delete' => 'Delete',
        // point value
        'point-value-view' => 'View',
        'point-value-create' => 'Create',
        'point-value-update' => 'Update',
        'point-value-delete' => 'Delete',
        // setting
        'setting-view' => 'View',
        'setting-create' => 'Create',
        'setting-update' => 'Update',
        'setting-delete' => 'Delete',
        // customer
        'customer-view' => 'View',
        'customer-create' => 'Create',
        'customer-update' => 'Update',
        'customer-delete' => 'Delete',
        'customer-detail' => 'View Detail',
        // order
        'order-view' => 'View',
        'order-create' => 'Create',
        'order-update' => 'Update',
        'order-delete' => 'Delete',
        'order-print' => 'Print',
        // exchange reward
        'exchange-reward-view' => 'View',
        'exchange-reward-create' => 'Create',
        'exchange-reward-update' => 'Update',
        'exchange-reward-delete' => 'Delete',
        // package
        'package-view' => 'View',
        'package-create' => 'Create',
        'package-update' => 'Update',
        'package-delete' => 'Delete',
        // advertise
        'advertise-view' => 'View',
        'advertise-create' => 'Create',
        'advertise-update' => 'Update',
        'advertise-delete' => 'Delete',
        // page
        'page-view' => 'View',
        'page-create' => 'Create',
        'page-update' => 'Update',
        'page-delete' => 'Delete',
        // report
        'report-view' => 'View',
        // province
        'province-view' => 'View',
        'province-create' => 'Create',
        'province-update' => 'Update',
        'province-delete' => 'Delete',
        // district
        'district-view' => 'View',
        'district-create' => 'Create',
        'district-update' => 'Update',
        'district-delete' => 'Delete',
        // commune
        'commune-view' => 'View',
        'commune-create' => 'Create',
        'commune-update' => 'Update',
        'commune-delete' => 'Delete',
        // village
        'village-view' => 'View',
        'village-create' => 'Create',
        'village-update' => 'Update',
        'village-delete' => 'Delete',
        //about -> view and update
        'about-view' => 'View',
        'about-update' => 'Update',
        //contact -> view and update
        'contact-view' => 'View',
        'contact-update' => 'Update',
        //Term Condition
        'term-condition-view' => 'View',
        'term-condition-update' => 'Update',
        //privacy
        'privacy-view' => 'View',
        'privacy-update' => 'Update',
        // product-setting -> view and update
        'product-setting-view' => 'View',
        'product-setting-update' => 'Update',
        // store-setting
        'store-setting-view' => 'View',
        'store-setting-update' => 'Update',
        // point-value-setting
        'point-value-setting-view' => 'View',
        'point-value-setting-update' => 'Update',

        // hotel
        'hotel-view' => 'View',
        'hotel-create' => 'Create',
        'hotel-update' => 'Update',
        'hotel-delete' => 'Delete',

        // real-estate
        'real-estate-view' => 'View',
        'real-estate-create' => 'Create',
        'real-estate-update' => 'Update',
        'real-estate-delete' => 'Delete',
        // job
        'job-view' => 'View',
        'job-create' => 'Create',
        'job-update' => 'Update',
        'job-delete' => 'Delete',

        //disclaim
        'disclaim-view' => 'View',
        'disclaim-update' => 'Update',

        // blog
        'blog-view' => 'View',
        'blog-create' => 'Create',
        'blog-update' => 'Update',
        'blog-delete' => 'Delete',

        // video
        'video-view' => 'View',
        'video-create' => 'Create',
        'video-update' => 'Update',
        'video-delete' => 'Delete',

        // categoryBlog
        'category-blog-view' => 'View',
        'category-blog-create' => 'Create',
        'category-blog-update' => 'Update',
        'category-blog-delete' => 'Delete',

        // carHistory
        'car-history-view' => 'View',
        'car-history-create' => 'Create',
        'car-history-update' => 'Update',
        'car-history-delete' => 'Delete',

        // stock-in
        'stock-in-view' => 'View',
        'stock-in-create' => 'Create',
        'stock-in-update' => 'Update',
        'stock-in-delete' => 'Delete',
        'stock-in-full-receive' => 'Fully Received',
        'stock-in-add-payment' => 'Add Payment',
        'stock-in-paid' => 'Payment Status (Paid)',

        // stock-out
        'stock-out-view' => 'View',
        'stock-out-create' => 'Create',
        'stock-out-update' => 'Update',
        'stock-out-delete' => 'Delete',

        // stock-transfer
        'stock-transfer-view' => 'View',
        'stock-transfer-create' => 'Create',
        'stock-transfer-update' => 'Update',
        'stock-transfer-delete' => 'Delete',

        // stock-on-hand
        'stock-on-hand-view' => 'View',
        'stock-on-hand-excel' => 'Excel',

        // stock-movement
        'stock-movement-view' => 'View',
        'stock-movement-excel' => 'Excel',

        // report-transaction
        'report-transaction-view' => 'View',
        'report-transaction-excel' => 'Export Excel',

        // report-sales
        'report-sales-view' => 'View',
        'report-sales-excel' => 'Export Excel',

        // report-inventory
        'report-inventory-view' => 'View',
        'report-inventory-excel' => 'Export Excel',

        // report-stock-on-hand
        'report-stock-on-hand-view' => 'View',
        'report-stock-on-hand-excel' => 'Export Excel',

        // staff-expense
        'staff-expense-view' => 'View',
        'staff-expense-create' => 'Create',
        'staff-expense-update' => 'Update',
        'staff-expense-delete' => 'Delete',
        'staff-expense-restore' => 'Restore',
        'staff-expense-force-delete' => 'Force Delete',
        'staff-expense-excel' => 'Export Excel',

        // report-staff-expense
        'report-staff-expense-view' => 'View',
        'report-staff-expense-excel' => 'Export Excel',

        // staff
        'staff-view' => 'View',
        'staff-create' => 'Create',
        'staff-update' => 'Update',
        'staff-delete' => 'Delete',
        'staff-restore' => 'Restore',
        'staff-force-delete' => 'Force Delete',
        // position
        'position-view' => 'View',
        'position-create' => 'Create',
        'position-update' => 'Update',
        'position-delete' => 'Delete',
        // app-setting
        'app-setting-view' => 'View',
        'app-setting-create' => 'Create',
        'app-setting-update' => 'Update',
        'app-setting-delete' => 'Delete',
    ],
];
