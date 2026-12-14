<?php
declare(strict_types=1);

namespace MageDock\AdminUsers\Model;

use MageDock\AdminUsers\Api\UserManagementInterface;
use MageDock\Core\Api\Data\ResultInterface;
use MageDock\Core\Model\Grid\GridBuilder;
use MageDock\Core\Model\Grid\GridQuery;
use MageDock\Core\Model\Result;
use Magento\Authorization\Model\ResourceModel\Role\CollectionFactory as RoleCollectionFactory;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Locale\OptionInterface as LocaleOptions;
use Magento\User\Model\ResourceModel\User as UserResource;
use Magento\User\Model\ResourceModel\User\CollectionFactory as UserCollectionFactory;
use Magento\User\Model\ResourceModel\User\Locked\CollectionFactory as LockedCollectionFactory;
use Magento\User\Model\UserFactory;

/**
 * Same steps as Magento_User's User controllers (Save, Delete) and Locks (MassUnlock).
 */
class UserManagement implements UserManagementInterface
{
    private const FIELDS = ['username', 'firstname', 'lastname', 'email', 'password', 'password_confirmation', 'interface_locale', 'is_active'];

    public function __construct(
        private readonly Identity $identity,
        private readonly UserFactory $userFactory,
        private readonly UserCollectionFactory $userCollectionFactory,
        private readonly LockedCollectionFactory $lockedCollectionFactory,
        private readonly RoleCollectionFactory $roleCollectionFactory,
        private readonly UserResource $userResource,
        private readonly LocaleOptions $localeOptions,
        private readonly EventManager $eventManager,
        private readonly GridBuilder $gridBuilder
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getList(int $page = 1, int $pageSize = 20, string $sort = '', string $dir = '', string $search = '', string $filters = ''): ResultInterface
    {
        $this->identity->require('Magento_User::acl_users');
        $collection = $this->userCollectionFactory->create();
        $grid = $this->gridBuilder->fromCollection(
            $collection,
            [
                'user_id' => ['label' => 'ID', 'type' => 'number', 'field' => 'main_table.user_id'],
                'username' => ['label' => 'User Name', 'type' => 'text', 'search' => true],
                'firstname' => ['label' => 'First Name', 'type' => 'text', 'search' => true],
                'lastname' => ['label' => 'Last Name', 'type' => 'text', 'search' => true],
                'email' => ['label' => 'Email', 'type' => 'text', 'search' => true],
                'logdate' => ['label' => 'Last Logged in', 'type' => 'datetime'],
                'role_name' => ['label' => 'Role', 'type' => 'options', 'field' => 'detail_role.role_name', 'options' => $this->roleOptions(true)],
                'is_active' => ['label' => 'Status', 'type' => 'options', 'field' => 'main_table.is_active', 'options' => [['1', 'Active'], ['0', 'Inactive']]],
            ],
            GridQuery::fromParams($page, $pageSize, $sort, $dir, $search, $filters),
            static fn ($user) => [
                'id' => (int) $user->getId(),
                'user_id' => (int) $user->getId(),
                'username' => $user->getUsername(),
                'firstname' => $user->getFirstname(),
                'lastname' => $user->getLastname(),
                'email' => $user->getEmail(),
                'logdate' => $user->getLogdate(),
                'role_name' => $user->getRoleName(),
                'is_active' => (string) (int) $user->getIsActive(),
            ]
        );
        return new Result($grid);
    }

    /**
     * @inheritdoc
     */
    public function get(int $userId): ResultInterface
    {
        $this->identity->require('Magento_User::acl_users');
        $user = $this->userFactory->create();
        if ($userId) {
            $user->load($userId);
            if (!$user->getId()) {
                throw new NoSuchEntityException(__('This user no longer exists.'));
            }
        }
        $isNew = !$user->getId();
        $roleId = $isNew ? null : ($user->getRole()->getId() ?: null);
        $field = static fn (string $id, string $label, string $type, $value, bool $required = false, array $extra = []) =>
            ['id' => $id, 'label' => $label, 'type' => $type, 'value' => $value, 'required' => $required] + $extra;

        $admin = $this->identity->admin();
        return new Result([
            'id' => $isNew ? 0 : (int) $user->getId(),
            'label' => $isNew ? 'New User' : (string) $user->getUsername(),
            'identity_check' => $this->identity->needsPassword(),
            'can_delete' => !$isNew && (!$admin || (int) $admin->getId() !== (int) $user->getId()),
            'groups' => [
                ['id' => 'base', 'label' => 'Account Information', 'groups' => [], 'fields' => [
                    $field('username', 'User Name', 'text', $user->getUsername(), true),
                    $field('firstname', 'First Name', 'text', $user->getFirstname(), true),
                    $field('lastname', 'Last Name', 'text', $user->getLastname(), true),
                    $field('email', 'Email', 'text', $user->getEmail(), true, ['validation' => 'validate-email']),
                    $field('password', $isNew ? 'Password' : 'New Password', 'password', null, $isNew, [
                        'comment' => 'Password must include both numeric and alphabetic characters.',
                    ]),
                    $field('password_confirmation', 'Password Confirmation', 'password', null, $isNew),
                    $field('interface_locale', 'Interface Locale', 'select', $user->getInterfaceLocale() ?: 'en_US', false, [
                        'options' => array_map(
                            static fn ($o) => ['value' => (string) $o['value'], 'label' => (string) $o['label']],
                            $this->localeOptions->getTranslatedOptionLocales()
                        ),
                    ]),
                    $field('is_active', 'This account is', 'select', $isNew ? '1' : (string) (int) $user->getIsActive(), false, [
                        'options' => [['value' => '1', 'label' => 'Active'], ['value' => '0', 'label' => 'Inactive']],
                    ]),
                ]],
                ['id' => 'roles', 'label' => 'User Role', 'groups' => [], 'fields' => [
                    $field('role_id', 'Role', 'select', $roleId ? (string) $roleId : null, false, ['options' => $this->roleOptions(false)]),
                ]],
            ],
        ]);
    }

    /**
     * @inheritdoc
     */
    public function save(int $userId, $values, string $currentPassword = ''): ResultInterface
    {
        $this->identity->require('Magento_User::acl_users');
        if (!is_array($values)) {
            throw new InputException(__('"values" must be an object.'));
        }
        $user = $this->userFactory->create();
        if ($userId) {
            $user->load($userId);
            if (!$user->getId()) {
                throw new NoSuchEntityException(__('This user no longer exists.'));
            }
        }
        $data = array_intersect_key($values, array_flip(self::FIELDS));
        foreach (['password', 'password_confirmation'] as $key) {
            if (isset($data[$key]) && $data[$key] === '') {
                unset($data[$key]);
            }
        }
        $user->addData($data);
        $errors = $user->validate();
        if ($errors !== true && !empty($errors)) {
            throw new LocalizedException(__(implode(' ', array_map('strval', $errors))));
        }
        if (!empty($values['role_id'])) {
            $user->setRoleId((int) $values['role_id']);
        }
        $this->identity->verify($currentPassword);
        $user->save();
        $user->sendNotificationEmailsIfRequired();

        return new Result(['message' => (string) __('You saved the user.'), 'id' => (int) $user->getId()]);
    }

    /**
     * @inheritdoc
     */
    public function delete(int $userId, string $currentPassword = ''): ResultInterface
    {
        $this->identity->require('Magento_User::acl_users');
        $admin = $this->identity->admin();
        if ($admin && (int) $admin->getId() === $userId) {
            throw new LocalizedException(__('You cannot delete your own account.'));
        }
        $user = $this->userFactory->create()->load($userId);
        if (!$user->getId()) {
            throw new NoSuchEntityException(__('We can\'t find a user to delete.'));
        }
        $this->identity->verify($currentPassword);
        $deleted = clone $user;
        $user->delete();
        $this->eventManager->dispatch('log_user_after_delete', ['deletedUser' => $deleted, 'model' => $user]);
        return new Result(['message' => (string) __('You deleted the user.'), 'count' => 1]);
    }

    /**
     * @inheritdoc
     */
    public function getLocked(): ResultInterface
    {
        $this->identity->require('Magento_User::locks');
        $rows = [];
        foreach ($this->lockedCollectionFactory->create() as $user) {
            $rows[] = [
                'id' => (int) $user->getId(),
                'username' => $user->getUsername(),
                'logdate' => $user->getLogdate(),
                'failures_num' => (int) $user->getFailuresNum(),
                'lock_expires' => $user->getLockExpires(),
            ];
        }
        return new Result($this->gridBuilder->fromRows($rows, [
            'username' => ['label' => 'Username', 'type' => 'text', 'search' => true],
            'logdate' => ['label' => 'Last login', 'type' => 'datetime'],
            'failures_num' => ['label' => 'Failures', 'type' => 'number'],
            'lock_expires' => ['label' => 'Unlocked', 'type' => 'datetime'],
        ], new GridQuery(1, GridQuery::MAX_PAGE_SIZE)));
    }

    /**
     * @inheritdoc
     */
    public function unlock(array $ids): ResultInterface
    {
        $this->identity->require('Magento_User::locks');
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (!$ids) {
            throw new InputException(__('Please select users.'));
        }
        $count = $this->userResource->unlock($ids);
        return new Result(['message' => (string) __('Unlocked %1 user(s).', $count), 'count' => (int) $count]);
    }

    private function roleOptions(bool $byName): array
    {
        $options = [];
        $roles = $this->roleCollectionFactory->create()->setRolesFilter();
        foreach ($roles as $role) {
            $options[] = [
                'value' => $byName ? (string) $role->getRoleName() : (string) $role->getId(),
                'label' => (string) $role->getRoleName(),
            ];
        }
        return $options;
    }
}
