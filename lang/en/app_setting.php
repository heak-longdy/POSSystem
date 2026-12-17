<?php

return [
    'title' => 'App Setting',
    'menu' => 'App Setting',

    'button' => [
        'create' => 'Create App Setting',
    ],

    'action' => [
        'view' => 'View',
    ],

    'empty' => [
        'title' => 'No app settings found.',
        'description' => 'Create an application setting key-value pair to configure system modules.',
    ],

    'table' => [
        'key' => 'Key',
        'value' => 'Value',
        'user' => 'Updated By',
        'updated_at' => 'Updated At',
    ],

    'detail' => [
        'heading' => 'App Setting Details',
    ],

    'form' => [
        'create_title' => 'Create App Setting',
        'edit_title' => 'Edit App Setting',
        'key' => 'Key',
        'key_placeholder' => 'e.g. invoice.show_logo',
        'key_hint' => 'Unique key used by modules to retrieve this configuration value.',
        'value' => 'Value',
        'value_placeholder' => 'Enter configuration value (text, number, boolean, or JSON)...',
        'status' => 'Status',
    ],

    'validation' => [
        'key_required' => 'Configuration key is required.',
        'key_string' => 'Configuration key must be a valid string.',
        'key_max' => 'Configuration key may not exceed 191 characters.',
        'key_unique' => 'This configuration key already exists (including in trash).',
        'value_string' => 'Configuration value must be a valid string.',
        'status_required' => 'Please select a valid status.',
    ],

    'message' => [
        'create_success' => 'App setting created successfully.',
        'update_success' => 'App setting updated successfully.',
        'delete_success' => 'App setting moved to trash.',
        'restore_success' => 'App setting restored successfully.',
        'destroy_success' => 'App setting permanently deleted.',
        'enable_success' => 'App setting enabled successfully.',
        'disable_success' => 'App setting disabled successfully.',
        'status_invalid' => 'Invalid app setting status.',
        'save_error' => 'Could not save the app setting. Please try again.',
    ],
];
