<?php

// Every sentence the app itself writes in an answer. lang/ar/messages.php has exactly the same keys
// (checked by tests/Feature/LocalizationTest.php).

return [
    'auth' => [
        'invalid_credentials' => 'The provided credentials are incorrect.',
        'deactivated' => 'This account has been deactivated.',
        'logged_out' => 'Logged out.',
    ],

    'stock' => [
        'insufficient' => 'Insufficient stock for :sku in warehouse :warehouse: requested :requested, available :available.',
        'insufficient_on_date' => 'Insufficient stock for :sku in warehouse :warehouse on :date: requested :requested, available :available. The rest arrived later, so choose a later date.',
        'count_outdated' => 'The stock of :sku changed while you were counting: it was :expected and is now :now. Open the sheet again and check this product.',
        'count_needs_cost' => ':sku: more was found than expected, so its unit cost is needed.',
        'product_unavailable' => 'The selected product does not exist or is inactive.',
        'warehouse_unavailable' => 'The selected warehouse does not exist or is inactive.',
        'destination_unavailable' => 'The destination warehouse does not exist or is inactive.',
    ],

    'category' => [
        'has_products' => 'Category ":name" still has products. Move them to another category first.',
    ],

    'product' => [
        'sku_format' => 'The SKU must start with a letter or number and may only contain letters, numbers, dots, dashes and underscores.',
        'sku_locked' => 'The SKU cannot be changed once the product has stock movements.',
        'has_movements' => 'Product :sku has stock movements and cannot be deleted. Deactivate it instead.',
    ],

    'warehouse' => [
        'code_locked' => 'The warehouse code cannot be changed once it has stock movements.',
        'has_movements' => 'Warehouse :code has stock movements and cannot be deleted. Deactivate it instead.',
    ],

    'supplier' => [
        'has_receipts' => 'Supplier :code has receipts and cannot be deleted.',
        'has_orders' => 'Supplier :code has purchase orders and cannot be deleted.',
    ],

    'purchase' => [
        'not_open' => 'Purchase order :number is not open any more.',
    ],

    'account' => [
        'has_entries_locked' => 'The code and type of an account with journal entries cannot be changed.',
        'children_type' => 'Change the type of the sub-accounts first: an account must have the same type as its parent.',
        'parent_code_needed' => 'Send parent_code too when changing the type: an account must have the same type as its parent.',
        'system_locked' => 'This account is used for automatic postings (config/accounting.php); its code and type cannot change.',
        'parent_type' => 'The parent account must have the same type.',
        'parent_cycle' => 'An account cannot be placed under itself or one of its sub-accounts.',
        'cannot_delete' => [
            'system' => 'Account :code cannot be deleted: it is used for automatic postings (config/accounting.php).',
            'entries' => 'Account :code cannot be deleted: it has journal entries.',
            'children' => 'Account :code cannot be deleted: it has sub-accounts.',
        ],
    ],

    'user' => [
        'own_admin_role' => 'You cannot remove your own admin role.',
        'own_deactivation' => 'You cannot deactivate your own account.',
    ],
];
