<?php
declare(strict_types=1);

namespace MageDock\AdminUsers\Api;

use MageDock\Core\Api\Data\ResultInterface;

/**
 * System > Permissions > All Users and Locked Users.
 *
 * Writes need the caller's own admin password ("Your Password" in the admin) when the token
 * belongs to an admin user. Integration tokens have no password; their ACL decides.
 *
 * @api
 */
interface UserManagementInterface
{
    /**
     * @param int $page
     * @param int $pageSize
     * @param string $sort
     * @param string $dir
     * @param string $search
     * @param string $filters
     * @return \MageDock\Core\Api\Data\ResultInterface
     */
    public function getList(int $page = 1, int $pageSize = 20, string $sort = '', string $dir = '', string $search = '', string $filters = ''): ResultInterface;

    /**
     * The user form; 0 = a new user.
     *
     * @param int $userId
     * @return \MageDock\Core\Api\Data\ResultInterface
     */
    public function get(int $userId): ResultInterface;

    /**
     * Create (userId 0) or update a user.
     *
     * @param int $userId
     * @param mixed $values username, firstname, lastname, email, password, password_confirmation, interface_locale, is_active, role_id
     * @param string $currentPassword the caller's own password (admin tokens)
     * @return \MageDock\Core\Api\Data\ResultInterface
     */
    public function save(int $userId, $values, string $currentPassword = ''): ResultInterface;

    /**
     * @param int $userId
     * @param string $currentPassword
     * @return \MageDock\Core\Api\Data\ResultInterface
     */
    public function delete(int $userId, string $currentPassword = ''): ResultInterface;

    /**
     * Locked Users grid.
     *
     * @return \MageDock\Core\Api\Data\ResultInterface
     */
    public function getLocked(): ResultInterface;

    /**
     * @param int[] $ids user ids
     * @return \MageDock\Core\Api\Data\ResultInterface
     */
    public function unlock(array $ids): ResultInterface;
}
