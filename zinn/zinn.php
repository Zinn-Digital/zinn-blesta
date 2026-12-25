<?php
/**
 * Zinn Digital hosting module for Blesta.
 *
 * Sells Zinn Digital® hosting from a Blesta shop: an order creates the client's organisation
 * and a site on the plan the package names, suspend and unsuspend follow the invoice, a
 * cancellation deletes the site (confirmed by its domain), and the client area opens the
 * panel with a one-time sign-in link.
 *
 * ⛔⛔ THIS MODULE HAS NO PRIVILEGED PATH. Every call is a documented endpoint any reseller
 * can make with their own API key (`api-permissions.json` lists them and what each needs).
 * The key is stored encrypted on the module row.
 *
 * ⛔ A package with no plan code is refused, never defaulted: a default would provision
 * hosting on a plan the reseller did not choose and may not have priced (D17700).
 *
 * Installation: copy this directory to `components/modules/zinn/` in Blesta, then
 * Settings > Modules > Available > Zinn Digital > Install, and add a module row.
 *
 * @package Zinn\Blesta
 * @license GPL-2.0-or-later
 * @author  Neil Lock — CEO, Zinn Digital® Ltd
 * @link    https://zinndigital.com
 */

declare(strict_types=1);

class Zinn extends Module
{
    /** P7-231: the one product line that takes a CDN and DNS network choice at order. */
    public const NETWORK_CHOICE_LINE = 'footprint_free';

    /** P7-231: every `off_reason` the platform sends; each has a `Zinn.cdn.reason.<code>` string. */
    public const CDN_OFF_REASONS = [
        'no_plan_yet', 'customer_chose', 'partner_move', 'disconnected_account', 'preview_address',
        'hosted_edge', 'unknown', 'awaiting_domain', 'awaiting_delegation',
    ];

    public function __construct()
    {
        Loader::loadComponents($this, ['Input']);
        Language::loadLang('zinn', null, dirname(__FILE__) . DS . 'language' . DS);
        $this->loadConfig(dirname(__FILE__) . DS . 'config.json');
    }

    // ---- module rows (the platform connection) ------------------------------------------

    public function manageModule($module, array &$vars)
    {
        $this->view = new View('manage', 'default');
        $this->view->base_uri = $this->base_uri;
        $this->view->setDefaultView('components' . DS . 'modules' . DS . 'zinn' . DS);
        Loader::loadHelpers($this, ['Form', 'Html', 'Widget']);
        $this->view->set('module', $module);
        return $this->view->fetch();
    }

    public function manageAddRow(array &$vars)
    {
        $this->view = new View('add_row', 'default');
        $this->view->base_uri = $this->base_uri;
        $this->view->setDefaultView('components' . DS . 'modules' . DS . 'zinn' . DS);
        Loader::loadHelpers($this, ['Form', 'Html', 'Widget']);
        // The view's Back link needs this module's id (the CyberPanel module does the same).
        Loader::loadModels($this, ['ModuleManager']);
        $installed = $this->ModuleManager->getByClass('zinn', Configure::get('Blesta.company_id'));
        $this->view->set('module', (object) ($installed[0] ?? []));
        $this->view->set('vars', (object) $vars);
        return $this->view->fetch();
    }

    /**
     * Validate a new connection by calling the platform, then return the meta to store.
     *
     * @param array<string,mixed> $vars Posted form values.
     * @return array<int,array<string,mixed>>|null
     */
    public function addModuleRow(array &$vars)
    {
        $this->Input->setRules($this->rowRules($vars));
        if (!$this->Input->validates($vars)) {
            return null;
        }
        $problem = $this->connectionCheck((string) $vars['api_url'], (string) $vars['api_key']);
        if ($problem !== '') {
            $this->Input->setErrors(['api_key' => ['connection' => $problem]]);
            return null;
        }
        $meta = [];
        foreach (['server_name', 'api_url', 'api_key'] as $key) {
            $meta[] = [
                'key' => $key,
                'value' => trim((string) $vars[$key]),
                'encrypted' => $key === 'api_key' ? 1 : 0,
            ];
        }
        return $meta;
    }

    public function editModuleRow($module_row, array &$vars)
    {
        if (trim((string) ($vars['api_key'] ?? '')) === '') {
            $vars['api_key'] = (string) ($module_row->meta->api_key ?? '');
        }
        return $this->addModuleRow($vars);
    }

