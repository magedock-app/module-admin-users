<?php
declare(strict_types=1);

namespace MageDock\AdminUsers\Model;

use MageDock\Core\Api\ExtensionInterface;
use MageDock\Core\Model\Grid\GridQuery;
use Magento\Framework\AuthorizationInterface;

/**
 * What MageDock_AdminUsers adds to the app: System > Permissions.
 */
class Extension implements ExtensionInterface
{
    public function __construct(private readonly AuthorizationInterface $authorization)
    {
    }

    public function getCode(): string
    {
        return 'admin_users';
    }

    public function getModuleName(): string
    {
        return 'MageDock_AdminUsers';
    }

    public function getProtocol(): int
    {
        return 1;
    }

    public function isAvailable(): bool
    {
        return true;
    }

    public function getDefinition(): array
    {
        $menu = [];
        $group = ['section' => 'system', 'group' => 'groupPermissions', 'group_title' => 'Permissions'];
        if ($this->authorization->isAllowed('Magento_User::acl_users')) {
            $menu[] = $group + ['id' => 'admin_users', 'admin_menu_id' => 'Magento_User::system_acl_users', 'title' => 'All Users',
                'icon' => ['ios' => 'person.badge.key', 'android' => 'manage_accounts'], 'screen' => 'admin_users.grid'];
        }
        if ($this->authorization->isAllowed('Magento_User::locks')) {
            $menu[] = $group + ['id' => 'admin_users_locked', 'admin_menu_id' => 'Magento_User::system_acl_locks', 'title' => 'Locked Users',
                'icon' => ['ios' => 'lock.shield', 'android' => 'lock_person'], 'screen' => 'admin_users.locked'];
        }
        if ($this->authorization->isAllowed('Magento_User::acl_roles')) {
            $menu[] = $group + ['id' => 'admin_roles', 'admin_menu_id' => 'Magento_User::system_acl_roles', 'title' => 'User Roles',
                'icon' => ['ios' => 'person.3.sequence', 'android' => 'admin_panel_settings'], 'screen' => 'admin_roles.grid'];
        }

        $acl = 'MageDock_AdminUsers::permissions';
        return [
            'title' => 'Permissions',
            'menu' => $menu,
            'screens' => [
                'admin_users.grid' => [
                    'type' => 'grid', 'title' => 'Users', 'load' => 'admin_users.list',
                    'item_screen' => 'admin_users.form', 'item_param' => 'userId',
                    'buttons' => [['id' => 'add', 'label' => 'Add New User', 'screen' => 'admin_users.form', 'params' => ['userId' => 0], 'endpoint' => 'admin_users.save', 'primary' => true]],
                ],
                'admin_users.form' => [
                    'type' => 'form', 'load' => 'admin_users.get',
                    // Forms with "identity_check": true ask for "Your Password" and send it as currentPassword.
                    'actions' => ['save' => 'admin_users.save', 'delete' => 'admin_users.delete'],
                    'delete_confirm' => 'Are you sure you want to do this?',
                ],
                'admin_users.locked' => [
                    'type' => 'grid', 'title' => 'Locked Users', 'load' => 'admin_users.locked', 'selectable' => true,
                    'mass_actions' => [['id' => 'unlock', 'label' => 'Unlock', 'endpoint' => 'admin_users.unlock', 'ids_param' => 'ids']],
                ],
                'admin_roles.grid' => [
                    'type' => 'grid', 'title' => 'Roles', 'load' => 'admin_roles.list',
                    'item_screen' => 'admin_roles.form', 'item_param' => 'roleId',
                    'buttons' => [['id' => 'add', 'label' => 'Add New Role', 'screen' => 'admin_roles.form', 'params' => ['roleId' => 0], 'endpoint' => 'admin_roles.save', 'primary' => true]],
                ],
                'admin_roles.form' => [
                    'type' => 'form', 'load' => 'admin_roles.get',
                    'actions' => ['save' => 'admin_roles.save', 'delete' => 'admin_roles.delete'],
                    'delete_confirm' => 'Are you sure you want to do this?',
                ],
            ],
            'endpoints' => [
                'admin_users.list' => ['method' => 'GET', 'path' => '/V1/magedock/admin-users', 'query' => GridQuery::PARAMS, 'acl' => $acl],
                'admin_users.get' => ['method' => 'GET', 'path' => '/V1/magedock/admin-users/:userId', 'acl' => $acl],
                'admin_users.save' => ['method' => 'PUT', 'path' => '/V1/magedock/admin-users/save', 'body' => ['userId', 'values', 'currentPassword'], 'acl' => $acl],
                'admin_users.delete' => ['method' => 'POST', 'path' => '/V1/magedock/admin-users/delete', 'body' => ['userId', 'currentPassword'], 'acl' => $acl],
                'admin_users.locked' => ['method' => 'GET', 'path' => '/V1/magedock/admin-users/locked', 'acl' => $acl],
                'admin_users.unlock' => ['method' => 'POST', 'path' => '/V1/magedock/admin-users/unlock', 'body' => ['ids'], 'acl' => $acl],
                'admin_roles.list' => ['method' => 'GET', 'path' => '/V1/magedock/admin-roles', 'acl' => $acl],
                'admin_roles.get' => ['method' => 'GET', 'path' => '/V1/magedock/admin-roles/:roleId', 'acl' => $acl],
                'admin_roles.save' => ['method' => 'PUT', 'path' => '/V1/magedock/admin-roles/save', 'body' => ['roleId', 'values', 'currentPassword'], 'acl' => $acl],
                'admin_roles.delete' => ['method' => 'POST', 'path' => '/V1/magedock/admin-roles/delete', 'body' => ['roleId', 'currentPassword'], 'acl' => $acl],
            ],
        ];
    }
}
