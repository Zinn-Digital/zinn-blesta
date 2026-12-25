<?php
/**
 * Zinn Digital hosting module for Blesta: English (en_us) language file.
 *
 * @package Zinn\Blesta
 * @license GPL-2.0-or-later
 */

// Basics
$lang['Zinn.name'] = 'Zinn Digital Hosting';
$lang['Zinn.description'] = 'Sell Zinn Digital hosting: orders create a site on the plan you choose, and suspend, unsuspend and cancel follow the invoice.';
$lang['Zinn.module_row'] = 'Zinn connection';
$lang['Zinn.module_row_plural'] = 'Zinn connections';
$lang['Zinn.module_group'] = 'Zinn group';
$lang['Zinn.tab_panel'] = 'Open panel';

// Module management
$lang['Zinn.add_module_row'] = 'Add connection';
$lang['Zinn.manage.rows_title'] = 'Connections';
$lang['Zinn.manage.server_name'] = 'Name';
$lang['Zinn.manage.api_url'] = 'API address';
$lang['Zinn.manage.options'] = 'Options';
$lang['Zinn.manage.edit'] = 'Edit';
$lang['Zinn.manage.delete'] = 'Delete';
$lang['Zinn.manage.no_results'] = 'There are no connections yet.';
$lang['Zinn.back_to_manage'] = 'Back';
$lang['Zinn.add_row.box_title'] = 'Add a Zinn connection';
$lang['Zinn.row_meta.server_name'] = 'Name';
$lang['Zinn.row_meta.api_url'] = 'API address (https://...)';
$lang['Zinn.row_meta.api_key'] = 'API key';
$lang['Zinn.add_row.submit'] = 'Save and test connection';

// Package fields
$lang['Zinn.package_fields.plan_code'] = 'Plan code (required)';
$lang['Zinn.package_fields.billing_interval'] = 'Billing interval (default monthly)';
$lang['Zinn.package_fields.product_line'] = 'Product line (default mainstream)';
$lang['Zinn.package_fields.stack_type'] = 'Stack (default wordpress)';
$lang['Zinn.package_fields.application'] = 'Application (optional)';
$lang['Zinn.package_fields.php_version'] = 'PHP version (optional)';
$lang['Zinn.package_fields.cdn_vendor'] = 'CDN network (Footprint-Free only; empty = chosen for you)';
$lang['Zinn.package_fields.dns_vendor'] = 'DNS network (Footprint-Free only; empty = chosen for you)';
$lang['Zinn.package_fields.cdn_tier'] = 'CDN tier (optional, not on Footprint-Free; e.g. off or premium)';
$lang['Zinn.package_fields.region'] = 'Region (optional, not on Footprint-Free; a region code such as eu-de; empty = any region)';

// Service fields and views
$lang['Zinn.service_fields.domain'] = 'Domain';
$lang['Zinn.service_info.domain'] = 'Domain';
$lang['Zinn.service_info.site'] = 'Site';
$lang['Zinn.service_info.cdn'] = 'CDN';
$lang['Zinn.cdn.on'] = 'On';
$lang['Zinn.cdn.off'] = 'Off';
$lang['Zinn.cdn.reason.no_plan_yet'] = 'the plan does not include the CDN yet';
$lang['Zinn.cdn.reason.customer_chose'] = 'no CDN was chosen';
$lang['Zinn.cdn.reason.partner_move'] = 'the domain is still behind the previous host\'s CDN';
$lang['Zinn.cdn.reason.disconnected_account'] = 'the CDN account the site used was disconnected';
$lang['Zinn.cdn.reason.preview_address'] = 'the site is still on its preview address';
$lang['Zinn.cdn.reason.hosted_edge'] = 'the hosting package puts its own edge in front of the site';
$lang['Zinn.cdn.reason.unknown'] = 'switched off earlier; contact support to switch it on';
$lang['Zinn.cdn.reason.awaiting_domain'] = 'it switches on by itself once the site uses its own domain';
$lang['Zinn.cdn.reason.awaiting_delegation'] = 'it switches on by itself once the domain uses our nameservers';
$lang['Zinn.network.chosen_for_you'] = 'Chosen for you';
$lang['Zinn.tab_panel.open'] = 'Open my control panel';
$lang['Zinn.tab_panel.intro'] = 'Sign in to your hosting control panel with a one-time link.';
$lang['Zinn.tab_panel.unavailable'] = 'Your control panel cannot be opened right now. Please contact support.';
$lang['Zinn.region.load_failed'] = 'Where this site runs cannot be read right now. Try again in a few minutes.';

// Errors
$lang['Zinn.!error.module_row.missing'] = 'No Zinn connection is set up. Add one under Settings > Modules.';
$lang['Zinn.!error.server_name.empty'] = 'Please give the connection a name.';
$lang['Zinn.!error.api_url.format'] = 'The API address must start with https://.';
$lang['Zinn.!error.api_key.empty'] = 'Please enter an API key.';
$lang['Zinn.!error.meta[plan_code].empty'] = 'A plan code is required: without it the hosting would carry no plan.';
$lang['Zinn.!error.zinn_domain.format'] = 'Please enter a valid domain name.';

// P7-230: the admin Region tab.
$lang['Zinn.tab_region'] = 'Region';
$lang['Zinn.region.current'] = 'Runs in';
$lang['Zinn.region.moving_to'] = 'Moving to';
$lang['Zinn.region.move_to'] = 'Move to';
$lang['Zinn.region.save'] = 'Start the move';
$lang['Zinn.region.started'] = 'The move has started. The site stays online while it moves.';
$lang['Zinn.region.unavailable'] = 'That region cannot take this site now; choose another.';
$lang['Zinn.region.fee.free'] = 'Free: the first move of this site in 12 months.';
$lang['Zinn.region.fee.reseller'] = 'Adds %1$s to your Zinn statement. Your client is not charged.';
$lang['Zinn.region.fee.reseller_unpriced'] = 'Adds the region-move fee at your wholesale price to your Zinn statement. Your client is not charged.';
$lang['Zinn.region.blocked.no_region_choice'] = 'This site has no region choice: Footprint-Free sites have none, and single-region plans run in one region only.';
$lang['Zinn.region.blocked.move_in_progress'] = 'A move of this site is already in progress.';
$lang['Zinn.region.blocked.not_offered'] = 'Region moves are not offered on your account yet.';
$lang['Zinn.region.blocked.other'] = 'A move cannot start now. Try again later or contact Zinn support.';
