<?php

return [
    'title' => 'General Transaction Recording',
    'menu' => 'General Transaction Recording',
    'button' => [
        'create' => 'New Transaction',
    ],
    'action' => [
        'view' => 'View',
    ],
    'list' => [
        'active' => 'Transactions',
        'trash' => 'Trash',
        'empty' => 'No transactions found.',
        'empty_action' => 'Create a transaction to start recording general transactions.',
    ],
    'filter' => [
        'search' => 'Search title or item remark',
        'from_date' => 'From date',
        'to_date' => 'To date',
    ],
    'table' => [
        'created_at' => 'Created at',
        'title' => 'Title',
        'items' => 'Items',
        'total' => 'Total',
        'created_by' => 'Recorded by',
        'remark' => 'Remark',
        'item_amount' => 'Item amount',
        'actions' => 'Actions',
    ],
    'form' => [
        'create_title' => 'Record a Transaction',
        'edit_title' => 'Edit Transaction',
        'title' => 'Title',
        'title_placeholder' => 'Enter a transaction title',
        'items' => 'Items',
        'add_item' => 'Add item',
        'remove_item' => 'Remove',
        'remark' => 'Remark (optional)',
        'remark_placeholder' => 'Enter a remark',
        'amount' => 'Amount',
        'running_total' => 'Running total',
    ],
    'detail' => [
        'heading' => 'Transaction details',
    ],
    'excel' => [
        'sheet_name' => 'Transactions',
        'exporting' => 'Preparing Excel file...',
    ],
    'validation' => [
        'title_required' => 'Enter a transaction title.',
        'title_max' => 'The title may not exceed 255 characters.',
        'items_required' => 'Add at least one item.',
        'remark_max' => 'A remark may not exceed 1,000 characters.',
        'amount_numeric' => 'Enter a valid item amount.',
        'amount_precision' => 'Amounts may have no more than two decimal places and 13 whole-number digits.',
        'total_out_of_range' => 'The total amount is outside the supported range.',
        'status_required' => 'Select a valid status.',
    ],
    'message' => [
        'create_success' => 'Transaction recorded successfully.',
        'update_success' => 'Transaction updated successfully.',
        'delete_success' => 'Transaction moved to trash.',
        'restore_success' => 'Transaction restored successfully.',
        'destroy_success' => 'Transaction permanently deleted.',
        'enable_success' => 'Transaction enabled successfully.',
        'disable_success' => 'Transaction disabled successfully.',
        'status_invalid' => 'Invalid transaction status.',
        'save_error' => 'The transaction could not be saved. Please try again.',
    ],
    'dialog' => [
        'delete' => 'Move this transaction to trash?',
        'restore' => 'Restore this transaction?',
    ],
];