    /**
     * @param array<string,mixed> $vars Posted form values.
     * @return array<string,array<string,mixed>>
     */
    private function rowRules(array $vars): array
    {
        return [
            'server_name' => [
                'empty' => [
                    'rule' => 'isEmpty',
                    'negate' => true,
                    'message' => Language::_('Zinn.!error.server_name.empty', true),
                ],
            ],
            'api_url' => [
                'format' => [
                    'rule' => [[$this, 'validateApiUrl']],
                    'message' => Language::_('Zinn.!error.api_url.format', true),
                ],
            ],
            'api_key' => [
                'empty' => [
                    'rule' => 'isEmpty',
                    'negate' => true,
                    'message' => Language::_('Zinn.!error.api_key.empty', true),
                ],
            ],
        ];
    }

    public function validateApiUrl($url): bool
    {
        return (bool) preg_match('#^https://[a-z0-9.-]+(:[0-9]+)?(/.*)?$#i', trim((string) $url));
    }

    // ---- packages -----------------------------------------------------------------------

    public function getPackageFields($vars = null)
    {
        Loader::loadHelpers($this, ['Html']);
        $fields = new ModuleFields();
        $meta = isset($vars->meta) ? (array) $vars->meta : [];
        $defs = [
            'plan_code' => '',
            'billing_interval' => '',
            'product_line' => '',
            'stack_type' => '',
            'application' => '',
            'php_version' => '',
        ];
        foreach ($defs as $key => $default) {
            $label = $fields->label(Language::_('Zinn.package_fields.' . $key, true), 'zinn_' . $key);
            $label->attach($fields->fieldText('meta[' . $key . ']', $meta[$key] ?? $default, ['id' => 'zinn_' . $key]));
            $fields->setField($label);
        }
        // P7-231 (Q078, Q084, [A261], [A262]): the CDN and DNS network a Footprint-Free site
        // goes on, listed live by real name, "chosen for you" first and never "none". When
        // the connection cannot be read the field falls back to a typed code.
        $networks = $this->networkLists($vars);
        foreach (['cdn_vendor' => 'cdn', 'dns_vendor' => 'dns'] as $key => $kind) {
            $label = $fields->label(Language::_('Zinn.package_fields.' . $key, true), 'zinn_' . $key);
            $label->attach(
                $networks === null
                    ? $fields->fieldText('meta[' . $key . ']', $meta[$key] ?? '', ['id' => 'zinn_' . $key])
                    : $fields->fieldSelect('meta[' . $key . ']', $networks[$kind], $meta[$key] ?? '', ['id' => 'zinn_' . $key])
            );
            $fields->setField($label);
        }
        $label = $fields->label(Language::_('Zinn.package_fields.cdn_tier', true), 'zinn_cdn_tier');
        $label->attach($fields->fieldText('meta[cdn_tier]', $meta['cdn_tier'] ?? '', ['id' => 'zinn_cdn_tier']));
        $fields->setField($label);
        // P7-230: the region a new site goes to (not on Footprint-Free); empty = any region.
        $label = $fields->label(Language::_('Zinn.package_fields.region', true), 'zinn_region');
        $label->attach($fields->fieldText('meta[region]', $meta['region'] ?? '', ['id' => 'zinn_region']));
        $fields->setField($label);
        return $fields;
    }

    /**
     * P7-231: the Footprint-Free CDN and DNS networks by real name, or null when the
     * connection cannot be read.
     *
     * @param object|null $vars Blesta package form values.
     * @return array{cdn: array<string,string>, dns: array<string,string>}|null
     */
    protected function networkLists($vars): ?array
    {
        try {
            $row = $this->getModuleRow(isset($vars->module_row) ? $vars->module_row : null);
            if (!$row) {
                return null;
            }
            $client = $this->newClient((string) $row->meta->api_url, (string) $row->meta->api_key);
            $options = $client->get('/v1/sites/provider-options', ['product_line' => self::NETWORK_CHOICE_LINE]);
        } catch (Throwable $e) {
            return null;
        }
        $labels = (array) ($options['labels'] ?? []);
        $out = [];
        foreach (['cdn', 'dns'] as $kind) {
            $codes = (array) ($options[$kind]['vendors'] ?? []);
            if ($kind === 'dns') {
                foreach ((array) ($options['dns']['allowed_by_cdn'] ?? []) as $paired) {
                    $codes = array_merge($codes, (array) $paired);
                }
            }
            $out[$kind] = ['' => Language::_('Zinn.network.chosen_for_you', true)];
            foreach ($codes as $code) {
                $code = (string) $code;
                if ($code !== '' && !isset($out[$kind][$code])) {
                    $out[$kind][$code] = (string) ($labels[$code] ?? $code);
                }
            }
        }
        return $out;
    }

