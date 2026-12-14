<?php
declare(strict_types=1);

namespace MageDock\AdminUsers\Model;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\AuthenticationException;
use Magento\Framework\Exception\AuthorizationException;
use Magento\User\Model\User;
use Magento\User\Model\UserFactory;

/**
 * Who is calling, and the admin's "Your Password" check.
 */
class Identity
{
    private ?User $admin = null;

    public function __construct(
        private readonly UserContextInterface $userContext,
        private readonly UserFactory $userFactory,
        private readonly AuthorizationInterface $authorization
    ) {
    }

    /**
     * The admin user behind an admin token, or null for integration tokens.
     */
    public function admin(): ?User
    {
        if ($this->userContext->getUserType() !== UserContextInterface::USER_TYPE_ADMIN) {
            return null;
        }
        return $this->admin ??= $this->userFactory->create()->load((int) $this->userContext->getUserId());
    }

    /**
     * True when writes must carry currentPassword (the app asks for "Your Password").
     */
    public function needsPassword(): bool
    {
        return $this->admin() !== null;
    }

    public function verify(string $password): void
    {
        $admin = $this->admin();
        if ($admin === null) {
            return;
        }
        if ($password === '') {
            throw new AuthenticationException(
                __('The password entered for the current user is invalid. Verify the password and try again.')
            );
        }
        $admin->performIdentityCheck($password);
    }

    public function require(string $resource): void
    {
        if (!$this->authorization->isAllowed($resource)) {
            throw new AuthorizationException(
                __('The consumer isn\'t authorized to access %resources.', ['resources' => $resource])
            );
        }
    }
}
