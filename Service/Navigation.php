<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service;

use Magento\Framework\Phrase;

/**
 * Sections of the single sign-on admin pages, in the order of their side navigation.
 */
readonly class Navigation
{
    /**
     * Get the groups of the navigation and their items.
     *
     * Each item names its route path, its ACL resource and the controller that makes it active.
     *
     * @return array<int,array{label:Phrase,items:array<int,array{label:Phrase,path:string,params:array<string,mixed>,resource:string,controller:string|null}>}>
     */
    public function getGroups(): array
    {
        return [
            [
                'label' => __('Setup'),
                'items' => [
                    $this->item(__('Identity Providers'), 'provider', 'Visus_AdminSsoLogin::provider'),
                    $this->item(__('Domains'), 'domain', 'Visus_AdminSsoLogin::domain'),
                    $this->item(__('Service Provider Keys'), 'spkey', 'Visus_AdminSsoLogin::sp_key'),
                    $this->item(__('API Tokens'), 'apitokens', 'Visus_AdminSsoLogin::api_token_view'),
                ],
            ],
            [
                'label' => __('Logs'),
                'items' => [
                    $this->item(__('Login Log'), 'loginlog', 'Visus_AdminSsoLogin::login_log'),
                    $this->item(__('Provider Changes'), 'providerlog', 'Visus_AdminSsoLogin::provider_log'),
                    $this->item(__('Domain Changes'), 'domainlog', 'Visus_AdminSsoLogin::domain_log'),
                    $this->item(__('Service Provider Key Changes'), 'spkeylog', 'Visus_AdminSsoLogin::sp_key_log'),
                ],
            ],
            [
                'label' => __('Configuration'),
                'items' => [
                    [
                        'label' => __('Settings'),
                        'path' => 'adminhtml/system_config/edit',
                        'params' => ['section' => 'admin', '_fragment' => 'admin_visus_sso-link'],
                        'resource' => 'Magento_Config::config_admin',
                        'controller' => null,
                    ],
                ],
            ],
        ];
    }

    /**
     * Build the item of the grid of a controller of the module.
     *
     * @param Phrase $label
     * @param string $controller
     * @param string $resource
     * @return array{label:Phrase,path:string,params:array<string,mixed>,resource:string,controller:string}
     */
    private function item(Phrase $label, string $controller, string $resource): array
    {
        return [
            'label' => $label,
            'path' => 'visus_sso/' . $controller . '/index',
            'params' => [],
            'resource' => $resource,
            'controller' => $controller,
        ];
    }
}