    public function addPackage(?array $vars = null)
    {
        $this->Input->setRules([
            'meta[plan_code]' => [
                'empty' => [
                    'rule' => 'isEmpty',
                    'negate' => true,
                    'message' => Language::_('Zinn.!error.meta[plan_code].empty', true),
                ],
            ],
        ]);
        $meta = [];
        if ($this->Input->validates($vars)) {
            foreach ((array) ($vars['meta'] ?? []) as $key => $value) {
                $meta[] = ['key' => $key, 'value' => trim((string) $value), 'encrypted' => 0];
            }
        }
        return $meta;
    }

    public function editPackage($package, ?array $vars = null)
    {
        return $this->addPackage($vars);
    }

    // ---- services -----------------------------------------------------------------------

    public function getAdminAddFields($package, $vars = null)
    {
        $fields = new ModuleFields();
        $label = $fields->label(Language::_('Zinn.service_fields.domain', true), 'zinn_domain');
        $label->attach($fields->fieldText('zinn_domain', $vars->zinn_domain ?? '', ['id' => 'zinn_domain']));
        $fields->setField($label);
        return $fields;
    }

    public function getClientAddFields($package, $vars = null)
    {
        return $this->getAdminAddFields($package, $vars);
    }

    public function validateService($package, ?array $vars = null)
    {
        $this->Input->setRules([
            'zinn_domain' => [
                'format' => [
                    'rule' => [[$this, 'validateDomain']],
                    'message' => Language::_('Zinn.!error.zinn_domain.format', true),
                ],
            ],
        ]);
        return $this->Input->validates($vars);
    }

    public function validateDomain($domain): bool
    {
        return (bool) preg_match(
            '/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/',
            self::formatDomain((string) $domain)
        );
    }

    public static function formatDomain(string $domain): string
    {
        $domain = strtolower(trim($domain));
        $domain = preg_replace('#^https?://#', '', $domain) ?? $domain;
        $domain = explode('/', $domain)[0];
        return preg_replace('/^www\./', '', $domain) ?? $domain;
    }

