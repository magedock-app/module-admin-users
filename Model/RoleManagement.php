<?php
declare(strict_types=1);

namespace MageDock\AdminUsers\Model;

use MageDock\AdminUsers\Api\RoleManagementInterface;
use MageDock\Core\Api\Data\ResultInterface;
use MageDock\Core\Model\Grid\GridBuilder;
use MageDock\Core\Model\Grid\GridQuery;
use MageDock\Core\Model\Result;
use Magento\Authorization\Model\Acl\AclRetriever;
use Magento\Authorization\Model\Acl\Role\Group as RoleGroup;
use Magento\Authorization\Model\ResourceModel\Role\CollectionFactory as RoleCollectionFactory;
use Magento\Authorization\Model\RoleFactory;
use Magento\Authorization\Model\RulesFactory;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\Acl\AclResource\ProviderInterface as AclProvider;
use Magento\Framework\Acl\RootResource;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Filter\FilterManager;
use Magento\User\Model\ResourceModel\User\CollectionFactory as UserCollectionFactory;

/**
 * Same steps as Magento_User's Role controllers (SaveRole, Delete).
 */
class RoleManagement implements RoleManagementInterface
{
    public function __construct(
        private readonly Identity $identity,
        private readonly RoleFactory $roleFactory,
        private readonly RoleCollectionFactory $roleCollectionFactory,
        private readonly RulesFactory $rulesFactory,
        private readonly AclRetriever $aclRetriever,
        private readonly AclProvider $aclProvider,
        private readonly RootResource $rootResource,
        private readonly UserCollectionFactory $userCollectionFactory,
        private readonly FilterManager $filterManager,
        private readonly GridBuilder $gridBuilder
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getList(): ResultInterface
    {
        $this->identity->require('Magento_User::acl_roles');
        $rows = [];
        foreach ($this->roleCollectionFactory->create()->setRolesFilter() as $role) {
            $rows[] = [
                'id' => (int) $role->getId(),
                'role_id' => (int) $role->getId(),
                'role_name' => (string) $role->getRoleName(),
                'users' => count($role->getRoleUsers()),
            ];
        }
        return new Result($this->gridBuilder->fromRows($rows, [
            'role_id' => ['label' => 'ID', 'type' => 'number'],
            'role_name' => ['label' => 'Role', 'type' => 'text', 'search' => true],
            'users' => ['label' => 'Users', 'type' => 'number', 'filter' => false],
        ], new GridQuery(1, GridQuery::MAX_PAGE_SIZE)));
    }

    /**
     * @inheritdoc
     */
    public function get(int $roleId): ResultInterface
    {
        $this->identity->require('Magento_User::acl_roles');
        $role = $this->loadRole($roleId, true);
        $allowed = $role->getId() ? $this->aclRetriever->getAllowedResourcesByRole((int) $role->getId()) : [];
        $all = in_array($this->rootResource->getId(), $allowed, true);

        $users = [];
        if ($role->getId() && $role->getRoleUsers()) {
            foreach ($this->userCollectionFactory->create()->addFieldToFilter('main_table.user_id', ['in' => $role->getRoleUsers()]) as $user) {
                $users[] = ['id' => (int) $user->getId(), 'label' => $user->getUsername()];
            }
        }

        return new Result([
            'id' => (int) $role->getId(),
            'label' => $role->getId() ? (string) $role->getRoleName() : 'New Role',
            'identity_check' => $this->identity->needsPassword(),
            'can_delete' => $role->getId() && !$this->isOwnRole((int) $role->getId()),
            'groups' => [
                ['id' => 'info', 'label' => 'Role Information', 'groups' => [], 'fields' => [
                    ['id' => 'role_name', 'label' => 'Role Name', 'type' => 'text', 'value' => $role->getRoleName(), 'required' => true],
                ]],
                ['id' => 'resources', 'label' => 'Role Resources', 'groups' => [], 'fields' => [
                    ['id' => 'all_resources', 'label' => 'Resource Access', 'type' => 'select', 'value' => $all ? '1' : '0',
                     'options' => [['value' => '0', 'label' => 'Custom'], ['value' => '1', 'label' => 'All']]],
                    ['id' => 'resources', 'label' => 'Resources', 'type' => 'tree', 'value' => $all ? [] : array_values($allowed),
                     'options' => $this->tree(), 'depends' => [['field' => 'all_resources', 'values' => ['0'], 'negative' => false]]],
                ]],
                ['id' => 'users', 'label' => 'Role Users', 'groups' => [], 'fields' => [
                    ['id' => 'role_users', 'label' => 'Users', 'type' => 'label', 'value' => implode(', ', array_column($users, 'label')) ?: null,
                     'comment' => 'Assign users to this role on the user\'s own page.'],
                ]],
            ],
        ]);
    }

    /**
     * @inheritdoc
     */
    public function save(int $roleId, $values, string $currentPassword = ''): ResultInterface
    {
        $this->identity->require('Magento_User::acl_roles');
        if (!is_array($values)) {
            throw new InputException(__('"values" must be an object.'));
        }
        $role = $this->loadRole($roleId, true);
        $name = trim($this->filterManager->removeTags((string) ($values['role_name'] ?? $role->getRoleName())));
        if ($name === '') {
            throw new InputException(__('"%1" is required. Enter and try again.', 'Role Name'));
        }
        $resources = null;
        if (!empty($values['all_resources'])) {
            $resources = [$this->rootResource->getId()];
        } elseif (array_key_exists('resources', $values)) {
            $resources = array_values(array_filter((array) $values['resources'], 'is_string'));
        }
        $this->identity->verify($currentPassword);

        $role->setName($name)
            ->setPid(0)
            ->setRoleType(RoleGroup::ROLE_TYPE)
            ->setUserType(UserContextInterface::USER_TYPE_ADMIN)
            ->save();
        if ($resources !== null || !$roleId) {
            $this->rulesFactory->create()->setRoleId($role->getId())->setResources($resources ?? [])->saveRel();
        }
        return new Result(['message' => (string) __('You saved the role.'), 'id' => (int) $role->getId()]);
    }

    /**
     * @inheritdoc
     */
    public function delete(int $roleId, string $currentPassword = ''): ResultInterface
    {
        $this->identity->require('Magento_User::acl_roles');
        if ($this->isOwnRole($roleId)) {
            throw new LocalizedException(__('You cannot delete self-assigned roles.'));
        }
        $role = $this->loadRole($roleId, false);
        $this->identity->verify($currentPassword);
        $role->delete();
        return new Result(['message' => (string) __('You deleted the role.'), 'count' => 1]);
    }

    private function loadRole(int $roleId, bool $allowNew)
    {
        $role = $this->roleFactory->create();
        if (!$roleId && $allowNew) {
            return $role;
        }
        $role->load($roleId);
        if (!$role->getId() || $role->getRoleType() !== RoleGroup::ROLE_TYPE) {
            throw new NoSuchEntityException(__('This role no longer exists.'));
        }
        return $role;
    }

    private function isOwnRole(int $roleId): bool
    {
        $admin = $this->identity->admin();
        return $admin !== null && in_array($roleId, array_map('intval', $admin->getRoles()), true);
    }

    /**
     * The admin's resource tree (children of Magento_Backend::admin) as nested options.
     */
    private function tree(): array
    {
        $map = static function (array $nodes) use (&$map): array {
            $out = [];
            foreach ($nodes as $node) {
                $out[] = array_filter([
                    'value' => $node['id'],
                    'label' => (string) __($node['title']),
                    'children' => !empty($node['children']) ? $map($node['children']) : null,
                ], static fn ($v) => $v !== null);
            }
            return $out;
        };
        foreach ($this->aclProvider->getAclResources() as $root) {
            if ($root['id'] === 'Magento_Backend::admin') {
                return $map($root['children'] ?? []);
            }
        }
        return [];
    }
}
