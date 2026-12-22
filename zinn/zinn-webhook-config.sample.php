<?php
/**
 * P7-222: copy to zinn-webhook-config.php (keep it out of the web root's listing and of
 * version control) and fill in. Read by webhook.php and reconcile.php.
 */

return [
    // The signing secret(s) shown ONCE when you subscribed the webhook; two while you rotate.
    'secrets' => ['whsec_paste_yours_here'],
    // Your Blesta database (the one in its own configuration file).
    'db_dsn' => 'mysql:host=localhost;dbname=blesta;charset=utf8mb4',
    'db_user' => '',
    'db_password' => '',
    // For reconcile.php: the same API address and key as the module.
    'api_address' => 'https://api.clientsitepanel.com',
    'api_key' => '',
    // How Blesta keeps a Zinn service. Change only if your schema differs.
    'find_sql' => "SELECT s.id, s.status, f.value AS username FROM services s JOIN service_fields f ON f.service_id = s.id AND f.`key` = 'zinn_site_id' WHERE f.value = :site",
    'all_sql' => "SELECT s.id, s.status, f.value AS username FROM services s JOIN service_fields f ON f.service_id = s.id AND f.`key` = 'zinn_site_id' WHERE f.value <> ''",
    'update_sql' => "UPDATE services SET status = :status WHERE id = :id",
    // Blesta status name => the value stored in the status column.
    'status_values' => ['pending' => 'pending', 'active' => 'active', 'suspended' => 'suspended', 'canceled' => 'canceled', 'in_review' => 'in_review'],
];
