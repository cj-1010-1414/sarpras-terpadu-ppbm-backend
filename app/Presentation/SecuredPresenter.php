<?php

declare(strict_types=1);

namespace App\Presentation;

use App\Model\UserFacade;
use Nette\Application\UI\Presenter;
use Nette\Database\Table\ActiveRow;

abstract class SecuredPresenter extends Presenter
{
    protected UserFacade $userFacade;
    protected ?ActiveRow $currentAccount = null;

    public function injectUserFacade(UserFacade $userFacade): void
    {
        $this->userFacade = $userFacade;
    }

    protected function startup(): void
    {
        parent::startup();

        if (!$this->getUser()->isLoggedIn()) {
            $this->redirect('Sign:in');
        }

        $userId = (int) $this->getUser()->getId();
        $account = $this->userFacade->getAccessState($userId);

        if (!$account || $account->status !== 'approved') {
            $this->getUser()->logout(true);
            $this->flashMessage('Akun Anda tidak aktif. Silakan hubungi super admin.', 'error');
            $this->redirect('Sign:in');
        }

        $this->currentAccount = $account;

        $isProfilePage = $this->getName() === 'Admin' && $this->getAction() === 'profile';

        if (!$this->userFacade->isProfileComplete($account) && !$isProfilePage) {
            $this->flashMessage('Silakan lengkapi profil Anda terlebih dahulu sebelum mengakses halaman lain.', 'warning');
            $this->redirect(':Admin:profile');
        }
    }

    protected function beforeRender(): void
    {
        parent::beforeRender();

        if ($this->currentAccount !== null) {
            $this->template->currentUser = $this->currentAccount;
            $this->template->currentUserRoleLabel = UserFacade::ROLE_OPTIONS[$this->currentAccount->role] ?? 'User';
        }
    }
}