    public static function isSiteId(string $value): bool
    {
        return (bool) preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',
            $value
        );
    }

    /**
     * Provision hosting for an order. Returns the service fields to store, or null with the
     * reason in the Input errors (Blesta then leaves the service pending).
     *
     * @param object              $package Blesta package (meta carries the plan).
     * @param array<string,mixed> $vars    Order values.
     * @return array<int,array<string,mixed>>|null
     */
    public function addService($package, ?array $vars = null, $parent_package = null, $parent_service = null, $status = 'pending')
    {
        $vars = (array) $vars;
        $vars['zinn_domain'] = self::formatDomain((string) ($vars['zinn_domain'] ?? ''));
        if (!$this->validateService($package, $vars)) {
            return null;
        }
        if (($vars['use_module'] ?? 'true') !== 'true') {
            return $this->serviceFields($vars['zinn_domain'], '', '');
        }
        try {
            $client = $this->apiClient();
            $clientId = (int) ($vars['client_id'] ?? 0);
            $orgId = $this->clientOrg($client, $clientId);
            $subscription = $this->clientPlan($client, $package, $orgId);
            $site = $client->post(
                '/v1/sites',
                $this->sitePayload($package, $orgId, $vars['zinn_domain'], $subscription),
                'blesta-site-' . $clientId . '-' . $vars['zinn_domain']
            );
            if (empty($site['id'])) {
                throw new RuntimeException('The hosting platform did not return a site.');
            }
            return $this->serviceFields($vars['zinn_domain'], (string) $site['id'], $orgId);
        } catch (Throwable $e) {
            $this->Input->setErrors(['zinn' => ['provision' => $e->getMessage()]]);
            return null;
        }
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function serviceFields(string $domain, string $siteId, string $orgId): array
    {
        return [
            ['key' => 'zinn_domain', 'value' => $domain, 'encrypted' => 0],
            ['key' => 'zinn_site_id', 'value' => $siteId, 'encrypted' => 0],
            ['key' => 'zinn_org_id', 'value' => $orgId, 'encrypted' => 0],
        ];
    }

    /**
     * @param object $package Blesta package.
     * @return array<string,mixed>
     */
    public function sitePayload($package, string $orgId, string $domain, string $subscriptionId): array
    {
        $meta = $this->packageMeta($package);
        $payload = [
            'org_id' => $orgId,
            'product_line' => ($meta['product_line'] ?? '') !== '' ? $meta['product_line'] : 'mainstream',
            'primary_domain' => $domain,
            'name' => $domain,
            'stack_type' => ($meta['stack_type'] ?? '') !== '' ? $meta['stack_type'] : 'wordpress',
            // ⛔⛔ Without the subscription the site lands on no plan: no wholesale line, no
            // allowances, nothing an upgrade could move, and nothing reports it (D17700).
            'subscription_id' => $subscriptionId,
        ];
        foreach (['application', 'php_version'] as $optional) {
            if (($meta[$optional] ?? '') !== '') {
                $payload[$optional] = $meta[$optional];
            }
        }
        // P7-231: a network choice only on Footprint-Free (a 422 on every other line), and
        // never a tier there: that line always has its CDN (Q084).
        $networkLine = $payload['product_line'] === self::NETWORK_CHOICE_LINE;
        // P7-230: a region only off Footprint-Free, which has no region choice (Q056); empty is
        // "any region". A region with no room today is refused at order, naming those that can.
        foreach ($networkLine ? ['cdn_vendor', 'dns_vendor'] : ['cdn_tier', 'region'] as $optional) {
            if (($meta[$optional] ?? '') !== '') {
                $payload[$optional] = $optional !== 'cdn_vendor' && $optional !== 'dns_vendor' ? strtolower($meta[$optional]) : $meta[$optional];
            }
        }
        return $payload;
    }

    /**
     * @param object $package Blesta package.
     * @return array<string,string>
     */
    private function packageMeta($package): array
    {
        $out = [];
        foreach ((array) ($package->meta ?? []) as $key => $value) {
            $out[(string) $key] = trim((string) $value);
        }
        return $out;
    }

    /**
     * @param object $package Blesta package.
     */
    private function clientPlan(ZinnBlestaClient $client, $package, string $orgId): string
    {
        $meta = $this->packageMeta($package);
        $planCode = $meta['plan_code'] ?? '';
        if ($planCode === '') {
            throw new RuntimeException(
                'This package has no Zinn plan code, so the order was not provisioned. Set '
                . '"Plan code" on the package to one of the plans from GET /v1/reseller/prices. '
                . 'Provisioning without it would create hosting that carries no plan: you would '
                . 'not be invoiced for it and the client would get no allowances.'
            );
        }
        $interval = ($meta['billing_interval'] ?? '') !== '' ? $meta['billing_interval'] : 'monthly';
        $plan = $client->post(
            '/v1/reseller/clients/' . rawurlencode($orgId) . '/plan',
            ['plan_code' => $planCode, 'interval' => $interval],
            'blesta-plan-' . $orgId . '-' . $planCode
        );
        $subscriptionId = trim((string) ($plan['subscription_id'] ?? ''));
        if ($subscriptionId === '') {
            throw new RuntimeException(
                'The hosting platform did not return a subscription for plan "' . $planCode
                . '", so nothing was provisioned.'
            );
        }
        return $subscriptionId;
    }

    private function clientOrg(ZinnBlestaClient $client, int $clientId): string
    {
        $existing = $this->clientOrgFromServices($clientId);
        if ($existing !== '') {
            return $existing;
        }
        $name = $this->clientDisplayName($clientId);
        $org = $client->post('/v1/orgs', ['type' => 'customer', 'name' => $name], 'blesta-org-' . $clientId);
        if (empty($org['id'])) {
            throw new RuntimeException('The hosting platform did not return a client account.');
        }
        return (string) $org['id'];
    }

    /**
     * The organisation an earlier service of this client already created, so a second order
     * never makes a second organisation.
     */
    protected function clientOrgFromServices(int $clientId): string
    {
        Loader::loadModels($this, ['Services']);
        foreach ((array) $this->Services->getList($clientId, 'all') as $service) {
            $full = $this->Services->get($service->id);
            foreach ((array) ($full->fields ?? []) as $field) {
                if ($field->key === 'zinn_org_id' && trim((string) $field->value) !== '') {
                    return trim((string) $field->value);
                }
            }
        }
        return '';
    }

    /**
     * The billing client's own details for a sign-on (just-in-time sign-in, PLAN-P7B r108).
     *
     * The platform creates the client's account from this email the first time they open their
     * panel, when nobody is in the client account yet; it sends no email. Reused afterwards.
     *
     * @return array<string,string>
     */
    protected function ssoClientBody(int $clientId): array
    {
        if ($clientId <= 0) {
            return [];
        }
        Loader::loadModels($this, ['Clients']);
        $client = $this->Clients->get($clientId, false);
        $email = trim((string) ($client->email ?? ''));
        if ($email === '') {
            return [];
        }
        $name = trim(((string) ($client->first_name ?? '')) . ' ' . ((string) ($client->last_name ?? '')));
        return ['client_email' => $email, 'client_name' => $name];
    }

    protected function clientDisplayName(int $clientId): string
    {
        Loader::loadModels($this, ['Clients']);
        $client = $this->Clients->get($clientId, false);
        $name = trim((string) ($client->company ?? ''));
        if ($name === '') {
            $name = trim(($client->first_name ?? '') . ' ' . ($client->last_name ?? ''));
        }
        return $name !== '' ? $name : (string) ($client->email ?? 'Client');
    }

    public function suspendService($package, $service, $parent_package = null, $parent_service = null)
    {
        try {
            $site = $this->requireSiteId($service);
            $this->apiClient()->post(
                '/v1/reseller/services/' . rawurlencode($site) . '/suspend',
                ['reason' => 'Blesta service #' . ($service->id ?? '')]
            );
        } catch (Throwable $e) {
            $this->Input->setErrors(['zinn' => ['suspend' => $e->getMessage()]]);
        }
        return null;
    }

    public function unsuspendService($package, $service, $parent_package = null, $parent_service = null)
    {
        try {
            $site = $this->requireSiteId($service);
            $this->apiClient()->post('/v1/reseller/services/' . rawurlencode($site) . '/unsuspend', []);
        } catch (Throwable $e) {
            $this->Input->setErrors(['zinn' => ['unsuspend' => $e->getMessage()]]);
        }
        return null;
    }

    /**
     * Cancel = delete the site, confirmed by its domain as read back from the platform.
     */
    public function cancelService($package, $service, $parent_package = null, $parent_service = null)
    {
        try {
            $site = $this->requireSiteId($service);
            $client = $this->apiClient();
            try {
                $row = $client->get('/v1/reseller/services/' . rawurlencode($site), []);
            } catch (Throwable $e) {
                if ((int) $e->getCode() === 404) {
                    return null; // already gone
                }
                throw $e;
            }
            $domain = trim((string) ($row['primary_domain'] ?? ''));
            if ($domain === '') {
                throw new RuntimeException(
                    'The hosting platform did not report this account\'s domain, so the deletion '
                    . 'could not be confirmed. Nothing has been changed.'
                );
            }
            $client->delete('/v1/sites/' . rawurlencode($site), ['confirm_domain' => $domain]);
        } catch (Throwable $e) {
            $this->Input->setErrors(['zinn' => ['cancel' => $e->getMessage()]]);
        }
        return null;
    }

    private function requireSiteId($service): string
    {
        $value = '';
        foreach ((array) ($service->fields ?? []) as $field) {
            if ($field->key === 'zinn_site_id') {
                $value = trim((string) $field->value);
            }
        }
        if (!self::isSiteId($value)) {
            throw new RuntimeException('This service has no Zinn site recorded against it. Create the account first.');
        }
        return $value;
    }

    public function getServiceName($service)
    {
        foreach ((array) ($service->fields ?? []) as $field) {
            if ($field->key === 'zinn_domain') {
                return $field->value;
            }
        }
        return null;
    }

    public function getPackageServiceName($package, ?array $vars = null)
    {
        return isset($vars['zinn_domain']) ? self::formatDomain((string) $vars['zinn_domain']) : null;
    }

    public function getAdminServiceInfo($service, $package)
    {
        $this->view = new View('admin_service_info', 'default');
        $this->view->base_uri = $this->base_uri;
        $this->view->setDefaultView('components' . DS . 'modules' . DS . 'zinn' . DS);
        Loader::loadHelpers($this, ['Form', 'Html']);
        $fields = $this->serviceFieldsToObject($service->fields);
        $this->view->set('service_fields', $fields);
        $this->view->set('cdn', $this->cdnLabel((string) ($fields->zinn_site_id ?? '')));
        return $this->view->fetch();
    }

    /**
     * P7-231 (Q079): "On" or "Off: <why>" in the reader's language, or '' (row hidden) when
     * there is no site or the state cannot be read: a failed read never shows as "Off".
     */
    public function cdnLabel(string $siteId): string
    {
        if (!self::isSiteId($siteId)) {
            return '';
        }
        try {
            $row = $this->apiClient()->get('/v1/sites/' . rawurlencode($siteId) . '/cdn');
        } catch (Throwable $e) {
            return '';
        }
        if (!empty($row['enabled'])) {
            return Language::_('Zinn.cdn.on', true);
        }
        $reason = (string) ($row['off_reason'] ?? '');
        if (!in_array($reason, self::CDN_OFF_REASONS, true)) {
            $reason = 'unknown';
        }
        return Language::_('Zinn.cdn.off', true) . ': ' . Language::_('Zinn.cdn.reason.' . $reason, true);
    }

    public function getClientServiceInfo($service, $package)
    {
        return $this->getAdminServiceInfo($service, $package);
    }

    // ---- admin: region and move (P7-230) ------------------------------------------------

    public function getAdminTabs($package)
    {
        return ['tabRegion' => Language::_('Zinn.tab_region', true)];
    }

    /**
     * P7-230: where the site runs, a move in flight, and a "Move to" picker with what the move
     * costs stated beside it (Q055 [A208]: the first move of a site in 12 months is free, then
     * the move fee goes on the reseller's Zinn statement; the client is never charged by us).
     * Posting `region` starts the move; the engine checks the city, the free move and the payer
     * again and refuses in words.
     */
    public function tabRegion($package, $service, ?array $get = null, ?array $post = null, ?array $files = null)
    {
        $this->view = new View('tab_region', 'default');
        $this->view->base_uri = $this->base_uri;
        $this->view->setDefaultView('components' . DS . 'modules' . DS . 'zinn' . DS);
        Loader::loadHelpers($this, ['Form', 'Html']);
        $vars = ['service_id' => $service->id ?? 0, 'client_id' => $service->client_id ?? 0, 'current' => '', 'targets' => [], 'fee' => '',
            'blocked' => '', 'moving_to' => '', 'started' => false];
        $state = null;
        try {
            $site = $this->requireSiteId($service);
            $client = $this->apiClient();
            $path = '/v1/sites/' . rawurlencode($site) . '/region-move';
            $state = $client->get($path);
            if (trim((string) ($post['region'] ?? '')) !== '') {
                $client->post($path, ['region' => self::regionMoveTarget($state, (string) $post['region'])],
                    self::regionMoveKey($site, $state, (string) $post['region']));
                $vars['started'] = true;
                $state = $client->get($path);
            }
            $names = $this->regionNames($client);
            $current = strtolower((string) ($state['current_region'] ?? ''));
            $vars['current'] = $names[$current] ?? $current;
            $vars['blocked'] = self::regionMoveBlocked($state);
            $vars['targets'] = $vars['blocked'] === '' ? self::regionMoveTargets($state, $names) : [];
            $vars['fee'] = self::regionMoveFeeLine((array) ($state['fee'] ?? []));
            $moving = strtolower((string) ($state['active_move']['target_region'] ?? ''));
            $vars['moving_to'] = $moving === '' ? '' : ($names[$moving] ?? $moving);
        } catch (Throwable $e) {
            // Blesta shows these errors above the tab, in the admin's language: a failed read, or a
            // move refused after the state was read (the platform's reason is English).
            $this->Input->setErrors(['zinn' => ['region' => Language::_(
                $state === null ? 'Zinn.region.load_failed' : 'Zinn.region.unavailable',
                true
            )]]);
        }
        foreach ($vars as $key => $value) {
            $this->view->set($key, $value);
        }
        return $this->view->fetch();
    }

    /**
     * The region a post names, checked against the cities that can take the site now: a
     * stale or forged pick is refused before any write.
     *
     * @param array<string,mixed> $state `GET /v1/sites/{id}/region-move`.
     */
    public static function regionMoveTarget(array $state, string $region): string
    {
        $blocked = self::regionMoveBlocked($state);
        if ($blocked !== '') {
            throw new RuntimeException($blocked);
        }
        $region = strtolower(trim($region));
        if (!array_key_exists($region, self::regionMoveTargets($state, []))) {
            throw new RuntimeException(Language::_('Zinn.region.unavailable', true));
        }
        return $region;
    }

    /**
     * ⛔ Names the site, both cities and the hour: a double click (or a retried post) cannot
     * start or bill a second move; a deliberate move later is a new key.
     *
     * @param array<string,mixed> $state `GET /v1/sites/{id}/region-move`.
     */
    public static function regionMoveKey(string $site, array $state, string $region): string
    {
        return 'blesta-region-move-' . $site . '-' . strtolower((string) ($state['current_region'] ?? ''))
            . '-' . strtolower(trim($region)) . '-' . gmdate('YmdH');
    }

    /**
     * Why a move cannot start now, in the reader's language; '' when it can.
     *
     * @param array<string,mixed> $state `GET /v1/sites/{id}/region-move`.
     */
    public static function regionMoveBlocked(array $state): string
    {
        $reason = (string) ($state['blocked_reason'] ?? '');
        if ($reason === '') {
            return '';
        }
        $known = ['no_region_choice', 'move_in_progress', 'not_offered'];
        return Language::_('Zinn.region.blocked.' . (in_array($reason, $known, true) ? $reason : 'other'), true);
    }

    /**
     * The cities this site can move to now, code => label.
     *
     * @param array<string,mixed>  $state `GET /v1/sites/{id}/region-move`.
     * @param array<string,string> $names code => label.
     * @return array<string,string>
     */
    public static function regionMoveTargets(array $state, array $names): array
    {
        $out = [];
        foreach ((array) ($state['regions'] ?? []) as $row) {
            $code = strtolower(trim((string) ($row['code'] ?? '')));
            if ($code === '' || empty($row['available'])) {
                continue;
            }
            $country = strtoupper(trim((string) ($row['country'] ?? '')));
            $out[$code] = $names[$code] ?? ($country !== '' ? $code . ' (' . $country . ')' : $code);
        }
        return $out;
    }

    /**
     * What the NEXT move costs, BEFORE the click: free, or the amount added to the reseller's
     * statement (the client is not charged).
     *
     * @param array<string,mixed> $fee `fee` from `GET /v1/sites/{id}/region-move`.
     */
    public static function regionMoveFeeLine(array $fee): string
    {
        if (!empty($fee['free'])) {
            return Language::_('Zinn.region.fee.free', true);
        }
        $amount = $fee['reseller_amount_minor'] ?? null;
        $currency = strtoupper((string) ($fee['reseller_currency'] ?? ''));
        if (is_int($amount) && $currency !== '') {
            return Language::_('Zinn.region.fee.reseller', true, self::minor($amount, $currency));
        }
        return Language::_('Zinn.region.fee.reseller_unpriced', true);
    }

    /**
     * Integer minor units as "12.50 USD" (no float: money is never a float).
     */
    public static function minor(int $minor, string $currency): string
    {
        $zero = ['JPY', 'KRW', 'VND', 'CLP', 'ISK', 'HUF', 'TWD', 'UGX', 'XAF', 'XOF'];
        $currency = strtoupper($currency);
        if (in_array($currency, $zero, true)) {
            return $minor . ' ' . $currency;
        }
        $sign = $minor < 0 ? '-' : '';
        $abs = abs($minor);
        return $sign . intdiv($abs, 100) . '.' . str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT) . ' ' . $currency;
    }

    /**
     * City names for region codes; a failed read falls back to the codes (a label is not
     * worth refusing a page for).
     *
     * @return array<string,string>
     */
    protected function regionNames(ZinnBlestaClient $client): array
    {
        try {
            $rows = $client->get('/v1/catalog/app/regions');
        } catch (Throwable $e) {
            return [];
        }
        $out = [];
        foreach ((array) ($rows['data'] ?? []) as $row) {
            $code = strtolower(trim((string) ($row['code'] ?? '')));
            if ($code === '') {
                continue;
            }
            $city = trim((string) ($row['city'] ?? '')) ?: $code;
            $country = strtoupper(trim((string) ($row['country'] ?? '')));
            $out[$code] = $country !== '' ? $city . ' (' . $country . ')' : $city;
        }
        return $out;
    }

    // ---- client area: open the panel ----------------------------------------------------

    public function getClientTabs($package)
    {
        return ['tabClientPanel' => ['name' => Language::_('Zinn.tab_panel', true), 'icon' => 'fas fa-external-link-alt']];
    }

    public function tabClientPanel($package, $service, ?array $get = null, ?array $post = null, ?array $files = null)
    {
        $this->view = new View('tab_client_panel', 'default');
        $this->view->base_uri = $this->base_uri;
        $this->view->setDefaultView('components' . DS . 'modules' . DS . 'zinn' . DS);
        Loader::loadHelpers($this, ['Form', 'Html']);
        $url = '';
        // Blesta drops _csrf_token from $post after checking it, so the button carries its own
        // field: a bare form arrived as [] and the click did nothing (r107 live walk).
        if (!empty($post['zinn_sso'])) {
            try {
                $site = $this->requireSiteId($service);
                $response = $this->apiClient()->post(
                    '/v1/reseller/services/' . rawurlencode($site) . '/sso',
                    $this->ssoClientBody((int) ($service->client_id ?? 0))
                );
                $url = (string) ($response['url'] ?? '');
            } catch (Throwable $e) {
                // Blesta shows these errors above the tab. The platform's own reason (e.g. the
                // client account has no sign-in yet) is English and for the reseller, not the
                // client, so the client reads a sentence in their own language (r107 live walk).
                $this->Input->setErrors(['zinn' => ['sso' => Language::_('Zinn.tab_panel.unavailable', true)]]);
            }
        }
        $this->view->set('panel_url', $url);
        $this->view->set('service_id', $service->id ?? 0);
        return $this->view->fetch();
    }

    // ---- connection ---------------------------------------------------------------------

    /**
     * What `api-permissions.json` says the key needs, or null when the file is missing.
     *
     * @return array<int,string>|null
     */
    public static function neededPermissions(string $file = ''): ?array
    {
        $file = $file !== '' ? $file : dirname(__FILE__) . '/api-permissions.json';
        $raw = is_file($file) ? file_get_contents($file) : false;
        $decoded = $raw === false ? null : json_decode($raw, true);
        if (!is_array($decoded) || !isset($decoded['calls'])) {
            return null;
        }
        $needed = [];
        foreach ((array) $decoded['calls'] as $call) {
            foreach ((array) ($call['needs'] ?? []) as $scope) {
                $needed[(string) $scope] = true;
            }
        }
        $list = array_keys($needed);
        sort($list);
        return $list;
    }

    /**
     * @param array<string,mixed> $program The reseller programme.
     * @param array<string,mixed> $key     The current API key.
     * @param array<int,string>|null $needed Permissions the module uses.
     */
    public static function connectionProblem(array $program, array $key, ?array $needed): string
    {
        $problems = [];
        if (empty($program['can_sell'])) {
            $status = (string) ($program['status'] ?? '');
            $problems[] = 'Your reseller programme is "' . $status . '", so it cannot sell yet.'
                . ($status === 'suspended' ? ' Contact Zinn support.' : '');
        }
        // P7-212: an active programme with no reseller plan has `can_sell` true, and its first
        // order is refused "This organization has no hosting plan". Absent (older API): not judged.
        if (($program['has_hosting_plan'] ?? null) === false) {
            $problems[] = 'You have no reseller plan yet, so your first order will be refused'
                . ' ("This organization has no hosting plan"). Choose a reseller plan in your Zinn'
                . ' dashboard, then test again.';
        }
        if ($needed === null) {
            $problems[] = 'The module\'s permission list (api-permissions.json) is missing from its folder,'
                . ' so the key\'s permissions could not be checked. Re-upload the module.';
        } else {
            $missing = array_values(array_diff($needed, array_map('strval', (array) ($key['scopes'] ?? []))));
            if ($missing !== []) {
                $problems[] = 'This API key is missing ' . count($missing) . ' permission'
                    . (count($missing) === 1 ? '' : 's') . ' the module uses: ' . implode(', ', $missing)
                    . '. Create a key that has them in your Zinn dashboard (Settings, API keys).';
            }
        }
        return $problems === [] ? '' : 'Connected, but orders will fail. ' . implode(' ', $problems);
    }

    private function connectionCheck(string $url, string $key): string
    {
        try {
            $client = $this->newClient($url, $key);
            return self::connectionProblem(
                $client->get('/v1/reseller/program'),
                $client->get('/v1/api-keys/current'),
                self::neededPermissions()
            );
        } catch (Throwable $e) {
            return $e->getMessage();
        }
    }

    protected function newClient(string $url, string $key): ZinnBlestaClient
    {
        require_once dirname(__FILE__) . '/lib/ZinnBlestaClient.php';
        return new ZinnBlestaClient($url, $key);
    }

    private function apiClient(): ZinnBlestaClient
    {
        $row = $this->getModuleRow();
        if (!$row) {
            throw new RuntimeException(Language::_('Zinn.!error.module_row.missing', true));
        }
        return $this->newClient((string) $row->meta->api_url, (string) $row->meta->api_key);
    }
}
