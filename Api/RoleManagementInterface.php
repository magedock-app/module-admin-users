<?php
declare(strict_types=1);

namespace MageDock\AdminUsers\Api;

use MageDock\Core\Api\Data\ResultInterface;

/**
 * System > Permissions > User Roles.
 *
 * @api
 */
interface RoleManagementInterface
{
    /**
     * @return \MageDock\Core\Api\Data\ResultInterface
     */
    public function getList(): ResultInterface;

    /**
     * The role form with the resource tree; 0 = a new role.
     *
     * @param int $roleId
     * @return \MageDock\Core\Api\Data\ResultInterface
     */
    public function get(int $roleId): ResultInterface;

    /**
     * @param int $roleId 0 = new
     * @param mixed $values role_name, all_resources (bool), resources (string[])
     * @param string $currentPassword
     * @return \MageDock\Core\Api\Data\ResultInterface
     */
    public function save(int $roleId, $values, string $currentPassword = ''): ResultInterface;

    /**
     * @param int $roleId
     * @param string $currentPassword
     * @return \MageDock\Core\Api\Data\ResultInterface
     */
    public function delete(int $roleId, string $currentPassword = ''): ResultInterface;
}
